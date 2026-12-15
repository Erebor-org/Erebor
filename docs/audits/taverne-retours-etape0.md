# Lot 10.1 : les retours sur la Taverne, étape 0 (audit et plan)

> Branche `feature/taverne-retours`, créée depuis `main` à jour (`d43b496`, PR #75 fusionnée) le 15 décembre 2026. Spec : `docs/specs/10.1-retours-taverne.md`, qui complète `docs/specs/10-mini-jeux.md`.
> Le paquet est commité en `7b1f550` (15 fichiers ajoutés, rien d'écrasé ; le zip n'est pas suivi).
> Aucun code n'est écrit à cette étape.

## 1. L'audit

### 1.1 Les viviers, l'autocomplétion et les essais

**Mécanique commune.** Chaque jeu a un vivier `Draw/*Pool.php::candidates($level)`. `PuzzleDrawer` s'en sert pour le tirage du jour, `FreeRunService` pour le mode libre (le même appel, moins les réponses du jour et les cibles déjà servies). Un filtre posé dans `candidates()` couvre donc les deux. L'autocomplétion (`Search/TaverneSearch.php`) et les résolveurs d'essai (`Game/*Rules::resolve`) ont **leurs propres requêtes** : il faut filtrer aux trois endroits, sinon un id envoyé à la main passerait.

**Un nom inconnu** lève `TaverneError::invalid` dans `evaluate()`. La transaction est annulée : aucun essai compté, aucune partie créée (`tests/Taverne/PlayTest.php:116`). Le jeton de débit (`taverne_play` 30/min, `taverne_free` 90/min, `config/packages/framework.yaml:38`) est consommé quand même.

**Image du pack.** `Dofus/DofusAssets::has()` fait un `is_file`. Pour les monstres, `is_visible` est calculé **à la synchro** (image présente à ce moment-là), puis jamais revu. Et `DofusAssets::monster()` retombe sur `/img/donjons/…` sans jamais renvoyer null.

| Jeu | Filtre aujourd'hui | Ce qui manque au § 1 |
|---|---|---|
| Dofusdle | actif, `is_visible` (image et niveau à la synchro), un par nom | région, zone, famille (`race_id` sans ligne de famille donne « — ») |
| Erebordle | `characters.is_archived = false`, rien d'autre | recruteur (nullable), métiers (liste vide : deux listes vides donnent « vert »), classe inconnue (`breedId` null) |
| Sortdle | icône du pack, classe active | nom, PA (null donne « Inconnu »), éléments (`[]` donne « Aucun : le sort ne frappe pas ») |
| Fragment | classes avec illustration ; boss sans filtre de zone | symboles de classe non vérifiés ; la zone n'est utilisée par **aucun** indice de Fragment |
| Avis | zone ou région, image et niveau (via `is_visible`) | famille, butin avec icône |
| Panoplie | 100 à 200, au moins **4** pièces, hors apparat, toutes les icônes | `JOIN` interne sur le type dans `pool()` mais `LEFT JOIN` dans `pieces()` : une pièce sans type échappe au contrôle et apparaît en partie |
| Chaîne d'artisan | objet actif avec icône, au moins 2 ingrédients, niveau ≤ 100 | un ingrédient sans icône est **retiré en silence** de la recette (recette fausse) au lieu d'écarter la recette |

**Chiffres réels de la base de dev** (15 décembre, en vérifiant chaque image dans le pack `2026-12-14`) :

| Jeu | Cibles aujourd'hui | Écartées par le § 1 | Raison |
|---|---|---|---|
| Dofusdle Normal (nouveau : boss seuls) | 185 boss | **24** (reste 161) | ni région ni zone |
| Dofusdle Expert | 4 618 | **3 030** (reste 1 588) | ni région ni zone : 2 351 monstres de quête sur 2 447, 641 monstres sur 1 583, 24 boss, 14 avis ; aucun archimonstre |
| Erebordle | 170 membres actifs | **170** si « sans métier = incomplet » ; **2** sinon | aucun métier renseigné en dev (`character_job` vide) ; 2 sans recruteur. Le sexe n'est renseigné pour personne : le portrait retombe sur `displaySexOf` (parité de l'id), ce n'est donc pas un champ requis |
| Sortdle | 440 sorts | **0**, ou **200** si `éléments = []` compte comme manquant | 200 sorts ne frappent pas (soins, invocations, placements) |
| Fragment | 20 classes + 185 boss | 0 classe ; **24** boss si la zone est requise, 0 sinon | ni région ni zone |
| Avis de recherche | 244 | **0** | famille et butin avec icône toujours là |
| Panoplie | 95 (≥ 4 pièces) | **0** | avec « au moins 3 pièces » (§ 1), le vivier passerait à 285 |
| Chaîne d'artisan | 2 047 recettes (niveau ≤ 100, icône du pack) | **0** recette avec une ressource sans nom ou icône | |

### 1.2 Dofusdle et Erebordle

- `TaverneVocabulary::DOFUSDLE_POOLS` : `NORMAL => [BOSS, AVIS]`, `EXPERT => tout`. Il est utilisé par `DofusdlePool`, `DofusdleRules` (refus en Normal, message « boss de donjon et monstres recherchés ») et `TaverneSearch::monsters`.
- Textes à reprendre :
  - `frontend/src/utils/taverne.js:9`, `:47-48` et `:59` ;
  - `views/taverne/DofusdleView.vue:11` et `:104` ;
  - les commentaires de `DofusdlePool`, `DofusdleRules` et `TaverneSearch` ;
  - spec 10, lignes 44, 179, 188, 301 et 327.
- `TaverneSearch::members` renvoie `{id, name}` seulement. Le test `TaverneApiTest.php:174` verrouille ce « pseudo seul ». Toutes les données utiles sont déjà dans `ErebordleRules::member()` (classe, `breedId`, sexe, `recruited_at`, recruteur). `TaverneHead` sait afficher le portrait.

