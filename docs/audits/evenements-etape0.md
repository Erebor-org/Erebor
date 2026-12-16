# Lot 12, les événements de guilde : audit et plan (étape 0)

> 16 décembre 2026, branche `feature/evenements` (depuis `main` 9f16e00, spec commitée en b6918df). Spec : `docs/specs/12-evenements.md`. Aucun code à cette étape.

## 1. L'audit

### 1.1 Les 4 anciennes tables

| Table | Colonnes | Lignes (base de dev) |
|---|---|---|
| `events` | id, title, description, type, date, registration_deadline, image, cash_prize, owner_id, is_finished, recap_message, created_at, end_date | **2** (« Skin autonome » et « Test de skin », créés le 30 août 2026) |
| `event_participants` | id, event_id, user_id, rank, points_earned, kama_received, subscribed_at | **2** |
| `skin_submissions` | id, event_id, user_id, image_url, comment, created_at, updated_at | **2** |
| `skin_votes` | id, event_id, submission_id, voter_id, created_at | **1** |

- Clés étrangères : seulement entre elles (`fk_event_participants_event`, `fk_skin_submissions_event`, `fk_skin_votes_event`, `fk_skin_votes_submission`). **Aucune vers `user`** : la suppression ne touche à rien d'autre.
- **La production n'est pas lisible d'ici** (pas d'accès au cluster). Avant la fusion, il faut lancer la requête de contrôle en prod (§ 4.1) ; la migration écrit aussi les nombres de lignes dans son journal avant de supprimer.
- **Aucun code** ne lit ces tables (ni entité, ni requête, ni front).
- **Leurs mentions** :
  - `Makefile`, lignes 25 à 28 (le commentaire « Jamais de schema:update ») ;
  - `docs/roadmap.md:52` (la ligne du lot 3.1) ;
  - `docs/specs/01-accueil.md:45` et `docs/specs/08-profil-onboarding.md:155` (les avertissements) ;
  - **`CLAUDE.md` ne les mentionne plus** (la spec § 1 le dit à tort) ;
  - `tools/dofus-assets/README.md:33` parle du dossier `calendar/events` du pack : **sans rapport**, on n'y touche pas.
- **`backend/public/uploads/events/`** : 12 PNG de test (`ani-*`, `eni-*`), **suivis par git**, lus par aucun code → `git rm` du dossier.

### 1.2 Les rôles

- `role_hierarchy` : `ROLE_DAMS → OWNERS, SUPER_ADMIN, ADMIN, USER` ; `ROLE_OWNERS → SUPER_ADMIN, ADMIN, USER` ; `ROLE_SUPER_ADMIN → ADMIN, USER`. La règle de la spec tient : « `ROLE_ANIMATEUR` ou `ROLE_SUPER_ADMIN` » couvre aussi OWNERS et DAMS, et un `ROLE_ADMIN` seul n'y a pas droit.
- **`PUT /admin/users/{id}`** (`UserController`, `ROLE_OWNERS`) refuse tout rôle hors de `ROLE_USER, ROLE_ADMIN, ROLE_SUPER_ADMIN, ROLE_OWNERS` et garde `ROLE_DAMS` côté serveur. Changer les rôles force la déconnexion.
- **La page Utilisateurs** (`ManageUsers.vue`) est un **choix unique** (une liste déroulante, « le rôle le plus haut ») qui envoie `{ roles: [role] }`. **Piège** : tel quel, changer le rôle d'un animateur effacerait `ROLE_ANIMATEUR`.
- `EffectiveRoles` étend la hiérarchie pour le front, qui teste les rôles par `includes()` : `ROLE_ANIMATEUR` y arrivera sans rien changer.
- `DisplayNames::role()` (messages Discord « rôle changé ») ne connaît que les 4 rôles du choix unique : devenir animateur ne serait pas annoncé.

### 1.3 Les envois de l'entraide

- **Discord** : `NotificationService` garde les URL des webhooks n8n en dur (`https://n8n.neitosden.fr/webhook/<clé>`, une clé par salon). Pendant un appel HTTP, les messages partent à `kernel.terminate` ; dans une commande, tout de suite. `DiscordPublisher::publish($channel, $event, $embed, $data, $path, $footer)` envoie `{ event, embeds, data }`.
- **Le message privé** : `EntraideNotifier::remind()` envoie le même corps au webhook `entraide_dm`, plus `discordId`. Conditions : `member_profile.dm_reminders`, un `discordId`, et `discordInGuild === true`. Envoyé **après le commit**, sans nouvel essai (la cloche suffit).
- **La cloche** : `MemberNotification(user, type (24 caractères), payload {text, image, …}, link, now)`, table `member_notification`. `SiteNotifications` en construit une par cas. La purge à 30 jours est faite par `app:entraide:echeances`.
- **Les échéances** : `EntraideDeadlines` utilise `Psr\Clock\ClockInterface` (horloge figée en test), verrouille les lignes (`lock()`) dans une transaction, marque l'envoi (`reminded_at`), puis envoie après le commit.
- **Les tests** : `HttpRecorder` enregistre les envois (le client HTTP est factice en test).

### 1.4 Le chart Helm

- Une réplique par défaut, `RollingUpdate` avec `maxSurge: 1, maxUnavailable: 0` : **l'ancien et le nouveau pod tournent ensemble pendant un déploiement**.
- **Aucun volume persistant**, aucune `storageClass`, aucun `nodeSelector`.
- **La sauvegarde** (`cronjobs/db-backup.yaml`) : chaque nuit à 2 h, `pg_dump` → chiffrement gpg → `s3cmd put` vers un bucket S3 (identifiants dans le secret `db-backup`). Elle ne sauvegarde **que la base**.
- Les CronJobs suivent le modèle `entraide-echeances.yaml` : toutes les 5 minutes, `Forbid`, `startingDeadlineSeconds: 240`, `activeDeadlineSeconds: 240`, interrupteur dans les valeurs.
- **Nginx** (`frontend/nginx/conf.d/symfony.conf` et `front.conf`) : **pas de `client_max_body_size`**, donc 1 Mo par défaut : un skin de plus de 1 Mo serait refusé (413). Le `php.ini` de prod accepte 20 Mo ; le conteneur de dev, 2 Mo.
- GD a le WebP en prod comme en dev (`--with-webp`). Imagick n'est pas installé.

### 1.5 Le pack des visuels

- `images/illustrations/` : **204 fichiers, 9,5 Mo**, déjà dans le zip de la Release `dofus-assets-2026-12-14` (même empreinte) : **pas de nouvelle Release**. On l'ajoute à `include`, puis on relance `fetch.sh` (le dépliage actuel pèse 156 Mo, soit +6 % pour l'image nginx).
- Les fichiers ne portent que des numéros (`1.webp`, `1~2.webp`…). Pour faire la sélection de `utils/eventIllustrations.js` (casino, livre, combat…), il faudra les regarder un par un (étape 5).

