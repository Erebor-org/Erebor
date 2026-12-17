# Spec 10 : la Taverne (mini-jeux, Renommée, classements, Apparence) et les visuels du jeu

> Phase 4 de la roadmap (gamification). Écrit le 14 décembre 2026 avec Damien (Siisko, Meneur), à partir du cadrage `claude/cadrage-10-mini-jeux.md`. S'appuie sur les lots 08 (profil, référentiels dofusdb) et 09 (entraide).
>
> **Maquettes** : `docs/design/maquettes/mini-jeux-*.maquette.html` (rangée N du canevas : N1 à N9, et le composant Ornement), avec les captures `mini-jeux-*.jpg` comme référence visuelle (Dofusdle en deux captures : Normal et Expert). Les maquettes ne s'affichent pas seules : lis-les pour les textes, la structure, les styles et les comportements. Leurs membres, scores et pourcentages sont fictifs ; les monstres, sorts, classes et ornements sont les vrais. Les images y sont des adresses `/_blob/…` : `docs/design/maquettes/mini-jeux-images.json` dit à quelle image du pack chacune correspond.
>
> **Visuels** : le pack `dofus-assets` (images extraites du client Dofus 3, voir § 2 et son `README.md`).

## Sommaire
0. Les décisions
1. Le vocabulaire
2. Les visuels du jeu sur tout le site
3. Le modèle de données
4. Les règles
5. Les jeux, un par un
6. Les récompenses (titres et ornements) et l'Apparence
7. Les droits
8. L'API
9. Discord (#taverne)
10. Les écrans
11. La technique (commandes, Mercure, anti-triche)
12. Les tests
13. Le découpage en PR
14. Hors de ce lot

## 0. Les décisions (Damien, 13 et 14 décembre 2026)

| Sujet | Décision |
|---|---|
| Nom | La section s'appelle **« La Taverne »** (`/taverne`), entrée de menu entre Entraide et Outils. |
| Jeux solo | **7 jeux** : Dofusdle, Sortdle, Fragment, Panoplie, Chaîne d'artisan, Erebordle, Avis de recherche. Pas de Dofuxiflaire. |
| Modes | Chaque jeu a un **mode du jour** (une énigme, la même pour tous, notée sur 50, une seule partie) et un **mode libre** (partie de 90 s à volonté, records par difficulté, **aucune Renommée**). |
| Duels | **Mêlée de sorts** et **Chaîne de zone**, en temps réel, cote Elo. |
| Barème | Selon le **nombre d'essais** seulement : 50 au premier essai, −5 par essai de plus, 10 au minimum si trouvé, 0 si abandon. **Les essais priment sur le temps** (14 décembre) : indices gratuits, ouverts par les essais ratés ; records libres et récap départagés au moins d'essais. |
| Renommée | Les **7 jeux du jour** rapportent la Renommée des jeux. **Un jeu tiré chaque jour est « Renommée ×2 ».** |
| Classements | **Deux classements séparés** : les jeux, et l'entraide (Renommée gagnée par les sorties réalisées, lot 09). Elles ne se mélangent jamais. |
| Saison | **Un mois** (du 1er à 00 h 00 au dernier jour à 23 h 59, heure de Paris). |
| Pas de battle pass | À la place, la page **Apparence** façon xel.gg : **Skins, Titres, Ornements**, affichés sur le profil et sur les fiches. |
| Ornements | Les **vrais ornements du jeu** (cadres illustrés autour de la plaque du pseudo), pas des icônes. |
| Rareté | **Rareté réelle** (« Obtenu par x % de la guilde ») et **progression** dans le temps. |
| Fiche | Sur la fiche (et partout où le personnage est debout : Apparence, podium), **la plaque et son ornement sont au-dessus de la tête du personnage**, jamais par-dessus. |
| Skin | Dépend de la **classe du personnage principal** ; au plus près de xel.gg : socle en 3D, personnage qui bouge (v1 : images du jeu animées en douceur ; v2 : animations du jeu, PR 10d). |
| Erebordle | Tous les membres par défaut, **personnages principaux seulement** ; indices ; **la page Membres (et les pages qui montrent les membres) est fermée au joueur jusqu'à la fin de sa partie, vérifié côté serveur**. |
| Dofusdle | **Deux modes, deux énigmes par jour** : la cible est toujours un **boss de donjon** (décision du 15 décembre) ; **Normal** = essais parmi les boss ; **Expert** = essais dans tous les monstres du jeu, archimonstres et monstres de quête compris, **points ×1,5** (75 au plus). Colonne **Type** (monstre, monstre de quête, boss de donjon, archimonstre, avis de recherche). |
| Discord | Salon **#taverne** via n8n : ouverture à minuit avec mention du rôle **@Joueurs** (sur inscription), récap du jour, meilleur du jour (le moins d'essais), récompenses rares, podium du mois. |
| Essais et indices (14 décembre) | Dofusdle et Erebordle : **15 essais** au plus. En partie du jour, les **indices sont gratuits** et s'ouvrent après **4, 8 puis 12 essais ratés**. Le mode libre garde ses **90 s** (un indice y coûte 5 s), mais à bonnes réponses égales **le moins d'essais l'emporte**, puis la durée. Les jeux de la 10b suivent la même norme (« le même nombre d'essais partout ») : 15 essais ratés au plus, indices après 4, 8 et 12. |
| Navigation et récap (14 décembre) | Les pages de jeu ont une **colonne des jeux** (sur le modèle des outils du registre) : retour à la Taverne, énigmes du jour avec leur état (À jouer, En cours, Trouvé ✓ +N, Raté, Abandonné) et leur ×2, jeux à venir, Renommée gagnée / possible, modes libres, Classements (cadenas pendant Erebordle) et Apparence. Dès 1440 px à gauche du jeu ; en dessous, une bande de pastilles en haut. La partie du jour s'ouvre sur une carte de départ avec **« Jouer »** (rien n'est créé côté serveur : la partie démarre au premier essai). « Ma journée » montre la **Renommée gagnée sur la Renommée possible**, énigme par énigme ; `/taverne/today` donne pour chaque énigme `x2`, `renown` (partie finie) et `maxRenown`, jamais la réponse. |
| Retours du 15 décembre (lot 10.1) | Détail dans `docs/specs/10.1-retours-taverne.md`. **Une cible incomplète** (sans visuel, sans les données d'un retour ou d'un indice) n'est jamais tirée, proposée ni acceptée ; la table ronde voit dans les outils du registre les fiches à compléter pour Erebordle. **Dofusdle Normal = les boss de donjon** seulement. **Erebordle** : l'autocomplétion montre la classe, le mois d'arrivée et le recruteur (remplace la décision du 14 décembre, « pseudo seul ») ; le métier n'est pas requis. **Panoplie** : saisie libre, tolérante aux fautes, sans liste de candidats envoyée au navigateur. **Chaîne d'artisan** : les deux recettes du maillon à l'écran (ressources communes masquées), un retour par recette, un mode **Difficile**. **Classements** : une page `/classements` (l'ancienne `/taverne/classements` y redirige) avec l'**Ascension** (Renommée du mois, elle seule fait les champions) et la **Précision** (points sur points possibles, lissés : seuil de 10 énigmes, C = 10). **Champions du mois** : les 3 premiers de l'Ascension portent une couronne à côté de leur pseudo pendant tout le mois suivant, ont une ligne au palmarès de leur fiche et entrent au Panthéon (onglet Records). |
| Décisions du 15 décembre (soir) | **Seuls des boss de donjon tombent en énigme** de Dofusdle (Normal et Expert ; Fragment l'était déjà), du jour comme en mode libre ; les essais restent ouverts au vivier de chaque niveau (Expert : tout le bestiaire, confirmé le 16 décembre). **L'Avis de recherche ne connaît que les monstres recherchés** (`AVIS`), en énigme, en suggestion (recherche `wanted`) et en essai (décision du 16 décembre). Le **Meneur** (`ROLE_OWNERS`) peut **réinitialiser l'énigme du jour** de chaque jeu et niveau (`POST /taverne/{jeu}/daily/reset`) : nouvelle cible (jamais une cible retirée ce jour-là), parties de l'ancienne effacées, **Renommée déjà gagnée acquise**, ×2 gardé ; un bandeau prévient les joueurs. |
| Décisions du 17 décembre (retours de joueurs) | **Dofusdle : un essai dont toutes les colonnes sont vertes gagne**, même si ce n'est pas la réponse : des monstres ont exactement les mêmes colonnes (Blops royaux, Gelées royales, Tynril, Dopeuls de Temple…). La fin montre la vraie réponse et le dit (« … a exactement les mêmes colonnes »). **Minuit revérifie les énigmes déjà tirées** (aujourd'hui et demain) : une cible qui n'est plus dans le vivier actuel (règles changées par un déploiement) reçoit une nouvelle cible, **seulement si personne n'y a joué**, sans bandeau ; sinon elle reste et le Meneur peut la réinitialiser. **L'Avis de recherche ne tire jamais que des monstres recherchés** : une énigme d'Avis dont la cible n'en est pas un (tirée avant un changement de règles) est remplacée **même si des parties ont commencé**, à minuit et dès qu'on ouvre le jeu, comme une réinitialisation du Meneur (parties effacées, Renommée gardée) ; le bandeau dit alors « sa cible n'était pas un monstre recherché ». |
| Jeux de la 10b (14 décembre) | **Avis de recherche** sans prime. **Chaîne d'artisan** : on nomme des **ressources communes** aux recettes de deux objets voisins (pas d'objets intermédiaires). **Sortdle Facile** (mode libre) : **les 11 premiers sorts** de chaque classe. Seuls les essais **ratés** comptent dans le barème : une pièce de Panoplie juste, un maillon fermé ou un sort du bonus ne coûtent rien. |
| Visuels | **Tous les visuels liés à Dofus sur le site viennent du client Dofus 3** (classes, monstres, sorts, métiers, objets, ornements, succès…). Mention « © Ankama Games ». Damien les retirera si Ankama le demande. |