### 1.3 Panoplie

- Un essai est un **id d'objet** (sonder par id est possible) ou un **nom exact normalisé**. Le front passe par `GuessInput kind="items"`, qui affiche la liste.
- `Feedback::fold` : minuscules, sans accents, `œ`/`æ`. Les tirets et apostrophes restent, les espaces ne sont pas réduits. `foldSql` est son double SQL (monstres, pseudos).
- Aucune distance d'édition dans le dépôt (ni `levenshtein`, ni `pg_trgm`) : Damerau-Levenshtein est à écrire en PHP.

### 1.4 La Chaîne d'artisan

- `boardData` envoie les 4 objets (`{id, name, image}`, sans métier ni recette), l'état des maillons, et les ressources communes **à la fin seulement** (vérifié par `ArtisanTest.php:83`).
- Un essai renvoie `right` vrai ou faux, sans `A_ONLY` / `B_ONLY` / `NONE`.
- Indices : I les métiers des 4 objets ; II les **quantités** ; III les premières lettres.
- Pas de mode Difficile : `FreeRunService::DIFFICULTIES[ARTISAN] = [NORMAL]`, et `maxLevel()` ignore son paramètre.
- Le type d'une ressource (« Laine », « Corne ») existe : `dofus_item.type_id → dofus_item_type.name`.

### 1.5 `DofusOrnament`

- C'est une animation CSS sur une bande d'images : `steps(frames)` vers `-w×frames`, en boucle **infinie**. Il n'y a ni prop `play`, ni IntersectionObserver.
- `prefers-reduced-motion` donne `animation: none`, donc la **première** image (le § 6 veut la dernière).
- Deux pièges pour `once` :
  - `forwards` avec `-w×frames` s'arrête **après** la dernière image, donc sur du vide : il faut viser `-w×(frames-1)` avec `steps(frames-1)` ;
  - les `<span>` sont indexés par `p.part` et réutilisés, il faut une `:key` pour rejouer.
