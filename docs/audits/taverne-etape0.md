# Lot 10a : la Taverne (socle) et les visuels du jeu, étape 0 (audit et plan)

> Branche `feature/taverne-socle`, créée depuis `main` (`1cb0d3a`, lot 09 fusionné) le 14 décembre 2026. Spec : `docs/specs/10-mini-jeux.md` (pas de conflit de numéro : aucun `10-*.md` n'existait).
> Aucun code n'est écrit à cette étape. Le paquet est commité en `e398dd8` (26 fichiers ajoutés, rien d'écrasé).
> Le pack `Dofus 3 visuels Erebor.zip` (203 Mo) est à la racine du dépôt, **non suivi** : il ne sera pas commité.

## 1. L'audit

### Les visuels Dofus du site aujourd'hui

| Visuel | Où | Clé | Ce qui change |
|---|---|---|---|
| Portraits de classe | `assets/icon_classe/*.avif` (19 avif de 64 px, `bellaphone.svg` provisoire, `inconnue.svg`), via `utils/classes.js` (`classIcon`, par **nom** de classe) et `config/classIcons.ts` | nom de classe, **sans sexe** | Bascule sur `classes/heads/{small,big}/Head_<breed×10+sexe>`. **36 fichiers** importent `classes.js` (registre, accueil, profil, parcours, entraide, recrutement, veille, statistiques, roues…) : la bascule se fait **dans `classes.js`**, les composants ne changent pas. Le sexe n'est stocké nulle part (question 7). |
| Grandes figures | `assets/personnages/perso-*.webp` (19, ~35 Ko) : fiche parchemin ; `armee-atlas.webp` : salle 3D (Bellaphone absent) | nom de classe | **Restent** (règle). Bellaphone : la figure de la fiche et les cases 38-39 de l'atlas sont refaites à partir de ses images du jeu (`cosmetics/idles/210_0`, `211_0`, 118 × 256, qui tiennent dans une case de 128 × 256), et `ATLAS_CLASS_KEYS = CLASS_KEYS`. Les SVG provisoires sont supprimés. |
| Boss des donjons | `public/img/donjons/<gfxId>.png` (130, 2,6 Mo), téléchargés par `app:dofusdb:sync --only=images` et **commités** | `dofus_dungeon.boss_gfx_id` | Bascule sur `monsters/<gfxId>.webp` (les 130 existent dans le pack). |
| Métiers | `public/img/metiers/<jobId>.png` (20, 64 px) | **id** du métier (le synchroniseur renomme `iconId` → `jobId`) | Bascule sur `jobs/<iconId>.webp` (`dofus_job.icon_id` existe ; les 20 correspondent, voir § 2). |
| Succès | **aucune image** aujourd'hui ; `dofus_achievement` n'a pas d'`icon_id` | — | Ajout de `icon_id` (migration + synchro) et de l'icône là où les succès s'affichent (fiche, annuaire, demandes, assistant). |
| Pied de page | `royaume/AppFooter.vue:5` : « Dofus et les illustrations de classes, de métiers et de boss © Ankama Games. Site de fans non officiel. » | — | Devient « Dofus et ses visuels © Ankama Games. Site de fans non officiel. » |

**Les chemins d'image sont fabriqués par le backend** à la sérialisation (`ReferentialController:39,78`, `MeController:110`, `HelpProfileView:141,257`, `DirectoryController:98`, `DirectoryQueries:299`, `EntraideFormat::image()`), et **persistés** dans `member_notification.payload.image` (cloche, purgée après 30 jours). `EntraideNotifier` envoie `https://erebor-dofus.fr/img/...` en vignette Discord. Aucune adresse dofusdb ne part vers le navigateur (vérifié).

### Le build et le déploiement

- **Front** : `frontend/docker/Dockerfile.prod` (node 20 → `npm run build`, puis nginx alpine qui copie `dist/`). nginx (`frontend/nginx/conf.d/front.conf:24`) met en cache 30 jours `js|css|png|jpg|…` mais **pas `webp` ni `avif`** (ils tombent sous `expires -1`).
- **Back** : `backend/docker/Dockerfile.prod` (php 8.3 fpm alpine : `pdo_pgsql intl zip opcache`). **Ni GD ni Imagick**, en prod comme en dev (`backend/Dockerfile`). `memory_limit` 256 Mo.
- **Aucun `.dockerignore`** : le contexte des deux builds est tout le dépôt, `.git` compris (89 Mo).
- **CI** (`build.yml`) : runner auto-hébergé, `docker build` simple (sans buildx ni cache), `GITHUB_TOKEN` disponible (`contents: write`), pas de LFS. Elle pousse un tag git, pas de *Release*.
- **Helm** : un seul pod `app` (nginx + symfony), **aucun volume partagé ni PVC**. Trois CronJobs (`dofusdb-sync` mensuel, `entraide-echeances` toutes les 5 min, `db-backup`), **aucun n'utilise `timeZone:`**, PHP est en UTC.
- **Webhooks n8n** : codés en dur dans `NotificationService.php:17-35` (`https://n8n.neitosden.fr/webhook/<clé>`).
- **Dev local** : `docker-compose.yml` monte `./frontend` (Vite sert `public/` tel quel) et `./backend` seulement. Pas de cible `make` pour la synchro.

