# Lot 01 : nouvelle page d'accueil (thème « Royaume » et montagne 3D)

> Roadmap : lots 1.1 à 1.3 (socle visuel) et 2.1 (accueil). Design : `docs/design/`. Maquette : `docs/design/maquettes/accueil.png` et `accueil-montagne-3d.maquette.html`.

## Objectif

Restyler la page d'accueil (`/home`, `HomeView.vue`) selon la maquette validée et y ajouter la montagne 3D, **en gardant tout ce qu'elle affiche aujourd'hui** et en s'appuyant sur l'endpoint existant `GET /dashboard/home`. On en profite pour poser le socle visuel (tokens, polices, composants de base) qui servira aux pages suivantes.

## État actuel (audit du 7 décembre 2026, commit `c19cbf5`)

> À revérifier rapidement à l'étape 0 : le code a pu bouger depuis.

### Front

- `frontend/src/views/HomeView.vue` (764 lignes) et les composants de `components/home/` :
  - `RankProgressCard`, `StatCounter`, `PeopleDots`, `FlowCard`, `MonthlyFlowChart`, `ActivityFeed`, `FeedList`, `RankUpsCard`, `GhostVoteStatus`, `DashCard`.
- Service `services/dashboardApi.js` :
  - `fetchHomeDashboard()` appelle `GET /dashboard/home` ;
  - `fetchActivity(kind, offset, limit)` appelle `GET /dashboard/activity`.
- **Thème** :
  - variables CSS `--bg`, `--bg-muted`, `--card`, `--border`, `--text`, `--text-muted`, `--primary`, `--accent`, `--link`, `--ring`, `--success`, `--warning`, `--error` et leurs `-rgb`, définies dans `index.css` (clair et sombre) ;
  - appliquées et personnalisables par `stores/themeStore.js` (palettes `light` et `dark`, couleurs personnalisées via `/theme-customizer`) ;
  - exposées à Tailwind en `theme-*` (`tailwind.config.js`).
  - Le thème par défaut est le **clair**, ou celui du système.
- **Police** : Plus Jakarta Sans (Google Fonts, `index.html`), plus des titres en `font-serif` système.
- **En-tête** : `components/NavigationBar.vue` (834 lignes). Il gère la navigation filtrée par rôle, dont la section privée GW2 réservée à `ROLE_DAMS`, le menu des roues, `ThemeToggle` et les notifications.
- **Insignes de rang** : `utils/rankTiers.js` et `RankBadge.vue`, avec une icône par rang : néophyte = pousse, explorateur = jumelles, sentinelle = hallebarde, gardien = bouclier, vétéran = épée, seigneur = sceptre, héro = épées croisées, légende = étoile.
- **Portraits de classe** : `assets/icon_classe/*.avif`.
- **Page Membres** : `views/PrintMembers.vue`. Elle a un filtre de rang (`filterRank`, sur le **rang enregistré** `member.rank.name`), mais **aucun paramètre d'URL**.
- **Tests front** : aucun outillage (pas de Vitest).

### Back