### 1.6 Les autres réutilisations

- La roue : `WheelStage3D` accepte `spinRequest: { id, index }`, qui anime vers une part imposée. C'est exactement ce qu'il faut pour un tirage fait par le serveur. Version de secours : `WheelFallback2D`.
- `/classements` est scellé par Erebordle ; les événements ne le seront pas (§ 7 de la spec).
- L'accueil : `soon-grid` dans `HomeView.vue`, lignes 262 à 264 et 879 et suivantes. Le design prévoit que `ComingSoonCard` « disparaît quand la fonctionnalité arrive » : ce n'est donc pas une suppression de fonctionnalité.

## 2. ⚠️ Une contradiction à trancher : la cagnotte

- **Le prompt** décrit « un montant saisi par l'animateur (**sans liste de donateurs**) », des tests « mise à jour, historique, répartition », et des « **baisses non annoncées** ».
- **La spec (§ 4 et § 6) et les maquettes Q2 et Q5** décrivent l'inverse : des dons déclarés par les membres, validés par l'animateur (« Reçu ✓ »), une liste « Merci aux donateurs », l'anonymat, et des dons « à rendre » en cas d'annulation.

Les deux modèles :

| | A. Montant saisi (prompt) | B. Dons validés (spec et maquettes) |
|---|---|---|
| Table | `community_event_pot_update` : `kamas` (nouveau total), `items` (texte, 200), `note`, `created_by`, `created_at`, `announced_at` | `community_event_donation` (§ 4 de la spec) |
| Page publique | total, objectif, objets, répartition | + donateurs, « Je fais un don » |
| Gestion | un champ « nouveau montant » et l'historique | dons à valider, refuser, ajouter, rendre |
| Annulation | message seulement | dons validés « à rendre », cochés un par un |
| Coût | petit | environ deux routes et un écran de plus, plus les tests d'anonymat |

