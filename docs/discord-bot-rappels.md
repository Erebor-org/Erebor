# Entraide : salon #entraide et rappels en message privé

Le lot 09 envoie deux sortes de messages Discord (spec : `docs/specs/09-entraide.md`, § 6) :

- **une annonce dans #entraide** à chaque nouvelle demande, sans mention. Rien d'autre ne part dans ce salon : ni « complète », ni « close » ;
- **un rappel en message privé** avant une sortie datée, à l'auteur et aux membres acceptés.

Le site ne parle jamais directement à Discord. Il envoie le message tout prêt à **n8n**, qui le transmet. **Le jeton du bot vit dans n8n**, jamais dans le site ni dans le dépôt.

Tant que les deux workflows n'existent pas, le site fonctionne normalement : l'envoi échoue en silence (une ligne d'avertissement dans les journaux) et la cloche du site suffit.

## Ce que le site envoie

| Webhook n8n | Quand | Corps |
|---|---|---|
| `https://n8n.neitosden.fr/webhook/entraide` | à la création d'une demande, une seule fois | `{ event: "help_request_created", embeds: [ … ], data: { … } }` |
| `https://n8n.neitosden.fr/webhook/entraide_dm` | au délai choisi par le membre avant l'heure prévue | `{ event: "help_request_reminder", discordId: "…", embeds: [ … ], data: { … } }` |

- `embeds` est prêt à poster tel quel : titre, lien vers la demande, champs, vignette, couleur, pied de page.
- `data` reprend les informations brutes (id de la demande, titre, heure, auteur…) pour qui voudrait s'en servir dans n8n.
- `discordId` n'existe que dans le rappel : c'est le destinataire du message privé. Il n'apparaît nulle part ailleurs.

Le rappel n'est envoyé que si le membre :

1. a relié son compte Discord ;
2. est sur le serveur Erebor (`discordInGuild`, vu à sa dernière connexion avec Discord). Si `DISCORD_GUILD_ID` n'est pas configuré, la présence reste inconnue et **aucun message privé ne part** ;
3. a gardé « Me rappeler mes sorties en message privé » (Mon profil › Contact, ou Mes demandes). Délai : 15 min, 30 min (par défaut) ou 1 h.

La notification « Rappel » de la cloche est créée **dans tous les cas**.

Les rappels et les clôtures sont faits par la commande `app:entraide:echeances`, lancée toutes les 5 minutes par le CronJob Helm `entraide-echeances`. Un rappel part donc entre 0 et 5 minutes après son heure idéale, et son titre donne le temps qui reste réellement (« dans 27 minutes »).

## 1. Le salon #entraide (Damien)

1. Dans Discord, créer le salon **#entraide**, puis Modifier le salon → Intégrations → **Webhooks** → Nouveau webhook. Copier son URL.
2. Dans n8n, créer un workflow **« Entraide · salon »** :
   - nœud **Webhook** : méthode `POST`, chemin `entraide`, réponse immédiate ;
   - nœud **HTTP Request** : `POST` vers l'URL du webhook Discord, corps JSON `{ "embeds": {{ $json.body.embeds }} }`. Pas de `content`, donc aucune mention.
3. Activer le workflow.

C'est le même modèle que les salons « recrutement » ou « site-web ».

## 2. Le bot des messages privés (Damien)

Un webhook Discord ne sait pas écrire en message privé. Il faut un **bot**.

1. Ouvrir <https://discord.com/developers/applications> et choisir l'application **déjà utilisée pour la connexion** (« Erebor »). Les membres reconnaîtront ce nom.
2. Onglet **Bot** :
   - **Reset Token**, puis copier le jeton. Il ne s'affiche qu'une fois ; c'est un secret. Ne le collez **jamais** dans le dépôt, dans le site ou dans un ticket ;
   - laisser **Public Bot** désactivé ;
   - aucun *Privileged Gateway Intent* n'est nécessaire.
3. Onglet **OAuth2 › URL Generator** : cocher le scope **`bot`**, ne cocher **aucune permission**, puis ouvrir l'URL générée et inviter le bot sur le serveur Erebor. Un bot ne peut écrire en privé qu'aux membres d'un serveur qu'il partage avec eux.
4. Dans n8n, **Credentials › New** : type « Discord Bot API » (ou « Header Auth » avec `Authorization: Bot <jeton>` si l'on passe par des requêtes HTTP). C'est le seul endroit où le jeton est rangé.

## 3. Le workflow `entraide_dm` (Damien)

Workflow n8n **« Entraide · rappels privés »** :

1. **Webhook** : méthode `POST`, chemin `entraide_dm`, réponse immédiate (le site n'attend pas Discord).
2. **Ouvrir la conversation privée** : `POST https://discord.com/api/v10/users/@me/channels`, avec l'identification du bot, corps `{ "recipient_id": "{{ $json.body.discordId }}" }`. La réponse contient l'`id` du salon privé.
3. **Envoyer l'embed** : `POST https://discord.com/api/v10/channels/{{ id du salon privé }}/messages`, corps `{ "embeds": {{ $('Webhook').item.json.body.embeds }} }`.

Le nœud **Discord** de n8n en mode bot (« Send a message » à un utilisateur) fait les étapes 2 et 3 d'un coup ; les deux requêtes HTTP marchent aussi bien.

### Les erreurs

- **403, code `50007`** (« Cannot send messages to this user ») : le membre a fermé ses messages privés ou a quitté le serveur. n8n **s'arrête sans réessayer** : la cloche du site suffit. Régler le nœud sur *Continue On Fail* ou terminer la branche d'erreur sans action.
- **429** (limite de débit) : plusieurs rappels peuvent partir ensemble (une sortie de 7 personnes à 21 h). Ajouter un nœud **Wait** d'environ 1 seconde entre deux envois, ou utiliser le mode *Batch* avec un intervalle. Respecter `retry_after` si Discord le renvoie.
- **401** : le jeton du bot est faux ou a été régénéré. Mettre à jour la credential dans n8n.
- Le site ne réessaie jamais un rappel : il note qu'il l'a envoyé (`reminded_at`) avant de l'envoyer, pour ne jamais l'envoyer deux fois.

## 4. Vérifier

1. Relier son compte Discord sur le site (Mon profil › Contact) et vérifier « sur le serveur ».
2. Poster une demande datée dans 40 minutes, avec le rappel à 30 min : l'annonce arrive dans #entraide.
3. Dans les 5 minutes qui suivent l'heure du rappel, le message privé arrive, et la cloche du site affiche « Rappel ».
4. Côté serveur, la commande peut être lancée à la main : `php bin/console app:entraide:echeances`. Elle affiche ce qu'elle a fait, et une seconde exécution ne refait rien.