## 1. Le vocabulaire

Dans `src/Taverne/TaverneVocabulary.php` (ou nom proche, à dire dans le plan).

**Jeux** (`game`) : `DOFUSDLE` « Dofusdle », `SORTDLE` « Sortdle », `FRAGMENT` « Fragment », `PANOPLIE` « Panoplie », `ARTISAN` « Chaîne d'artisan », `EREBORDLE` « Erebordle », `AVIS` « Avis de recherche ». Duels : `MELEE` « Mêlée de sorts », `ZONE` « Chaîne de zone ».

**Modes** : `DAILY` (du jour), `FREE` (libre). **Niveaux de Dofusdle** (du jour et libre) : `NORMAL`, `EXPERT`. **Difficultés du mode libre des autres jeux** : `FACILE`, `DIFFICILE` (et `EXPERT` pour Sortdle et Fragment, voir § 5).

**Types de monstre** (Dofusdle, Avis de recherche), calculés à la synchro depuis dofusdb, dans cet ordre de priorité : `ARCHI` « Archimonstre » (`isMiniBoss`), `AVIS` « Avis de recherche » (`isBounty`), `BOSS` « Boss de donjon » (`isBoss`, ou boss d'un donjon du référentiel), `QUETE` « Monstre de quête » (`isQuestMonster`), `MONSTRE` « Monstre ».

**Statuts d'une partie** : `EN_COURS`, `GAGNEE`, `PERDUE` (essais épuisés ou chrono fini), `ABANDON`.

**Classements** (`ladder`) : `JEUX`, `ENTRAIDE`, `DUELS` (cote Elo), `LIBRE` (records, un par jeu et difficulté). **Périodes** : `JOUR`, `SAISON`, `TOUJOURS`.

**Raretés** : `COMMUN`, `RARE`, `EPIQUE`, `LEGENDAIRE`.

## 2. Les visuels du jeu sur tout le site

### Le pack
Damien fournit `dofus-assets` (zip, ~200 Mo), extrait d'une copie du client avec `tools/extract_dofus_assets.py` (UnityPy). Son `README.md` décrit chaque dossier et sa clé. En bref :

| Dossier du pack | Clé | Usage sur le site |
|---|---|---|
| `classes/heads/big`, `small` | `Head_<classe×10+sexe>` (classe = id du breed dofusdb : 1 Féca … 18 Ouginak, 20 Forgelance, 21 Bellaphone ; sexe 0 homme, 1 femme) | **tous les portraits de classe** (remplacent `assets/icon_classe/*.avif`, et le Bellaphone n'est plus provisoire) |
| `classes/symbols/*`, `classes/gods/*` | `symbol_<classe>`, `logo_<classe>`, `LevelUp<classe>`, `bgLine_<classe>` | symboles, filtres par classe ; grandes illustrations (Fragment, bandeaux) |
| `cosmetics/idles` | `<classe×10+sexe>_<n>` | **les skins** de la page Apparence (personnage en pied, ≈ 118 × 256) |
| `monsters` | `gfxId` | Dofusdle, Avis de recherche, Chaîne de zone, **boss des donjons** (remplace `public/img/donjons`) |
| `spells` | `sort_<iconId>` | Sortdle, Mêlée de sorts, fiches de sorts |
| `items` | `iconId` | Panoplie, Chaîne d'artisan, entraide (craft) |
| `jobs` | **`iconId` du métier** (pas son id) | métiers partout (remplace `public/img/metiers`) |
| `achievements` | `iconId` | succès de l'entraide et du profil |
| `ornaments/<assetId>/` + `ornaments.json` | `assetId` de l'ornement dofusdb | **le composant Ornement** (§ 6) |
| `ornament-icons`, `kolizeum`, `guild-ranks`, `emblems`, `alignments`, `calendar/almanax` | voir le README | badges, rangs, emblème, almanax (plus tard) |
| `ui/…` | noms du jeu | icônes d'interface au besoin (PA, PM, caractéristiques…) |

### Où le ranger
À trancher à l'étape 0 (question 1) :
- **A (recommandé si le dépôt doit rester léger)** : le zip devient un fichier d'une *Release* GitHub (`dofus-assets-2026-12-14`). La CI le télécharge au build de l'image du front et le déplie dans `/dofus/` du site ; `make dofus-assets` fait de même en local. Le dépôt garde seulement le script d'extraction et un `frontend/src/data/dofus-assets.json` (version du pack, catégories).
- **B (le plus simple)** : les catégories utilisées par le site (classes, cosmetics/idles, monsters, spells, items, jobs, achievements, ornaments, ornament-icons, kolizeum, guild-ranks, emblems, quelques `ui`) sont commitées dans `frontend/public/dofus/` (~145 Mo, dont 60 Mo d'objets). Le reste du pack reste hors du dépôt.

Dans les deux cas :
- `tools/dofus-assets/extract_dofus_assets.py` et son README sont dans le dépôt (à relancer à chaque mise à jour du jeu, sur une copie du dossier du jeu) ;
- les adresses passent par **un seul helper** côté front (`utils/dofusAssets.js` : `classHead(breedId, sex, size)`, `monsterImg(gfxId)`, `spellIcon(iconId)`, `itemIcon(iconId)`, `jobIcon(iconId)`, `achievementIcon(iconId)`, `ornament(assetId)`, `idle(breedId, sex, n)`…), avec une image de secours si le fichier manque ;
- le backend expose les **identifiants** (`gfxId`, `iconId`, `assetId`, `breedId`), jamais d'adresse dofusdb ;
- la synchro dofusdb (`DofusdbSynchronizer`) **ne télécharge plus d'images** pour ce qui est dans le pack : elle garde les données (noms, liens, niveaux…). Le téléchargement depuis dofusdb reste en secours pour une image absente du pack, rangée à part ;
- les visuels existants qui ont un équivalent du jeu basculent sur le pack : portraits de classe (`utils/classes.js`), boss des donjons, métiers. Les grandes figures `assets/personnages/perso-*.webp` (dofus.com, plus grandes) **restent** pour la montagne, l'armée et les grandes cartes ; le Bellaphone, qui n'avait qu'un SVG provisoire, prend `LevelUp21` ou ses images du jeu. Aucune fonctionnalité ne disparaît ;
- mention « © Ankama Games » dans le pied de page (déjà là) et dans `docs/design/assets/README.md`, qui décrit le pack.

### Polices du jeu
L'interface de Dofus 3 utilise **Lexend** (et Lexend Deca, Lexend Giga), **Rowdies**, **Roboto** et **Noto Sans**, toutes libres (Google Fonts). Les tokens du site ne changent pas sans l'accord de Damien (question 6) ; pour la plaque des ornements, Lexend peut donner le rendu du jeu.

## 3. Le modèle de données

Migrations Doctrine uniquement. Dates en `timestamptz` (UTC en base, affichage et coupures de jour en heure de Paris). « Jour » = date de Paris (`date`).

### Référentiels (synchro mensuelle dofusdb, étendue)
Le lot 08 a `dofus_dungeon`, `dofus_achievement`, `dofus_job`, `dofus_area`. Ajouter (noms indicatifs) :
- `dofus_monster` : `id`, `name`, `gfx_id`, `race_id`, `super_race_id`, `level_min` (niveau du plus petit grade), `type` (§ 1), `area_ids` (int[], via les sous-zones), `subarea_ids` (int[]), `dungeon_id` (nullable), `drops` (jsonb, ids d'objets, pour l'Avis de recherche), `is_visible`.
- `dofus_monster_race` (famille) et `dofus_superarea`/`dofus_subarea` si nécessaire (le lot 08 a `dofus_area` : réutiliser).
- `dofus_breed` : `id`, `name`, `short_name`, `spell_ids` (int[]).
- `dofus_spell` : `id`, `name`, `icon_id`, `breed_id` (nullable), `description` (pour les indices).
- `dofus_item` : `id`, `name`, `icon_id`, `type_id`, `level`, `set_id` (nullable).
- `dofus_item_set` : `id`, `name`, `item_ids` (int[]), `level`.
- `dofus_recipe` : `result_id`, `job_id`, `ingredients` (jsonb `[{itemId, qty}]`).
- `dofus_ornament` : `id`, `asset_id`, `name`.
Le site n'appelle jamais dofusdb pendant la navigation.

### La Taverne
- `taverne_puzzle` : `id`, `game`, `level` (`NORMAL` | `EXPERT` pour Dofusdle, nul sinon), `day` (date), `answer_ref` (id de la cible : monstre, sort, membre…), `data` (jsonb : paramètres tirés, découpe d'image, indices préparés), `x2` (bool), `created_at`. Unique `(game, level, day)`.
- `taverne_play` : `id`, `user_id`, `puzzle_id` (nullable en mode libre), `game`, `mode`, `difficulty` (nullable), `status`, `guesses` (jsonb : essais et retours), `hints_used` (smallint), `score` (smallint), `started_at`, `finished_at`, `duration_ms`. Unique `(user_id, puzzle_id)` en mode du jour. Index `(game, mode, difficulty, score)`, `(user_id, started_at)`.
- `renown_entry` : `id`, `user_id`, `ladder` (`JEUX` | `ENTRAIDE`), `points`, `source` (`DAILY`, `X2`, `DUEL`, `SORTIE`…), `ref_id`, `day`, `season` (`YYYY-MM`), `created_at`. Index `(ladder, season, user_id)`, `(ladder, day)`. **Le registre est la seule source** des classements (sommes), jamais un compteur modifié à la main.
- `duel_match` : `id`, `game` (`MELEE` | `ZONE`), `player_a_id`, `player_b_id`, `status` (`ATTENTE`, `EN_COURS`, `FINI`, `ANNULE`), `rounds` (jsonb), `winner_id`, `elo_a_before`, `elo_b_before`, `elo_delta`, `season`, `started_at`, `finished_at`.
- `duel_rating` : `user_id`, `game`, `season`, `elo` (départ 1 200), `wins`, `losses`, `peak`. PK `(user_id, game, season)`.
- `reward` (catalogue, rempli par une fixture ou une commande idempotente) : `code`, `series`, `tier`, `ornament_asset_id` (nullable), `title_m`, `title_f` (nullables), `rarity`, `condition` (jsonb : type et seuil), `hidden` (bool), `seasonal` (bool), `sort`.
- `member_reward` : `user_id`, `reward_code`, `obtained_at`, `season` (nullable). PK `(user_id, reward_code)` (une récompense de saison peut porter la saison dans son code, ex. `GARG_1_2026-11`).
- `member_appearance` : `user_id` (PK), `skin` (ex. `120_1` : idle du jeu), `title_code` (nullable), `ornament_code` (nullable), `title_gender` (`M` | `F`), `favorites` (jsonb), `updated_at`.
- `reward_rarity` : `reward_code`, `owners`, `active_members`, `pct`, `computed_at` (recalculé chaque nuit).
- `member_progress_day` : `user_id`, `day`, `renown_games`, `renown_help`, `days_played`, `rewards_count` (cumuls à la fin du jour). PK `(user_id, day)`. Sert la courbe de progression.
- `member_profile` (existante) : `taverne_ping` (bool, défaut faux) pour le rôle Discord @Joueurs, si le rôle est géré par le site (question 5).

## 4. Les règles

Toutes côté serveur, dans `src/Taverne/` (services par responsabilité : tirage, partie, barème, Renommée, récompenses, Erebordle, duels).

### Le jour
- À **00 h 00, heure de Paris**, la commande `app:taverne:minuit` (§ 11) tire les énigmes du jour pour les 7 jeux (**deux pour Dofusdle** : Normal et Expert) et **le jeu ×2** (au hasard, sans répéter celui de la veille). Elle est idempotente.
- Le tirage évite de reprendre une cible déjà sortie dans les **N derniers jours** (paramètre `app.taverne.no_repeat_days`, 120 par défaut ; Erebordle : 30 jours ou tant qu'il reste des membres non tirés).

### Une partie du jour
- **Une seule partie par membre, par énigme et par jour** (Dofusdle : une en Normal et une en Expert, indépendantes). Elle commence au premier essai (pas à l'ouverture de la page ; un indice ne s'ouvre qu'après des essais ratés) et se termine quand la réponse est trouvée, à l'abandon, ou au nombre maximal d'essais du jeu.
- **Barème** (paramètres) : `50 − 5 × (essais − 1)`, au minimum 10 si trouvé (atteint au 9e essai), 0 sinon. Le premier essai réussi vaut 50. Les indices ne coûtent rien (décision du 14 décembre).
- **Dofusdle Expert** : le même barème **multiplié par 1,5** (paramètre `app.taverne.expert_weight`), arrondi à l'unité : 75 au premier essai, 15 au minimum. Le Normal reste sur 50. Au plus 50 + 75 = 125 par jour pour Dofusdle, ~425 pour les 7 jeux (avant le ×2).
- **Renommée** : le score est inscrit dans `renown_entry` (`JEUX`, `DAILY`) à la fin de la partie ; si le jeu est ×2, une deuxième ligne `X2` de même valeur (pour Dofusdle, sur les deux énigmes).
- Les **indices** sont débloqués un par un, dans un ordre fixe par jeu (§ 5), **après 4, 8 puis 12 essais ratés** (les 7 jeux ; vérifié par le serveur, refus `hint_locked` sinon). Ils sont gratuits et restent acquis.
- Les réponses des jours passés sont visibles (« Réponses d'hier »), jamais celles du jour tant que le membre n'a pas fini.

### Le mode libre
- Une **partie de 90 s** (« Lancer le jeu ») : enchaîner le plus de bonnes réponses ; un indice coûte 5 s ; une erreur ne coûte rien sauf le temps. Score = bonnes réponses, départagées par le **nombre d'essais** de la partie, puis par la durée.
- Dans un jeu à plusieurs réponses (pièces de Panoplie, maillons de la Chaîne d'artisan), **chaque bonne réponse compte** ; la dernière passe à l'énigme suivante. Sortdle libre s'arrête à la classe trouvée (pas de bonus sur le nom du sort).
- **Aucune Renommée.** Records par jeu et difficulté (meilleur score de chaque membre), classements du mois et de toujours.
- Le serveur tire chaque énigme une à une et chronomètre lui-même (début et fin côté serveur, tolérance réseau 2 s).

### Erebordle et le verrou des pages
- Vivier : les **membres actifs** (ni archivés, ni blacklist), **leur personnage principal seulement**. Option du membre pour sortir du vivier ? **Non, tous par défaut** (décision) : à revoir si un membre le demande.
- **Pendant une partie Erebordle en cours** (mode du jour ou partie libre), les API qui montrent des membres répondent **423 `sealed`** à ce membre : le registre et les fiches (`/members…`, `/characters…` publics), les statistiques, la roue des membres, l'annuaire d'entraide (§ 8, liste exacte au plan). L'interface affiche « Les registres sont scellés le temps de ta partie » et l'entrée Membres est grisée. Le verrou tombe à la fin de la partie (trouvé, abandon, essais épuisés, fin du chrono) ; une partie du jour non finie à minuit se termine en `PERDUE`. Le verrou ne touche **que** le joueur, jamais les autres.
- Les droits de la table ronde ne lèvent pas le verrou pendant sa propre partie (sinon le jeu perd son sens) ; elle peut abandonner pour retrouver l'accès.

### Les saisons
- Le 1er du mois à 00 h 00 (dans `app:taverne:minuit`) : la saison précédente est close. Attribution des récompenses de fin de saison (§ 6 : Gargandyas #1, #2, #3 pour le podium des jeux, Légende pour le n°1 de chaque duel), message Discord du podium (§ 9), remise à 1 200 des cotes Elo de la nouvelle saison (la cote passée reste dans l'historique).
- La Renommée cumulée « depuis toujours » ne se remet jamais à zéro ; c'est elle qui fait monter la série Score.

### La Renommée de l'entraide
- Une sortie réalisée (lot 09) rapporte de la Renommée **d'entraide** aux membres qui ont aidé : barème et confirmation « Sortie réalisée » à définir avec Damien (question 4). Plafond : 3 sorties comptées par semaine et par paire de membres. Elle va dans `renown_entry` (`ENTRAIDE`) et n'entre jamais dans le classement des jeux.

### Les récompenses
- Après chaque événement qui peut en donner (fin de partie, duel, sortie réalisée, fin de saison), le service des récompenses vérifie les conditions et crée `member_reward`. Idempotent.
- Une récompense **Rare ou plus rare** déclenche une notification sur le site (cloche du lot 09, type `REWARD`) et un message #taverne (§ 9).

### Rareté réelle et progression
- Chaque nuit : `reward_rarity.pct = détenteurs actifs / membres actifs`. Affichage « Obtenu par 9 % de la guilde » (arrondi à l'unité, « moins de 1 % » sous 1).
- Chaque nuit : une ligne `member_progress_day` par membre actif (cumuls).

## 5. Les jeux, un par un

Les essais et retours ne contiennent **jamais** la réponse ; les comparaisons se font côté serveur.

| Jeu | Cible | Essai | Retour par essai | Indices (ordre) | Essais max |
|---|---|---|---|---|---|
| **Dofusdle** | deux monstres par jour : deux boss de donjon (`BOSS`) : **Normal** et **Expert**, points ×1,5 | un nom de monstre (autocomplétion **limitée au vivier du niveau** : en Normal, seuls les boss sont proposés et acceptés ; en Expert, tout le bestiaire visible) | colonnes **Région, Zone, Niveau (↑↓), Famille, Type** : vert (identique), orange (partiel : une zone commune, même super-famille…), rouge | 1 première lettre, 2 zone exacte, 3 silhouette (image du jeu en noir) ; après 4, 8, 12 essais ratés (ordre du 14 décembre) | 15 |
| **Sortdle** | un sort de classe (avec une icône dans le pack) | étape 1 : la classe (grille des 20 portraits) ; étape 2 (bonus) : le nom du sort parmi ceux de la classe, sans leurs icônes | classe juste ou non ; l'icône, floutée par le serveur, se précise à chaque classe ratée et devient nette dès la classe trouvée | 1 élément du sort, 2 coût en PA, 3 première lettre | 15 classes ratées ; puis 3 essais de sort pour +10 (sans dépasser 50), jamais comptés comme ratés. La classe trouvée, la partie est acquise : l'arrêter (« Garder mes points ») ou la laisser à minuit la termine gagnée |
| **Fragment** | un boss de donjon ou une classe (l'illustration de son dieu) | un nom (boss ou classe) | juste ou non ; le cadre, découpé par le serveur autour d'un point opaque, s'élargit à chaque essai raté | 1 famille (ou « classe jouable »), 2 première lettre, 3 silhouette | 15 |
| **Panoplie** | une panoplie du niveau 100 à 200, d'au moins 4 pièces, ni d'apparat ni cosmétique | les pièces, une à une, en saisie libre (rapprochement tolérant côté serveur, sans liste de candidats ; 10 essais de rapprochement par minute) | pièce dans la panoplie ou non ; le nom de la panoplie et ses emplacements sont montrés dès le départ, une pièce juste remplit le sien | 1 niveau (de la panoplie et de ses pièces), 2 le type de chaque emplacement, 3 la première lettre de chaque pièce | 15 pièces fausses ; la dernière pièce trouvée gagne |
| **Chaîne d'artisan** | quatre objets fabriqués (jusqu'au niveau 100 pour l'énigme du jour), déduits du premier, reliés par trois maillons ; forgemagie et élevage exclus | une ressource (autocomplétion sur les ressources des recettes) | les deux recettes du maillon en cours sont montrées, ressources communes masquées ; le retour dit si la ressource est dans les deux recettes, dans l'une seulement ou dans aucune ; les maillons se ferment dans l'ordre ; mode **Difficile** (recettes masquées) en partie libre | 1 les métiers des deux objets, 2 le type d'une ressource commune, 3 sa première lettre (par maillon) | 15 ressources fausses ; le troisième maillon gagne |
| **Erebordle** | un membre (personnage principal) | un pseudo (autocomplétion sur les membres actifs, avec classe, mois d'arrivée et recruteur ; jamais le rang, les métiers ni les mules) | colonnes **Classe, Rang, Arrivée (↑↓ mois), Recruteur, Métiers (communs), Mules (↑↓)** | 1 classe, 2 recruteur, 3 première lettre (après 4, 8, 12 essais ratés) | 15 |
| **Avis de recherche** | un monstre recherché (`AVIS`) qui a une zone | un nom de monstre recherché (autocomplétion et essais : les recherchés seulement) | juste ou non ; l'affiche « Recherché » montre la zone et le niveau dès « Jouer » | 1 famille, 2 un objet du butin (icône et nom), 3 silhouette ; ils s'inscrivent sur l'affiche. **Pas de prime** | 15 |

Mode libre par difficulté (un classement de records pour chacune, `FreeRunService::DIFFICULTIES`) :
- Dofusdle : **Normal** et **Expert**, des boss de donjon (en Expert, essais dans tout le bestiaire).
- Sortdle : **Facile** (les 11 premiers sorts de chaque classe), **Difficile** (tous les sorts de classe), **Expert** (icône déformée qui ne se précise jamais).
- Fragment : **Normal** (le cadre qui s'élargit) et **Expert** (la silhouette seule ; le dernier indice donne alors la longueur du nom).
- Panoplie, Chaîne d'artisan, Erebordle, Avis de recherche : **Normal** seulement, sur le même vivier que l'énigme du jour.

**Duels** (PR 10c) :
- **Mêlée de sorts** : 20 icônes (4 sorts d'une classe tirée + 16 leurres d'autres classes) ; le premier à trouver les 4 gagne la manche ; une mauvaise icône bloque 2 s ; en 2 manches gagnantes (BO3).
- **Chaîne de zone** : à tour de rôle, nommer un monstre de la même zone (ou famille, tiré au début) ; 15 s par tour ; pas de répétition ; perd celui qui sèche.
- Appariement : file d'attente par jeu, ou défi direct d'un membre. Elo K = 32. Ligues (ornements de la série Kolizéum, ids dofusdb 127 à 132) : **Bronze** dès le premier duel, **Argent** 1 250, **Or** 1 350, **Platine** 1 500, **Diamant** 1 650, **Légende** = n°1 à la fin de la saison. Une ligue atteinte reste acquise.
- Temps réel : **Mercure** (§ 11). Abandon ou déconnexion de plus de 30 s : défaite.

## 6. Les récompenses (titres et ornements) et l'Apparence

### Le catalogue
Les noms et `assetId` viennent des ornements du jeu (dofusdb `ornaments`, `assetId` = dossier du pack). Le titre porte le même nom, avec son accord féminin quand il existe (« Vétérane de guilde », « Héroïne de guilde »…).

| Série | Ornements (assetId) | Condition | Rareté |
|---|---|---|---|
| **Score** (jeux) | Honorable (4), Respectable (5), Imposant (6), Remarquable (48), Vénérable (57), Glorieux (58), Prestigieux (108), Triomphal (135), Vertigineux (158), Extraordinaire (176) | Renommée des jeux cumulée : 500, 1 000, 1 500, 2 000, 3 000, 8 000, 12 000, 18 000, 25 000, 35 000 | Commun jusqu'à Remarquable, Rare Vénérable, Épique Glorieux et Prestigieux, Légendaire au-delà |
| **Kolizéum** (duels) | Bronze (127), Argent (128), Or (129), Platine (130), Diamant (131), Légende (132) | ligue Elo (§ 5) | Commun, Commun, Rare, Rare, Épique, Légendaire |
| **Gargandyas** | #3 (168), #2 (169), #1 (170) | podium mensuel des jeux | Épique, Épique, Légendaire (de saison) |
| **Omega** (assiduité) | Omega 25 (110) … Omega 475 (124) : 15 paliers | jours joués au total (au moins un jeu du jour fini) | Commun → Légendaire |
| **Songeur** (série) | Songeur 1 (139) … Songeur 13 (151) | jours joués **d'affilée** : 3, 7, 14, 21, 30, 45, 60, 90, 120, 150, 200, 270, 365 | Commun → Légendaire |
| **Entraide** | Recrue (177), Membre (178), Vétéran (179), Héros de guilde (180) | sorties réalisées en aidant : 1, 10, 30, 75 | Commun, Rare, Épique, Légendaire |
| **Hauts faits** (certains cachés « ??? ») | Six Dofus (134) : les 7 jeux du jour réussis le même jour (Dofusdle : au moins une des deux énigmes) ; Draconiros (174) : Dofusdle **Expert** du jour au premier essai ; Eliocalypse (159) : battre le n°1 Elo d'un duel ; Puits rêvé (171), paradoxal (172), cauchemardesque (173) : top 10, top 3, record absolu d'un mode libre ; Gardien de la Source #0 à #6 (187 à 193) : 1, 2, 3, 4, 5, 6 et 7 autres hauts faits | Rare à Légendaire |
| **Saisonniers** | Halouine (126), Nowel (133), Pwâk (136) | jouer les énigmes spéciales de l'événement (octobre, décembre, Pâques) | Épique |

Les 8 **rangs d'ancienneté** donnent aussi leur titre (Néophyte … Légende) : titres sans ornement (question 3).

### L'ornement (le composant)
Composant Vue `DofusOrnament` (`assetId`, `pseudo`, `titre`, `width`), rendu comme en jeu à partir de `ornaments/ornaments.json` :
- la **plaque** : `border-image` en 9 parties (`border` = [gauche, bas, droite, haut]), entourant le texte, agrandie du `padding` [gauche, haut, droite, bas] ;
- les pièces **haut, bas, gauche, droite** en position absolue. Plaque de taille `pw × ph` centrée en (0, 0) : haut `x = −w/2 + dx, y = −ph/2 − h + dy` ; bas `x = −w/2 + dx, y = ph/2 + dy` ; gauche `x = −pw/2 − w + dx` ; droite `x = pw/2 + dx` ; côtés : `y` selon `anchor` (0 : `−ph/2` ; 1 : `−h/2` ; 2 : `ph/2 − h`) `+ dy` ;
- **la plaque garde une largeur lisible** (environ 62 % de la largeur demandée) et les grandes ailes débordent sur les côtés, comme en jeu ; le texte ne rapetisse pas avec l'ornement ;
- les **5 ornements animés** (`frames > 1`) : bande horizontale animée en CSS `steps()`, durée `animationDuration`, coupée sous `prefers-reduced-motion` ;
- les **pièces teintées** aux couleurs de la guilde (`*-color<n>-back|front`, 32 pièces sur les ornements de guilde) : **pas dans ce lot**, leur placement n'est pas encore calé ;
- le **picto de Kolizéum** (`kolizeumPicto`) sur les ornements de ligue : optionnel.
Le composant de la maquette `mini-jeux-ornement.maquette.html` montre ce rendu sur 12 ornements.

### Le skin
- Choix parmi les **images du jeu de la classe du personnage principal** (`cosmetics/idles/<classe×10+sexe>_<n>`, les deux sexes), sur le **socle** de la page Apparence.
- **v1 (10a)** : le socle en vraie 3D (Three.js, chargé à la demande : bloc de pierre d'Erebor, halo, braises), l'image du personnage en plan face caméra, animée en douceur (respiration, léger balancement, inclinaison à la souris **seulement sur la page Apparence**, qui ne demande pas de viser), version de secours en CSS, `prefers-reduced-motion` respecté. Un seul canvas 3D par page (règle du dépôt).
- **v2 (10d)** : les animations du jeu (`Characters/Bones` et `Skins` du client, format propre au jeu) : lecteur à écrire, voir § 13.

### La page Apparence (N7)
Onglets **Skins, Titres, Ornements** ; à gauche le personnage sur son socle avec la plaque et l'ornement au-dessus ; catégories par source (Jeux, Classé, Assiduité, Entraide, Hauts faits, Saisonniers) ; rareté et « Obtenu par x % de la guilde » ; filtres Tout / Obtenus / À obtenir / Favoris ; tri Rareté / Nom ; accord Masculin / Féminin ; « Encore faisable » / « Tout » (récompenses de saison passées) ; **un clic pour essayer, un double clic (ou « Équiper ») pour équiper**, étoile pour les favoris ; bloc **Prévisualisation** avec « Revenir ». Récompense non obtenue : verrou, condition et progression (« 6 240 / 8 000 »).

### Où s'affiche l'apparence
Le titre et l'ornement équipés : **fiche publique** (parchemin, lot 08), **profil**, **classements**, **podium**.

**Par défaut, ceux du rang d'ancienneté** (décision du 15 décembre 2026) : sans titre ni ornement équipé, une carte montre le titre et l'ornement de la récompense RANG_* du rang d'ancienneté (calculé comme sur l'accueil et la roue). Chacun n'est remplacé que lorsque le membre en a choisi un autre ; « Remettre celui du rang » y revient. Les rangs atteints sont **débloqués même sans avoir joué**, et équiper son rang actuel n'enregistre rien (le membre suit son rang à la promotion). La page Apparence s'ouvre sur le filtre **Obtenus**.

**Quand le personnage est debout** (fiche publique, Apparence, podium, téléphone) : **la plaque et son ornement flottent au-dessus de sa tête**, comme en jeu, jamais par-dessus le personnage. Le bloc de l'ornement est **ancré par le bas** juste au-dessus de la tête (quelques pixels d'écart), et la zone du personnage est assez haute pour l'ornement le plus haut (environ 0,8 × la largeur de l'ornement) ; s'il manque de place, on réduit la largeur de l'ornement, jamais on ne le pose sur le personnage. Voir `mini-jeux-n8-fiche-progression.jpg` et `mini-jeux-n7-apparence.jpg`. Sur les cartes du registre : le titre seul (l'ornement surchargerait les cartes). Le skin : page Apparence, fiche publique, podium.

## 7. Les droits

| Action | Qui |
|---|---|
| Jouer, voir les classements, l'Apparence, sa progression | tout membre connecté (`ROLE_USER`) lié à un personnage actif |
| Voir l'apparence d'un autre (fiche, classements) | tout membre connecté |
| Masquer son pseudo dans les classements | le membre (« Un membre d'Erebor » ; règle bienveillante de la roadmap) |
| Relancer un tirage du jour, corriger une partie | table ronde (`ROLE_SUPER_ADMIN`, `ROLE_OWNERS`), avec journal `guild_event` |
| Recevoir @Joueurs | le membre (opt-in) |

- **Vérifié côté serveur** : un essai, un indice, une fin de partie, un résultat de duel ne sont jamais acceptés du client sans contrôle.
- L'ID Discord n'apparaît nulle part dans la Taverne.
- `access_control` : `^/taverne`, `^/rewards`, `^/me/appearance` → `ROLE_USER`.

## 8. L'API

Préfixes à harmoniser avec l'existant. Réponses JSON, erreurs `{ "error": code, "message": texte }`.

**Le jour et les jeux**
- `GET /taverne/today` : les 7 jeux du jour (`game`, `x2`, mon statut, mon score, nombre de joueurs), ma Renommée du jour, le classement du jour (top 5 + ma ligne), les réponses d'hier.
- `POST /taverne/{game}/daily/guess` `{ value, level? }` → retour de l'essai (§ 5), `status`, `score` si fini. `level` (`NORMAL` | `EXPERT`) pour Dofusdle ; même paramètre pour `hint`, `give-up` et `GET /taverne/{game}/daily`. `GET /taverne/today` renvoie les deux énigmes de Dofusdle.
- `POST /taverne/{game}/daily/hint` → l'indice suivant.
- `POST /taverne/{game}/daily/give-up`.
- `GET /taverne/{game}/daily` : ma partie du jour (essais, retours, indices), l'image courante (Sortdle, Fragment, Avis : **servie par le serveur**, découpée ou floutée).
- `GET /taverne/{game}/image/{token}` : images préparées par le serveur (jeton court, lié au membre et à la partie).
- `GET /taverne/search/{kind}?q=` : autocomplétion (monstres, sorts, objets, ressources, membres pour Erebordle : pseudo, portrait de classe, mois d'arrivée et recruteur).
- `GET /taverne/ladders/jeux` : l'Ascension et la Précision ; `GET /taverne/ladders/podium` : le podium du mois de l'accueil ; `GET /taverne/ladders/pantheon` : le Panthéon (lot 10.1).
- Mode libre : `POST /taverne/{game}/free/start` `{ difficulty }`, `POST /taverne/free/{playId}/guess`, `.../hint`, `.../end`.

**Classements et progression**
- `GET /taverne/ladders/{ladder}?period=JOUR|SAISON|TOUJOURS&season=&game=&difficulty=` : podium, liste, ma ligne.
- `GET /me/taverne/progress` : courbes (`member_progress_day`), récompenses et prochaine récompense de chaque série.
- `GET /members/{id}/taverne` : l'onglet Taverne de la fiche publique.

**Apparence**
- `GET /rewards` : le catalogue avec mon état (obtenue, progression), la rareté réelle, cachées en « ??? » tant que non obtenues.
- `GET /me/appearance`, `PUT /me/appearance` `{ skin, titleCode, ornamentCode, titleGender }` (contrôle : obtenues seulement, skin de la classe du principal).
- `PUT /me/appearance/favorites` `{ codes[] }`.

**Duels** (10c)
- `POST /taverne/duels/{game}/queue`, `DELETE …/queue`, `POST /taverne/duels/{game}/challenge` `{ userId }`, `POST /taverne/duels/{matchId}/accept|decline`, `POST /taverne/duels/{matchId}/move` `{ … }` ; abonnement Mercure au sujet du match (jeton JWT d'abonnement limité au match).

**Verrou Erebordle** : réponse **423** `{ "error": "sealed", "message": "Les registres sont scellés le temps de ta partie." }` sur les routes listées au plan, pour le seul joueur concerné.

## 9. Discord (#taverne)

Nouveau webhook n8n `taverne` dans `NotificationService`, messages construits par `src/Notification/TaverneNotifier.php` avec `DiscordPublisher` (modèle : `RecruitmentNotifier`, `EntraideNotifier`) :
- **00 h 00** : « Les jeux du jour sont ouverts », le jeu ×2, lien vers `/taverne`, **mention du rôle @Joueurs** (id du rôle en configuration ; jamais `@everyone` ni `@here`).
- **Récap** (à 23 h 59 ou au minuit suivant, avant l'ouverture) : nombre de joueurs par jeu, **le meilleur de chaque jeu : le moins d'essais, puis le plus rapide** (sans spoiler la réponse du jour en cours), jalons de série (Songeur).
- **Récompense Rare ou plus rare** : « Bravo Mirelune : Score glorieux, 8 000 de Renommée des jeux. Obtenu par 9 % de la guilde », avec l'image de l'ornement (servie par le site).
- **Fin de saison** (1er du mois) : podium des jeux, de l'entraide et des duels.
- Aucun autre message. Les pseudos masqués restent masqués.
- **Le rôle @Joueurs** : à trancher (question 5) : soit Damien crée un rôle à réactions côté Discord (rien à coder), soit le site le gère (`taverne_ping` + n8n ajoute ou retire le rôle avec le bot du lot 09).
- `docs/discord-taverne.md` : le webhook, le rôle, les workflows n8n, sans aucun secret.

## 10. Les écrans

Style Royaume, composants existants. Les maquettes donnent textes, états et couleurs. Toutes les images Dofus viennent du pack (§ 2).

| Maquette | Route | Contenu |
|---|---|---|
| **N1** `mini-jeux-taverne` | `/taverne` | Les 7 cartes du jour (illustration, statut fait / à faire, score, ×2), les duels, « Ma journée » (Renommée gagnée sur possible, une ligne par énigme, série, prochaine récompense), classement du jour, réponses d'hier (repliées). |
| **N2** `mini-jeux-dofusdle` | `/taverne/dofusdle` | Colonne des jeux ; bascule **Normal** (boss, 50 points au plus) / **Expert** (essais dans tout le bestiaire, ×1,5, 75 au plus) qui dit « à jouer », « en cours » ou « trouvé ✓ » ; carte de départ avec « Jouer » ; saisie avec autocomplétion limitée au vivier ; grille des essais (Région, Zone, Niveau, Famille, Type) avec retournement des cases ; indices gratuits ouverts par les essais ratés ; fin de partie « Énigme … du jour terminée. La prochaine arrive à minuit. » avec « Jouer l'énigme Expert » (ou Normal) ; mode (du jour / libre) et niveau choisis en haut de page. |
| **N3** `mini-jeux-erebordle` | `/taverne/erebordle` | Colonne des jeux ; même principe sur les membres (Classe, Rang, Arrivée, Recruteur, Métiers, Mules) ; bandeau « registres scellés » ; entrée Membres grisée pendant la partie. |
| **N4** `mini-jeux-jeux` | `/taverne/sortdle`, `/fragment`, `/panoplie`, `/artisan`, `/avis` | Sortdle (icône floutée, grille des classes, nom du sort), Fragment (extrait d'image), Panoplie (emplacements), Chaîne d'artisan, Avis de recherche (affiche). |
| **N5** `mini-jeux-libre-duels` | `/taverne/libre`, `/taverne/duels` | Course de 90 s et records ; Mêlée de sorts (20 icônes, deux joueurs, manches) ; Chaîne de zone. |
| **N6** `mini-jeux-classements` | `/classements` (lot 10.1 ; `/taverne/classements` redirige) | Onglets Jeux, Entraide, Duels, Libre ; périodes ; **podium sur socles avec ornements** ; liste ; ma ligne ; « Comment on gagne des points » ; pseudo masquable. |
| **N7** `mini-jeux-apparence` | `/taverne/apparence` | § 6. |
| **N8** `mini-jeux-fiche-progression` | fiche publique, onglet « Taverne » | Le personnage sur son socle avec **la plaque et l'ornement au-dessus de sa tête** ; Renommée, récompenses avec rareté réelle, courbe de progression. |
| **N9** `mini-jeux-accueil-discord-mobile` | accueil, Discord, 375 px | Carte Taverne de l'accueil (jeux du jour, ×2, ma série) ; aperçu #taverne (pour la maquette seulement) ; mobile : cartes en une colonne, saisie collée en bas, cibles de 44 px. |
| **Ornement** `mini-jeux-ornement` | composant | § 6. |

Accueil : une carte « La Taverne » (jeux faits / à faire, jeu ×2, prochaine récompense). Navigation : entrée « La Taverne » ; puce de la Renommée du jour dans l'en-tête (facultatif, à dire au plan).

## 11. La technique

- **`app:taverne:minuit`** (CronJob Helm `0 23 * * *` et `0 22 * * *` UTC selon l'heure d'été, ou toutes les 5 minutes avec un contrôle « déjà fait aujourd'hui (heure de Paris) » : le plus sûr, à dire au plan) : clôture des parties du jour d'avant, tirage du jour et du ×2, récap Discord, ouverture Discord ; le 1er du mois, fin de saison.
- **`app:taverne:nuit`** (une fois par nuit) : rareté réelle, progression du jour, récompenses d'assiduité et de série.
- **Préparation des images** (Sortdle, Fragment, Avis) : faite par le serveur à partir du pack (flou, découpe, silhouette) au tirage, servie par jeton ; l'image d'origine et son nom de fichier ne partent jamais vers le navigateur (le nom du fichier donnerait la réponse). Le pack doit donc aussi être lisible par le backend (volume ou copie dans l'image, à dire au plan).
- **Anti-triche** : réponses et retours calculés côté serveur ; limites de débit sur les essais ; chronos côté serveur ; énigmes tirées à l'avance ; pas d'identifiant de cible dans les réponses avant la fin de la partie.
- **Mercure** (10c) : ajouté au chart Helm comme déploiement et service (image officielle `dunglas/mercure`), clé JWT en secret ; repli par interrogation toutes les 500 ms si Mercure ne répond pas.
- **Synchro dofusdb** étendue (monstres, familles, sorts, classes, objets, panoplies, recettes, ornements), mensuelle, cronjob existant `dofusdb-sync`.
- **Performance** : ~150 membres actifs ; classements par sommes SQL sur `renown_entry` avec index ; pas de N+1.

## 12. Les tests

PHPUnit, avec `HttpRecorder`, `FakeDiscordGateway` et une horloge pilotable (`ClockInterface`).
- **Tirage** : un tirage par jeu et par jour, idempotent ; pas de répétition dans la fenêtre ; ×2 différent de la veille ; Erebordle ne tire que des principaux actifs.
- **Barème** : 50 au premier essai ; −5 par essai ; indices gratuits après 4, 8, 12 essais ratés ; 15 essais ; plancher 10 ; 0 à l'abandon ; ×2 double ; une seule partie par énigme du jour. Dofusdle Expert ×1,5 (75, plancher 15) ; Dofusdle Normal refuse un monstre hors des boss ; les deux énigmes de Dofusdle sont indépendantes.
- **Chaque jeu** : retours des colonnes (vert, orange, rouge, flèches) sur des cas connus ; aucune réponse dans les retours ni dans les images servies.
- **Mode libre** : chrono serveur, records, aucune Renommée.
- **Verrou Erebordle** : 423 sur chaque route listée pendant la partie, accès rétabli à la fin, aucun effet sur un autre membre.
- **Saisons** : clôture, Gargandyas, Légende, remise des cotes.
- **Récompenses** : chaque série à son seuil, idempotence, cachées « ??? », rareté réelle.
- **Apparence** : refus d'un titre ou ornement non obtenu, d'un skin d'une autre classe.
- **Duels** : Elo, ligues acquises, abandon, déconnexion.
- **Discord** : chaque message une fois, forme enregistrée, mention du rôle seulement à l'ouverture.
- **Visuels** : chaque helper renvoie un fichier qui existe dans le pack pour un échantillon d'ids ; image de secours sinon.
- **Front** : chaque vue se charge ; une partie complète de Dofusdle et d'Erebordle ; l'Apparence ; captures à 1440 et 375 px à chaque arrêt.

## 13. Le découpage en PR

Une branche et une PR par partie :
- **10a** `feature/taverne-socle` : visuels du jeu (pack, helper, bascule des portraits, boss, métiers), référentiels étendus, Renommée, saisons, classements, récompenses et rareté, Apparence (skins v1, titres, ornements), fiche et accueil, Discord, **Dofusdle** et **Erebordle**.
- **10b** `feature/taverne-jeux` : Sortdle, Fragment, Panoplie, Chaîne d'artisan, Avis de recherche, mode libre de tous les jeux.
- **10c** `feature/taverne-duels` : Mercure, Mêlée de sorts, Chaîne de zone, Elo et ligues.
- **10d** `feature/taverne-skins-animes` (si l'étude aboutit) : lecteur des animations du jeu (`Characters/Bones` : animations par fichier et par direction, `Skins` : formes en maillage, atlas de textures), rendu WebGL des personnages qui bougent, comme xel.gg.

## 14. Hors de ce lot
- Dofuxiflaire.
- Les pièces d'ornement teintées aux couleurs de la guilde (placement à caler).
- Le picto de rang sur les ornements de Kolizéum, s'il n'est pas fait.
- Un bingo de pronostics de saison ; le « trésor d'Erebor » (qui possède quoi en jeu).
- Les skins importés de Barbofus ou Souff.
- L'Almanax, l'emblème de guilde dessiné avec les pièces du jeu, la carte du monde : les images sont dans le pack, pour plus tard.
