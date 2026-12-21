# Lot 12.2 : la course d'orientation, étape 0 (audit et plan)

> 17 décembre 2026, branche `feature/course-orientation` (depuis `main` 940d546, lot 12.1 fusionné par la PR #84). Spec : `docs/specs/12-2-course-orientation.md`. Maquettes : Q7 à Q9 (`docs/design/maquettes/evenements-course-*.jpg`). Aucun code à cette étape.

## 1. Ce qui existe, et où la course se branche

### 1.1 Présents, équipes, résultats, cagnotte (lots 12 et 12.1)

| Brique | Ce qu'elle fait aujourd'hui | Ce que la course en fait |
|---|---|---|
| `Registration` (`community_event_registration`) | une ligne par membre ; `present` (null = non pointé, compté présent) ; `team_id` | **source des coureurs** : `countsAsPresent()` en individuel, `team_id` par équipes. Rien de neuf. |
| `RegistrationService::setPresent()` | pointage, refusé seulement après la publication | refusé aussi **après le top départ** d'une course (les présents sont figés avec les coureurs). |
| `RegistrationService::enrolLocked()` / `adminRegister()` | le cœur de l'inscription (aussi appelé par `TeamService`) | refusé à un **volontaire** (spec § 2 : un volontaire ne peut pas être inscrit). Un seul point d'entrée à garder, plus `adminRegister()`. |
| `ResultsService::presentTeams()` | présents groupés par équipe, `classable` (≥ `team_min` présents), présents sans équipe à part | **source des coureurs par équipes** au top départ ; une équipe non classable ou un présent sans équipe bloque le top départ. |
| `ResultsService::proposal()` / `teamProposal()` | places proposées : saisies, sinon loto (tirage), sinon skin (votes), sinon non classé ; gains par `EventScoring::prizeShares()` ; part par membre arrondie au millier inférieur | **une branche de plus**, comme le loto et le skin : `elseif ($e->isOrientation() && course terminée)` → places tirées du classement de la course. Points, gains, partage, « remis », publication et Discord des résultats restent ceux des lots 12 et 12.1. **Aucune duplication.** |
| `ResultsService::save()` / `close()` / `reopen()` | saisie, publication (`CLOSED`), réouverture | inchangés. `PUT /admin/events/{id}/results` sert tel quel à l'onglet Résultats prérempli. |
| `Team` (`community_event_team`) | équipes, capitaine, `kamas_won` de l'équipe | le coureur par équipes pointe sur l'équipe ; le capitaine abandonne. |
| `TeamService` | composer, déplacer, dissoudre, quitter, retirer, tirer… | **refusé après le top départ** d'une course (les équipes sont figées, spec § 3). |
| `PotService` / cagnotte | montant saisi par l'animateur, répartition | inchangé ; la page « avant » affiche la répartition par équipe déjà calculée. |
| `EventMoment` | moment calculé (OPEN, REGISTRATION_CLOSED, LIVE, RESULTS_PENDING, DONE) | inchangé. Le top départ et la fin sont **manuels** (`course_started_at`, `course_finished_at`) : ils ne dépendent pas de `ends_at`. |
| `EventLock` | `SELECT … FOR UPDATE` sur l'événement, transaction | **toutes les écritures de la course** passent dessous (validation, aide, annulation, abandon, top départ, fin). Quelques écritures par minute : aucun souci de contention. |
| `EventAnnouncements::closed()` | à la publication : cloche (place, gains, points) à chaque présent, Discord des résultats, journal `event.closed` | la cloche des résultats est **déjà** celle que demande la spec § 7 : on la garde. Pour une course, le message Discord des résultats devient le **message de fin** (§ 5). |
| `CommunityEventNotifier` (webhook `evenements`) | annonce, cagnotte, rappels, résultats, équipes | + 3 messages : top départ, arrivée, message de fin. |
| `EventSiteNotifications` / `TeamNotifications` (la cloche, `member_notification`) | `send()` sans flush, dans la transaction de l'action ; type ≤ 24 caractères | + `EVENT_COURSE_HOLDER`, `EVENT_COURSE_START`, `EVENT_COURSE_MESSAGE`. |
| Journal `GuildEvent` | `event.published` / `closed` / `cancelled` par `EventAnnouncements::journal()` | + `course.started`, `course.finished`, par la même méthode. |
| `EventDeadlines` (`app:events:echeances`, toutes les 5 min) | rappels, clôture, « à clôturer » | rien de neuf pour la course (le direct est piloté par l'animateur). |
| `CommunityEventVoter` (`EVENT_MANAGE`) | Animateur, Super admin et au-dessus | garde toutes les routes `/admin/events/{id}/course…`. |

**Le type `ORIENTATION` existe déjà** (renommage du lot 12.1) dans `EventVocabulary`, `utils/events.js` (boussole), `TYPE_HELP` et `TEAM_TYPE_HELP`. Aucun code propre à la course n'existe encore, ni au back ni au front.

### 1.2 Comment les pages interrogent le serveur

- **Aucun `ETag` côté événements.** Le seul modèle du dépôt est `ReferentialController::cached()` (`ETag` calculé avant de construire la réponse, `isNotModified()`, puis 304 sans rien recalculer). C'est lui que je reprends.
- **Le seul direct existant** : `useLotoDraws` (le loto), un `setTimeout` toutes les 3 s pendant LIVE et RESULTS_PENDING, en pause quand l'onglet est caché, rechargé au retour (`visibilitychange`). Aucune gestion des 304 au front (axios rejette tout ce qui n'est pas 2xx).
- Le reste : `useNow` (30 s), la cloche (2 min, onglet visible), `check-disconnect` (60 s).
- **La limitation d'essais** : `symfony/rate-limiter` est en place (`framework.yaml`, fenêtre glissante, `cache.app` = fichiers, par pod), utilisé par la Taverne avec une clé par compte (`TaverneJson::limit()`). Je reprends ce modèle.
- **L'horloge** : `ClockInterface` partout ; les tests utilisent `ClockSensitiveTrait` (`EventsTestCase::travel()`). C'est l'« horloge pilotable » de l'étape 5.
- **Discord** : `NotificationService` met en file et envoie au `kernel.terminate`, après la réponse ; `HttpRecorder` dans les tests.

## 2. La migration (`Version20261217120000`, idempotente comme les autres)

**Sur `community_event`** (spec § 2) :
`course_shifted_starts` (bool, false), `course_backup_after_min` (smallint, 10), `course_zone_after_min` (smallint, 5), `course_show_names` (bool, true), `course_live_public` (bool, true), `course_started_at`, `course_finished_at` (timestamptz, null).

**Ajouts que je propose** (question 6) :
- `course_version` (int, 0) : incrémenté dans la transaction de chaque écriture de la course ; il sert à l'`ETag`, sans relire les tables ;
- `course_message` (200, null) et `course_message_at` : le dernier message de l'animateur (« Ma course » l'affiche) ;
- `course_end_message` (text, null) : le message de fin, une fois modifié dans Résultats (null = celui que le serveur prépare) ;
- `course_revealed` (bool, true) : « Dévoiler le parcours » (question 5).

