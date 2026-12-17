# Spec 12 : les événements de guilde

> Roadmap : lot 3.1 (« Événements et inscriptions »). Maquettes : rangée **Q** du canevas (Q1 à Q6), https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d. Captures : `docs/design/maquettes/evenements-*.jpg`.
>
> **Mise à jour du 17 décembre 2026** : cette spec reprend les écarts actés pendant le lot (`docs/audits/evenements-etape0.md`, § 6 à 8) : **la cagnotte est un montant saisi par l'animateur** (pas de dons déclarés), **l'animateur tire le loto** sur la roue de sa page et saisit le numéro, **les images sont en base**. Le cache-cache s'appelle désormais **course d'orientation** (lot 12.1, § 6 bis). Les équipes arrivent au lot 12.1 (`docs/specs/12-1-equipes.md`).
>
> **Le principe** : environ un événement par mois (quiz, concours de skin, tournoi, Loto Skeunk, course d'orientation…). On s'inscrit sur le site avec son personnage principal, on suit la cagnotte, on vote pour les skins sur le site, l'animateur publie les résultats, et les points vont au classement de la saison, à part de celui de la Taverne. Discord annonce et rappelle tout, sans réactions à compter.

## 0. Les décisions (Damien, 16 décembre 2026)

| Sujet | Décision |
|---|---|
| Pages | Une page des événements (à venir, en cours, terminés) et une page par événement : illustration, titre, cashprize, date, clôture des inscriptions, description, participants, résultats. |
| Inscription | **Avec le personnage principal seulement**, par le compte du site. |
| Quiz, tournoi, course d'orientation | **Ils se jouent en jeu.** Le site sert à l'inscription, à la cagnotte et aux résultats, que l'animateur saisit. |
| Concours de skin | **Dépôt et vote sur le site.** Chaque inscrit poste son skin ; la page de l'événement montre tous les skins. |
| Loto Skeunk | On fait le Repaire de Skeunk, puis **la roue des nombres** tire un nombre. Celui dont la prospection (Dofus Kaliptus équipé) correspond gagne. |
| Classement | Des **points de participation fixes**, puis le **barème du top 10 « comme en F1 »**. Un classement global, à part de celui des mini-jeux. |
| Cashprize | **Le montant saisi par l'animateur** au fur et à mesure (pas de dons déclarés ni de liste de donateurs), avec une annonce Discord à chaque hausse (décision du 16 décembre). |
| Gestion | Un **rôle Animateur** à part gère le back-office. `ROLE_OWNERS`, `ROLE_DAMS` et `ROLE_SUPER_ADMIN` le peuvent aussi. |
| Anciennes tables | `events`, `event_participants`, `skin_submissions` et `skin_votes` viennent de branches abandonnées : **on les supprime et on recrée tout**. |
| Sondage de date | Oui : l'animateur peut proposer des créneaux avant de fixer la date. |

**Ce que j'ai fixé pour les maquettes, à valider** (questions de l'étape 0 du prompt) :
- **Barème** : 25, 18, 15, 12, 10, 8, 6, 4, 2 et 1 pour le top 10, plus **5 points par présent**. **Saison = année civile.**
- **Concours de skin** : **3 votes par membre**, un par skin, pas pour soi, modifiables jusqu'à la fin ; compteurs cachés jusqu'aux résultats.
- **Loto Skeunk** : seuls les **présents** (pointés par l'animateur après le donjon) peuvent gagner ; la roue tire **entre la plus petite et la plus grande prospection des présents** ; personne ? on relance, sans les nombres déjà sortis ; deux gagnants à égalité se partagent la cagnotte. **C'est l'animateur qui fait tourner la roue** et saisit le numéro sorti ; le serveur désigne les gagnants (décision du 16 décembre).
- **Annonces de la cagnotte** : une hausse est annoncée, une baisse ne l'est pas ; les hausses à moins de 15 minutes d'écart sont regroupées ; un message final à la clôture des inscriptions donne la cagnotte finale.

## 1. Ce qui existe (audit du 16 décembre 2026, `main` 9f16e00)

- **Aucun code** ne lit `events`, `event_participants`, `skin_submissions` ni `skin_votes` (tables non mappées, signalées dans `Makefile`, `CLAUDE.md` et `docs/roadmap.md`). `backend/public/uploads/events/` contient 12 images de test.
- **Pas d'envoi de fichier** dans le site aujourd'hui (aucun `UploadedFile`), et **pas de volume persistant** dans le chart Helm (`ops/helm`, une réplique par défaut). Voir § 11.
- **Réutilisable** :
  - `GuildEvent` (journal de la guilde, **à ne pas confondre** : d'où le préfixe `community_event` des nouvelles tables) ;
  - `MemberNotification` (la cloche du lot 09) ;
  - le bot de rappels en message privé (webhook n8n `entraide_dm`) et le réglage `member_profile.dm_reminders` ;
  - `DiscordPublisher` et `NotificationService` (un webhook n8n par salon) ;
  - le catalogue des récompenses de la Taverne (`Reward`, `MemberReward`, série et condition `EVENT` déjà prévues) ;
  - la roue 3D et la roue des nombres (lot 11) ;
  - le pack des visuels du jeu (`dofusAssets.js`, liste blanche `frontend/src/data/dofus-assets.json`).
- L'accueil a une carte « Bientôt » pour les événements (`HomeView.vue`) : elle est remplacée (§ 9.6).

## 2. Les types d'événement

| Type | Code | Comment se joue-t-il ? | Résultats |
|---|---|---|---|
| Quiz | `QUIZ` | En jeu (ou en vocal) | L'animateur saisit le classement. |
| Concours de skin | `SKIN` | Sur le site : dépôt, puis vote | Calculés par le site à la fin du vote ; l'animateur peut appliquer des pénalités, puis publie. |
| Tournoi | `TOURNOI` | En jeu | L'animateur saisit le classement final. |
| Loto Skeunk | `LOTO` | En jeu (donjon), puis tirage sur la page | Le gagnant sort du tirage ; les autres présents ont les points de participation. |
| Course d'orientation | `ORIENTATION` (ex-`CACHE`, lot 12.1) | En jeu | Des étapes à indices : un personnage par étape, tenu en jeu par un donneur. L'animateur saisit le classement (son déroulé arrive au lot 12.2). |
| Autre | `AUTRE` | Libre | Classement saisi, ou aucun classement. |

Chaque type a son libellé, son icône (`utils/eventTypes.js`) et une phrase d'aide dans le formulaire (maquette Q5). Ajouter un type plus tard = une entrée de plus, sans migration (colonne `type` en chaîne).

## 3. Le cycle de vie

**Statut enregistré** (`status`) : `DRAFT` (brouillon) → `POLL` (sondage de date) → `PUBLISHED` → `CLOSED` (résultats publiés). `CANCELLED` à tout moment avant `CLOSED`.

**Moment calculé** (jamais enregistré), à partir des dates en heure de Paris :

| Moment | Condition | Libellé (pastille) |
|---|---|---|
| Sondage | `POLL` | « Sondage de date » (bleu) |
| Inscriptions ouvertes | `PUBLISHED`, avant `registration_closes_at` | « Inscriptions ouvertes » (vert) ; skin : « Dépôt des skins » (vert) |
| Inscriptions closes | `PUBLISHED`, après la clôture, avant `starts_at` | « Inscriptions closes » (or) |
| En cours | `PUBLISHED`, entre `starts_at` et `ends_at` (skin : du début du vote à sa fin) | « En cours » ou « En cours · vote » (jaune) |
| Résultats à venir | `PUBLISHED`, après `ends_at` | « Résultats à venir » (jaune) ; côté animateur « À clôturer » (rouge) |
| Terminé | `CLOSED` | « Terminé » (gris) |
| Annulé | `CANCELLED` | « Annulé » (rouge), dans « Terminés » |

**Les groupes de la page des événements** : À venir = sondage, inscriptions ouvertes ou closes ; En cours = en cours et résultats à venir ; Terminés = terminé et annulé.

**Le concours de skin** : `starts_at` = ouverture du dépôt ; `registration_closes_at` = fin du dépôt (`skin_submit_ends_at` n'existe pas, c'est la même date) ; `skin_vote_starts_at` et `skin_vote_ends_at` = le vote ; `ends_at` = fin du vote. Les résultats sont calculés à la fin du vote et publiés par l'animateur (il peut d'abord appliquer une pénalité). **Est « présent »** au concours : celui dont le skin est déposé et non exclu ; un skin exclu ne rapporte aucun point.

**Les dates** : enregistrées en UTC, calculées et affichées en heure de Paris (moments, saison, rappels, `.ics`). Le classement de la saison place un événement dans l'année de `starts_at` et ses colonnes par `ends_at`.

**Annuler** : possible avant `CLOSED`. Les inscriptions, skins et votes restent en base mais ne s'affichent plus ; notification aux inscrits (et aux auteurs d'un skin). La cagnotte se rend en jeu, hors du site.

