# Événements : salon #évènements et rappel en message privé

Le lot 12 envoie ses messages Discord comme l'entraide et la Taverne (spec : `docs/specs/12-evenements.md`, § 10). Le site ne parle jamais directement à Discord : il envoie à **n8n** un message tout prêt, et n8n le transmet. **Aucun jeton Discord dans le site ni dans le dépôt.**

Tant que le webhook n'existe pas, le site fonctionne normalement : l'envoi échoue en silence (une ligne d'avertissement dans les journaux) et la cloche du site suffit.

## Ce que le site envoie

| Webhook n8n | Corps |
|---|---|
| `https://n8n.neitosden.fr/webhook/evenements` (salon #évènements) | `{ event: "…", discord: { flags, allowed_mentions, components }, embeds: [ … ], data: { eventId, slug, type, title, startsAt, potKamas, link } }` |
| `https://n8n.neitosden.fr/webhook/entraide_dm` (le bot du lot 09) | `{ event: "community_event_reminder", type: "event", discordId: "…", discord: { … }, embeds: [ … ], data: { … } }` |

Les `event` du salon :

| `event` | Quand |
|---|---|
| `event_published` | publication (ou créneau du sondage choisi) |
| `event_poll_opened`, `event_poll_reminder` | sondage de date ouvert, relancé par l'animateur |
| `event_pot_increased` | hausses de la cagnotte, regroupées sur 15 minutes : des kamas en plus et/ou des objets ajoutés (un objet seul suffit ; « La cagnotte de « X » s'enrichit » sans kamas). Une baisse ou un objet retiré n'est pas annoncé |
| `event_closing_soon` | 24 h avant la clôture des inscriptions (ou du dépôt des skins) |
| `event_registration_closed` | à la clôture : nombre d'inscrits et cagnotte finale |
| `event_starting_soon` | 1 h avant le début |
| `event_vote_opened` | ouverture du vote du concours de skin |
| `event_results`, `event_results_corrected` | résultats publiés, ou republiés après correction |
| `event_cancelled` | annulation, avec la raison |
| `event_course_started` | course d'orientation (lot 12.2) : le top départ, « Top départ ! 7 équipes sont lancées » (ou « 14 coureurs »), bouton « Suivre la course » |
| `event_course_arrival` | course d'orientation : chaque arrivée, « RaifQa et Cheaker-Mautin franchissent la ligne d'arrivée en 36:04. » Rien à chaque étape, rien sur le parcours |
| `event_course_results`, `event_course_results_corrected` | course d'orientation : à la publication des résultats, **à la place** de `event_results`. Le message de fin (préparé par le site, modifiable par l'animateur dans Résultats), le classement avec les chronos et les gains, puis le parcours dévoilé (personnage, lieu, indice) si l'animateur le dévoile. Jamais de mot de passe ni de réponse |

- Rien ne part dans le salon si l'animateur a décoché « Annoncer sur Discord ». Les rappels (veille, 1 h avant, message privé) ne partent pas s'il a décoché « Rappels ».
- Les mentions (`@Joueurs`…) se règlent dans n8n.

## Ce qu'il faut faire dans n8n

1. **Créer le workflow `evenements`** (comme `taverne`, voir `docs/discord-taverne.md`) :
   - nœud **Webhook** : méthode `POST`, chemin `evenements`, réponse « Immediately » (le site
     n'attend pas Discord) ; le workflow doit être **activé** pour répondre à l'URL de production
     `/webhook/evenements` (l'URL `/webhook-test/…` ne sert qu'au bouton « Listen for test event ») ;
   - nœud **HTTP Request** : `POST` vers l'URL du webhook Discord du salon **suivie de
     `?with_components=true`** (sans ce paramètre, Discord ignore les boutons et la mise en page),
     corps JSON (Raw, `application/json`) :
     ```
     {{ JSON.stringify($json.body.discord) }}
     ```
     Le site envoie dans `discord` le message tout prêt en **Components V2** : un bloc à liseré or
     (bordeaux pour une annulation), le type en petit, le titre en lien, l'illustration en grand
     (le blason de la guilde à côté du titre s'il n'y en a pas), le texte et les faits, puis les
     **boutons** vers la page (« S'inscrire », « Déposer mon skin », « Répondre au sondage »,
     « Voter », « Voir les résultats », « Voir l'événement »…). `allowed_mentions` est vide : le
     message ne mentionne personne.
   - **Écrire `JSON.stringify` est indispensable** : sans lui, n8n insère `[object Object]`,
     Discord refuse le corps et n8n répond 500 au site (journal : « Notification evenements
     refusée par n8n (500) »).
   - Les boutons gardent l'apparence de Discord (gris, flèche de lien) : Discord ne permet pas de
     les colorer, ni de rendre une image cliquable. Le titre, lui, est un lien.
   - Un message en Components V2 ne peut pas avoir de `content` : pour mentionner un rôle, envoyer
     un second message court (`{ "content": "<@&ID_DU_ROLE>", "allowed_mentions": { "roles":
     ["ID_DU_ROLE"] } }`), par exemple seulement quand `$json.body.event` vaut `event_published`.
   - L'ancien format reste envoyé à côté (`embeds`, illustration en grand) : un workflow qui
     poste encore `{ "embeds": {{ JSON.stringify($json.body.embeds) }} }` continue de marcher, sans
     boutons.

2. **Le workflow `entraide_dm`** reçoit maintenant aussi `event: "community_event_reminder"` (avec `type: "event"`). S'il filtre sur `event`, ajouter cette valeur. Pour ce rappel, le corps envoyé au salon privé peut être `{{ JSON.stringify($('Webhook').item.json.body.discord ?? { embeds: $('Webhook').item.json.body.embeds }) }}` : le bot est une application, il affiche la même mise en page et le bouton « Voir l'événement » sans paramètre supplémentaire. Les conditions d'envoi sont celles de l'entraide (`docs/discord-bot-rappels.md`) : Discord relié, présent sur le serveur, « rappel en message privé » gardé.

Les échéances (`app:events:echeances`, CronJob `events-echeances` toutes les 5 minutes) envoient les messages de la veille, de la clôture, de 1 h avant, de la cagnotte et du vote ; les actions de l'animateur envoient les autres.
