# Événements : salon #évènements et rappel en message privé

Le lot 12 envoie ses messages Discord comme l'entraide et la Taverne (spec : `docs/specs/12-evenements.md`, § 10). Le site ne parle jamais directement à Discord : il envoie à **n8n** un message tout prêt, et n8n le transmet. **Aucun jeton Discord dans le site ni dans le dépôt.**

Tant que le webhook n'existe pas, le site fonctionne normalement : l'envoi échoue en silence (une ligne d'avertissement dans les journaux) et la cloche du site suffit.

## Ce que le site envoie

| Webhook n8n | Corps |
|---|---|
| `https://n8n.neitosden.fr/webhook/evenements` (salon #évènements) | `{ event: "…", embeds: [ … ], data: { eventId, slug, type, title, startsAt, potKamas, link } }` |
| `https://n8n.neitosden.fr/webhook/entraide_dm` (le bot du lot 09) | `{ event: "community_event_reminder", type: "event", discordId: "…", embeds: [ … ], data: { … } }` |

Les `event` du salon :

| `event` | Quand |
|---|---|
| `event_published` | publication (ou créneau du sondage choisi) |
| `event_poll_opened`, `event_poll_reminder` | sondage de date ouvert, relancé par l'animateur |
| `event_pot_increased` | hausses de la cagnotte, regroupées sur 15 minutes (une baisse n'est pas annoncée) |
| `event_closing_soon` | 24 h avant la clôture des inscriptions (ou du dépôt des skins) |
| `event_registration_closed` | à la clôture : nombre d'inscrits et cagnotte finale |
| `event_starting_soon` | 1 h avant le début |
| `event_vote_opened` | ouverture du vote du concours de skin |
| `event_results`, `event_results_corrected` | résultats publiés, ou republiés après correction |
| `event_cancelled` | annulation, avec la raison |

- Rien ne part dans le salon si l'animateur a décoché « Annoncer sur Discord ». Les rappels (veille, 1 h avant, message privé) ne partent pas s'il a décoché « Rappels ».
- Les mentions (`@Joueurs`…) se règlent dans n8n.

## Ce qu'il faut faire dans n8n

1. **Créer le workflow `evenements`** (comme `taverne`, voir `docs/discord-taverne.md`) :
   - nœud **Webhook** : méthode `POST`, chemin `evenements`, réponse « Immediately » (le site
     n'attend pas Discord) ; le workflow doit être **activé** pour répondre à l'URL de production
     `/webhook/evenements` (l'URL `/webhook-test/…` ne sert qu'au bouton « Listen for test event ») ;
   - nœud **HTTP Request** : `POST` vers l'URL du webhook Discord du salon, corps JSON (Raw,
     `application/json`) :
     ```
     {
       "content": {{ JSON.stringify($json.body.content ?? "") }},
       "allowed_mentions": {{ JSON.stringify($json.body.allowed_mentions ?? { "parse": [] }) }},
       "embeds": {{ JSON.stringify($json.body.embeds) }}
     }
     ```
     **`JSON.stringify` est indispensable** : écrit `{{$json.body.embeds}}`, n8n insère
     `[object Object]`, Discord refuse le corps et n8n répond 500 au site (journal :
     « Notification evenements refusée par n8n (500) »).
   - Pour mentionner un rôle, remplacer `content` par `"<@&ID_DU_ROLE>"` et `allowed_mentions` par
     `{ "roles": ["ID_DU_ROLE"] }`, éventuellement seulement pour `event_published`.
2. **Le workflow `entraide_dm`** reçoit maintenant aussi `event: "community_event_reminder"` (avec `type: "event"`). S'il filtre sur `event`, ajouter cette valeur. Les conditions d'envoi sont celles de l'entraide (`docs/discord-bot-rappels.md`) : Discord relié, présent sur le serveur, « rappel en message privé » gardé.

Les échéances (`app:events:echeances`, CronJob `events-echeances` toutes les 5 minutes) envoient les messages de la veille, de la clôture, de 1 h avant, de la cagnotte et du vote ; les actions de l'animateur envoient les autres.