**Corriger des résultats publiés** : « Rouvrir les résultats » (gestionnaires) repasse l'événement en `PUBLISHED` (résultats à venir), sans rien effacer ; une nouvelle publication recalcule les points et envoie un message « résultats corrigés ». Les récompenses de saison se recalculent si la saison est concernée (§ 13).

## 4. Le modèle de données

**Migrations Doctrine uniquement.** Jamais `doctrine:schema:update --force`.

**D'abord, la suppression des anciennes tables** (décision de Damien) :
- Une requête de contrôle : nombre de lignes de chacune des 4 tables. **Montre-le-moi** avant de lancer la migration.
- La migration supprime `skin_votes`, `skin_submissions`, `event_participants` puis `events` (`DROP TABLE IF EXISTS`), et le dossier `backend/public/uploads/events/`.
- On retire leur mention de `Makefile`, `CLAUDE.md`, des prompts dans `docs/` et de la roadmap.

**Les nouvelles tables** (préfixe `community_event`, pour ne pas confondre avec le journal `guild_event`) :

| Table | Colonnes | Contraintes |
|---|---|---|
| `community_event` | `id`, `slug` (unique, hors mots réservés), `type`, `status`, `title` (120), `theme` (80, null : « Thème : l'esprit de Kwismas »), `description` (texte, 5 000 caractères au plus, Markdown simple), `illustration` (chemin du pack ou id de média), `location` (120, lieu du rendez-vous en jeu), `host_user_id` → `user` (l'animateur affiché, « Animé par … » ; par défaut le créateur), `starts_at`, `ends_at`, `registration_closes_at`, `results_expected_at` (null, affiché « résultats le … »), `poll_closes_at` (null), `capacity` (null = sans limite), `counts_for_season` (bool), `season` (smallint, calculé de `starts_at`), `pot_goal_kamas` (bigint, null), `skin_vote_starts_at`, `skin_vote_ends_at`, `skin_votes_per_member` (1 à 3, 3 par défaut), `loto_range_min`, `loto_range_max` (null = automatique), `pot_kamas` (bigint, le montant saisi), `pot_items` (300, texte), `pot_item_list` (json, objets du jeu choisis), `announce_discord` (bool), `reminders` (bool), `reminded_close_at`, `reminded_start_at`, `vote_announced_at`, `vote_closed_noticed_at`, `closed_announced_at`, `results_announced_at` (les envois déjà faits), `created_by` → `user`, `created_at`, `published_at`, `closed_at`, `cancelled_at`, `cancel_reason` | index `(status, starts_at)`, `season` |
| `community_event_poll_slot` | `id`, `event_id`, `starts_at`, `position` | |
| `community_event_poll_answer` | `slot_id`, `user_id`, `answer` (YES, MAYBE, NO), `updated_at` | clé `(slot_id, user_id)` |
| `community_event_registration` | `id`, `event_id`, `user_id`, `character_id` (le principal au moment de l'inscription), `status` (REGISTERED, WAITLIST, WITHDRAWN), `present` (bool, null = pas encore pointé, compté présent à la publication), `prospection` (smallint, loto), `registered_at` (sert aussi d'ordre de la liste d'attente), `withdrawn_at`, `dm_reminded_at` | unique `(event_id, user_id)` |
| `community_event_pot_update` | `id`, `event_id`, `kamas` (le nouveau total), `items` (texte), `note`, `created_by`, `created_at`, `announced_at` (une hausse annoncée) | l'historique de la cagnotte (décision du 16 décembre : remplace les dons) |
| `community_event_prize` | `id`, `event_id`, `place` (1 à 10), `percent` (0 à 100) | unique `(event_id, place)` ; somme ≤ 100 |
| `community_event_result` | `id`, `event_id`, `user_id`, `character_id`, `place` (null = présent non classé), `points`, `kamas_won` (bigint, null), `items_won` (120, null), `delivered_at`, `delivered_by`, `note` (120) | unique `(event_id, user_id)` |
| `community_event_skin_entry` | `id`, `event_id`, `user_id`, `media_id`, `title` (60), `penalty_votes` (smallint, 0), `penalty_reason` (120), `disqualified` (bool), `created_at`, `updated_at` | unique `(event_id, user_id)` |
| `community_event_skin_vote` | `entry_id`, `voter_user_id`, `created_at` | clé `(entry_id, voter_user_id)` |
| `community_event_draw` | `id`, `event_id`, `number`, `range_min`, `range_max`, `winner_user_ids` (json), `drawn_by`, `drawn_at` | index `event_id` |
| `community_event_type_poll` | `id`, `question` (120), `closes_at`, `created_by` ; options `community_event_type_option` (`id`, `poll_id`, `label`, `position`) ; votes `community_event_type_vote` (`poll_id`, `user_id`, `option_id`) | un vote par membre et par sondage |
| `community_event_idea` | `id`, `user_id`, `text` (300), `created_at`, `seen_at` | |
| `media` | `id`, `hash` (sha256, unique), le WebP et sa vignette en `bytea`, `mime`, `width`, `height`, `bytes`, `uploaded_by`, `created_at` | voir § 11 (images en base) |

**Les mots réservés** : un slug ne peut pas valoir `classement`, `gestion`, `ranking`, `next`, `type-polls`, `ideas` ; côté API comme côté front, les routes fixes sont déclarées avant `{slug}`.

**Le personnage principal** : celui de `user.character_id`. L'inscription garde le `character_id` du moment (si le membre change de principal ensuite, son inscription ne bouge pas).

**Un compte supprimé** : ses inscriptions, réponses, votes et idées partent avec lui (`ON DELETE CASCADE`) ; ses résultats et l'historique de la cagnotte restent, attachés à un `user_id` nul (« Ancien membre »), pour ne pas fausser l'historique.

## 5. Les points et le classement

- **Le barème** (`app.events.points`, dans la configuration) : places 1 à 10 → 25, 18, 15, 12, 10, 8, 6, 4, 2, 1 ; **chaque présent** → 5 (`app.events.participation_points`).
- **Les points sont figés à la publication** dans `community_event_result.points` : changer le barème plus tard ne réécrit pas l'histoire.
- **Ex æquo** : même place, mêmes points (deux 3ᵉ ont chacun 15 ; la place suivante est la 5ᵉ). Les gains des places partagées sont additionnés puis divisés.
- **Loto** : seul le gagnant est classé (1ᵉʳ, 25 + 5) ; deux gagnants à égalité sont tous deux 1ᵉʳ. Un présent qui gagne est forcément présent : l'animateur pointe les présents **avant** de tirer.
- **Un événement « pour le plaisir »** (`counts_for_season = false`) : résultats publiés, aucun point.
- **Absent** (`present = false`) : aucun point, même inscrit. Seuls les présents ont un résultat. **À la publication**, un inscrit non pointé compte comme présent (l'interrupteur de Q5 part sur « présent »).
- **La saison** : l'année civile de `starts_at` (heure de Paris).
- **Le classement** (`GET /events/ranking?season=2026|all`) : somme des points ; départage aux victoires, puis aux podiums, puis au nombre de 2ᵉ, 3ᵉ… places (décompte « à la F1 ») ; sinon ex æquo. Pour chaque membre : rang, points, victoires, podiums, participations, gains en kamas, et ses points événement par événement (le tableau de la maquette Q4).
- **Les gains** : la cagnotte × le pourcentage de la place (arrondi au millier), proposés à la saisie et modifiables ; plus les objets en texte.

## 6. La cagnotte

Décision du 16 décembre 2026 (modèle A) : **le montant est saisi par l'animateur**, sans dons déclarés ni liste de donateurs.

- **L'animateur saisit le nouveau total** (kamas), les objets (choisis dans le jeu, avec quantités, ou en lot libre) et une note : `PUT /admin/events/{id}/pot`. Chaque saisie est gardée dans `community_event_pot_update` (l'historique, dans `GET /admin/events/{id}`).
- **L'objectif** (facultatif) dessine une barre de progression.
- **La répartition** : un pourcentage par place (par défaut 50, 30, 20 ; le Loto : 100 au gagnant).
- **L'annonce Discord** : **une hausse est annoncée, une baisse ne l'est pas** ; les hausses à moins de 15 minutes d'écart sont regroupées en un message ; un objet ajouté s'annonce aussi. **À la clôture des inscriptions**, un message final donne la cagnotte finale (il reprend les hausses pas encore annoncées).
- **La remise des gains** : dans les résultats, l'animateur coche « Remis » ligne par ligne (date et auteur enregistrés). La page publique affiche « remis ✓ ».

## 7. Les droits

- **Nouveau rôle `ROLE_ANIMATEUR`**, à part : il n'hérite d'aucun rôle d'administration et n'en donne aucun. Dans `role_hierarchy` : `ROLE_ANIMATEUR: [ROLE_USER]`. On le donne depuis la page Utilisateurs (une case de plus), comme les autres rôles.
- **Gérer les événements** = `ROLE_ANIMATEUR` **ou** `ROLE_SUPER_ADMIN` (donc aussi `ROLE_OWNERS` et `ROLE_DAMS` : vérifié dans `security.yaml`, `ROLE_DAMS` et `ROLE_OWNERS` héritent de `ROLE_SUPER_ADMIN` ; un `ROLE_ADMIN` seul ne peut pas). Un voter `CommunityEventVoter` (`EVENT_MANAGE`), vérifié côté serveur sur chaque route d'administration.
- **Les membres** (`ROLE_USER`, compte relié à un personnage principal actif) : lire, s'inscrire, répondre au sondage, déposer un skin, voter.
- **Un brouillon** n'est visible que des gestionnaires. Le slug d'un brouillon renvoie 404 aux autres.
- `access_control` : `^/events` (`ROLE_USER`), `^/admin/events` (`ROLE_USER`, puis le voter). **Aucune route sous `/mules`.** Attention à l'ordre des règles existantes (la première qui correspond l'emporte).
- **Les événements ne sont pas scellés par Erebordle** (comme la roue des nombres).