**Ma recommandation : A**, parce que c'est ta consigne la plus récente et qu'elle est plus simple. **Mais je ne tranche pas seul** : voir la question 4.

## 3. Le plan

### 3.1 Les entités et les migrations

Le code va dans `src/Events/` (services, requêtes) et `src/Entity/Events/`. Toutes les dates sont en `timestamptz` (UTC en base, heure de Paris pour les calculs). Comme toutes les migrations depuis novembre, elles sont **idempotentes** : `IF EXISTS` / `IF NOT EXISTS`, et `DO $$ … EXCEPTION WHEN duplicate_object` pour les contraintes.

1. **`Version20261216150000`, la suppression** : elle écrit d'abord les nombres de lignes des 4 tables (`SELECT count(*)` si la table existe), puis `DROP TABLE IF EXISTS skin_votes, skin_submissions, event_participants, events` (dans cet ordre, sans `CASCADE`). `down()` ne recrée rien (une exception explique pourquoi). Le dossier `uploads/events/` part avec `git rm`.
2. **`Version20261216151000`, la création** : les tables du § 4 de la spec, préfixe `community_event`, avec ces index et contraintes :
   - `community_event` : `slug` unique ; `(status, starts_at)` ; `season`.
   - `community_event_registration` : unique `(event_id, user_id)` ; `(event_id, status, registered_at)` (ordre de la liste d'attente).
   - `community_event_poll_answer` : clé `(slot_id, user_id)`.
   - `community_event_result` : unique `(event_id, user_id)`.
   - `community_event_skin_entry` : unique `(event_id, user_id)`.
   - `community_event_skin_vote` : clé `(entry_id, voter_user_id)`, plus un index `voter_user_id`.
   - `community_event_draw` : `event_id`.
   - `community_event_prize` : unique `(event_id, place)`.
   - `community_event_type_vote` : clé `(poll_id, user_id)`.
   - `media` : `hash` unique.
   - La cagnotte : `community_event_pot_update (event_id, created_at)` (modèle A), ou `community_event_donation (event_id, status)` (modèle B).
   - **Les clés vers `user`** : `ON DELETE CASCADE` pour les inscriptions, réponses, votes et idées ; `SET NULL` pour les résultats, les tirages, les auteurs et la cagnotte (« Ancien membre »).
   - **Les clés vers l'événement** : `CASCADE` (seul un brouillon peut être supprimé).
3. **`Version20261216152000`, le rôle** : aucune donnée à migrer (`ROLE_ANIMATEUR` est une simple chaîne dans `user.roles`).

En dev, elles s'appliquent une par une avec `migrations:execute --up`, jamais avec `schema:update`.

### 3.2 Les droits

- `role_hierarchy` : `ROLE_ANIMATEUR: [ROLE_USER]`.
- **`CommunityEventVoter`**, attribut `EVENT_MANAGE` : il accorde si `isGranted('ROLE_ANIMATEUR')` ou `isGranted('ROLE_SUPER_ADMIN')`. Il est vérifié par `#[IsGranted('EVENT_MANAGE')]` sur **tout** le contrôleur d'administration. Le brouillon : le contrôleur des membres renvoie 404 si `status = DRAFT` et que le voter refuse.
- `access_control`, ajouté **avant** la règle finale `^/api` (les préfixes existants ne se chevauchent pas : `^/admin/users`, `^/admin/settings` et `^/admin/special-ranks` sont plus précis) :
  ```yaml
  - { path: ^/media/[0-9a-f]{64}(-480)?\.webp$, roles: PUBLIC_ACCESS }
  - { path: ^/events(/|$), roles: ROLE_USER }
  - { path: ^/admin/events(/|$), roles: ROLE_USER }   # puis EVENT_MANAGE
  - { path: ^/admin/media$, roles: ROLE_USER }        # puis EVENT_MANAGE ou inscrit au skin
  ```
  **`/media` est public**, comme les ornements PNG de la Taverne : une balise `<img>` n'envoie pas le jeton JWT, qui est dans le `localStorage`. Une empreinte sha256 ne se devine pas, et ce ne sont que des skins et des illustrations (question 8).
- **La page Utilisateurs** : une case « Animateur » à côté de la liste des rôles. Le front envoie `[rôle, 'ROLE_ANIMATEUR'?]`, et le serveur ajoute `ROLE_ANIMATEUR` à sa liste blanche. Un test vérifie que changer le rôle principal garde la case.
- **La navigation** : « Événements » pour tous ; « Gérer les événements » si `ROLE_ANIMATEUR` ou `ROLE_SUPER_ADMIN` (masquage seulement).

### 3.3 Les routes et les calculs

- **Les contrôleurs** :
  - `CommunityEventController` (`/events…`) ;
  - `CommunityEventAdminController` (`/admin/events…`) ;
  - `MediaController` (`GET /media/{hash}.webp`, `POST /admin/media`).
  
  Les routes fixes (`/events/next`, `/events/ranking`, `/events/type-polls/…`, `/events/ideas`) ont une **priorité** plus haute que `/events/{slug}`, et `{entryId}` est contraint à `\d+` (sinon `skins/mine` serait pris pour un id).
- **Le slug** : le titre passé par `AsciiSlugger`, avec `-2`, `-3`… s'il est déjà pris. Les mots réservés (`classement`, `gestion`, `ranking`, `next`, `type-polls`, `ideas`) sont refusés ou suffixés. Le slug est figé à la publication.
- **Le moment** : `EventMoment::of(event, now)`, une fonction pure (le tableau du § 3 de la spec). L'API renvoie `moment` et `group` déjà calculés ; le front ne fait que les afficher et tenir le compte à rebours. Les tests couvrent chaque bascule, autour de minuit et du changement d'heure.
- **La saison** : l'année de `starts_at` à Paris, écrite dans `season` à chaque enregistrement.
- **Les points** : `EventScoring`, pur, à partir des places saisies, des présents et de `counts_for_season` :
  - place 1 à 10 → barème (`app.events.points`), plus 5 par présent (`app.events.participation_points`) ;
  - ex æquo = même place, mêmes points, et la place suivante est sautée ;
  - les gains des places partagées sont additionnés, divisés, puis arrondis au millier ;
  - au loto, les gagnants sont 1ᵉʳ ;
  - « pour le plaisir » : 0 point ;
  - un absent n'a pas de résultat ; un inscrit non pointé compte comme présent.
  
  Les points sont figés dans `community_event_result.points` à la publication. Rouvrir les résultats ne supprime rien, et une nouvelle publication recalcule.
- **Le classement** : une requête agrège par membre les points, les victoires, les podiums, les participations, les kamas et le nombre de chaque place (1 à 10) de la saison (ou de tous les temps). Le tri en PHP : points, puis victoires, puis podiums, puis le décompte « à la F1 » des 2ᵉ, 3ᵉ… places ; à égalité complète, même rang. La réponse ajoute les colonnes par événement (le tableau de Q4).
- **Les verrous** : l'inscription (places, liste d'attente), le désistement (promotion), le vote (plafond) et le tirage verrouillent la ligne de l'événement (`SELECT … FOR UPDATE`) dans une transaction, comme l'entraide. Discord, les messages privés et la cloche partent après le commit.
- **Le tirage du loto** : il est refusé sans présent pointé, avant `starts_at`, après `CLOSED`, ou si la plage dépasse 200 nombres.
  - La plage par défaut va de la plus petite à la plus grande prospection des présents ; on en retire les nombres déjà sortis.
  - `random_int` choisit le nombre, et le tirage est enregistré avec le nombre, la plage, les gagnants, l'auteur et l'heure.
  - La réponse donne `index` dans la liste des nombres restants : la roue anime vers cet index.