**Les 4 tables** de la spec, telles quelles :
- `community_event_course_step` : unique `(event_id, position)`, `holder_user_id` → `user` `ON DELETE SET NULL` ;
- `community_event_course_helper` : clé `(event_id, user_id)` ;
- `community_event_course_runner` : `CHECK ((team_id IS NULL) <> (user_id IS NULL))`, uniques partiels `(event_id, team_id)` et `(event_id, user_id)` ;
- `community_event_checkpoint` : unique `(runner_id, step_id)`, index `(step_id, validated_at)` pour « Ma station ».

**Et une 5ᵉ table que je propose** (question 6) : `community_event_course_log` (`event_id`, `runner_id` null, `kind` : `CANCEL`, `ABANDON`, `MESSAGE`, `step_id` null, `text` null, `by_user_id`, `at`). Le fil de la régie se construit à partir des passages (validations, aides vues), et cette table garde ce qu'un passage ne garde pas : une validation **annulée** (spec § 3 : « l'annulation est inscrite au journal de la course »), un abandon, un message.

Les entités vont dans `App\Entity\Events\Course*`.

## 3. Le service de la course (`App\Events\CourseService`, plus `CourseRoute` et `CourseRanking`)

- **`CourseRoute`** (classe pure, sans base) : le parcours d'un coureur. Les étapes sont dans l'ordre ; avec les départs décalés, les étapes intermédiaires tournent de `start_offset` et l'arrivée reste la dernière. On en tire `stepAt(i)`, `next(step)` et `isLast(step)`. Si une course n'a qu'une étape, il n'y a pas de rotation.
- **Le top départ, `start(e, by)`**, sous le verrou :
  - **les vérifications** : l'événement est `PUBLISHED`, les inscriptions sont closes et la course n'est pas déjà partie ;
  - **les étapes** : au moins une, chacune avec un personnage, un donneur, un indice et un mot de passe, et aucun donneur parmi les coureurs ;
  - **les coureurs**, créés à cet instant : en individuel, les présents ; par équipes, les équipes non dissoutes qui ont des présents. Le départ est refusé si une équipe est sous le minimum, si un présent n'a pas d'équipe (« tire ou compose les équipes d'abord ») ou s'il n'y a aucun coureur ;
  - **les décalages** : distribués à tour de rôle, dans l'ordre des numéros d'équipe ou des dates d'inscription ;
  - **le premier passage** de chaque coureur commence à `course_started_at` ;
  - enfin, le journal `course.started`, la cloche et Discord.
- **La validation, `validate(runner, step, method, by)`**, sous le verrou :
  - **elle est refusée** si la course n'est pas partie ou est finie, si le coureur est arrivé ou a abandonné, ou si l'étape n'est pas celle en cours (409 « Cette étape est déjà validée » : deux validations simultanées ne valent qu'une) ;
  - **ce qu'elle enregistre** : `validated_at`, `method` et `validated_by` ; si c'était la dernière étape, `finished_at` (l'arrivée, avec son message Discord) ; sinon, le passage suivant commence ;
  - **les trois entrées**, qui finissent toutes par `validate()` :
    - **par mot de passe**, `code(user, text)` : le texte est normalisé (minuscules, sans accents, sans espaces ni ponctuation), comparé par `hash_equals`, et seul le mot de passe de l'étape en cours compte. **5 essais ratés par minute et par coureur** (limiteur `course_code`, clé `runner-{id}`). Un bon mot de passe passe toujours tant que la limite n'est pas atteinte ; un mauvais incrémente `failed_attempts` et renvoie un message général ;
    - **par le donneur**, `holderValidate()` : il faut être le donneur de l'étape, et que l'étape soit celle en cours du coureur ;
    - **par l'animateur**, `managerValidate()` : n'importe quel coureur.
- **L'annulation, `cancelLast(runner, by)`** (animateur) : la dernière validation est remise à zéro, le passage suivant supprimé, l'arrivée effacée si besoin, et une ligne `CANCEL` part au journal de la course.
- **Les aides, `seeBackup()` puis `seeZone()`** : refusées si c'est trop tôt (409 avec l'heure de disponibilité) ou si l'étape n'a pas de texte d'aide. Elles sont enregistrées une seule fois.
- **L'abandon, `abandon()`** : il vient du coureur lui-même (en individuel), du capitaine (par équipes) ou de l'animateur.
- **La fin, `finish()`** : `course_finished_at` est posé et tout est figé ; le journal reçoit `course.finished`.
- **Le classement, `CourseRanking`** : d'abord les arrivés, au chrono (de `course_started_at` à l'arrivée, à la seconde ; un même chrono donne une même place) ; puis les autres, au nombre d'étapes passées, puis à l'heure de leur dernière validation. Le même calcul sert au direct et aux résultats.
- **Les résultats** : la branche `isOrientation()` de `proposal()` et de `teamProposal()` place chaque membre ou chaque équipe selon `CourseRanking`, et **préremplit la note** avec le chrono et les aides (« 36:04 · indice de secours ») (question 8). Tout le reste vient des lots 12 et 12.1.
- **Les volontaires** : `offerHelp()` et `withdrawHelp()`, seulement pour une course d'orientation, tant que les inscriptions sont ouvertes et si le membre n'est pas inscrit. Ils sont aussi refusés dans `enrolLocked()`, `adminRegister()` et l'invitation d'équipe (et retirés de `invitable`).
- **Les étapes, `saveSteps()`** :
  - **avant le top départ**, l'animateur envoie la liste complète, dans l'ordre. Les étapes existantes gardent leur id. Les positions sont réécrites en deux temps (d'abord en négatif), à cause de la contrainte unique ;
  - **le donneur** est un volontaire ou un gestionnaire ;
  - **un nouveau donneur** reçoit la cloche « tu tiens l'étape n » ;
  - **après le top départ**, voir la question 7.

## 4. Les routes et leurs droits

Toutes sous `ROLE_USER` (`access_control`) ; le reste est vérifié dans le service, jamais par le front.

| Qui | Routes | Contrôle côté serveur |
|---|---|---|
| **Membre** | `GET /events/{slug}/course` ; `POST` et `DELETE /events/{slug}/helpers` | l'événement est visible (un brouillon reste réservé aux gestionnaires) et de type `ORIENTATION` |
| **Coureur** | `GET /events/{slug}/course/mine` ; `POST …/mine/code`, `…/mine/backup`, `…/mine/zone`, `…/mine/abandon` | le compte appartient à un coureur : lui-même en individuel, ou un membre présent de l'équipe par équipes. Sinon 404. L'abandon par équipes est réservé au capitaine. |
| **Donneur** | `GET /events/{slug}/course/station` ; `POST …/station/{stepId}/runners/{runnerId}/validate` | `holder_user_id` = moi, pour cette étape, et l'étape est celle en cours de ce coureur. Sinon 404 ou 409. |
| **Gestionnaire** | `GET /admin/events/{id}/course` ; `PUT …/course/settings`, `…/course/steps` ; `POST …/course/start`, `…/course/runners/{runnerId}/validate`, `…/course/runners/{runnerId}/abandon`, `…/course/message`, `…/course/finish` ; `DELETE …/course/runners/{runnerId}/validate/last` ; `PUT …/course/end-message` (le message de fin et le dévoilement) | `denyAccessUnlessGranted(EVENT_MANAGE)` |

Les contrôleurs `CourseController` et `AdminCourseController` utilisent le trait `EventJson`. `GET /events/{slug}` ne change pas. L'état personnel (`me` : coureur, donneur, volontaire, peut aider) est renvoyé par `GET /events/{slug}/course`.

**Le direct** : les quatre GET du direct (public, `mine`, `station`, régie) répondent avec :
- un `ETag` faible = `md5(id | course_version | public ou coureur ou donneur ou gestionnaire | id du lecteur | statut | dévoilé)` ;
- `Cache-Control: private, no-cache` et `Vary: Authorization`, pour qu'aucun cache partagé (Cloudflare) ne garde une réponse.

Le 304 se décide **après une seule lecture** (l'événement, déjà chargé par son adresse) et avant tout le reste. Toutes les heures sont absolues (UTC, ISO). Une réponse 200 porte `serverNow`, qui sert au front à corriger l'écart de son horloge pour l'affichage. Les décomptes ne décident de rien : le serveur refuse avec 409.

## 5. Discord, la cloche et le journal

Les messages vont sur le webhook `evenements` (`CommunityEventNotifier`), et sont envoyés après la réponse :
- **`course_started`** : « Top départ ! 7 équipes sont lancées » (ou « 14 coureurs »), avec un lien vers la page ;
- **`course_arrival`** : « X et Y franchissent la ligne d'arrivée en 36:04. », sans rien sur le parcours ;
- **`course_results`** : à la publication, il **remplace** `results` / `teamResults` pour une course. Il contient le texte de fin (préparé par le serveur ou modifié par l'animateur), le classement, les chronos et les gains, puis le parcours dévoilé (personnage, indice, lieu) si `course_revealed`. Il est coupé proprement sous les limites d'un embed Discord (6 000 caractères).

La cloche des résultats reste celle du lot 12. `docs/discord-evenements.md` décrira les 3 nouveaux `event` pour n8n.

## 6. Comment rien ne fuit (spec § 6)

1. **Une classe de vue par public**, `CourseView::public()`, `runner()`, `station()` et `admin()`. Chacune construit ses tableaux **champ par champ**, sans jamais sérialiser une entité. Une seule méthode lit `clue`, `backup_clue`, `zone`, `place`, `answer`, `map_x/y` et `password`, et chaque appel est borné :
   - un coureur ne reçoit que l'indice de son étape en cours (et ses aides, une fois vues) ;
   - un donneur ne reçoit que le mot de passe de **ses** étapes ;
   - le public ne reçoit le parcours (sans les mots de passe) qu'après `CLOSED` et si `course_revealed`.
2. **Les noms des personnages** (`course_show_names`) sont publics. Avec les départs décalés, ils sont donnés **dans l'ordre alphabétique**, sans les positions.
3. **Le classement en direct** public ne contient ni étape, ni personnage, ni lieu : seulement le nombre d'étapes passées, l'heure de la dernière validation et le chrono d'arrivée. Avec `course_live_public` à faux, il est réservé aux coureurs et aux gestionnaires.
4. **« Ma station »** donne l'état des coureurs **sur l'étape du donneur** (« passée à… », « te cherche depuis… », « pas encore à ton étape »), jamais leur position sur les autres étapes.
5. **Les tests de fuite** (étape 2) : chaque texte secret est semé avec un marqueur unique (`SECRET-INDICE-3`, `SECRET-MDP-2`…). On vérifie qu'aucun corps de réponse publique, d'un autre coureur, d'un donneur pour l'étape d'un autre, de `GET /events/{slug}` ni d'un message Discord ne contient un marqueur qu'il ne doit pas avoir, avant la fin comme après `CLOSED`.
6. **Le front** ne reçoit que des données de l'API : aucun texte de course n'est dans le paquet JS. Les mots de passe ne sont jamais journalisés (le message d'erreur reste général et le corps de la requête n'est pas écrit dans les logs).

## 7. Le front

| Où | Quoi |
|---|---|
| `utils/eventsCourse.js` | fonctions pures (cible des tests Vitest) : décomptes des aides, état de « Ma course » (avant, en course, secours dispo, zone dispo, arrivé, abandon, fini), tri et libellés du classement, lignes de « Ma station », couleur d'une case de la régie (jaune après 10 min, rouge après 20), chrono `mm:ss` / `h:mm:ss`, mot de passe proposé (« Un autre », liste de mots génériques, pas ceux des maquettes) |
| `composables/useLivePoll.js` | 5 s, `If-None-Match` envoyé à la main, 304 accepté (`validateStatus`), dernière réponse gardée, écart d'horloge tiré de `serverNow`, pause quand l'onglet est caché, rechargement au retour (même modèle que `useLotoDraws`) |
| `components/evenements/course/` | `CourseBefore` (le départ, « comment ça marche », les personnages), `MyCourse` (titre « Ma course » ou « Ma course · Équipe 3 », `CourseTrail` la frise, compteurs, `CourseClue` le parchemin, `CourseHelps`, `CourseCodeForm`, mon équipe, « Un souci ? »), `CourseLiveRanking`, `CourseRevealed` (parcours dévoilé et « Ta course »), `CourseHelpOffer` (« Je veux aider à l'organisation ») |
| `views/evenements/EventView.vue` | pour `ORIENTATION`, les sections ci-dessus selon le moment ; sur téléphone, « Ma course » d'abord et le reste replié ; la barre d'action collante mène à « Ma course » |
| `views/evenements/EventStationView.vue`, route `/evenements/:slug([a-z0-9-]+)/station` (déclarée avant `:slug`) | « Ma station » (Q9) : un onglet par personnage, le mot de passe en grand, la liste des coureurs et « Valider ». Faite pour le téléphone, dans la mise en page normale du site. |
| `gestion/` | `MANAGE_TABS` + `parcours` et `direct` (`type: 'ORIENTATION'`, filtrés par `manageTabs()`, le point vert du direct) ; `ManageCourseSteps` (lignes repliées et formulaire déplié ; glisser en natif HTML5 **et** ▲ ▼ pour le clavier et le téléphone, car le dépôt n'a pas de bibliothèque de glisser-déposer et je n'en ajoute pas ; réglages, volontaires, « Prêt ») ; `ManageCourseLive` (Top départ, chrono et arrivées, le tableau coureurs × étapes, « Valider l'étape », « Annuler », À surveiller, le fil, le message, « Terminer la course ») ; dans `ManageResults` et `ManageResultsTeams`, un bloc « Message de fin » (prérempli, modifiable) et « Dévoiler le parcours » |
| `services/eventsApi.js` | `course` (public, mine, code, backup, zone, abandon, helpers, station, stationValidate) et `adminCourse` |

Ce sont des **pages outils** au sens de `docs/design/README.md` : denses, lisibles, sans animation gênante. Le parchemin et la frise restent statiques, une seule transition douce marque une étape validée, et tout respecte `prefers-reduced-motion`. Il n'y a pas de 3D. Les couleurs et polices viennent des tokens (et seront relues dans `tokens.md` et `composants.md` à l'étape 4). Les boutons « Démo » des maquettes ne sont pas repris.

## 8. Les risques

1. **Une fuite par une vue partagée** : traitée par les vues par public et par les tests à marqueurs (§ 6).
2. **Deux validations simultanées** (mot de passe et donneur) : le verrou de l'événement les passe l'une après l'autre ; la seconde reçoit 409 et l'écran se met à jour.
3. **La limitation d'essais est par pod** (`cache.app` en fichiers). Il y a 1 pod aujourd'hui (`replicas` vide, défaut 1). Avec plusieurs pods, la limite serait multipliée d'autant : je le note dans la PR.
4. **La charge du direct** (question 2) et un éventuel cache Cloudflare sur `/api` : `private, no-cache` et `Vary: Authorization` l'empêchent. À vérifier avec les règles du § 4 de `docs/audits/performance-etape0.md`.
5. **Les équipes ou les présents modifiés après le top départ** : les modifications sont refusées dans `TeamService` et `setPresent()` pour une course partie, avec un message clair.
6. **Le réordonnancement des étapes** se heurte à la contrainte unique `(event_id, position)` : les positions sont réécrites en deux temps, et le test le vérifie.
7. **La réouverture des résultats** : le parcours redevient caché tant que l'événement n'est plus `CLOSED`, et la course reste finie.
8. **Une annulation pendant la course** : tout est figé, et rien n'est dévoilé.
9. **`ends_at` dépassé** sans « Terminer la course » : le moment passe à RESULTS_PENDING et la course continue. La cloche « à clôturer » du lot 12 prévient déjà l'animateur.
10. **L'écart d'horloge du téléphone** : il ne joue que sur l'affichage, et il est corrigé par `serverNow`. Le serveur décide de tout.
11. **Un compte supprimé** : son étape perd son donneur (`SET NULL`), l'animateur valide à la main, et le top départ refuse une étape sans donneur.

## 9. Les questions

1. **Les mots de passe en clair en base** : je suis d'accord avec la spec. Ce sont des mots de jeu, pas des secrets de compte, et un chiffrement en base ne protégerait rien puisque le serveur doit les afficher au donneur. En échange, je garantis trois choses : ils ne sortent que vers le donneur de l'étape et les gestionnaires, ils ne vont jamais dans Discord ni dans les logs, et les tests le vérifient. Ils resteraient visibles dans une sauvegarde `pg_dump`. Est-ce d'accord pour toi ?
2. **La charge du direct** : oui, elle me paraît acceptable. Avec 20 téléphones, la station, la régie et quelques curieux, cela fait environ 5 requêtes par seconde pendant la course. Presque toutes reçoivent un 304 décidé après le jeton et une seule lecture de l'événement (quelques millisecondes), contre 20 processus PHP sur 1 CPU (lot performance). Le 200 complet (6 à 8 requêtes SQL) ne part qu'après un changement, soit quelques fois par minute. La page se met en pause quand l'onglet est caché. Je mesurerai un appel dans le canal `perf` à l'étape 2.
3. **Les coureurs créés au top départ** : je suis d'accord. Jusqu'au départ, les équipes peuvent encore bouger (tirage, déplacements) et les présents se pointent ; les créer à l'inscription obligerait à les tenir à jour à chaque changement. Les décalages se distribuent au même moment.
4. **« Ma course »** : je recommande **une section de `/evenements/:slug`**. C'est le même lien partout (Discord, la cloche, la page avant et après), et on ne duplique ni le chargement ni les états. Sur téléphone, « Ma course » passe en tête et le reste se replie, ce qui donne le « un écran » de Q9 ; une ancre `#ma-course` sert au lien de la cloche. **« Ma station », elle, a sa route** (`/evenements/:slug/station`), parce que c'est une autre personne et un autre usage.
5. **Le dévoilement du parcours** : la spec dit à la fois « après `CLOSED` » (§ 4) et « si l'animateur dévoile le parcours » (§ 5.2, § 6). Je propose une case « Dévoiler le parcours », cochée par défaut dans Résultats (`course_revealed`), qui ne prend effet qu'à la publication. Est-ce que cela te va ?
6. **Hors du § 2 de la spec** : `course_version` (pour l'`ETag`), `course_message` et `course_message_at`, `course_end_message`, `course_revealed`, et une 5ᵉ table `community_event_course_log` (annulations, abandons, messages, pour le fil et le journal de la course). L'autre solution serait de ranger cela dans du JSON sur le coureur, mais elle est plus fragile à requêter. Est-ce d'accord ?
7. **Après le top départ**, le nombre et l'ordre des étapes sont verrouillés. Je propose de laisser modifiables les textes, **le donneur** (s'il se déconnecte) et le mot de passe (s'il a fuité). Est-ce que cela te va ?
8. **La note de résultat** préremplie avec le chrono et les aides (« 36:04 · indice de secours »), modifiable comme toute note. Le chrono apparaît alors sans rien changer dans les résultats, le profil et Discord. Est-ce que cela te va ?

## 10. Les réponses de Damien (17 décembre 2026)

**Tout est validé** : le plan des § 2 à 8 et les propositions des 8 questions du § 9, telles qu'écrites. En résumé :

1. Les mots de passe restent en clair en base ; ils ne sortent que vers le donneur de l'étape et les gestionnaires, jamais dans Discord ni dans les logs.
2. Le direct toutes les 5 secondes, avec `ETag` et 304, en pause quand l'onglet est caché.
3. Les coureurs sont créés au top départ.
4. « Ma course » est une section de `/evenements/:slug` (en tête sur téléphone, ancre `#ma-course`) ; « Ma station » a sa route `/evenements/:slug/station`.
5. « Dévoiler le parcours » est une case cochée par défaut (`course_revealed`), effective à la publication.
6. Les ajouts au § 2 de la spec sont acceptés : `course_version`, `course_message`, `course_message_at`, `course_end_message`, `course_revealed`, et la 5ᵉ table `community_event_course_log`.
7. Après le top départ, le nombre et l'ordre des étapes sont verrouillés ; les textes, le donneur et le mot de passe restent modifiables.
8. La note de résultat est préremplie avec le chrono et les aides.