## 8. L'API

**Les membres** :

| Méthode et route | Rôle |
|---|---|
| `GET /events?group=upcoming\|live\|done&page=` | La liste (carte : slug, type, titre, illustration, moment, dates, cagnotte, inscrits et places, gagnant si terminé). « done » est paginé (12). |
| `GET /events/next` | Le prochain événement et ce qui attend une action du membre (accueil, § 9.6). |
| `GET /events/{slug}` | Tout l'événement : infos, moment, cagnotte (total, objets, objectif, répartition), participants (avec prospection pour le loto), mon inscription, le sondage et mes réponses, les résultats (si `CLOSED`), les tirages (loto). |
| `POST /events/{slug}/registration` | M'inscrire (`{prospection}` pour le loto). Liste d'attente si c'est plein. |
| `PATCH /events/{slug}/registration` | Corriger ma prospection (jusqu'à la clôture). |
| `DELETE /events/{slug}/registration` | Me désinscrire (jusqu'à la clôture). Le premier de la liste d'attente prend la place et reçoit une notification. Après la clôture, la liste d'attente ne bouge plus (l'animateur peut encore inscrire quelqu'un). Se réinscrire remet en fin de liste d'attente. |
| `GET /events/{slug}.ics` | Le fichier agenda. |
| `PUT /events/{slug}/poll/{slotId}` | Ma réponse à un créneau (`YES`, `MAYBE`, `NO` ou `null`). |
| `GET /events/{slug}/skins` | Les skins (image, titre, auteur ; `myVote` ; aucun compteur avant les résultats). |
| `POST /events/{slug}/skins` | Déposer ou remplacer mon skin (multipart : `image`, `title`). Inscrit automatiquement. |
| `DELETE /events/{slug}/skins/mine` | Retirer mon skin (et me désinscrire). |
| `PUT` / `DELETE /events/{slug}/skins/{entryId}/vote` | Voter, retirer mon vote. |
| `GET /events/{slug}/draws` | Les tirages du loto (pour la page en direct). |
| `GET /events/ranking?season=` | Le classement (§ 5). |
| `GET /events/type-polls/current` · `PUT /events/type-polls/{id}/vote` | Le vote du prochain type (maquette Q1) : un seul ouvert à la fois. |
| `POST /events/ideas` | Proposer une idée (300 caractères). |

**Les gestionnaires** (`EVENT_MANAGE`) :

| Méthode et route | Rôle |
|---|---|
| `GET /admin/events` | Tous les événements, brouillons compris, avec ce qui attend une action (résultats à saisir, à clôturer). |
| `POST /admin/events` · `GET` / `PUT /admin/events/{id}` | Créer, lire, modifier. `DELETE` seulement pour un brouillon. |
| `POST /admin/events/{id}/open-poll` (`{pollClosesAt}`) · `.../poll-slots` (CRUD) · `POST .../poll/remind` · `.../poll/choose/{slotId}` | Ouvrir le sondage, gérer les créneaux, relancer sur Discord, choisir le créneau : `{registrationClosesAt}` (par défaut la veille à 20 h), fixe `starts_at`, `ends_at` (durée prévue) et publie. |
| `POST /admin/events/{id}/publish` | Publier et ouvrir les inscriptions (annonce Discord si demandée). |
| `POST /admin/events/{id}/cancel` | Annuler (`{reason}`) : notification aux inscrits, message Discord. |
| `POST /admin/events/{id}/reopen` | Rouvrir des résultats publiés (§ 3). |
| `POST /admin/events/{id}/registrations` · `DELETE .../{userId}` · `PUT .../{userId}/present` | Inscrire un membre (même complet ou clos : l'écran prévient du dépassement), retirer, pointer présent ou absent. |
| `PUT /admin/events/{id}/pot` | Saisir la cagnotte (`{kamas, items, note}`), avec son historique (§ 6). |
| `PUT /admin/events/{id}/prizes` | La répartition (liste complète). |
| `PUT /admin/events/{id}/results` | Le classement (liste complète : `userId`, `place`, `kamasWon`, `itemsWon`, `note`). Les points sont calculés par le serveur. |
| `PUT /admin/events/{id}/results/{userId}/delivered` | Cocher ou décocher « Remis ». |
| `POST /admin/events/{id}/close` | Publier les résultats (`CLOSED`) : points, récompenses, journal, cloche, Discord. |
| `PUT /admin/events/{id}/skins/{entryId}` | Pénalité (`penaltyVotes`, `penaltyReason`) ou exclusion. |
| `PUT /admin/events/{id}/loto/range` · `POST /admin/events/{id}/draws` | Régler la plage, enregistrer le numéro sorti de la roue (`{number}`, § 9.3). |
| `PUT /admin/events/type-polls/{id}` | Clore ou modifier le vote du prochain type. |
| `GET /admin/events/illustrations` · `POST /admin/media` | La bibliothèque d'illustrations du pack, l'envoi d'une image. |
| `POST /admin/events/type-poll` · `GET /admin/events/ideas` | Lancer le vote du prochain type, lire les idées. |

**Les validations côté serveur** :
- dates cohérentes (`registration_closes_at` ≤ `starts_at` < `ends_at` ; pour le skin, dépôt ≤ début du vote < fin du vote) ; on ne publie pas un événement passé ;
- inscription : personnage principal actif, non archivé ; pas après la clôture ; pas deux fois ;
- prospection : entier de 0 à 2 000, obligatoire pour le loto ;
- vote : le vote est ouvert ; pas pour son propre skin ; au plus `skin_votes_per_member` votes ; un skin exclu ne reçoit plus de vote ;
- tirage : seulement le soir de l'événement (`starts_at` passé, pas `CLOSED`), au moins un présent pointé, plage de 2 à 200 nombres (au-delà, l'animateur doit resserrer les bornes) ; les nombres déjà sortis sont retirés de la roue ;
- les textes : longueurs du § 4, Markdown simple (gras, italique, listes, liens), aucun HTML.

## 9. Les écrans

### 9.1 Les événements (`/evenements`, maquette Q1)
- L'en-tête, puis les filtres **Tous · À venir · En cours · Terminés**, avec leurs nombres.
- **Le prochain événement** en grand (Tous et À venir) : illustration, pastille, titre, type, date, cagnotte, inscrits, **compte à rebours de la clôture**, avatars des inscrits, « Voir et s'inscrire ».
- **Les sections** En cours, À venir, Terminés : des cartes (illustration, pastille du moment, type avec icône, titre, date, ligne d'état, cagnotte, et le gagnant pour un terminé). Les terminés : les 3 derniers, puis « Voir les n événements terminés » (archives paginées).
- **À droite** : le classement de la saison (top 5 et ma ligne), le vote du prochain type, et « Gérer les événements » pour les gestionnaires.
- **L'entrée « Événements »** de la navigation, après La Taverne.

### 9.2 La page d'un événement (`/evenements/:slug`, maquette Q2)
- **La bannière** : illustration, pastille, type, saison, titre, date, lieu du rendez-vous, animateur.
- **À gauche** : les résultats (si terminé), le tirage (loto, le soir même), le principe (description), les participants.
- **À droite** : l'inscription (compte à rebours, mon personnage principal, la prospection pour le loto, « Je m'inscris » ou « Tu es inscrit » + « Me désinscrire »), **la cagnotte** (total, objets, barre d'objectif, répartition), **En bref** (quand, inscriptions, places, points, Discord) et « Ajouter à mon agenda » (fichier `.ics`).
- **Le sondage de date** (si `POLL`) prend la place de l'inscription : Oui · Peut-être · Non pour chaque créneau, avec le total (maquette Q6).
- **Annulé** : un bandeau rouge avec la raison ; plus d'inscription.

### 9.3 Le tirage du Loto Skeunk (maquette Q2, « Le soir du tirage »)
- **Les présents d'abord** : avant le premier tirage, l'animateur pointe les présents (onglet Inscrits ou directement dans la liste du tirage). Seuls eux peuvent gagner.
- **La plage** : par défaut, de la plus petite à la plus grande prospection des présents (200 nombres au plus) ; l'animateur peut la régler. Un nombre déjà sorti n'est plus sur la roue.
- **L'animateur tire** (décision du 16 décembre) : il fait tourner la roue sur sa page, puis **saisit le numéro sorti**. Le serveur vérifie le numéro (sur la roue, pas déjà sorti, pas de gagnant avant), désigne les gagnants (les présents qui ont cette prospection), et enregistre le tirage (nombre, plage, gagnants, auteur, heure). Le serveur ne tire rien : le numéro saisi fait foi.
- **Les membres voient la roue tourner** : la page interroge `GET /events/{slug}/draws` toutes les 3 s tant que l'événement est en cours et qu'il n'y a pas de gagnant, et leur roue s'arrête sur chaque numéro enregistré.
- **Personne ?** « Tiré : 318. Personne n'a cette prospection : relance la roue. » **Un gagnant ?** Sa ligne passe en vert, le bouton se fige, et l'animateur publie les résultats (le gagnant est prérempli).
- La liste des tirages reste sur la page, même après les résultats.

### 9.4 Le concours de skin (maquette Q3)
- **La frise** Dépôt · Vote · Résultats, avec les dates.
- **Le dépôt** : glisser ou choisir une capture (PNG, JPG ou WebP, 8 Mo au plus), un nom facultatif, « Déposer mon skin » ; puis la vignette, « Remplacer la capture », « Retirer mon skin ». Les skins déposés sont visibles de tous.
- **Le vote** : la galerie (vignettes en 4:5, image du skin sur son décor, auteur et nom), « Voter » / « ✓ Mon vote », « Ton skin » sur le sien (sans bouton), **3 votes** (cases « Mes votes »), boutons inactifs quand les 3 sont donnés. Un clic sur une vignette l'agrandit (visionneuse au clavier : flèches, Échap).
- **Les résultats** : le podium (les 3 skins sur leurs marches) et le classement (votes nets, points, gains), avec la pénalité affichée (« −3 : skin déjà présenté en novembre »).
- **Les règles** rappelées à droite : en jeu, sur le personnage principal, décor accordé, inédit, pas de vote pour soi.
- **Pour l'animateur** (onglet Inscrits de Q5) : chaque skin avec **les skins déjà présentés par le même membre** aux concours précédents, pour juger « l'inédit » ; pénalité en votes avec sa raison, ou exclusion.

### 9.5 Le classement (`/evenements/classement`, maquette Q4)
- Saison 2026 · Saison 2027 · Tous les temps.
- **Le podium** de la période (personnages en pied).
- **Le tableau des points** : une colonne par événement de la saison (icône, date), une case par membre et par événement (points, or, argent, bronze pour les podiums ; « · » absent ; en pointillé : à venir), puis points, victoires et podiums, gains. Ma ligne surlignée. Tri et départage du § 5.
- **À droite** : le barème, « Ma saison », et les récompenses (§ 13).
- Un lien « Événements » dans l'onglet des classements existants (`/classements`), sans mélanger les deux classements.

### 9.6 L'accueil (maquette Q6)
- **La carte « Événements »** remplace « Bientôt » : le prochain événement (illustration, pastille, date, cagnotte, compte à rebours), puis **au plus deux lignes d'action** (« vote ouvert : il te reste 1 vote » → Voter ; « donne tes disponibilités » → Répondre ; « inscriptions ferment demain » → S'inscrire). Ce qui attend une action passe en premier.

### 9.7 La gestion (`/evenements/gestion`, maquette Q5)
- **À gauche** : les événements, brouillons compris, avec leur moment et ce qui attend (« Résultats », « À clôturer »). « + Nouvel événement ».
- **À droite**, cinq onglets :
  - **Infos** : titre, type (avec sa phrase d'aide), illustration (bibliothèque du pack ou envoi), début, durée, clôture, places, lieu, description, points (« Compte pour la saison » ou « Pour le plaisir »), Discord (annonce, rappels), et les réglages du type (skin : dates de dépôt et de vote, votes par membre ; loto : plage). Boutons : Enregistrer, Ouvrir un sondage de date, Publier et ouvrir les inscriptions, Annuler l'événement.
  - **Sondage de date** : les créneaux avec Oui, Peut-être, Non (et qui), « + Ajouter un créneau », « Relancer sur Discord », « Choisir » (fixe la date, publie).
  - **Inscrits** : la liste, « présent » à pointer le jour J, « + Inscrire un membre », la liste d'attente ; pour un skin, les vignettes et l'historique (§ 9.4).
  - **Cagnotte** : le total à saisir, les objets du jeu, l'objectif, la répartition par place, l'historique des saisies, l'annonce Discord.
  - **Résultats** : le classement à glisser (ou la place à saisir), points calculés, gains proposés et modifiables, « Remis », « + Classer un présent », le rappel des présents non classés et des absents, puis « Publier les résultats ».

### 9.8 Le mobile (375 px, maquette Q6)
- Une colonne ; la bannière réduite ; les sections en volets (principe, participants) ; **l'inscription collée en bas** de l'écran ; la roue du tirage en pleine largeur ; la galerie de skins sur deux colonnes.

## 10. Discord et notifications

**Discord** : un nouveau webhook n8n `evenements` (salon #évènements), sur le modèle de `entraide` (`NotificationService`, `DiscordPublisher`). Les mentions (`@membre`) sont réglées dans n8n.

| Moment | Message |
|---|---|
| Publication | Annonce avec illustration, quand, clôture, cagnotte, lien. |
| Sondage ouvert, relance | « Donne tes disponibilités pour … », lien. |
| Cagnotte | À chaque hausse (pas les baisses), regroupée par 15 minutes ; un message final à la clôture des inscriptions (§ 6). |
| La veille de la clôture | « Les inscriptions pour … ferment demain à 18 h 30. » |
| 1 h avant | « … commence dans 1 heure. Rendez-vous … » |
| Vote du skin ouvert | « Le vote est ouvert jusqu'au … : 9 skins en lice. » |
| Résultats | Podium (ou gagnant et tirage), participants, cagnotte remise, lien. |
| Annulation | Raison. |

**En message privé** (bot du lot 09, webhook `entraide_dm`, avec un `type` « event ») : le rappel 1 h avant aux inscrits qui ont gardé `dm_reminders`.

**La cloche** (`MemberNotification`) : place obtenue sur la liste d'attente, événement annulé, résultats publiés (avec ta place et tes points), rappel 1 h avant, « à clôturer » pour l'animateur, vote ouvert (inscrits au concours), créneau choisi (pour qui a répondu au sondage).

**Le journal** (`GuildEvent`) : `event.published`, `event.closed` (avec le gagnant), `event.cancelled`.

## 11. Les images

- **Les illustrations du jeu** : ajouter `images/illustrations/` à la liste blanche du pack (`frontend/src/data/dofus-assets.json`). La bibliothèque de Q5 en propose une sélection (`utils/eventIllustrations.js` : casino, livre, explorateur, combat, Songes, chasse…) ; l'événement garde le chemin du pack.
- **Les images envoyées** (illustration perso, skins) :
  - 8 Mo au plus ; PNG, JPG ou WebP, **vérifiés par leur contenu** (pas par l'extension) ;
  - réencodées en **WebP**, 1 600 px au plus de côté, métadonnées retirées ; une vignette de 480 px ;
  - nommées par leur empreinte (sha256), table `media` ; servies par `GET /media/{hash}.webp` avec un cache long.
- **Le stockage** (décision du 16 décembre) : **ni S3 ni volume persistant**. Environ 3 concours par an et 20 skins au plus, soit une soixantaine d'images par an : le WebP et sa vignette vont **dans la base**, en `bytea` dans la table `media`, sauvegardés par le `pg_dump` existant. `/media/{hash}.webp` est public (empreinte sha256), avec un cache d'un an (`immutable`). Une image envoyée qui ne sert plus (skin remplacé, illustration changée) est supprimée après 24 h par `app:events:echeances`.

## 12. Les échéances

Une commande `app:events:echeances`, idempotente, avec une horloge pilotable pour les tests, et un CronJob Helm toutes les 5 minutes (`concurrencyPolicy: Forbid`), sur le modèle de `app:entraide:echeances` :
- la veille de la clôture et 1 h avant le début : les rappels (une seule fois, marqués envoyés) ;
- la clôture : la liste d'attente se fige ;
- le vote du skin : ouverture et fin (calcul du classement provisoire pour l'animateur) ;
- les annonces de la cagnotte regroupées (`announced_at`) ;
- les récompenses de saison, selon la règle du § 13 ;
- les sondages du prochain type arrivés à échéance : fermés.

## 13. Les récompenses

Dans le catalogue des récompenses (série `EVENEMENTS`, catégorie « Événements » de la page Apparence), écrites par `app:taverne:catalogue`. **Quand** : le 1ᵉʳ janvier pour la saison écoulée, si tous ses événements sont clôturés ; sinon, à la clôture du dernier. Une correction ultérieure (§ 3) les recalcule.
- **Champion des événements {année}** : titre et ornement, au 1ᵉʳ de la saison ;
- **Podium des événements {année}** : titre, aux 2ᵉ et 3ᵉ ;
- **Fidèle des événements** : titre, à 8 participations dans une saison ;
- les ornements : **à choisir dans le pack** (propose des `assetId` à l'étape 0).

Le **laurier** à côté du pseudo pendant un mois pour le gagnant d'un événement (maquette Q4) est **facultatif** : à confirmer à l'étape 0. Il ne doit pas ressembler à la couronne des champions de la Taverne.

## 14. Accessibilité

- Les pastilles de moment ont toujours un texte ; les couleurs ne portent jamais seules l'information (or, argent, bronze du tableau aussi chiffrés).
- Les filtres et onglets : `aria-pressed` ou `role="tab"` ; le compte à rebours est lisible (`<time>`), sans annonce à chaque minute.
- Les votes : boutons à état (`aria-pressed`), le nombre de votes restants annoncé.
- Les images de skins ont un texte (« Le skin de Velyria, Archère des glaces »).
- La roue suit les règles du lot 11 (`prefers-reduced-motion`, repli sans WebGL, résultat dans une ligne d'état).
- Cibles de 44 px au moins, contrastes de 4,5:1.

## 15. Les tests

**Côté serveur (PHPUnit)** :
- **Les droits** : un membre ne peut ni créer, ni modifier, ni saisir la cagnotte, ni enregistrer un tirage ; un animateur sans autre rôle le peut ; un `ROLE_ADMIN` seul ne le peut pas ; `ROLE_OWNERS` et `ROLE_DAMS` le peuvent ; un brouillon est en 404 pour un membre.
- **L'inscription** : principal seulement ; pas après la clôture ; liste d'attente quand c'est plein, puis promotion au désistement (avec notification) ; prospection obligatoire et bornée pour le loto.
- **Le skin** : dépôt (type et taille du fichier vérifiés par le contenu), remplacement, retrait ; vote fermé avant et après la période ; pas pour soi ; 3 votes au plus ; pas de compteur avant les résultats ; pénalité et exclusion dans le classement.
- **Le loto** : plage automatique ; tirage refusé avant le début et après la clôture ; gagnant unique, égalité, personne ; chaque tirage enregistré.
- **Les points** : barème, participation, ex æquo, loto, « pour le plaisir », absents ; points figés à la publication ; départage du classement (victoires, podiums, décompte) ; saison par année civile en heure de Paris.
- **La cagnotte** : saisie et historique ; hausse annoncée, baisse non, regroupement à 15 minutes ; message final à la clôture ; répartition et arrondi.
- **Les échéances** : chaque rappel envoyé une seule fois ; regroupement des annonces de cagnotte ; récompenses du 1ᵉʳ janvier ; horloge figée autour de minuit (Paris).
- **La migration** : les 4 anciennes tables disparaissent ; une seconde exécution ne fait rien.

**Côté front (Vitest)** : regroupement des moments ; compte à rebours ; formulaire d'inscription (prospection) ; votes restants ; tableau du classement (cases, ex æquo) ; carte de l'accueil (ordre des actions).

**Captures** à 1440 et 375 px de chaque écran, à comparer aux maquettes Q1 à Q6.

## 16. Hors de ce lot

- Un tableau de tournoi automatique (arbre, poules) : le classement final se saisit.
- Le quiz joué sur le site (questions minutées).
- La galerie photo d'un événement et les captures du jour J.
- Les retours après l'événement (note, commentaires).
- Les événements récurrents (« chaque premier dimanche »).
- La synchronisation avec les événements planifiés de Discord.