- Utilisé par :
  - `StandingFigure` (profil, fiche publique `SheetTaverne`, podium des classements, secours sans WebGL) ;
  - `PedestalStage` (Apparence, « à l'essai ») ;
  - `RewardTile` ;
  - le guide de style.
- La cloche et l'accueil n'en ont pas.

### 1.6 Récompenses

`RewardView::catalog()` renvoie déjà :
- `condition` ;
- `pct` / `pctLabel` (rareté réelle) ;
- `progress {value, target}` (null pour SEASON_PODIUM, DUEL_FIRST, SIX_DOFUS, DRACONIROS, BEAT_TOP_ELO, FREE_RANK, EVENT) ;
- `hidden` / `secret`. Les cachées ont titre, condition, ornement et progression à null.

Les favoris sont dans `member_appearance.favorites` (`PUT /me/appearance/favorites`). Absents : `howTo`, `cta`, `best`. Côté front, `RewardTile` n'a aucune bulle, et le dépôt n'a **aucun composant de bulle** qui gère toucher et Échap (`Gw2ItemTooltip`, `RateMeter` et `SheetHelp` en font une partie).

### 1.7 Les classements

- **« Brut » et « pondéré » n'existent nulle part dans le code.** Le seul classement des jeux (`LadderQueries::ranking`) est la somme de `renown_entry`, ×2 compris (lignes `DAILY` et `X2`) : c'est déjà l'Ascension. La Précision est à construire.
- La vue (`LadderView`) fait 3 requêtes, sans N+1, et coupe à 50. Une ligne contient la carte (`characterId`, `pseudo`, classe, sexe, titre, ornement, skin ; `characterId` null si pseudo masqué).
- **« Ma ligne » vaut null sans point** (`HAVING sum > 0`) : la spec la veut toujours présente.
- `taverne_play` : `status` (GAGNEE, PERDUE, ABANDON, EN_COURS), `score` (**jamais** le ×2, qui ne vit que dans `renown_entry`), `difficulty` (niveau de l'énigme). Le jour et le `x2` sont sur `taverne_puzzle`. `Scoring::max()` donne 50, ou 75 en Dofusdle Expert. Une partie jamais finie passe en PERDUE à minuit.
- Données de dev : **4 parties** jouées, sur 2 jours. Impossible de régler C et le seuil sur ces données.
- Front :
  - `LaddersView` : onglets jeux, entraide, duels (bientôt), libre ; périodes jour, saison, toujours ; « Ma ligne » ; masquage du pseudo ;
  - `LadderPodium` pose déjà le skin et l'ornement **au-dessus** de la tête (`StandingFigure`, socle en fausse 3D CSS) ;
  - « ascension » sert déjà au sens des rangs de la montagne (`HomeView` « Voir mon ascension », `MemberSheet` « L'ascension ») : risque de confusion, voir § 4.
- Routeur : `/taverne/classements` (`meta.sealed`), et pas de `/classements`. La nav vient de `utils/navigation.js::navFor()`, qui sert le bureau et le mobile. Tests à jour dans `utils/__tests__/navigation.test.js`.

### 1.8 Saisons, clôture, champions

- `ParisDay::season(day)`, `previousSeason()` et `seasonBounds()` existent. `ParisDay` reçoit `ClockInterface`, et les tests figent l'heure (`ClockSensitiveTrait`, `TaverneTestCase::moveClockTo`).
- `SeasonService::close()` (le 1er, via `app:taverne:minuit`, protégé par `taverne_run` étape SEASON) donne GARG_1..3 aux 3 premiers de `top(JEUX, saison)` (points > 0). Stockage : `member_reward(user_id, reward_code, season)`, avec une clé unique sur `(user, code, saison)`.
  - **Faille d'idempotence** : rien n'empêche deux GARG_1 pour la même saison si la clôture est rejouée après un changement (un membre archivé, par exemple).
- La Renommée du mois n'est **pas** stockée. On peut la recalculer depuis `renown_entry`, mais le recalcul du podium exclut les archivés et peut donc changer après coup.
- Cloche : `RewardAnnouncer` envoie un texte générique (« Nouvelle récompense : … ») pour les GARG. Le message Discord du podium (`TaverneDigest`) ne change pas.

### 1.9 L'accueil et l'entraide

- `HomeView` appelle `GET /dashboard/home` (`DashboardController`, `new DateTimeImmutable()` et non l'horloge) et `/dashboard/activity`. La carte Taverne appelle `/taverne/today`.
- **Aucun podium et aucun cache** (ni HTTP, ni pool : `taverne.cache` ne sert qu'à la Chaîne d'artisan, et n8n ne reçoit que les webhooks Discord).
- `GET /help-requests?when=TODAY` existe : minuit à minuit, heure de Paris, statuts `OUVERTE`/`COMPLETE`, « dès que possible » exclu de fait, tri par heure.
  - **Mes demandes sont exclues** (`HelpRequestQueries.php:37`).
  - `match` est une raison en clair, null pour l'auteur.
- La carte d'une demande contient `author.characterId` (du principal) et le personnage joué.
- « Je viens » : `POST /help-requests/{id}/join {characterType, characterId, message}`.
- `/help-requests`, `/taverne/ladders`, `/characters` et `/members/` sont des **routes scellées** pendant Erebordle (`app.taverne.sealed_paths`, réponse 423). `/accueil` ne l'est pas : son tableau de bord affiche déjà un message quand il reçoit un 423.

### 1.10 Où s'affiche le portrait d'un membre (pour § 10)

**La fiche aujourd'hui.**
- Elle s'ouvre dans `RegistreView` (`sheetId`, liste filtrée pour précédent / suivant, `?fiche=` lu par un `watch`). Défauts : la clé n'est jamais retirée de l'adresse, et recliquer le même lien ne rouvre rien.
- Liens `?fiche=` existants :
  - `EntraideCanHelpView` ;
  - `MemberEditBanner` ;
  - `StepDone` ;
  - `ManageWarnings` ;
  - Discord (`RecruitmentNotifier`).
- `MemberSheet` reçoit les props `member` (de `buildMember`), `index`, `total` et `tiers` (`classicRanks(GET /ranks)`).
- Ce qu'elle lit par `inject(REGISTRE_KEY)` :
  - `MemberSheet` : `canManage`, `members` (pseudo libre), les actions `rename`, `changeClass`, `archive`, `unarchive`, `archiveMule`, `promoteMule` ;
  - `SheetMules` : `members`, `renameMule`, `changeMuleClass`, `restoreMule` ;
  - `SheetManagement` (leads seulement) : `canViewWarnings`, `canSeeGhosts`, `active`, `ghostRound`, `correctRecruitment`, `saveNotes`, `addWarning`, `ghostVote`, `ghostUnvote`.
  - Après chaque action, `registre.refresh()` recharge `GET /characters/`.

**Les droits, côté serveur.**
- `update-pseudo` et `update-class` : admin ou le membre lui-même (`canEditCharacter`).
- Recrutement, notes, archivage, réintégration et échange principal / mule : `IsGranted('ROLE_ADMIN')`.
- Mules : propriétaire ou admin.
- L'identifiant Discord n'est renvoyé qu'à `ROLE_SUPER_ADMIN` (`HelpProfileView::public`), où que la fiche s'ouvre. La spec est donc tenue par le serveur.

**Charger une fiche par id.** `GET /characters/{id}` existe (ROLE_USER, même format que la liste, notes pour les admins seulement, archivés compris), mais le front ne s'en sert pas.

**Les portraits de membre, écran par écran.** Il n'existe aucun composant commun de pseudo : chaque vue écrit `{{ pseudo }}` elle-même.

| Écran | Fichiers | `characterId` dans l'API ? |
|---|---|---|
| Classements : tableau, podium, ma ligne | `LaddersView.vue:75`, `LadderPodium.vue:5` | oui (null si pseudo masqué) |
| Taverne : classement du jour | `TaverneView.vue:113` | oui |
| Accueil : montées de rang, table ronde, recrues | `RankUpsCard.vue:13`, `HomeView.vue:149`, `FreshRecruits.vue:6` | oui |
| Accueil : veille (admins) | `GhostVoteStatus.vue:47,76` | oui, mais le portrait est dans un `RouterLink` |
| Entraide : carte | `HelpRequestCard.vue:38,43` | oui. Le lien est étiré sur toute la carte, il faudra un z-index |
| Entraide : page de la demande | `EntraideRequestView.vue:52,74,214,248` | oui (auteur, groupe, candidatures, membres qui correspondent) |
| Entraide : annuaire et « Je peux aider » | `MemberRow.vue:3`, `EntraideCanHelpView.vue:73,131` | oui ; sauf `openRequest.author` de l'annuaire (`DirectoryController.php:153`) |
| Recrutement | `Leaderboard.vue:33,43`, `RecruiterTable.vue:24`, `Watchlist.vue:12`, `WeekKpis.vue:30` | oui (`recruiterId` = id du personnage) |
| Statistiques : records | `Statistiques.vue:122` | le serveur envoie `id`, **le front le jette** |
| Statistiques : recruteurs | `BarRows.vue:22` | `id` gardé comme clé seulement, sexe perdu ; `BarRows` sert aussi aux classes |
| Veille | `GhostNomineeCard.vue:4` ; `GhostThread.vue:5` | oui ; **non** pour le fil (`author.id` est un id d'utilisateur) |
| Fiche : le recruteur | `MemberSheet.vue:122` | oui (`recruiter.id`), affiché en texte seul |
| Cloche | `NotificationBell.vue:33` | **non** : l'image est celle de la demande, le pseudo est noyé dans la phrase |
| Outils du registre (`MemberCell`) | `GhostMembers`, `ManageWarnings`, `ManageSpecialRanks`, `ArchiveFromLog` | oui, mais le portrait est souvent **dans un bouton de sélection** |
| Roue des membres, Utilisateurs | `WheelView.vue`, `ManageUsers.vue` | oui |

**Exceptions.**
- Pas de clic : l'en-tête (mon avatar), mes propres personnages (profil, parcours, choix du personnage), les formulaires (enrôlement, mule).
- Portraits de classe, jamais de clic : `ClassFrieze`, `ClassPicker`, `ClassDropdown`, statistiques par classe, `HintBar`, `WheelClassesView`.
- Erebordle (grille, réponse) : scellé pendant la partie.

**La page scellée.** Il n'y a pas de garde de routeur : `App.vue` remplace `<RouterView>` par `<SealedNotice>` si `user.sealed && route.meta.sealed`. `user.sealed` est écrit par l'intercepteur 423 et par la Taverne.

**Stores, modales et tests front.**
- Stores : Pinia (`authStore` en options, `themeStore` en setup), et des singletons de module (`useTaverneToday`).
- Modales : `RegistreDialog` (Teleport, focus piégé, Échap, focus rendu) ; `MemberSheet` refait tout cela à la main.
- Tests : vitest en environnement Node, **sans jsdom ni `@vue/test-utils`** ; 18 tests de fonctions pures.

### 1.11 À noter

Des doublons du Finder (`… 2.php`, `… 2.vue`, `… 2.js`, `… 2.png`) traînent, non suivis, dans `backend/src`, `frontend/src` et `docs/design`. Je n'y touche pas et je ne les commite pas. Tu pourras les supprimer quand tu veux.

## 2. Le plan

### 2.1 Le service d'éligibilité (étape 1)

`src/Taverne/Draw/Eligibility.php`, avec une méthode par jeu, qui renvoie la liste des champs manquants d'une cible :

| Jeu | Champs vérifiés |
|---|---|
| Dofusdle | nom, image du pack **vérifiée à l'exécution** (pas seulement `is_visible`), région, zone, niveau > 0, famille avec nom, type |
| Erebordle | non archivé, classe connue (`breedId`), rang, mois d'arrivée, recruteur ; le métier n'est pas requis (décision 2) ; mules à 0 valables |
| Sortdle | nom, icône, classe, PA non null ; « Aucun » élément est valable (décision 4) |
| Fragment | classe : nom, illustration, symbole et silhouette ; boss : nom, image, famille (voir 2.11 pour la zone) |
| Avis | image, zone, niveau, famille, au moins un butin avec icône |
| Panoplie | chaque pièce hors apparat avec icône et type (`LEFT JOIN` dans les deux requêtes) |
| Chaîne d'artisan | objet avec icône et métier ; chaque ressource avec nom et icône. Une recette incomplète est **écartée**, au lieu d'en retirer la ressource |

API du service :
- `eligibleIds(game, level): int[]`, mis en cache dans `taverne.cache`, avec la version du pack et la date de synchro dans la clé, comme `ArtisanRules` ;
- `isEligible(game, id): bool` ;
- `report(): array<game, array<raison, n>>`.

Branchements :
1. **Viviers** : chaque `candidates()` croise avec `eligibleIds`. Cela couvre le jour **et** le mode libre.
2. **Autocomplétion** : chaque méthode de `TaverneSearch` filtre en SQL. Pour les monstres, `AND id IN (:eligible)` sur l'ensemble en cache ; pour Erebordle, les conditions sont posées directement dans la requête.
3. **Essais** : chaque `resolve()` (MonsterCatalog, Avis, Fragment, Erebordle, Sortdle et sa liste de sorts dans `boardData`, Panoplie, Artisan) répond « nom inconnu » pour une cible écartée. C'est le même `TaverneError::invalid` qu'aujourd'hui, donc aucun essai n'est compté.
4. **Énigmes déjà tirées** : elles restent jouables. Le résolveur accepte toujours la **réponse** de l'énigme en cours, même si elle est devenue incomplète.

**Le journal.**
- `TaverneNight::run` ajoute au rapport « cibles écartées » par jeu et par raison. La sortie de `app:taverne:nuit` les affiche.
- Pas de migration (`taverne_run` reste un simple verrou).

**Les fiches à compléter (table ronde).**
- Je propose un nouvel outil « Fiches à compléter pour Erebordle » dans les **Outils du registre** (lot 05, `components/registre/tools/`), à côté de la veille et des avertissements. Chaque ligne donne le portrait (qui ouvre la fiche), le pseudo et le champ manquant.
- Route `GET /registre/erebordle-incomplete`, `IsGranted('ROLE_ADMIN')` (comme les autres outils), ajoutée aux `sealed_paths`.
- Compléter la fiche (recruteur, métiers) remet le membre dans le jeu au prochain tirage : la liste se recalcule à chaque appel, sans cache.

### 2.2 Dofusdle (étape 1)

- `DOFUSDLE_POOLS[NORMAL] = [BOSS]`. L'Expert ne change pas.
- Le message de refus en Normal devient « En Normal, seuls les boss de donjon comptent ».
- Les textes listés en 1.2 deviennent « Normal : les boss de donjon » et « Expert : tout le bestiaire, archimonstres compris, points ×1,5 ».

### 2.3 Les suggestions d'Erebordle (étape 1)

- `TaverneSearch::members` renvoie `{id, name, breedId, sex, className, arrival: "mars 2024", recruiter: "Kaelith"}`, et rien d'autre (vérifié par un test).
- `className` vient de `dofus_breed.name` ; `arrival` est en mois long, via `ParisDay` et le libellé de `ErebordleRules`.
- `GuessInput` a un gabarit d'option pour `members` : `TaverneHead` rond, pseudo en gras, classe dessous ; à droite, « Arrivée : … » et « Recruteur : … ».
- Le commentaire du 14 décembre et le test `TaverneApiTest.php:174` sont réécrits.

### 2.4 Panoplie, le rapprochement (étape 1)

**La forme normalisée.** `Feedback::fold` reçoit une variante `loose()` : en plus de ce que fait `fold`, les apostrophes et les tirets deviennent des espaces, les espaces multiples sont réduits et les bords retirés. `foldSql` reste tel quel (monstres et pseudos ne changent pas).

**Le nouveau service `Game/ItemMatcher.php`.**
- Il garde en cache la liste `[id, nom normalisé, setId]` des objets du vivier des pièces (panoplie active, hors apparat), une seule fois par synchro.
- Algorithme :
  1. égalité exacte avec une pièce de la panoplie du jour, puis avec un objet du vivier ;
  2. sinon, distance de Damerau-Levenshtein (version « optimal string alignment », écrite en PHP) entre la saisie et chaque nom. Seuil selon la longueur de la saisie normalisée : ≤ 8 caractères → 1, ≤ 16 → 2, au-delà → 3. Les noms dont la longueur diffère de plus que le seuil sont écartés d'avance, ce qui tient la recherche en quelques millisecondes ;
  3. à distance égale, les pièces de la panoplie passent devant ; si deux objets **différents** (noms normalisés différents) restent à égalité, c'est « ambigu ».

**Le résultat.**
- Une pièce de la panoplie est trouvée (son vrai nom s'affiche).
- Un autre objet est un essai raté (« Coiffe du Tofu : pas dans la panoplie »).
- Un cas ambigu donne « Plusieurs objets ressemblent à « … » : précise » ; aucun objet ne donne « Aucun objet ne ressemble à « … » ». Ces deux réponses ne comptent **aucun essai** (`TaverneError::invalid`, avec rollback).

**Ce qui change dans l'essai.**
- Panoplie **n'accepte plus d'id**, seulement du texte : on ne peut plus sonder par id.
- Nouvelle limite `taverne_probe`, 10 essais par minute en fenêtre glissante. Elle n'est consommée que par les réponses « aucun objet » et « ambigu », en plus des limites actuelles.
- Le serveur ne renvoie jamais de liste.

**Côté écran.** `PanoplieView` et le mode libre remplacent `GuessInput` par un champ texte et « Proposer ». `items` reste pour les autres usages.

### 2.5 La Chaîne d'artisan (étape 2)

**Ce que reçoit le navigateur.** `boardData` envoie :
- les 4 objets avec leur métier ;
- pour le maillon en cours, **les deux recettes**. Pour chaque ressource : soit `{id, name, image, qty}`, soit `{hidden: true, qty, slot}`.

Une ressource est **masquée** si elle est commune aux deux recettes et pas encore trouvée ; une ressource trouvée à un maillon précédent reste visible. En Difficile, tout est masqué, quantités visibles. Les maillons fermés montrent la ressource trouvée.

**Le retour d'un essai** contient `where` : `BOTH` (maillon fermé), `A_ONLY`, `B_ONLY` ou `NONE`. Il est calculé sur le maillon en cours, et `GuessList` l'affiche (« dans la recette de A seulement »). Couleurs : `--er-guess-good`, or, or, `--er-guess-bad`, toujours avec ✓ ou ×.

**Les indices** (après 4, 8 et 12 essais ratés) : I les métiers des deux objets du maillon ; II le **type** de la ressource commune (`dofus_item_type.name`) ; III sa première lettre. Les libellés de `utils/taverne.js:105` deviennent Métiers, Type, Première lettre.

> La maquette `retours-chaine-artisan.jpg` montre en indice II « la famille de monstres qui la donne » : je suis la spec, qui dit « le type ».

**Le mode Difficile** : `FreeRunService::DIFFICULTIES[ARTISAN] = [NORMAL, DIFFICILE]` et `utils/taverne.js`.

**Côté écran.** La règle en 3 points est repliable (état gardé en `localStorage`, dans un try/catch). La chaîne et les deux recettes côte à côte sont refaites dans `ArtisanChain.vue`.

**Anti-triche.** Un test parcourt chaque réponse (jour, libre, essai, indice) et vérifie qu'aucun id, nom ni icône d'une ressource masquée n'y figure.

### 2.6 `DofusOrnament`, la propriété `play` (étape 3)

- `play: 'once' | 'loop' | 'none'`, `once` par défaut.
- En `once`, un IntersectionObserver lance l'animation à l'entrée dans l'écran. Elle tourne avec `steps(frames-1)` vers `-w×(frames-1)`, une seule fois, puis reste sur la dernière image (`forwards`).
- Avec `prefers-reduced-motion`, l'ornement est figé sur la **dernière** image, sans animation.
- Apparence : `PedestalStage` passe `:key="essai"`, ce qui rejoue l'animation à chaque essai.
- `loop` ne sert qu'au guide de style.
- La logique de l'image finale et de la durée va dans `utils/ornaments.js`, testée par vitest.

### 2.7 Les récompenses (étape 3)

**`RewardView::catalog()` ajoute, pour chaque récompense non obtenue :**
- `howTo` : une phrase par série, à côté de `RewardCatalog`. Par exemple « Atteindre 8 000 de Renommée des jeux (cumulée, jamais remise à zéro) ».
- `progress {have, need}` : il remplace `{value, target}`, que seul le front utilise.
- `rarityPct` : alias de `pct`.
- `cta {label, to}` : table par série (« Jouer le Dofusdle Expert » → `/taverne/dofusdle?niveau=expert`, « Aller à la Taverne », « Voir l'entraide »…).
- `best`, seulement pour les séries de jeu. Une requête sur `taverne_play` pour le membre : moins d'essais, puis date.
- Pour les récompenses cachées, la condition reste null et `howTo` vaut « Un haut fait de la Taverne : il se révèle quand tu l'obtiens. ».

**Côté écran.**
- Nouveau composant `components/royaume/InfoBubble.vue` : un vrai bouton, la bulle `role="tooltip"`, `aria-describedby`. Il s'ouvre au survol, au focus et au toucher ; un deuxième toucher ou Échap le ferme. Sa logique est dans un composable testé.
- `RewardTile` s'en sert pour la bulle « 🔒 À débloquer » (condition, jauge, « obtenu par x % de la guilde »).
- La prévisualisation de l'Apparence montre « Comment le débloquer », le bouton `cta` et l'étoile « Suivre ».

### 2.8 La page Classements (étape 4)

**Routes et navigation.**
- `/classements` (`LaddersView`, `meta.sealed`). `/taverne/classements` redirige en gardant la query.
- Dans `navFor()`, l'entrée `{ key: 'ladders', label: 'Classements', to: '/classements' }` se place juste après La Taverne : le bureau et le mobile en profitent tous les deux. Les tests de navigation sont mis à jour.
- Onglets : Les jeux, L'entraide, Duels (bientôt), **Records** (records du mode libre et Panthéon).
- Les deux cartes Ascension et Précision se choisissent par `?classement=ascension|precision`.

**L'API.** Je garde la route existante, `GET /taverne/ladders/jeux?period=&mode=ascension|precision`. Elle est déjà scellée, ce qui évite d'ajouter une route à `sealed_paths`.
- Chaque ligne : `rank`, `otherRank`, `renown`, `played`, `found`, `points`, `pointsMax`, `precision`, `ranked`, `crown`, et la carte.
- Plus le podium et `me`, **toujours présent**, même sans point.

**La requête de la Précision** : une seule requête SQL, avec des CTE.
1. `renown` = Σ `renown_entry.points` (JEUX, période) par membre.
2. `plays` = sur `taverne_play p JOIN taverne_puzzle z`, avec `mode = 'DAILY'`, `status IN (GAGNEE, PERDUE, ABANDON)` et `z.day` dans la période. On y calcule :
   - E = `count(*)` ;
   - T = `count(*) FILTER (status = 'GAGNEE')` ;
   - P = `sum(score)`, sans ×2 puisque `score` ne le contient jamais ;
   - Pmax = `sum(CASE game = 'DOFUSDLE' AND difficulty = 'EXPERT' THEN 75 ELSE 50 END)`.
3. Les totaux de la guilde par fenêtre : m = ΣP ÷ ΣPmax et a = ΣPmax ÷ ΣE.
4. Précision = (P + C·m·a) ÷ (Pmax + C·a), et `ranked` = E ≥ `precision_min`.
5. Deux `rank() OVER (...)` donnent le rang dans chaque classement, donc `otherRank` sort de la même requête.

Les membres actifs seulement. C et le seuil sont des paramètres `app.taverne.precision_prior` et `app.taverne.precision_min`. Au total : 1 requête de classement, 1 de cartes (`AppearanceService::cards`) et 1 lecture des couronnes en cache. Sur Aujourd'hui, `precision` vaut null et la carte est grisée.

**Côté écran.**
- Les libellés (surtitres, titres, phrases, bulles, colonnes, définitions) sont dans un seul fichier, `utils/ladders.js`, partagé avec l'accueil.
- Sous chaque rang, la place dans l'autre classement est écrite en clair (« 8ᵉ en Ascension », « non classé en Précision »), avec la phrase entière en infobulle.
- Les lignes non classées sont grisées en bas, avec « 6 / 10 ».
- Le podium garde `LadderPodium` (skin, ornement au-dessus de la tête en `play="once"`, valeur).
- Colonne de droite : Deux classements, Les champions du mois (compte à rebours depuis `season.endsAt` fourni par le serveur), **Mon classement**, masquage du pseudo.

**Les tests.**
- Un jeu de données calculé à la main : lissage, seuil, ×2 exclu, Expert sur 75, `otherRank`.
- Un test vitest qui lit `src/` et refuse « brut » et « pondéré » dans les vues de la Taverne, des classements et de l'accueil. Le « Prix instantané brut » de GW2 est hors sujet et exclu nommément.

### 2.9 L'accueil (étape 5)

**Les sorties du jour.**
- Je réutilise `GET /help-requests?when=TODAY`, avec un nouveau paramètre `includeMine=1` qui lève l'exclusion de l'auteur. Ce sont les mêmes cartes, le même `match`, et la route est déjà scellée.
- Le serveur ajoute `when.evening` (heure de Paris ≥ 18 h), pour que le filtre « Ce soir » ne dépende pas du fuseau du navigateur.
- « Je viens » ouvre la page de la demande, où l'on choisit son personnage (décision 3).
- Nouveau composant `components/home/TodayOutings.vue`.

**Le podium du mois.**
- Route `GET /taverne/ladders/podium`, sous `/taverne/ladders`, donc **scellée** comme le reste : pendant une partie d'Erebordle, le bloc montre le message de scellé, puisque le podium montrerait des membres. Elle renvoie `{ season, ascension: {season, top3}, precision: {season, top3}, me: {ascension, precision}, champions: {season, top3} }`.
- La saison vient de `ParisDay::season($paris->today())`.
- Chaque classement bascule seul sur `previousSeason()` tant qu'il n'a pas 3 classés ; dans ce cas, `champions` est vide (la ligne est masquée).
- Cache : `taverne.cache`, clé `podium:{saison}`, 5 minutes ; les données « moi » sont calculées à part, sans cache.
- Le front recharge le podium sur `visibilitychange` quand l'onglet redevient visible ; si `season` a changé, tout est redessiné. Le navigateur n'envoie aucune date.

**Le composant `components/home/MonthPodium.vue`.**
- Fausse 3D : on réutilise le socle CSS de `StandingFigure`, plus un halo, des braises et une respiration en CSS. Pas de canvas.
- Le défilement est dans un composable pur, `usePodiumCycle` : 10 s par classement, fondu de 0,6 s, barre de temps restant. Il se met en pause au survol, au focus et au bouton « ⏸ Pause / ▶ Faire défiler », et s'arrête après un choix. Rien ne bouge avec `prefers-reduced-motion` ou un onglet caché. Il est testé par vitest avec de faux minuteurs.
- Accessibilité : une `region`, `aria-live="off"` pendant le défilement, `polite` après un choix.
- Les deux blocs se placent après le haut de page, avant les messages, côte à côte au-dessus de 1024 px.

**Les tests.** Horloge figée au 30 novembre 22 h 59 UTC (23 h 59 à Paris) → novembre ; au 30 novembre 23 h 01 UTC (1er décembre 0 h 01) → décembre ; le 1er, sans 3 classés, le podium de novembre ; les deux classements basculent chacun de leur côté ; la clé du cache change.

### 2.10 L'ouvreur de fiche commun (étape 6)

**Le store `stores/memberSheetStore.js`** (Pinia, en setup) :
- `open(characterId, { list, trigger })`, `close()`, `step(±1)` ;
- il retient l'élément qui a ouvert la fiche, pour lui rendre le focus ;
- il pose `?fiche=<id>` dans l'adresse sans changer de page (`router.replace`) et le **retire** à la fermeture.

**L'hôte `components/registre/MemberSheetHost.vue`**, monté une fois dans `App.vue`.
- Il lit `?fiche=` sur n'importe quelle page. Les liens `/membres?fiche=` existants continuent de marcher.
- Si `user.sealed` est vrai, il affiche le message de scellé et n'appelle rien.
- Sinon, il charge `GET /characters/{id}`, puis `buildMember`. `tiers` vient de `GET /ranks`, chargé une fois.
- Il fournit `REGISTRE_KEY` :
  - **Dans le registre** : `RegistreView` inscrit son propre contexte dans le store (ses actions, `members`, `active`, `ghostRound`, la liste filtrée pour précédent / suivant). Son `sheetId` local disparaît, et rien ne se perd.
  - **Ailleurs** : l'hôte calcule `canManage`, `canViewWarnings` et `canSeeGhosts` depuis `authStore`, et prend les actions de `useRegistreActions` avec un `refresh` qui recharge la fiche. `members`, `active` et `ghostRound` ne sont chargés que pour les leads, et seulement à l'ouverture du bloc de gestion.
- Le contrôle des droits reste celui du serveur, sans changement.
- Un membre archivé s'ouvre si l'API le rend ; sinon, rien (pas d'erreur).

**Le composant `components/royaume/MemberPortrait.vue`.**
- C'est un `<button>` avec `aria-label="Voir la fiche de …"`, un anneau doré au survol et au focus, et les props `characterId`, `src` ou `breedId`/`sex`/`cls`, `pseudo`, `size` et `list`.
- Sans `characterId` (pseudo masqué), il affiche une simple image.

**Écrans branchés** (liste de 1.10) :
- classements : tableau, podium, ma ligne ;
- Taverne : classement du jour ;
- accueil : podium, champions, sorties, montées de rang, table ronde, recrues, veille ;
- entraide : carte, page de la demande (×4), annuaire, « Je peux aider » ×2 ;
- recrutement : Leaderboard, RecruiterTable, Watchlist, WeekKpis ;
- statistiques : records et recruteurs ;
- veille : nominé et fil ;
- fiche : le recruteur.

**Données ajoutées aux API.**
- `characterId` pour le fil de la veille (`GhostBoard`), l'auteur de la demande ouverte de l'annuaire (`DirectoryController`), et l'id et le sexe des recruteurs des statistiques.
- Côté front, les records des statistiques gardent leur `id`.

**Exceptions.**
- Pas de clic :
  - l'en-tête et mes propres personnages ;
  - les formulaires ;
  - les portraits de classe ;
  - les pages scellées.
- Je propose de ne **pas** brancher :
  - les outils du registre où le portrait est déjà dans un bouton de sélection : un bouton dans un bouton est invalide ;
  - la roue des membres (un jeu) ;
  - Utilisateurs (outil des propriétaires) ;
  - la cloche, qui n'a pas de portrait de membre.

**Les tests.**
- J'ajoute `jsdom` et `@vue/test-utils` en dépendances de dev, pour tester clic, Entrée, Échap et retour du focus sur `MemberPortrait` et l'hôte.
- Côté serveur : un simple membre ne voit ni notes ni identifiant Discord par `GET /characters/{id}`, et ses appels de gestion sont refusés.

### 2.11 Les champions du mois (étape 7)

**La table `season_champion`** : `season`, `rank`, `user_id` et `character_id` (en `ON DELETE SET NULL`, pour garder l'archive), `renown` figée, `closed_at`. Clé primaire `(season, rank)`. Elle est créée par une migration Doctrine qui reprend aussi les saisons déjà closes, depuis les GARG et `renown_entry`.

**`SeasonService::close()`.**
- Il écrit d'abord les champions (`ON CONFLICT DO NOTHING`), puis ne donne GARG qu'aux lignes réellement insérées : une clôture rejouée ne double rien.
- La cloche envoie le texte du § 11 aux trois champions seulement ; `RewardAnnouncer` saute leurs GARG pour ne pas sonner deux fois.

**`ChampionService`.**
- `crowns()` renvoie, pour la saison précédente selon `ParisDay`, la table `characterId → {rank, season}`. Elle est en cache dans `taverne.cache` avec la saison dans la clé.
- Un décorateur ajoute `crown` aux réponses qui renvoient un membre : `formatCharacter` (registre et fiche), `LadderView`, `HelpRequestView`, `DirectoryQueries`, `RecruitmentQueries`, `HomeDashboardQueries` et le podium.
- C'est une seule lecture par réponse, donc pas de N+1.

**Côté écran.**
- Il n'existe aucun composant de pseudo commun. Je crée donc `<MemberName :pseudo :crown>` (le pseudo, plus `<ChampionCrown :rank :season>` à droite) et je le pose aux endroits listés en 1.10.
- La couronne fait 18 à 20 px, en `--er-medal-*`, avec le rang gravé. Au survol, au focus et en `aria-label` : « Couronne de novembre : 1ʳᵉ place de l'Ascension ».
- La plaque gravée du podium (`DofusOrnament`) garde le pseudo seul, et la couronne se pose à côté de la valeur.

**Palmarès, Panthéon, accueil.**
- **Palmarès** : `RewardView::memberTab` ajoute `palmares`, et `SheetTaverne` l'affiche (« Championne de novembre 2026 » ou « 3ᵉ de septembre 2026 », accordé selon le sexe affiché).
- **Panthéon** : `GET /taverne/ladders/pantheon`, dans l'onglet Records. Le mois en cours y est en pointillés, puis vient une ligne par saison close, avec le plus couronné et le nombre de champions différents.
- **Accueil** : la ligne « Champions de novembre » sous le podium.

**Le reste de l'étape.** Les tests avec horloge figée, la roadmap et les mises à jour de la spec 10.

### 2.12 Les choix que je fais par défaut (dis-moi si tu n'es pas d'accord)

- **Panoplie : je garde « au moins 4 pièces »** pour le tirage (95 panoplies). Le « au moins 3 » du § 1 décrit la complétude ; l'appliquer au tirage triplerait le vivier (285), avec des panoplies de 3 pièces bien plus faciles.
- **Fragment : la zone n'est pas requise**, car aucun indice de Fragment ne l'utilise. L'exiger écarterait 24 boss pour rien.
- **Les routes nouvelles** (podium, Panthéon) vivent sous `/taverne/ladders/…`, donc scellées pendant Erebordle.
- **La table `season_champion`** plutôt que les seules récompenses GARG (Renommée figée, idempotence par rang).
- **Dépendances de dev** : `jsdom` et `@vue/test-utils`, pour les tests de composants. Les captures se feront avec le navigateur intégré.

## 3. Les risques

1. ~~**Erebordle vide** si « sans métier = incomplet »~~ : levé par la décision 2 (le métier n'est pas requis).
2. **Dofusdle Expert perd 66 % de ses cibles** (3 030 sur 4 618, surtout les monstres de quête sans zone). Le jeu reste riche (1 588), mais les monstres de quête deviennent rares.
3. **Les tests du backend** : les helpers (`makeCharacter` sans recruteur ni métier, `monster()` sans famille ni zone) et le pack de test (une seule image de monstre) sont « incomplets » au sens du § 1. Je les enrichis à l'étape 1, et beaucoup d'assertions bougent (`DrawTest`, `TaverneApiTest`, `PanoplieTest`, `ArtisanTest`, `CommandsTest`).
4. **Vocabulaire** : « l'ascension » désigne déjà la montée des rangs (accueil, fiche). Je garde l'Ascension des jeux comme la spec la nomme, toujours avec sa majuscule et dans le contexte des classements.
5. **La Précision n'a pas de vraies données en dev** (4 parties). Les valeurs de C et du seuil se règlent par paramètre, sans redéployer le code.
6. **L'accueil pendant une partie d'Erebordle** : les sorties du jour et le podium sont scellés (ils montrent des membres) et affichent le message habituel.
7. **Coût du rapprochement de Panoplie** : on évite de calculer la distance sur toute la liste grâce au tri par longueur et au cache ; à mesurer à l'étape 1.
8. **Écarts de la maquette** : l'indice II de la Chaîne d'artisan (je suis la spec) ; la spec cite `retours-accueil-podium-pondere.jpg`, le fichier s'appelle `…-precision.jpg`.

## 4. Les questions

1. Précision : seuil de 10 énigmes et lissage C = 10 ?
2. Erebordle : un membre sans métier renseigné est-il incomplet ?
3. Accueil : « Je viens » ouvre la demande, ou inscrit directement le principal ?
4. Sortdle : un sort sans élément est-il incomplet ?

## 5. Les décisions (Damien, 15 décembre 2026)

1. **Précision : les deux**, seuil de 10 énigmes **et** lissage C = 10, comme la spec, en paramètres (`app.taverne.precision_min`, `app.taverne.precision_prior`). La bulle « ? » garde son texte.
2. **Erebordle : le métier n'est pas requis.** Un membre sans métier reste dans le jeu ; l'indice des métiers affiche « Aucun » (il ne compare plus deux listes vides comme « identiques » : « Aucun » contre « Aucun » est vert, « Aucun » contre une liste est rouge). Ne sortent que les membres sans recruteur (2 en dev). Le risque 1 tombe.
3. **« Je viens » ouvre la page de la demande**, où l'on choisit son personnage.
4. **Sortdle : « Aucun » élément est une vraie valeur.** Seuls un nom ou des PA manquants écartent un sort (0 en dev).

Les choix par défaut de 2.12 (Panoplie à 4 pièces, Fragment sans zone, routes sous `/taverne/ladders`, table `season_champion`, `jsdom` et `@vue/test-utils` en dépendances de dev) restent à confirmer avec la validation du plan.