- **Le `.ics`** : la route est protégée par le jeton, donc le front le télécharge avec axios, puis en fait un `Blob`. Il est encodé en UTF-8, avec un `VTIMEZONE` Europe/Paris et un `UID` stable (`event-{id}@erebor-dofus.fr`).

### 3.4 Les images (§ 11)

- **`ImageIngestor`**, dans cet ordre :
  1. au plus 8 Mo ;
  2. le type est lu dans le contenu (`finfo` et `getimagesizefromstring`) : PNG, JPEG ou WebP, sinon 415 ;
  3. au plus 40 mégapixels **avant** de décoder (sinon GD peut épuiser la mémoire) ;
  4. décodage GD, réduction à 1 600 px au plus de côté, `imagewebp` en qualité 82 (GD n'écrit aucune métadonnée) ;
  5. une vignette de 480 px.
  
  Le nom est le sha256 du WebP produit (`media.hash`, ce qui dédoublonne). Le fichier d'origine n'est jamais gardé ni servi.
- **`GET /media/{hash}.webp`** et **`/media/{hash}-480.webp`** : servis par Symfony en flux, avec `Cache-Control: public, max-age=31536000, immutable` et un `ETag`.
- **Le stockage, par Flysystem** (`league/flysystem-bundle`) : en local dans `var/media` en dev et en test, et en prod selon la question 5.
  - **J'ai changé de recommandation : S3 plutôt qu'un volume persistant**, à cause de ce que l'audit a montré.
  - Un volume `ReadWriteOnce` avec `maxSurge: 1` bloque le déploiement si le nouveau pod tombe sur un autre nœud. Il faudrait passer en `Recreate` (une coupure à chaque déploiement) ou trouver une classe de stockage `ReadWriteMany`, que le chart ne connaît pas.
  - De plus, la sauvegarde ne fait qu'un `pg_dump` : il faudrait la réécrire pour monter ce volume (avec la même contrainte de nœud).
  - S3, lui, existe déjà (les identifiants de la sauvegarde), est durable sans sauvegarde à part, et ne change pas la stratégie de déploiement.
  - En pratique : un bucket à part (`erebor-media`, privé), avec l'adaptateur `league/flysystem-async-aws-s3` (léger) et des variables `MEDIA_S3_*` dans le secret Symfony. Le site sert les images lui-même, donc le bucket ne s'ouvre jamais au public.
  - Les métadonnées vivent dans la table `media`, sauvegardée avec la base.
- **Nginx** : `client_max_body_size 10m` dans `symfony.conf`, et dans le proxy `/api/` de `front.conf`. En dev : `upload_max_filesize` à 10 Mo (le conteneur est à 2 Mo).
- **Le ménage** : un média ancien de plus de 7 jours et lié à rien (skin remplacé ou retiré, illustration abandonnée) est supprimé par les échéances.

### 3.5 Les échéances

**`app:events:echeances`** (`EventDeadlines`, `ClockInterface`), idempotente. Chaque envoi est d'abord marqué en base dans une transaction, puis part après le commit.

| Étape | Condition | Marque |
|---|---|---|
| Rappel de la clôture | `now ≥ registration_closes_at − 24 h` et pas encore clos | `reminded_close_at` |
| Rappel du début | `now ≥ starts_at − 1 h` : Discord, cloche, message privé (`dm_reminders`, `discordInGuild`) | `reminded_start_at` ; `registration.dm_reminded_at` |
| Vote du skin ouvert | `now ≥ skin_vote_starts_at` : Discord et cloche aux inscrits | `vote_announced_at` |
| Fin du vote | rien à écrire : le classement provisoire se calcule à la lecture ; une cloche « à clôturer » aux gestionnaires | `vote_closed_noticed_at` (**une colonne de plus**) |
| Cagnotte | des mises à jour non annoncées et **aucune annonce depuis 15 min** pour cet événement : un seul message qui les regroupe | `announced_at` |
| Récompenses de saison | le 1ᵉʳ janvier à Paris pour l'année écoulée si tout est clos, sinon à la clôture du dernier événement | journal idempotent (le `markDone` de la Taverne) |
| Vote du prochain type | `closes_at` passé | `closed_at` |
| Médias orphelins | plus de 7 jours, liés à rien | suppression |

- **Le regroupement de la cagnotte** : la première mise à jour part au passage suivant (5 min au plus), les suivantes attendent 15 min après la dernière annonce. C'est ma lecture de « regroupées par 15 minutes » : ça évite d'attendre 15 min pour la première.
- La fermeture de la liste d'attente à la clôture ne demande **aucun traitement** : c'est une règle du service (pas de promotion après la clôture).
- **Le CronJob** : `templates/cronjobs/events-echeances.yaml`, copié de celui de l'entraide (`*/5`, `Forbid`, 240 s), avec `eventsEcheances.enabled` dans `values.prod.yaml`.

### 3.6 Discord, la cloche et les récompenses

- **`CommunityEventNotifier`** : les messages du § 10 sur le webhook `evenements` (une nouvelle clé dans `NotificationService`). Le message privé passe par le webhook `entraide_dm` avec `event: "event.reminder"`. **Le workflow n8n `entraide_dm` doit accepter ce nouvel `event`** s'il filtre dessus.
- **`EventSiteNotifications`** : les cloches du § 10, de types `EVENT_*` (24 caractères au plus).
- **Le journal** : `event.published`, `event.closed` et `event.cancelled` dans `GuildEvent`.
- **`RewardCatalog`** :
  - une série `EVENEMENTS` et deux conditions, `EVENT_SEASON_PLACE {season, place}` et `EVENT_PARTICIPATIONS {min: 8}` ;
  - les titres « Champion des événements {année} » et « Podium des événements {année} » portent l'année, donc **un code par saison** (`EVT_CHAMPION_2026`…), générés de 2026 à l'année en cours ;
  - « Fidèle des événements » est unique.
  
  `app:taverne:catalogue` les écrit, et la page Apparence les range dans une catégorie « Événements ».

### 3.7 Le front

- **Les routes** (déclarées avant `:slug`) : `/evenements`, `/evenements/classement`, `/evenements/gestion` (`meta.roles: ['ROLE_ANIMATEUR', 'ROLE_SUPER_ADMIN']`), `/evenements/:slug`. Aucune n'est scellée.
- **Les vues** (`views/evenements/`) :
  - `EventsView` (Q1, vitrine) ;
  - `EventView` (Q2, et Q3 selon le type) ;
  - `EventsRankingView` (Q4, vitrine sobre) ;
  - `EventsManageView` (Q5, page outil, dense et sans animation).
- **Les composants** (`components/evenements/`) :
  - `EventCard`, `MomentPill`, `EventCountdown` (`<time>`), `EventBanner` ;
  - `RegistrationPanel` (avec la prospection, collé en bas sur mobile), `PollPanel`, `PotPanel`, `ParticipantsList`, `ResultsPanel` ;
  - `LotoDraw` : `WheelStage3D` chargé à la demande, `WheelFallback2D` en secours, et une ligne d'état. C'est la seule scène 3D de la page, sans caméra liée à la souris ;
  - `SkinUpload`, `SkinGallery`, `SkinLightbox` (au clavier), `SkinPodium` ;
  - `RankingTable`, `SeasonAside`, `TypePollCard`, `IdeaForm`, `HomeEventsCard` ;
  - pour la gestion : `ManageInfos`, `ManagePoll`, `ManageRegistrations`, `ManagePot`, `ManageResults`, `IllustrationLibrary`.
  
  Ils s'appuient sur les briques existantes (`FramePanel`, `Kicker`, `SectionTitle`, `ButtonRoyal`, `AvatarStack`, `ProgressBar`, `StandingFigure` pour le podium) et seulement sur les tokens.
- **Le reste** :
  - `utils/eventTypes.js`, `utils/eventIllustrations.js`, `services/eventsApi.js` ;
  - `composables/useEvent.js` et `useLotoDraws.js` (une requête toutes les 3 s seulement pendant l'événement, s'il n'y a pas de gagnant et si l'onglet est visible).
- **L'accueil** : `HomeEventsCard` à la place de `soon-grid` (`/events/next`).
- **`/classements`** : un lien « Événements ».
- **La navigation** : « Événements » après La Taverne.

### 3.8 Les tests

- **PHPUnit** : tout le § 15 de la spec, plus la case Animateur de la page Utilisateurs, `/media` (types refusés, taille, mégapixels, pas de fichier d'origine servi) et les routes `{slug}` contre les mots réservés.
- **Vitest** : la liste du § 15.

## 4. Les commandes à lancer

### 4.1 La requête de contrôle en production

Avant la fusion, depuis le pod `symfony` (Lens) :

```
bin/console dbal:run-sql "SELECT 'events' t, count(*) FROM events UNION ALL SELECT 'event_participants', count(*) FROM event_participants UNION ALL SELECT 'skin_submissions', count(*) FROM skin_submissions UNION ALL SELECT 'skin_votes', count(*) FROM skin_votes"
```

## 5. Les risques

1. **La suppression est irréversible** et les nombres de prod sont inconnus : la requête du § 4.1 avant de fusionner.
2. **Le stockage des images** : voir la question 5. Avec un volume persistant, il faudrait aussi changer la stratégie de déploiement et la sauvegarde.
3. **Nginx à 1 Mo** : sans le correctif, les skins échouent en prod alors qu'ils marchent en dev.
4. **La case Animateur** : si on l'oublie, la liste déroulante l'efface.
5. **Le workflow n8n `entraide_dm`** doit laisser passer `event.reminder`.
6. **La charge du direct** : une requête toutes les 3 s par spectateur, seulement le soir du tirage (environ 30 personnes). La réponse est petite, mais elle passe par une base parfois lente.
7. **La taille du lot** : environ 13 tables, 40 routes et 5 écrans. Je découpe chaque étape en sous-étapes commitées (1a, 1b…), avec un arrêt à chaque étape.
8. **La base de dev est partagée** : les données de test (événements, inscriptions) sont supprimées après chaque vérification, et je ne clique jamais « Publier » sur un vrai webhook.
9. **Les doublons iCloud « … 2.* »** non suivis : les commits ajoutent les fichiers un par un.

## 6. Les réponses de Damien (16 décembre 2026)

Ces réponses l'emportent sur les sections précédentes et sur la spec. La spec sera mise à jour à la fin du lot.

1. **Le barème** : d'accord (25, 18, 15, 12, 10, 8, 6, 4, 2, 1, plus 5 par présent ; saison = année civile).
2. **Le concours de skin** : d'accord (3 votes, pas pour soi, compteurs cachés jusqu'aux résultats).
3. **Le Loto Skeunk : c'est l'animateur qui tire.**
   - Chaque inscrit renseigne son nombre (sa prospection).
   - Quand tous l'ont fait, l'animateur fait tourner la roue des nombres sur la page, puis **saisit le numéro gagnant**.
   - Le serveur enregistre le tirage et trouve les gagnants (les inscrits qui ont ce nombre). S'ils sont plusieurs, ils se partagent les gains ; s'il n'y en a aucun, l'animateur relance.
   - **Cela remplace la règle du prompt « le tirage est fait par le serveur »** : `random_int` disparaît. La roue de l'animateur tourne dans son navigateur ; le numéro saisi fait foi.
   - Les membres voient le résultat par la page (rafraîchie toutes les 3 s pendant l'événement), et leur roue s'arrête sur le numéro enregistré.
4. **La cagnotte : le modèle A, le montant saisi par l'animateur.**
   - Pas de dons déclarés, pas de liste de donateurs. Table `community_event_pot_update` : nouveau total, objets en texte, note, auteur, date.
   - **Une hausse est annoncée sur Discord**, une baisse ne l'est pas.
   - **Un rappel final à la clôture des inscriptions et des dons** (c'est la même date) : le message de clôture donne la cagnotte finale.
   - Si l'animateur corrige plusieurs fois de suite, les hausses à moins de 15 min d'écart sont regroupées.
5. **Le stockage : ni S3 ni volume persistant.** Il y a environ 3 concours par an et 20 skins au plus, soit environ 60 images par an (environ 20 Mo avec les vignettes). Les images WebP vont donc **dans la base**, en `bytea` dans la table `media`.
   - Elles sont sauvegardées par le `pg_dump` existant.
   - Ni Flysystem, ni changement de Helm, ni bucket.
   - Elles sont servies par `/media/{hash}.webp` avec un cache d'un an (`immutable`). Après le premier affichage, le navigateur ne revient plus les chercher.
6. **Les ornements** : d'accord. Champion : 183 ; 2ᵉ et 3ᵉ : 182 et 181. Le laurier est fait, mais seulement sur les pages Événements et l'accueil, pendant 30 jours.
7. **Les webhooks n8n** seront créés au fur et à mesure (le site n'est pas encore ouvert aux guildeux). La clé `evenements` vise `https://n8n.neitosden.fr/webhook/evenements`. Tant que le webhook n'existe pas, l'envoi échoue sans bloquer : `NotificationService` ne fait qu'écrire un avertissement dans les logs.
8. **`/media` est public**, sous une empreinte sha256 : c'est le plus efficace (l'image va directement dans `<img>`, avec le cache du navigateur, sans passer par un `Blob`).
9. **Le rôle Animateur** : l'attribuer ou le retirer est annoncé dans #site_web, comme les autres changements de rôle.
10. **Les nombres de lignes en prod** : Damien a lancé le contrôle le 16 décembre (pod `erebor-app`, conteneur `symfony`). **Aucune des 4 tables n'existe en production** (`information_schema.tables` ne renvoie rien). En prod, la migration de suppression ne fait rien (`DROP TABLE IF EXISTS`) ; elle ne nettoie que la base de dev (2, 2, 2 et 1 lignes de test).

## 7. L'API telle que livrée (étape 2, 16 décembre 2026)

Les routes du § 8 de la spec, avec ces écarts, qui découlent des réponses du § 6 :

- **La cagnotte** (réponse 4) : pas de dons déclarés par les membres. `POST /events/{slug}/donations` et `PUT /admin/events/{id}/donations/…` n'existent pas. À la place, `PUT /admin/events/{id}/pot` (`{kamas, items, note}`) enregistre le montant et garde l'historique, renvoyé dans `GET /admin/events/{id}` (`potHistory`). La page publique montre le montant, les objets, l'objectif et la répartition, sans donateurs.
- **Le tirage du loto** (réponse 3) : `POST /admin/events/{id}/draws` reçoit `{number}`, le numéro que l'animateur a fait sortir de la roue. Le serveur ne tire rien. Il vérifie le numéro (sur la roue, pas déjà sorti, pas de gagnant avant), désigne les gagnants et l'enregistre.
- **La relance du sondage sur Discord** (`POST /admin/events/{id}/poll/remind`) arrive à l'étape 3, avec les autres envois Discord. Il en va de même pour les annonces de publication, d'annulation et de résultats, la cloche et le journal.
- **Ajouts** :
  - `GET /admin/events/members` : les membres actifs, pour inscrire quelqu'un ou choisir l'animateur affiché.
  - `PUT /admin/events/{id}/poll-slots/{slotId}` : déplacer un créneau, ce qui efface les réponses déjà données pour ce créneau.
  - `POST /admin/events/ideas/seen` : marquer les idées comme lues.
- **Le classement** : `GET /events/ranking?season=2026|all`. Sans paramètre, c'est la saison en cours.
- **Les adresses réservées** (`classement`, `gestion`, `ranking`, `next`, `type-polls`, `ideas`) ne sont jamais prises pour l'adresse d'un événement, même suivies d'un `/` (le test le vérifie).
- **Le `.ics`** passe par l'API, donc avec le jeton : le front le télécharge (`fetch`, puis un `Blob`), il ne peut pas simplement suivre un lien.

## 8. Discord et les échéances tels que livrés (étape 3, 16 décembre 2026)

- **Les messages** : `docs/discord-evenements.md` (les `event` du webhook `evenements`, le rappel privé par `entraide_dm`, ce qu'il faut créer dans n8n).
- **La cloche** : place obtenue, annulation (inscrits, liste d'attente, auteurs d'un skin), résultats avec la place et les points (« Résultats corrigés » après une correction), vote ouvert (auteurs d'un skin), créneau choisi (qui a répondu au sondage), et deux ajouts : le rappel 1 h avant (comme l'entraide, la cloche toujours, le message privé selon le réglage) et « à clôturer » pour l'animateur à la fin de l'événement.
- **Le journal** : `event.published` et `event.cancelled` sur le personnage de l'animateur affiché, `event.closed` sur celui du gagnant (sinon de l'animateur). Visibles dans la chronique du membre.
- **La veille de la clôture** : 24 h avant ; pas de rappel si l'événement a été publié moins de 24 h avant sa clôture (l'annonce le dit déjà).
- **La clôture** : la liste d'attente se fige déjà d'elle-même (plus de promotion après la clôture) ; la commande envoie le message final, qui reprend les hausses de cagnotte pas encore annoncées.
- **Les récompenses** : `EVT_CHAMPION_{année}` (183), `EVT_PODIUM2_{année}` (182), `EVT_PODIUM3_{année}` (181), avec titre ; `EVT_FIDELE` (titre seul, 8 participations, une fois par saison). Les ex æquo partagent la place. Elles passent par RewardAnnouncer comme les autres : cloche « récompense » et, pour les Rares ou plus rares, une ligne dans #taverne. Le catalogue va jusqu'à l'année en cours ; la saison à régler écrit les codes qui lui manquent.
- **Nouvelle colonne** : `community_event.results_announced_at` (migration `Version20261216160000`), pour dire « résultats corrigés ».
- **La purge des images** : une image envoyée qui ne sert plus (skin remplacé ou retiré, illustration changée) est supprimée après 24 h.