- `DashboardController::home` (`#[IsGranted('ROLE_USER')]`) renvoie :
  - `counters` : actifs, archivés, recrutés par moi, flux sur 30 jours, départs sans date ;
  - `retention61`, `mySeniority`, `monthly`, `classes`, `upcomingPromotions` (7 jours) ;
  - `myProgress` : `seniorityDays`, `seniorityRank`, `nextRank.daysLeft` et `date`, `progressPercent`, `storedRank`, `storedRankIsSpecial` ;
  - `movements` et `recentPromotions` (fils d'activité) ;
  - `admin`, **seulement pour `ROLE_ADMIN` et plus** : `ghost` (vote fantômes) et `freshRecruits`.
- `Dashboard/HomeDashboardQueries.php` contient des requêtes SQL agrégées, avec la constante `CLASSIC_RANK = 'lead = false AND required_days IS NOT NULL'`. Il a aussi une méthode `anniversaries()` qui n'est pas encore utilisée.
- **Rangs** : l'entité `Ranks` a `name`, `requiredDays` (null pour les rangs spéciaux), `description`, `lead`, `recruiter` et `needUpdate`. `GET /ranks` les liste. Les rangs de fonction sont gérés par `SpecialRankController` (`ROLE_OWNERS`).
- **Personnages** : l'entité `Characters` a `recruitedAt`, `isArchived`, `archivedAt` (nullable), `rank` (le rang enregistré, qui peut être un rang de fonction) et `recruiter`.
- **Journal** : l'entité `GuildEvent` journalise départs, retours, changements de rang, mules et changements de personnage principal. Les arrivées et les montées d'ancienneté se **déduisent** de `recruited_at` et de `ranks.required_days`, qui sont la source de vérité.
- **Tests** : `tests/Controller/DashboardControllerTest.php` et `tests/Dashboard/HomeDashboardQueriesTest.php` existent : les étendre.
- ⚠️ La base contient des **tables non mappées avec des données** (`events`, `event_participants`, `skin_submissions`, `skin_votes`) : ne jamais lancer `doctrine:schema:update --force` (voir le `Makefile`).

## Décisions de l'étape 0 (7 décembre 2026)

1. **Thème** : « royaume » par défaut pour qui n'a pas enregistré de choix ; clair et sombre restent proposés. **La personnalisation des couleurs (`/theme-customizer`) est retirée**, avec ses liens.
2. **Polices** : Cinzel et Alegreya Sans sur tout le site dès ce lot (auto-hébergées).
3. **`/styleguide`** : réservé à `ROLE_OWNERS`.
4. **3D** : Three.js ; au plus une scène 3D par page (la montagne sur l'accueil). Réduction des animations : 3D figée. Sans WebGL : image fixe.
5. **Vitest** : ajouté pour les calculs front (ancienneté, statuts des paliers).
6. **Ordre du Conseil** : Vieux roi, Main du roi, Conseiller, Enroleur, Troubadour ; les rangs inconnus ensuite (`lead`, puis `recruiter`, puis par nom).
7. **Registre** : les liens vers `/membres` sont affichés à tous les membres. **Un simple membre ne doit faire aucun acte de gestion ni voir les avertissements et les votes fantômes**, vérifié côté serveur.
8. **Cette semaine** : on suit la spec (Mouvements, Montées de rang, Conseil). L'entraide viendra dans un second temps (carte « bientôt » en attendant).

## Qui voit quoi

- La page est accessible à tous les membres connectés (`ROLE_USER`), comme aujourd'hui.
- **Les blocs de gestion restent réservés aux `ROLE_ADMIN` et plus, et c'est le serveur qui en décide** (clé `admin`), comme aujourd'hui : vote fantômes et recrues récentes. Aucune autre donnée de modération (avertissements, blacklist) n'est ajoutée.
- Les liens d'outils gardent leurs conditions actuelles (par exemple Avertissements pour `ROLE_SUPER_ADMIN` et `ROLE_OWNERS`).

## Correspondance « bloc actuel → nouvelle page »

C'est une proposition, **à confirmer à l'étape 0**. Rien ne disparaît.

| Bloc actuel | Place dans la nouvelle page |
|---|---|
| Bienvenue avec pseudo, classe · rang et portrait de classe | **Héros** : titre personnalisé ; le portrait de classe et « classe · rang » à côté du sur-titre ou du titre |
| `RankProgressCard` (`myProgress`) | **Héros** : phrase de progression, `ProgressBar` (`progressPercent`) et `RankList`, plus la **montagne** |
| `StatCounter` Membres (avec l'évolution sur 30 jours) | **« La guilde ce mois-ci »** |
| `StatCounter` Rétention à 2 mois, avec `PeopleDots` | **« La guilde ce mois-ci »** (garder `PeopleDots`) |
| `StatCounter` « Recrutés par vous » ou « Votre ancienneté » | **« La guilde ce mois-ci »**, même règle d'affichage |
| `FlowCard` et `MonthlyFlowChart` | **« La guilde ce mois-ci »** : carte large, graphique restylé (couleurs du thème) |
| `ActivityFeed` « Entrées & sorties » (paginé) | **Carte « Les mouvements »** de « Cette semaine au royaume » : les 5 derniers, puis « Tout voir », qui ouvre le fil complet paginé (même composant, restylé) |
| `RankUpsCard` : montées à venir (7 jours) et récentes | **Carte « Montées de rang »** de « Cette semaine au royaume » |
| `RankUpsCard` : recrues récentes (admin) | **« Espace de gestion »**, en bas, réservé aux admins |
| `GhostVoteStatus` (admin) | **« Espace de gestion »** |
| Outils : roues, Membres, Blacklist, Avertissements, Statistiques (et Personnaliser le thème, **retiré**) | **Section « Outils »** en bas, en tuiles `FramePanel`, avec les mêmes conditions de rôle |

## Contenu, de haut en bas

### 1. Héros « Ascension »

**Colonne gauche**
- Sur-titre : « GUILDE DOFUS · DEPUIS 2019 ».
- Titre : « La montagne t'attend, {pseudo}. »
- Ligne « {Classe} · {rang enregistré} », avec le portrait de classe.
- Phrase de progression, à partir de `myProgress` :
  - « Tu tiens le palier **{seniorityRank.name}** : encore {nextRank.daysLeft} jours avant {nextRank.name}. » ;
  - au rang Légende : « Tu as atteint le sommet : Légende. »
- Une `ProgressBar`.
- `RankList` (les 8 rangs d'ancienneté), avec le rang du membre marqué « · toi ».
- Boutons « Voir mon ascension » (vers `/profil`) et « Ouvrir le registre » (vers `/membres`).

**Colonne droite** : `Mountain3D` (voir `docs/design/montagne-3d.md`), avec `currentRank` égal à l'index de `seniorityRank`.

**Cas particuliers**
- **Pas de personnage relié** (`myProgress = null`) :
  - titre « Bienvenue au royaume, {username}. » ;
  - `currentRank = -1` ;
  - appel à l'action « Relie ton personnage » vers `/profil`.
- **Rang de fonction** (`storedRankIsSpecial`) : la montagne montre le **rang d'ancienneté** (`seniorityRank`). Le rang de fonction s'affiche dans la ligne « classe · rang ».

### 2. « Cette semaine au royaume » (3 `WeekCard`)

1. **Les mouvements** : `movements`, les 5 derniers, puis « Tout voir » (pagination existante via `/dashboard/activity?kind=movements`).
2. **Montées de rang** : `upcomingPromotions` (« cette semaine ») et `recentPromotions` (les dernières).
3. **Le Conseil** : nouvelle donnée `council` (voir la section API).

### 3. L'escalier des rangs (`RankStaircase`)

Les 8 marches en fausse 3D. Sous chaque marche : le nom, la condition (depuis `requiredDays` : 1 jour, 14 jours, 2 mois…) et `memberCount`. La marche du membre est dorée, avec un repère flottant.

### 4. « La guilde ce mois-ci »

Les compteurs existants (Membres, Rétention avec `PeopleDots`, Recrutés par vous ou Votre ancienneté), plus `FlowCard` et le graphique mensuel. Tout est restylé avec `StatFigure`, `FramePanel` et les couleurs du thème.

### 5. Bientôt

Deux `ComingSoonCard` compactes :
- **Événements** : « Bientôt : les événements de guilde, avec inscription en un clic. En attendant, tout se passe dans le salon #évènements. » ;
- **Entraide** : « Bientôt : l'annuaire d'entraide. »

### 6. Espace de gestion (admins seulement, si `admin` est présent)

`GhostVoteStatus` et les recrues récentes, restylés au **style outil** (sobre, sans animation).

### 7. Outils

Les tuiles des roues et des outils de gestion, avec les mêmes conditions qu'aujourd'hui (deux versions : admin et membre). Le lien vers la personnalisation du thème disparaît avec elle.

## API : étendre `GET /dashboard/home` (pas de nouvel endpoint)

Ajouter dans `DashboardController::home`, via `HomeDashboardQueries`, deux clés :

```json
"ranksLadder": [
  { "id": 4, "name": "Gardien", "requiredDays": 122, "description": "…",
    "memberCount": 24, "sample": ["Pseudo1", "Pseudo2", "Pseudo3"] }
],
"council": [
  { "rank": "Vieux roi", "lead": true, "recruiter": false,
    "members": [{ "characterId": 12, "pseudo": "…", "class": "iop" }] }
]
```

### `ranksLadder`

- Il contient les rangs `CLASSIC_RANK`, triés par `required_days`.
- `memberCount` : les personnages **principaux actifs** (non archivés, pas les mules) dont le **rang d'ancienneté calculé** (`recruited_at` et `required_days`, même logique que `myProgress`) est ce rang. Les membres qui ont un rang de fonction sont comptés à leur rang d'ancienneté, sinon le décompte serait faux.
- `sample` : 3 pseudos, **les plus anciens dans ce rang** (proposition : à confirmer).
- **Une seule requête SQL**, sans N+1.
- La condition longue affichée dans la visite vient de `description` si elle est pertinente, sinon d'un texte généré (« Après 4 mois dans la guilde. »).

### `council`

- Il contient les personnages actifs dont le **rang enregistré** est un rang `lead` (Vieux roi, Main du roi, Conseiller). Enrôleur et Troubadour ne siègent pas à la table ronde (décision du 8 décembre 2026).
- Les rangs sont groupés dans cet ordre : Vieux roi, Main du roi, Conseiller, puis les autres rangs `lead` par nom.
- Aucune donnée sensible.

### Tests (PHPUnit)

Étendre `DashboardControllerTest` et `HomeDashboardQueriesTest` :
- `ranksLadder` :
  - décomptes avec un membre au jour exact d'un seuil ;
  - un membre au rang de fonction, compté à son ancienneté ;
  - les mules et les archivés exclus ;
  - `sample` limité à 3 ;
- `council` : ordre et contenu ;
- un simple membre n'obtient toujours pas `admin`.

## Lien « Voir les {rang} dans le registre »

Ajouter à `PrintMembers.vue` un **paramètre d'URL** : `/membres?anciennete=Gardien`. Il filtre sur le **rang d'ancienneté calculé** (date d'arrivée et seuils, déjà disponibles côté front avec `/ranks`), pour correspondre au décompte de la montagne. Le filtre existant (rang enregistré) reste tel quel.

## Socle visuel livré avec ce lot

### Tokens

Les couleurs du thème « Royaume » s'appuient sur **les variables existantes**. Voir `docs/design/tokens.md`, section « Intégration au thème existant » : on ajoute une palette, on ne remplace pas le système.

### Polices

Cinzel et Alegreya Sans, auto-hébergées. **À décider à l'étape 0** : les appliquer à tout le site dès ce lot, ou seulement aux pages déjà passées au thème Royaume (l'accueil pour l'instant). Remplacer Plus Jakarta Sans partout change toutes les pages d'un coup.

### En-tête

**Restyler `NavigationBar.vue`**, sans le réécrire de zéro : garder tous ses liens, toutes ses conditions de rôle (dont GW2 pour `ROLE_DAMS`), `ThemeToggle` et les notifications. Le nouveau style s'applique à tout le site s'il reste correct partout. Sinon, le signaler.

### Composants

`FramePanel`, `Kicker`, `SectionTitle`, `ButtonRoyal`, `RankDiamond` (qui peut s'appuyer sur `rankTiers.js`), `RankList`, `AvatarStack`, `ProgressBar`, `IsoIcon`, `StatFigure`, `ComingSoonCard`, `WeekCard`, `RankStaircase`, `Mountain3D`.

### Page `/styleguide`

Elle montre les composants (accès à décider : `ROLE_OWNERS` ou seulement en développement).

## Critères d'acceptation

- [ ] Le tableau de correspondance est validé, et **chaque bloc actuel est présent** dans la nouvelle page avec ses données et ses règles de rôle.
- [ ] L'accueil correspond à la maquette validée (`accueil.png`), avec les vraies données.
- [ ] La montagne :
  - [ ] relief, sentier, jalons et éclairage fidèles à `montagne3d.reference.js` ;
  - [ ] survol, visite, « Descendre » et « Monter », vue d'ensemble, Échap, pause ;
  - [ ] version de secours, respect du réglage « réduire les animations », boucle en pause hors écran et quand l'onglet est caché, grille réduite sur mobile, chargement à la demande.
- [ ] `ranksLadder` et `council` sont ajoutés à `/dashboard/home` et testés. Aucune régression des tests existants.
- [ ] `/membres?anciennete=…` fonctionne.
- [ ] Le choix du thème (clair, sombre, royaume) fonctionne ; `/theme-customizer` est retiré et les couleurs personnalisées enregistrées sont ignorées.
- [ ] Mobile à 375 px : la montagne passe sous le texte, aucun débordement.
- [ ] Accessibilité : navigation au clavier complète, contrastes conformes (y compris en thème clair si on le garde), `aria-label` en place.
- [ ] Lighthouse Performance d'au moins 80 sur ordinateur pour `/home`.
