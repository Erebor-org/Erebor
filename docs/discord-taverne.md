# La Taverne : salon #taverne et rôle @Joueurs

Le lot 10 envoie quatre sortes de messages dans le salon **#taverne** (spec : `docs/specs/10-mini-jeux.md`, § 9 ; plan : `docs/audits/taverne-etape0.md`, § 3.10). Il n'en envoie aucun autre :

| Message | Quand | Mention |
|---|---|---|
| **Les jeux du jour sont ouverts** | à minuit (heure de Paris), une fois par jour | le rôle **@Joueurs**, et lui seul |
| **Le récap de la veille** | à minuit, juste avant l'ouverture, si quelqu'un a joué la veille | aucune |
| **Bravo X : une récompense rare** | dès qu'un membre obtient une récompense Rare, Épique ou Légendaire | aucune |
| **Le podium du mois** | le 1er du mois, à minuit, si la saison close a un classement | aucune |

Le site ne parle jamais directement à Discord. Il envoie le message tout prêt à **n8n**, qui le transmet. **Aucun jeton Discord dans le site ni dans le dépôt.**

Tant que le workflow n'existe pas, le site fonctionne normalement : l'envoi échoue en silence (une ligne d'avertissement dans les journaux). La cloche du site, elle, sonne toujours pour les récompenses rares.

## Ce que le site envoie

Un seul webhook : `https://n8n.neitosden.fr/webhook/taverne`, en `POST`, avec ce corps :

```json
{
  "event": "taverne_opening | taverne_recap | taverne_reward | taverne_rewards | taverne_podium",
  "content": "<@&ID_DU_ROLE> les énigmes du jour vous attendent.",
  "allowed_mentions": { "parse": [], "roles": ["ID_DU_ROLE"] },
  "embeds": [ … ],
  "data": { … }
}
```

- `embeds` est prêt à poster tel quel : titre, lien vers la page de la Taverne, champs, couleur, pied de page « Erebor · La Taverne », et pour une récompense la vignette de l'ornement.
- `allowed_mentions` est **toujours présent**. Il vaut `{ "parse": [] }` (aucune mention possible) sauf à l'ouverture, où il autorise seulement le rôle @Joueurs. Ni `@everyone`, ni `@here`, ni aucun membre ne peuvent donc être notifiés, même si un pseudo contenait une mention.
- `content` n'existe que dans l'ouverture, et seulement si l'id du rôle est configuré (voir § 3).
- `data` reprend quelques informations brutes (jour, jeux, rareté, saison) pour qui voudrait s'en servir dans n8n. **Aucun ID Discord** n'y figure, ni nulle part dans ces messages.

### Ce que disent les messages

- **Ouverture** : les 7 jeux du jour (Dofusdle en Normal et Expert, Sortdle, Fragment, Panoplie, Chaîne d'artisan, Erebordle, Avis de recherche), lequel compte double, et un lien vers `/taverne`. Aucune réponse.
- **Récap** : pour chaque énigme de la veille, le nombre de joueurs et de trouvés, le meilleur (le moins d'essais, le temps ne servant qu'à départager) et la réponse, cachée sous une balise spoiler (`||…||`). La journée est close : sa réponse est déjà affichée sur le site. Puis les séries qui atteignent un palier du Songeur (3, 7, 30 jours…).
- **Récompense rare** : « Bravo Mirelune : Score glorieux », la condition, « Obtenu par 9 % de la guilde » (pourcentage des membres actifs au moment de l'annonce) et l'ornement en vignette. Le titre suit l'accord choisi par le membre dans Apparence. Pour un haut fait caché, ni son nom ni son ornement : « un haut fait caché ».
  - Quand un même passage donne **4 récompenses rares ou plus** (la première nuit, quand les récompenses de rang sont données d'un coup), elles partent en **un seul message** (`taverne_rewards`) qui les liste.
  - Les récompenses de fin de saison (Gargandyas #1 à #3) ne sont pas annoncées une à une : le message du podium les annonce.
- **Podium** : le top 3 des jeux et de l'entraide de la saison close (les duels arriveront avec la PR 10c).

Partout, **un membre qui a masqué son pseudo dans les classements** (Apparence) apparaît comme « Un membre d'Erebor ».

### Quand et combien de fois

- L'ouverture, le récap et le podium sont envoyés par `app:taverne:minuit` (CronJob Helm `taverne-minuit`, toutes les 5 minutes ; c'est le premier passage après minuit, heure de Paris, qui envoie). Chaque message est noté dans la table `taverne_run` **avant** d'être envoyé : il ne part qu'une fois, même si la commande est relancée.
- **L'ouverture n'est envoyée qu'avant 1 h du matin.** Si le CronJob reprend plus tard (panne, premier déploiement en journée), elle est notée sans être envoyée, pour ne pas sonner les joueurs en pleine journée.
- Les récompenses sont annoncées juste après la réponse du site (fin de partie, partie libre…), et à la fin des commandes `app:taverne:minuit` et `app:taverne:nuit` (récompenses de rang, d'entraide, de série). Une récompense n'est annoncée qu'une fois.

### La vignette de l'ornement

L'image est servie par le site : `https://api.erebor-dofus.fr/taverne/ornaments/{id}.png`.

- C'est l'ornement de la récompense monté comme en jeu, à partir du pack d'images (`DOFUS_ASSETS_DIR`), sans pseudo ni titre : **aucune donnée de membre**.
- La route est **publique** (Discord la télécharge sans compte), mais ne répond que pour les ornements du catalogue des récompenses ; les autres font 404.
- Le PNG est gardé en cache sur le disque (par version du pack) et dans les navigateurs pendant 30 jours.
- L'adresse de l'API vient de `API_URL` (par défaut `https://api.erebor-dofus.fr`, `http://localhost:8000` en dev).

## 1. Le salon #taverne (Damien)

1. Dans Discord, créer le salon **#taverne**, puis Modifier le salon → Intégrations → **Webhooks** → Nouveau webhook. Copier son URL.
2. Dans n8n, créer un workflow **« Taverne · salon »** :
   - nœud **Webhook** : méthode `POST`, chemin `taverne`, réponse immédiate ;
   - nœud **HTTP Request** : `POST` vers l'URL du webhook Discord, corps JSON :
     ```
     {
       "content": {{ JSON.stringify($json.body.content ?? "") }},
       "allowed_mentions": {{ JSON.stringify($json.body.allowed_mentions ?? { "parse": [] }) }},
       "embeds": {{ JSON.stringify($json.body.embeds) }}
     }
     ```
     Transmettre `allowed_mentions` tel quel est indispensable : c'est lui qui limite la mention au rôle @Joueurs.
3. Activer le workflow.

## 2. Le rôle @Joueurs (Damien)

Le rôle se prend sur Discord, pas sur le site (décision du 14 décembre).

1. Créer le rôle **@Joueurs** dans Paramètres du serveur → Rôles. Cocher « Autoriser tout le monde à @mentionner ce rôle » n'est pas nécessaire : le webhook peut le mentionner tant qu'`allowed_mentions` l'autorise.
2. Le proposer en **rôle par réaction** (Carl-bot, Discord Onboarding ou « Salons et rôles ») : par exemple, réagir 🎲 sur un message épinglé de #taverne.
3. Clic droit sur le rôle → **Copier l'identifiant du rôle** (mode développeur activé).

La page de la Taverne explique aux membres comment prendre ce rôle.

## 3. La variable de déploiement (Damien)

Dans GitHub → Settings → Secrets and variables → Actions → **Variables**, créer :

| Variable | Valeur | Rôle |
|---|---|---|
| `DISCORD_TAVERNE_ROLE_ID` | l'identifiant copié au § 2 (des chiffres) | rôle mentionné à l'ouverture des jeux |

Ce n'est pas un secret : un identifiant de rôle ne permet rien. `deploy.yml` le passe à Helm (`config.DISCORD_TAVERNE_ROLE_ID`).

**Vide ou absent**, l'ouverture part quand même, sans mention.

## 4. Vérifier

- `php bin/console app:taverne:minuit` affiche les messages envoyés (`messages : RECAP, OPEN`) ; un second passage n'en renvoie aucun.
- `php bin/console app:taverne:nuit` affiche le nombre de récompenses annoncées.
- Les journaux de n8n montrent le corps reçu ; Discord refuse tout le message si une URL d'embed est invalide (vérifier `SITE_URL` et `API_URL`).
- Tests : `tests/Taverne/TaverneDiscordTest.php` (chaque message une fois, mention du rôle seulement à l'ouverture, pseudos masqués, rien pour une récompense commune, image publique).