Conséquence : **le backend ne peut pas lire les fichiers du front**. Il lui faut sa propre copie du pack (dans son image) et GD avec WebP.

### Les référentiels

| Table | Champs utiles | Pour la Taverne |
|---|---|---|
| `dofus_job` | `id`, `name`, `icon_id` | Erebordle (métiers communs) ; icônes |
| `dofus_dungeon` | `boss_monster_id`, `boss_name`, `boss_gfx_id` | Type `BOSS` (« boss d'un donjon du référentiel ») |
| `dofus_achievement` | **pas d'`icon_id`** | à ajouter |
| `dofus_area` | `id`, `name` | la colonne **Région** de Dofusdle (réutilisée) |

À ajouter (§ 3 de la spec) : `dofus_subarea` (colonne **Zone**), `dofus_monster_race`, `dofus_monster`, `dofus_breed`, `dofus_spell`, `dofus_item`, `dofus_item_set`, `dofus_recipe`, `dofus_ornament`.

### Le modèle du membre

- `characters` = le personnage principal (pas de drapeau), `class` en **nom** (`Characters::CLASSES`, 20 clés), `rank`, `recruiter`, `recruited_at`, `is_archived`, `mules`. **Pas de sexe.**
- `character_job` (métiers du principal et des mules), `played_character_profile` (niveau), `member_profile` (préférences).
- La blacklist ne pointe pas vers `characters` : « membre actif » = principal non archivé (règle de Damien au lot 09).

### Les routes qui montrent des membres (pour le verrou Erebordle)

Aucune route n'a de préfixe `/api` (sauf `/api/characters`). Aucun écouteur `kernel.request` n'existe : le verrou sera le premier (`#[AsEventListener]`, l'autoconfiguration est active). Le front a déjà un intercepteur axios (`config/axios.js`) où brancher le 423. Liste au § 2.9.

### La cloche, Discord, les tests

- `member_notification` (`type` sur 24 caractères, `payload` jsonb), types en constantes dans `SiteNotifications.php:19-31` ; `send()` l. 134. Ajout de `REWARD`.
- `DiscordPublisher::publish($channel, $event, $embed, $data, $path)` ; modèles `RecruitmentNotifier`, `EntraideNotifier`.
- `guild_event` : écrit par `GuildEventListener` (onFlush) ou directement (`ProfileEditJournal`).
- Tests : `DatabaseTestCase` (`requestAs`, `makeCharacter`…), `ClockSensitiveTrait::mockTime()`, `HttpRecorder` (branché sur `NotificationService`), `FakeDiscordGateway`. `symfony/rate-limiter` est installé.
- Front : `utils/navigation.js:44-45` (Entraide puis Outils : la Taverne s'insère entre les deux), `MemberSheet.vue:305` (`TABS`), `HomeView.vue:250` (`soon-grid` avec `EntraideSummaryCard`), `FramePanel` (`variant`, `lift`, `still`).

## 2. Le pack, ouvert et vérifié

Déplié : **248 Mo**, 28 881 fichiers (27 960 images WebP, 179 ornements, 33 tables, `manifest.json`). Son `README.md` est identique à `tools/dofus-assets/README.md`.

| Catégorie | Fichiers | Poids |
|---|---|---|
| `items` | 12 445 | 87 Mo |
| `classes` (dont `gods/levelup` 17 Mo, `characterselection` 5,2 Mo, `heads` 480 Ko, `symbols` 572 Ko) | 206 | 24 Mo |
| `ui` | 2 524 | 19 Mo |
| `monsters` | 2 443 | 17 Mo |
| `spells` | 3 374 | 15 Mo |
| `ornaments/` (pièces + `ornaments.json`) | 180 dossiers | 15 Mo |
| `cosmetics` (dont `idles` 1,6 Mo) | 889 | 8,2 Mo |
| `emblems`, `achievements`, `kolizeum`, `ornament-icons`, `jobs`, `guild-ranks` | | 4,9 + 1,7 + 0,4 + 0,3 + 0,1 + 0,5 Mo |
| le reste (montures, almanax, illustrations, suggestions…) | | ~45 Mo |

**Ce qu'utilise le lot 10 en entier** (classes, idles, monstres, sorts, objets, métiers, succès, ornements, Kolizéum, rangs de guilde, emblèmes) : **~170 Mo**. **Ce qu'utilise la 10a seule** (portraits, symboles, idles, monstres, métiers, succès, ornements et leurs icônes, Kolizéum) : **~40 Mo**.

### Les clés, vérifiées

| Correspondance | Résultat |
|---|---|
| `boss_gfx_id` des donjons ↔ `monsters/` | **130 / 130** |
| `iconId` des métiers ↔ `jobs/` | **20 / 20** (ex. Bûcheron id 2 → `1.webp`, Pêcheur 36 → `30.webp`). Les ids 75 et 78 (icône 42) existent aussi. |
| `iconId` des succès ↔ `achievements/` | les **436** icônes distinctes des 2 857 succès du jeu sont toutes là |
| breeds ↔ `classes/heads` | **40 / 40** (20 classes × 2 sexes, Bellaphone `Head_210`/`211` compris) |
| `idles` | 3 poses par sexe pour 19 classes, **une seule par sexe pour le Bellaphone** (`210_0`, `211_0`) |
| échantillons dofusdb ↔ pack | 50 monstres (`gfxId`), 50 sorts (`sort_<iconId>`), 50 objets (`iconId`) : **0 manquant** |
| ornements de la spec ↔ `ornaments/` | **tous présents**. Les numéros de la spec sont bien des **`assetId`** (vérifié par les noms dofusdb : `assetId` 48 = « Score remarquable », alors que l'ornement d'**id** 48 est « Dragomaître imposant »). |

### Ce qui manque ou ne colle pas

1. **Le type `AVIS` ne peut pas venir de `isBounty`** : dofusdb ne marque **aucun** monstre `isBounty` (0 sur 5 205). Les recherchés sont rangés dans des **familles** : « Avis de recherche » (32), « … de Frigost » (90), « … des Dimensions » (127), « … alignés » (147), « … de Sufokia » (156). Je calcule `AVIS` par la famille (liste en paramètre). Même logique de secours pour `QUETE` (familles « Monstres de quête… »), car `isQuestMonster` est vrai pour 2 850 monstres, ce qui est trop large.
2. **`is_visible` n'existe pas chez dofusdb** (le filtre `hideInBestiary` ne répond pas). Je le calcule à la synchro : `hideInBestiary` faux **et** une image dans le pack **et** au moins un grade. 5 205 monstres pour 2 443 images : le vivier d'Expert se limite aux monstres qui ont une image (il en faut une pour la silhouette).
3. **id ≠ `assetId`** pour les ornements (174 dans la table du jeu, 179 dossiers : les `assetId` 8, 9, 41, 44 et 160 n'ont pas d'ornement). `dofus_ornament` garde les deux ; `arenaleagues.ornamentId` est un **id**.
4. **Le sexe du personnage** n'est pas connu du site (question 7).
5. La réponse dofusdb des ornements et des monstres contient un champ `img` (adresse dofusdb) : il ne sera **jamais** stocké.

## 3. Le plan

### 3.1 Où vit le pack (question 1) : je recommande **A**

- Tu crées une *Release* GitHub `dofus-assets-2026-12-14` et y déposes le zip renommé `dofus-assets-2026-12-14.zip` (sans espace).
- Dépôt : `frontend/src/data/dofus-assets.json` (version, nom de la release, empreinte sha256, **liste blanche des catégories servies**), `tools/dofus-assets/fetch.sh` (télécharge ou prend un zip local, vérifie l'empreinte, déplie la liste blanche), `make dofus-assets` (`ZIP=…` pour ton zip local). `frontend/public/dofus/` est ignoré par git.
- **CI** : une étape avant les `docker build` télécharge l'asset avec `GITHUB_TOKEN` (curl, pas besoin de `gh`) et déplie la liste blanche dans `build/dofus/`. Le Dockerfile du front copie `build/dofus` dans `/usr/share/nginx/html/dofus` **dans une couche à part, avant `dist/`** : elle reste en cache tant que la version du pack ne change pas, et les builds ne repoussent pas 170 Mo à chaque commit.
- **Backend** : son image copie la même liste blanche dans `/var/www/dofus` (lecture seule), variable `DOFUS_ASSETS_DIR`. Ajout de **GD avec WebP** (`libwebp`, `libpng`, `libjpeg-turbo`, `freetype`) aux Dockerfiles de prod et de dev.
- **Dev local** : `make dofus-assets ZIP="Dofus 3 visuels Erebor.zip"` déplie dans `frontend/public/dofus/` ; `docker-compose.yml` monte ce dossier dans le conteneur backend (`/dofus:ro`).
- Ajout d'un **`.dockerignore`** (`.git`, `node_modules`, `*.zip`, `docs/design/captures`, `build/` sauf `build/dofus`) : le contexte de build passe de ~100 Mo à quelques Mo.
- nginx : `webp|avif` ajoutés au cache ; `/dofus/` en cache 30 jours, avec `?v=<version>` ajouté par le helper pour invalider à chaque nouveau pack.

**Pourquoi pas B** : 145 Mo commités font passer le dépôt de 89 à ~235 Mo, pour toujours (même si on retire le pack plus tard), à chaque clone de la CI, et sans `.dockerignore` deux fois dans le contexte de build. Et le backend aurait quand même besoin de sa copie.

### 3.2 Le helper et la bascule

- `utils/dofusAssets.js` : `classHead(breedId, sex, size)`, `classSymbol(breedId, kind)`, `classIllustration(breedId)`, `idle(breedId, sex, n)`, `monsterImg(gfxId)`, `spellIcon(iconId)`, `itemIcon(iconId)`, `jobIcon(iconId)`, `achievementIcon(iconId)`, `ornamentParts(assetId)`, `ornamentIcon(iconId)`, `kolizeumIcon(n)`. Chacun renvoie `{ src, fallback }`.
- Le composant `DofusImage.vue` (un `<img>` qui passe au `fallback` sur `error`, puis à la silhouette) : secours si le pack manque (dev sans pack) ou si un fichier est absent. Secours par catégorie : `icon_classe/*.avif` pour les portraits, `public/img/donjons|metiers` pour les boss et les métiers, silhouette sinon.
- `utils/classes.js` garde son API (`classIcon(value)`) et gagne `classIcon(value, { sex })` ; il passe par `dofusAssets.js`. Une table `CLASS_BREEDS` (clé → id du breed, 1 Féca … 21 Bellaphone) fait le lien nom ↔ id.
- **API** : les réponses ajoutent les **identifiants** (`gfxId`, `iconId`) et le front affiche via le helper. Les champs `image`/`icon` (chemins `/img/…`) sont retirés une fois le front basculé (tests mis à jour). Les notifications déjà en base gardent leurs chemins `/img/…` : **`public/img/donjons` et `metiers` restent** (secours, comme le prévoit la spec), donc rien ne casse pendant les 30 jours de rétention. Les nouvelles notifications portent `imageKind` + `imageId`.
- Côté PHP, un seul service `DofusAssets` fabrique les adresses absolues (vignettes Discord : `https://erebor-dofus.fr/dofus/monsters/<gfxId>.webp`) et les chemins disque (préparation d'images).
- **Basculent** : portraits de classe (40), boss des donjons, métiers, succès (nouveaux), Bellaphone. **Restent** : `perso-*.webp`, `armee-atlas.webp` (complété pour le Bellaphone), logos de rang, textures.
- `DofusdbSynchronizer` : `syncImages` ne télécharge plus que les images **absentes du pack** (il consulte `DOFUS_ASSETS_DIR`), rangées dans `public/img/secours/`. Le CronJob ne change pas.
- **Démonstration de `DofusOrnament`** : une section « Ornements » dans la page `/styleguide` existante (`ROLE_OWNERS` ou dev), avec les 12 ornements de la maquette.
- **Tests** : vitest sur le helper (formats de nom, `?v=`, secours) ; un échantillon d'ids par catégorie (tiré du `manifest.json`, commité dans `frontend/src/data/dofus-assets.sample.json`) vérifié contre le pack s'il est présent, sinon contre l'échantillon.

### 3.3 Les migrations, dans l'ordre

Toutes en `timestamptz`, appliquées en dev une par une avec `migrations:execute --up` (jamais `schema:update`).

1. **Visuels** : `dofus_achievement.icon_id` ; `characters.sex` et `mule.sex` (`smallint` nullable, selon la question 7).
2. **Bestiaire** : `dofus_subarea` (`id`, `name`, `area_id`), `dofus_monster_race` (`id`, `name`, `super_race_id`), `dofus_monster` (§ 3 de la spec, `type` calculé, `is_visible` calculé).
3. **Classes, sorts, objets, ornements** : `dofus_breed`, `dofus_spell`, `dofus_item`, `dofus_item_set`, `dofus_recipe`, `dofus_ornament` (`id`, `asset_id`, `icon_id`, `name`).
4. **Taverne** : `taverne_puzzle`, `taverne_play`, `taverne_run` (étapes de la nuit déjà faites : `step`, `day`, unique, pour l'idempotence des commandes).
5. **Renommée et duels** : `renown_entry`, `member_progress_day`, `duel_match`, `duel_rating` (tables seules, sans temps réel : 10c).
6. **Récompenses et apparence** : `reward`, `member_reward`, `reward_rarity`, `member_appearance` (avec `ladder_hidden` pour « Masquer son pseudo dans les classements », absent du modèle de la spec), `member_profile.taverne_ping` (si question 5 = site).

### 3.4 Le code backend (`src/Taverne/`)

| Dossier / classe | Rôle |
|---|---|
| `TaverneVocabulary` | jeux, modes, niveaux, statuts, classements, raretés, types de monstre (§ 1) |
| `ParisDay` | « le jour » = date de Paris depuis `ClockInterface` ; début et fin de saison |
| `Draw/PuzzleDrawer` + `Draw/TargetPool*` (un vivier par jeu) | tirage du jour, fenêtre sans répétition (`app.taverne.no_repeat_days` 120, Erebordle 30), jeu ×2 (parmi les jeux **disponibles**, différent de la veille) |
| `Game/DofusdleRules`, `Game/ErebordleRules` (interface `GameRules`) | comparaison d'un essai et retour par colonne, indices, essais max |
| `Play/PlayService` | partie du jour et course libre : début au 1er essai ou indice, verrou de ligne (`FOR UPDATE`), fin, Renommée, récompenses |
| `Scoring` | `50 − 5 × (essais − 1) − 10 × indices`, plancher 10, ×1,5 Expert (`app.taverne.expert_weight`) |
| `Renown/RenownLedger` | écritures `renown_entry` (seule source) ; `Renown/LadderQueries` (sommes SQL indexées, ma ligne, pseudos masqués) |
| `Season/SeasonService` | clôture du mois, Gargandyas, remise des cotes (10c pour les duels) |
| `Reward/RewardCatalog` (+ commande idempotente `app:taverne:catalogue`), `Reward/RewardService` (une règle par série), `Reward/RarityService`, `Progress/ProgressService` | § 6 |
| `Appearance/AppearanceService` | contrôle : obtenues seulement, skin de la classe du principal |
| `Seal/SealGuard` + `EventListener/ErebordleSealListener` | le verrou (§ 3.9) |
| `Image/ImagePreparer` (GD), `Image/ImageToken` (HMAC : membre, partie, étape, expiration 10 min) | silhouette de Dofusdle (et en 10b flou, découpe) ; le nom du fichier d'origine ne sort jamais |
| `Image/OrnamentComposer` | l'ornement en PNG pour Discord (portage de `orn_compose.py`), mis en cache |
| `Search/TaverneSearch` | autocomplétion limitée au vivier du niveau (Dofusdle Normal : `BOSS` et `AVIS` seulement) |

Contrôleurs dans `src/Controller/Taverne/`, notifier dans `src/Notification/TaverneNotifier.php`, commandes dans `src/Command/`. Limite de débit sur les essais et indices (30 par minute et par membre).

### 3.5 La synchro dofusdb étendue

`app:dofusdb:sync --only=…` gagne `subareas`, `races`, `monsters`, `breeds`, `spells`, `items`, `sets`, `recipes`, `ornaments` (et `achievements` sélectionne `iconId`). Le CronJob mensuel passe à `--only=jobs,dungeons,achievements,bestiary,breeds,spells,items,ornaments` avec `activeDeadlineSeconds` relevé (5 205 monstres, ~20 000 objets, ~250 ms par page de 50 : environ 3 minutes de plus). Elle cesse de télécharger les images des métiers et des boss (secours seulement). Lancée une fois en local à l'étape 2.

**Type d'un monstre**, dans l'ordre : `ARCHI` (`isMiniBoss`), `AVIS` (famille dans la liste « Avis de recherche… »), `BOSS` (`isBoss` ou boss d'un donjon du référentiel), `QUETE` (famille « Monstres de quête… »), `MONSTRE`.

### 3.6 Le jeu, les points et les récompenses

- **Tirage** : à l'avance (le jour J et J+1), idempotent (unique `(game, level, day)`), et à la demande si `/taverne/today` ne trouve pas l'énigme du jour. En 10a, seuls Dofusdle (Normal et Expert) et Erebordle existent : le ×2 est tiré parmi eux. Les cinq autres jeux arrivent en 10b.
- **Dofusdle** : Région (vert même ensemble d'`area`, orange une commune), Zone (idem sur les sous-zones), Niveau (↑↓ sur `level_min`), Famille (vert même famille, orange même super-famille), Type. Indices : silhouette (image servie par jeton), première lettre, zone exacte. 10 essais.
- **Erebordle** : Classe, Rang (↑↓ dans l'ordre d'ancienneté), Arrivée (↑↓ en mois), Recruteur, Métiers (vert identiques, orange au moins un commun), Mules (↑↓). Indices : classe, recruteur, première lettre. Vivier : principaux non archivés.
- **Mode libre** (Dofusdle Normal et Expert, Erebordle) : 90 s chronométrées par le serveur (tolérance 2 s), une énigme tirée à la fois, aucune Renommée, records.
- **Renommée** : `DAILY` à la fin de la partie, `X2` en plus si le jeu est doublé. La Renommée d'entraide (question 4) s'écrit à la confirmation de la sortie.
- **Récompenses** : vérifiées après chaque événement (fin de partie, sortie confirmée, fin de saison) et chaque nuit ; idempotentes. Rare ou plus : cloche `REWARD` et #taverne.
- **Rareté et progression** : chaque nuit, `pct = détenteurs actifs / membres actifs` et une ligne `member_progress_day` par membre actif.

### 3.7 `DofusOrnament` et le socle 3D

- `components/taverne/DofusOrnament.vue` (`assetId`, `pseudo`, `titre`, `width`) : lit `ornaments.json` (chargé une fois, mis en cache), plaque en `border-image` 9 parties, pièces en absolu selon la règle du README, plaque à ~62 % de la largeur, texte à taille fixe. 5 ornements animés en `steps()`, figés sous `prefers-reduced-motion`. Pièces teintées ignorées. Prop `anchor="bottom"` pour ancrer l'ornement **au-dessus de la tête**.
- `components/taverne/PedestalStage.vue` : le socle en Three.js (bloc de pierre, halo, braises), le personnage en plan face caméra, respiration et balancement, inclinaison à la souris **sur la page Apparence seulement**. Chargé à la demande, pause hors écran ou onglet caché, version de secours en CSS (socle en fausse 3D), figé sous `prefers-reduced-motion`. **Une seule scène par page** : sur la fiche (N8) et le podium (N6), le socle est en **fausse 3D CSS** (le podium a trois personnages, la fiche est déjà dans une modale) ; seule l'Apparence (N7) a la scène Three.js.

### 3.8 Les commandes et l'heure de Paris

- **`app:taverne:minuit`**, CronJob **toutes les 5 minutes** (`*/5 * * * *`, `Forbid`, `startingDeadlineSeconds: 240`, comme `entraide-echeances`). À chaque passage, elle calcule le jour de Paris et fait les étapes pas encore notées dans `taverne_run` : clôture des parties du jour d'avant (`PERDUE`), tirage de J et J+1, récap de la veille, ouverture Discord, et le 1er du mois la fin de saison. L'ouverture part entre 00 h 00 et 00 h 05 ; le changement d'heure ne pose aucun problème, et les énigmes sont prêtes à 00 h 00 pile puisqu'elles sont tirées la veille.
- **`app:taverne:nuit`**, CronJob `30 2 * * *` UTC (3 h 30 ou 4 h 30 à Paris, peu importe) : rareté, progression de la veille, récompenses d'assiduité et de série. Idempotente.
- Pourquoi pas `timeZone: Europe/Paris` dans le CronJob : la version du cluster n'est pas connue et aucun CronJob du chart ne s'en sert.

### 3.9 Les routes scellées pendant une partie d'Erebordle

Un écouteur `kernel.request` (après le pare-feu) qui ne regarde que les routes listées (`app.taverne.sealed_paths`, en configuration) : une seule requête indexée, `taverne_play` Erebordle `EN_COURS` du membre (partie du jour **d'aujourd'hui**, ou course libre commencée il y a moins de 92 s). Réponse **423** `{"error":"sealed","message":"Les registres sont scellés le temps de ta partie."}`. Toutes les méthodes, pour ce membre seulement, droits de la table ronde compris.

| Préfixe | Ce qu'il montre |
|---|---|
| `^/characters` (tout, `/characters/lead` compris) | registre, fiches, mules, chronique, recruteurs, recherche, écritures |
| `^/api/characters` | membres actifs (id, pseudo, classe) |
| `^/members/` | fiche publique (`help-profile`, `profile`, et le futur `/members/{id}/taverne`) |
| `^/statistics`, `^/dashboard` | recensement ; accueil (montées en grade, échelle des rangs, table ronde, fil d'activité, recrues) |
| `^/recruitment`, `^/ghost`, `^/mules`, `^/warnings`, `^/archive-log`, `^/admin/users`, `^/admin/special-ranks` | outils de la table ronde et du registre |
| `^/directory`, `^/help-requests`, `^/me/help-requests` | annuaire d'entraide, demandes (auteur, classe, participants) |
| `^/notifications` | la cloche (les textes contiennent des pseudos) |
| `^/taverne/ladders`, `^/taverne/search/members` (sauf pour Erebordle lui-même) | classements (les skins trahissent la classe) |

**Non scellées** : `/user/profile` (ses propres données, lu à chaque page), `/ranks`, `/referentials`, `/me/*` hors demandes, `/blacklist` (des refusés, pas des membres), `/taverne/*` hors classements, `/register/characters` (publique, sans membre connecté : impossible à verrouiller par membre, et un membre connecté ne s'en sert pas).

**Front** : `/taverne/today` et `/user/profile` disent `sealed: true|false` ; l'intercepteur axios attrape le 423 `sealed` ; l'entrée Membres est grisée (avec infobulle), le bandeau s'affiche, et les blocs de l'accueil qui dépendent de `/dashboard` montrent « Scellé le temps de ta partie » avec un lien pour la reprendre.

### 3.10 Discord (étape 5)

- Clé `taverne` ajoutée à `NotificationService` (`https://n8n.neitosden.fr/webhook/taverne`), messages construits par `TaverneNotifier` via `DiscordPublisher` : ouverture (mention `<@&ROLE>` seulement là, `allowed_mentions` limité au rôle), récap, récompense rare (image : l'ornement composé, servi par une route publique `GET /taverne/ornaments/{assetId}.png` : de l'art du jeu, sans donnée de membre), fin de saison. Pseudos masqués respectés.
- L'id du rôle @Joueurs en variable (`DISCORD_TAVERNE_ROLE_ID`, `deploy.yml` → valeurs Helm), jamais en dur.
- **À créer de ton côté** : le salon #taverne, le rôle @Joueurs, le workflow n8n `taverne` (webhook → message dans #taverne) ; si le site gère le rôle (question 5), un second workflow `taverne_role` qui ajoute ou retire le rôle avec le bot du lot 09. Tout sera décrit dans `docs/discord-taverne.md`.

### 3.11 Les écrans (étape 4)

- **Menu** : « La Taverne » dans `utils/navigation.js`, entre Entraide et Outils, pour tout membre connecté. Pas de puce de Renommée dans l'en-tête en 10a (l'en-tête est déjà chargé ; à ajouter plus tard si tu la veux).
- **Vues** : `views/taverne/TaverneView` (N1), `DofusdleView` (N2, bascule Normal / Expert), `ErebordleView` (N3), `LaddersView` (N6), `AppearanceView` (N7). Composants : `DailyGameCard`, `GuessInput` (autocomplétion, collée en bas sur mobile), `GuessGrid` (cases qui se retournent, sans animation sous `prefers-reduced-motion`), `HintBar`, `LadderPodium` (socles en fausse 3D, ornements au-dessus des têtes), `RewardTile`, `ProgressChart` (réutilise les graphiques partagés de la spec 07).
- **Fiche publique (N8)** : troisième onglet « Taverne » dans `MemberSheet.vue` (`TABS`), personnage sur son socle CSS, plaque et ornement **au-dessus de la tête**, Renommée, récompenses avec rareté, courbe.
- **Accueil (N9)** : `TaverneSummaryCard` dans la `soon-grid`, à côté de la carte de l'entraide.
- **Où l'apparence s'affiche** : titre et ornement sur la fiche, le profil, les classements et le podium ; titre seul sur les cartes du registre (`MemberSlab`).
- Pages de jeu = vitrines (relief permis), mais la grille des essais reste dense et lisible. Mobile : une colonne, cibles de 44 px.

## 4. Les risques

1. **Taille du lot** : la 10a fait à elle seule le socle visuel de tout le site, une quinzaine de tables, deux jeux, l'Apparence et Discord. Je tiens les arrêts annoncés.
2. **Bascule des chemins d'image** : 9 endroits du backend et 13 composants du front ; les chemins persistés de la cloche restent servis (dossiers gardés).
3. **Le pack hors du dépôt** : si l'asset de la Release disparaît, le build échoue (voulu, avec un message clair) ; en dev sans pack, les images de secours s'affichent.
4. **Vignettes Discord en WebP** : Discord les accepte, mais l'ornement composé sera en PNG par prudence.
5. **Fuites de réponse** : image de silhouette servie par jeton, jamais le nom du fichier ; autocomplétion d'Erebordle sans indice (question 8) ; aucune cible dans les réponses avant la fin ; `gfxId` de la cible jamais envoyé avant la fin.
6. **Le verrou** coûte une requête indexée sur les routes listées seulement ; il doit tomber à minuit (partie du jour d'avant ignorée) et 92 s après une course libre, même si la commande n'est pas passée.
7. **Les données de dofusdb** : `AVIS` et `QUETE` calculés par famille (§ 2) ; la synchro mensuelle peut changer les viviers (le tirage ne s'appuie que sur des monstres visibles avec image).
8. **« Six Dofus »** (les 7 jeux le même jour) est impossible tant que la 10b n'est pas là ; il est caché (« ??? »), donc sans gêne.
9. **Base de dev lente** (192.168.10.201) : la synchro complète et les captures prendront du temps.
10. **`docs/design/README.md`** dit encore « N'ajouter aucune image Dofus sans accord » : la décision du 14 décembre vaut accord ; je mets ce passage à jour à l'étape 1.

## 5. Les questions

1. **Le pack** : A (Release téléchargée au build) ou B (commité) ? Poids mesurés : zip 203 Mo, déplié 248 Mo ; ce que sert le site pour tout le lot 10 ~170 Mo (dont 87 Mo d'objets) ; la 10a seule ~40 Mo ; dépôt actuel 89 Mo. **Je recommande A.**
2. **Les seuils.** Hypothèse d'un score moyen réaliste de 30 par énigme (3 essais et un indice), 40 en Expert.
   - **Assidu** (les 7 jeux chaque jour) : ~220 par jour, ~250 avec le ×2, soit ~7 500 par mois. Score honorable en 2 jours, **les 4 paliers Communs en 8 jours**, Vénérable (Rare) en 12 jours, Glorieux (Épique) en un mois, Extraordinaire (Légendaire) en moins de 5 mois.
   - **Occasionnel** (3 jeux, 12 jours par mois) : ~1 100 par mois. Glorieux en 7 mois, Extraordinaire en près de 3 ans.
   - **En 10a**, seuls Dofusdle et Erebordle existent : 175 par jour au plus (300 avec Dofusdle ×2), donc tout est deux à trois fois plus lent jusqu'à la 10b.
   - Omega (25 à 475 jours joués, d'après les noms du jeu : 25, 50, 75, 125, 150, 175, 225, 250, 275, 325, 350, 375, 425, 450, 475) et Songeur (3 à 365 jours d'affilée) mettent le Légendaire à plus d'un an : c'est cohérent.
   - **Proposition** : la série Score monte trop vite pour un assidu par rapport à Omega et Songeur. Je propose 500, 1 500, 3 000, 5 000, 8 000, 15 000, 25 000, 40 000, 60 000, 90 000 (Extraordinaire en ~1 an pour un assidu). Raretés d'Omega et de Songeur : Commun pour le premier tiers, Rare pour le deuxième, Épique jusqu'à l'avant-dernier, Légendaire pour le dernier palier.
3. **Les titres des 8 rangs d'ancienneté** dans le catalogue de ce lot ? **Proposition : oui**, titres sans ornement, condition « rang atteint », rareté réelle calculée comme les autres.
4. **La Renommée de l'entraide.** **Proposition** : 30 points par aidant et par sortie ; c'est **l'auteur** qui confirme « Sortie réalisée » après l'heure prévue (case cochée par accepté, toutes cochées par défaut), au plus tard 7 jours après ; une demande expirée sans confirmation ne rapporte rien ; plafond de 3 sorties par semaine et par paire ; l'auteur ne gagne rien.
5. **Le rôle @Joueurs.** **Proposition : un rôle à réactions de ton côté** (rien à coder, rien à maintenir) ; le site affiche seulement comment l'obtenir.
6. **Lexend.** **Proposition : oui, dans la plaque des ornements seulement** (`@fontsource/lexend`, auto-hébergée, sous-ensemble latin) ; les tokens du site ne changent pas.
7. **Le sexe du personnage** (nouveau) : le site ne le connaît pas, alors que les portraits et les skins existent en homme et femme. **Proposition** : `sex` sur le personnage et les mules, choisi dans Mon profil (et sur la fiche par la table ronde) ; sans réponse, le portrait masculin (celui d'aujourd'hui) ; choisir un skin de l'autre sexe dans l'Apparence met à jour le sexe du principal.
8. **L'autocomplétion d'Erebordle** (nouveau) : la spec dit « sans donner d'infos » (§ 5) puis « pseudo et portrait de classe » (§ 8). Le portrait donne la classe, qui est la première colonne et le premier indice. **Proposition : le pseudo seul.**

## 6. Les décisions (Damien, 14 décembre 2026)

| Question | Décision |
|---|---|
| 1. Le pack | **Option A** : Release GitHub `dofus-assets-2026-12-14` (créée par Damien), téléchargée par la CI au build ; `make dofus-assets` en local. Rien du pack n'est commité. |
| 2. Les seuils | **Série Score** : 500, 1 500, 3 000, 5 000, 8 000, 15 000, 25 000, 40 000, 60 000, 90 000. Omega et Songeur inchangés ; leurs raretés : Commun pour le premier tiers, Rare pour le deuxième, Épique jusqu'à l'avant-dernier, Légendaire pour le dernier palier. |
| 3. Titres des rangs | **Oui** : les 8 rangs d'ancienneté donnent leur titre (sans ornement), condition « rang atteint », rareté réelle. |
| 4. Renommée de l'entraide | **30 points par aidant** et par sortie ; **l'auteur confirme** « Sortie réalisée » après l'heure prévue (une case par accepté, toutes cochées par défaut), au plus tard 7 jours après ; pas de confirmation, pas de Renommée ; plafond de 3 sorties par semaine et par paire ; l'auteur ne gagne rien. |
| 5. Rôle @Joueurs | **Rôle à réactions créé par Damien** sur Discord ; rien à coder (pas de `taverne_ping`) ; le site explique comment l'obtenir. |
| 6. Lexend | **Oui, dans la plaque des ornements seulement** (`@fontsource/lexend`, auto-hébergée) ; les tokens du site ne changent pas. |
| 7. Sexe du personnage | Champ `sex` sur le personnage et les mules, choisi dans Mon profil (et sur la fiche par la table ronde). **Sans réponse, portrait masculin ou féminin tiré au hasard**, mais **stable** : tiré à partir de l'id du personnage (ou de la mule), donc le même sur toutes les pages, pour tous les membres et d'une visite à l'autre, sans rien écrire en base. Le choix du membre remplace ce tirage. |
| 8. Autocomplétion d'Erebordle | **Le pseudo seul**, aucun portrait ni autre information : la partie commence **sans aucun indice**. Les indices ne viennent que des retours des essais et des indices demandés (classe, recruteur, première lettre). |
