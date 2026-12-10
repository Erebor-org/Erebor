# Statistiques (lot 2.8 et partie recruteur du 2.6) : audit et plan de l'étape 0

> 10 décembre 2026. Branche `feature/statistiques`, partie de `main` à jour (PR #69, navigation, comprise).
> Spec : `docs/specs/07-statistiques.md`. Aucun code n'est écrit avant validation.

## 1. Audit

### `GET /statistics` (`StatisticsController`)

- Charge **toutes les entités** `Characters` actives avec rang, recruteur et mules (`addSelect`), puis compte en PHP. Une deuxième requête recharge les mules entières pour les compter.
- La variable `$totalMules` est calculée deux fois : la première valeur (sans filtre de rang ni de recruteur) est écrasée. C'est sans effet visible, mais c'est du code mort.
- Les filtres s'excluent : `filter=byRole&roleId=…` ou `filter=byRecruiter&recruiterId=…`. Il existe aussi une période libre (`startDate`, `endDate`) sur la date d'arrivée.
- Les clés renvoyées : `totalCharacters`, `totalCharactersIncludingMules`, `bootyCounts` (trié par `ksort`, donc « B10 » se placerait avant « B2 »), `classDistribution` (pourcentages arrondis), `classCounts`, `recruiterPerformance` (indexé par pseudo, avec `count` et `class`, sans id) et `memberRolesDistribution` (indexé par **nom** de rang).
- Droits : `access_control` `^/statistics` → `ROLE_USER`. Aucun test PHPUnit ne couvre cette route.

### `Statistiques.vue`

- Elle a l'ancien style (`glass-card`, `brand-gradient-text`) et utilise Chart.js, mais seulement pour un camembert des rôles. Chart.js sert encore à `MonthlyFlowChart` (accueil) et à `DepartureHistogram`.
- Ce qu'on y trouve : trois onglets Global, Par rôle et Par recruteur ; une liste de rôle ou de recruteur ; deux champs de date et « Réinitialiser la période » ; deux tuiles (personnages principaux, total) ; les butins ; le camembert et les barres des rôles ; les 10 premières classes, avec « Voir toutes les classes » et une couleur par classe ; les recruteurs (portrait de classe, barre, pourcentage et nombre) ; un bouton « Retour en haut » ; l'état vide « Aucune donnée disponible » ; une notification en cas d'erreur.
- Elle utilise aussi `GET /ranks` et `GET /characters/recruiters`.

### Le tableau du recrutement (`RecruitmentDashboard.vue`, `components/recruitment/*`)

- Tout arrive en **un seul appel** (`GET /recruitment/dashboard`). Le périmètre est résolu par `RecruitmentAccess` et appliqué **dans chaque requête SQL** (`RecruitmentQueries`) : en périmètre « own », `recruiters` ne contient que la ligne de l'Enrôleur et `leaderboard.entries` vaut `null`. Les autres noms ne quittent donc jamais le serveur, et le mode TV utilise les mêmes données.
- Les composants : `DashCard`, `WeekKpis`, `Leaderboard`, `RecruiterTable`, `RateCell` (avec `PeopleDots`), `Watchlist`, `DepartureHistogram` (Chart.js) et `CohortTable`.
- Le mode TV a 4 diapos, qui tournent toutes les 20 s, avec une actualisation toutes les 5 min, une horloge, le plein écran, Échap et un clic pour passer à la suivante. **Il ne tient pas compte de `prefers-reduced-motion`.** Aujourd'hui, la diapo 3 montre la Veille **et** l'histogramme des départs, et la diapo 2 montre le tableau complet des recruteurs.
- L'onglet « Recrutement » de `navigation.js` est montré à **tous** les Enrôleurs et plus, **quel que soit le réglage**. En réglage « rien », l'Enrôleur tombe sur le message 403 de la page.

### Ce qui manquait aux tableaux de la spec

J'ai ajouté ces fonctions à la spec (section 4). Aucune ne disparaît.

| Fonction actuelle | Où elle va |
|---|---|
| Période libre « Dates… » et sa remise à zéro | La puce « Dates » avec son ×, et « Tout effacer » |
| Pourcentage de chaque recruteur | La bulle et la vue tableau du bloc Recruteurs |
| Les 20 classes (aujourd'hui, 10 puis « Voir toutes ») | Toutes, sur deux colonnes : le bouton n'a plus lieu d'être |
| Le camembert des rôles | Remplacé par les paliers et les rangs de fonction, avec les mêmes chiffres |
| Une couleur par classe | Remplacée par l'or unique de la spec. Le portrait garde l'identité de la classe |
| Le bouton « Retour en haut » | Gardé, restylé |
| L'état vide et la notification d'erreur | Gardés |
| `Leaderboard` : « Le classement démarre le … », tant qu'aucune recrue suivie n'a 2 mois | Gardé, dans la dalle et dans le mode TV |
| `Leaderboard` restreint : « n de vos recrues sont restées plus de 2 mois (sur n) » | Gardé, sous « Ta place : 4e sur 7 » |
| `RecruiterTable` : la note « n recrues arrivées avant le … ne comptent pas » (`excluded`) | Gardée, sous le tableau |
| `RecruiterTable` restreint : le titre « Mes recrues » | Gardé |
| `WeekKpis` : la date de départ (« partie le … ») | Gardée, à côté du badge « parti » |
| `WeekKpis` : la phrase de bilan et le ton (hausse ou baisse) | Gardés |
| `DepartureHistogram` : « La moitié sont partis dans … » et la note des départs sans date (`undatedExcluded`) | Gardés, en en-tête et en réserve |
| `Watchlist` : l'étiquette « sous veille » | Elle devient « n signalements à la Veille ». **Le motif de veille** (« Plus vue en jeu depuis 10 jours » dans la maquette) n'est pas renvoyé par l'API, et la spec dit que l'API ne change pas : je n'affiche que le dernier avertissement |
| `CohortTable` : les lignes de mois sans recrue | Gardées, en ligne grisée |
| `RateCell` : les points (`PeopleDots`) | Remplacés par une barre, le %, « n / total » et la bulle. Les chiffres restent les mêmes |
| Le mode TV : horloge, clic, Échap, plein écran refusé (repli plein cadre) | Gardés |
| Le message 403 « Vous n'avez pas accès… » et « Réessayer » | Gardés, restylés |

## 2. Plan

### Étape 1 : l'API (`GET /statistics`)

- **Nouveau service** `backend/src/Dashboard/StatisticsQueries.php`, en SQL natif (DBAL), sur le modèle de `HomeDashboardQueries`. Un seul fragment `WHERE`, construit à partir des filtres, sert à toutes les requêtes. Le contrôleur ne fait plus que lire les paramètres et assembler la réponse.
- **Les requêtes agrégées**, une par bloc et sans N+1 :
  - les totaux : `COUNT(*)` des personnages actifs, plus `COUNT` des mules actives par jointure ;
  - les butins : un sous-total des mules actives par personnage, puis `GROUP BY` sur ce nombre, puis `'B'.(n+1)`. Le `ksort` PHP est gardé pour un ordre identique ;
  - les classes : `GROUP BY class`. `classDistribution` (l'arrondi) est calculée en PHP, comme avant ;
  - les rangs : `GROUP BY rank.name`, puis `arsort` ;
  - les recruteurs : `GROUP BY recruiter_id`, avec le pseudo et la classe, trié par nombre décroissant. **J'ajoute `id`** à chaque entrée, ce qui ne casse rien ;
  - la médiane : `percentile_cont(0.5)` sur `GREATEST(1, today - recruited_at::date)`, la même règle que `seniority.js`, arrondie au jour ;
  - les figures (`records`), qui suivent les filtres :
    - le doyen : le plus petit `recruited_at` ;
    - la dernière recrue : le plus grand, avec le pseudo du recruteur ;
    - la plus grande équipe : le plus de mules actives (en cas d'égalité, la plus ancienne arrivée) ;
    - `null` partout si la guilde est vide ;
  - les arrivées et départs (`flows`), sur les 12 derniers mois avec `generate_series`, comme `monthlyFlow`. Les règles dépendent de la question 1 :
    - les arrivées viennent de `characters.recruited_at` ;
    - les départs viennent de `guild_event` (type `left`), comptés par personnage distinct et par mois ;
    - `departuresTrackedSince` est la date du premier événement du journal, ou `null` s'il est vide. Un mois antérieur vaut `departures: null`.
- **Les paramètres** :
  - `filter=byRole` ou `byRecruiter` garde **exactement** l'ancien sens : un seul des deux identifiants s'applique ;
  - sans `filter` (ou avec `global`), chaque identifiant fourni s'applique, donc `roleId` et `recruiterId` peuvent se combiner ;
  - les dates ne changent pas.
- **Deux petites clés en plus** de la spec (à valider, question 6) :
  - `activeMembersTotal` : le total sans filtre, pour afficher « Filtré : n membres sur 152 » sans faire un deuxième appel ;
  - `recruitmentAccess` (`all`, `own` ou `null`) : lu dans `RecruitmentAccess::resolve`, sans nouvelle règle, pour montrer l'onglet Recrutement et le bouton « Tableau du recrutement → » à bon escient.
- **Les tests** (`tests/Dashboard/StatisticsQueriesTest.php` et `tests/Controller/StatisticsControllerTest.php`) :
  - chaque filtre seul, puis le rang et le recruteur combinés ;
  - l'ancien appel `?filter=byRole&roleId=` (la réponse doit être identique) ;
  - les dates ;
  - la médiane, avec un nombre de membres pair puis impair ;
  - `flows` avant et après le début du journal ;
  - `records` sur une guilde vide ;
  - un accès anonyme (401).
- **Pour garantir les mêmes résultats**, avant de supprimer l'ancien code, je compare les deux versions sur la base locale, pour 6 combinaisons de filtres, avec un script jetable qui n'est pas commité.
- Aucune migration.

### Étape 2 : le recensement (`/statistiques`)

**Les composants de graphique partagés** (`frontend/src/components/charts/`) :

| Composant | Rôle | Utilisé par |
|---|---|---|
| `ChartPanel.vue` | Un `FramePanel variant="pierre" still` : titre Cinzel, légende, réserve écrite, `aria-label`, bouton « Voir en tableau » et emplacement du tableau | Tous les blocs graphiques |
| `BarRows.vue` | Barre horizontale : un emplacement pour le visuel (logo, portrait, « B3 »), le libellé, la barre fine aux bouts arrondis, l'effectif et le % ; ligne cliquable en option | Paliers, classes, équipes, recruteurs (stats) ; diapo 2 du mode TV |
| `ColumnChart.vue` | Colonnes simples ou groupées : une grille discrète, **un seul axe**, une couleur par série ou par colonne, la valeur au-dessus (en option) | Arrivées et départs (deux séries), « Quand partent-ils ? » (rouge, puis or) |
| `HeatGrid.vue` | Carte de chaleur : l'opacité de l'or suit le taux, « % · n / total », la case vide « trop tôt » | Cohortes (page et mode TV) |
| `ChartTooltip.vue` | La bulle : elle apparaît au survol **et au focus clavier** (chaque barre ou colonne est focalisable). Elle est placée dans le panneau, sans `position: fixed` sous un `backdrop-filter` | Tous |
| `ChartTable.vue` | La vue tableau : un vrai `<table>` avec les mêmes chiffres, masqué visuellement par défaut et affiché par « Voir en tableau » | Tous |
| `SegmentedButtons.vue` | Des boutons groupés (`role="radiogroup"`) | Arrivés, Période (recrutement) |
| `StatsTabs.vue` | Les onglets « Vue d'ensemble · Recrutement », prêts à recevoir plus tard ceux de l'espace recruteur | Les deux pages |

- **Les couleurs** : les trois couleurs de la spec deviennent des tokens, `--er-chart-qty` (`#b98b2e`), `--er-chart-out` (`#c8404f`) et `--er-chart-rate` (dégradé vers `#d6aa50`). Je les ajoute à `tokens.md` et à `index.css`, et aucune autre.
- **Le mouvement** : aucune croissance animée des barres. Seuls des survols courts, désactivés avec `prefers-reduced-motion`.
- **La page** : je réécris `Statistiques.vue` en `<script setup>` (une refonte complète, pas un restylage) :
  - un composable `useStatisticsFilters` tient l'état des filtres, les puces et la traduction « 12 mois » → `startDate` ;
  - les blocs dans l'ordre de la spec ;
  - un clic sur un palier pose `roleId` ;
  - les paliers d'ancienneté viennent de `classicRanks(GET /ranks)` (les 8, même à 0) et les rangs de fonction des autres rangs, avec les logos de `rankTiers.js` ;
  - la classe la plus jouée et la plus rare se déduisent de `classCounts` ;
  - Bellaphone garde son visuel provisoire ;
  - **Chart.js est retiré de cette page.**

### Étape 3 : le tableau du recrutement (`/recrutement`)

- **Restylage en place**, avec les mêmes props et les mêmes données, de `WeekKpis`, `RecruiterTable`, `Watchlist` et `CohortTable` (sur `HeatGrid`) : `DashCard` est remplacé par `FramePanel pierre`.
- **Réécriture** :
  - de `Leaderboard`, pour le podium, la liste et « Ta place » ;
  - de `DepartureHistogram`, sur `ColumnChart`, ce qui **retire Chart.js** ;
  - de `RateCell`, en barre, % et « n / total ».
- **Les réglages des Meneurs** vont dans un panneau « Réglages ▾ », avec « Enregistré automatiquement ». Les appels restent les mêmes.
- **Le mode TV** : les 4 diapos de la spec (question 5 pour l'histogramme) et le podium remplacé par « Ta place » en périmètre restreint.
- **La sécurité** : un test Vitest vérifie que le `Leaderboard` et les diapos TV n'affichent aucun autre pseudo en périmètre restreint. La garantie de fond reste le serveur : je relis le test PHPUnit existant et je le complète si un champ peut laisser passer un nom.
- **Captures** : Meneur, Enrôleur restreint et mode TV. Puis je coche la roadmap.

### La version mobile (375 px)

- **Les filtres** : rang et recruteur en pleine largeur, l'un sous l'autre. « Arrivés » défile horizontalement. Les puces passent à la ligne, et le périmètre s'affiche sous les filtres.
- **Les chiffres clés** sur 2 colonnes, puis sur 1 si le chiffre ne tient pas.
- **Les blocs** sur une seule colonne : paliers, figures, classes, équipes, recruteurs.
- **Le graphique des 12 mois** défile horizontalement (largeur minimale, l'axe reste visible). On garde les 12 mois plutôt que de passer à 6, pour ne perdre aucune donnée.
- **Le recrutement** :
  - « Qui reste ? » passe en cartes, une par recruteur, avec ses 3 taux ;
  - les cohortes passent en cartes, une par mois, avec 3 cases de chaleur ;
  - le podium se resserre ;
  - les réglages s'affichent en pleine largeur.
- **Les onglets** passent sous le titre.

### Les risques

1. **« Les mêmes résultats qu'avant »** : l'ordre des recruteurs à égalité (avant, il dépendait de l'ordre de chargement), le tri `ksort` des butins, les classes ou rangs vides. Pour y parer, je compare l'ancien et le nouveau calcul sur la base locale, et j'écris des tests avec les valeurs attendues.
2. **Deux sources pour les départs** :
   - l'accueil (`monthlyFlow`) et la semaine du recrutement comptent `characters.archived_at` ;
   - la spec demande le journal `guild_event` pour `flows`.

   Les deux sources démarrent le 26 novembre 2026 (migration `Version20261126120000`). Un membre parti puis revenu le même mois compte dans le journal, pas dans `archived_at`, qui est vidé à son retour. L'écart est minime, et je l'écris dans la réserve.
3. **La base locale** contient des événements antidatés (`DemoMovementsCommand`) : en local, la date « suivi depuis » sera plus ancienne qu'en prod.
4. **Les fuites en périmètre restreint** : le serveur filtre déjà tout. Le risque est surtout de réafficher un nom venu d'ailleurs, par exemple `GET /statistics` dans le mode TV. Le mode TV n'utilisera **que** `/recruitment/dashboard`.
5. **Les couleurs des graphiques**, absentes de `tokens.md` : je les ajoute, sans aucune autre couleur.
6. **Les copies de conflit iCloud** (`… 2.php`, `… 2.vue`) : je ne les touche pas et ne les commite jamais.
7. **Chart.js** reste une dépendance, puisque l'accueil s'en sert.

## 3. Questions

1. **Les arrivées par mois.**
   - Faut-il compter les membres archivés ? Je le propose, sinon les mois passés « fondent » au fil des départs.
   - Le filtre de rang s'applique-t-il ? Je propose que non.
   - Le filtre recruteur s'applique aux arrivées. Faut-il l'appliquer **aussi aux départs** (les départs de ses recrues) ? Je propose que oui.
   - Le filtre « Arrivés » (période) ne s'appliquerait pas : le graphique montre toujours les 12 derniers mois.
2. **Le mode TV et `prefers-reduced-motion`.** Je propose de garder la rotation, puisque c'est le rôle d'un écran partagé, mais sans aucune transition, avec une barre de progression fixe et un bouton (et la touche Espace) pour mettre en pause. L'autre choix : pas de rotation automatique, et l'on passe d'une diapo à l'autre au clic.
3. **Les figures de la guilde.** Peut-on montrer le doyen et la plus grande équipe à tous les membres ? Ces informations sont déjà visibles dans le registre. Je propose que oui, et que les figures suivent les filtres (le doyen des Gardiens, par exemple).
4. **Les recruteurs sur la page Statistiques.** Restent-ils visibles par tous, comme aujourd'hui (le nombre de recrues encore présentes, sans les taux) ? Attention : quand les Enrôleurs sont en périmètre « leurs recrues », ils voient quand même ici le nombre de recrues présentes des autres. Je propose de garder ce fonctionnement, puisque les taux et le classement restent privés.
5. **Le mode TV.** La spec retire l'histogramme « Quand partent-ils ? » de la diapo 3, et réduit la diapo 2 au taux à 2 mois. Faut-il garder l'histogramme dans la diapo 3, à côté des recrues à surveiller, comme aujourd'hui ? Je propose de le garder, pour ne rien perdre.
6. **Les deux clés en plus** (`activeMembersTotal` et `recruitmentAccess`) : est-ce validé ? Le menu de navigation resterait filtré par rôle, sans changement : un Enrôleur en réglage « rien » voit toujours l'entrée de menu et la page 403. Seuls l'onglet et le bouton de la page suivraient le réglage.
7. **La roadmap.** Le lot 2.8 s'intitule « Statistiques et Roues ». Les Roues ne font pas partie de ce lot. Je propose de cocher « Statistiques » et de laisser « Roues » ouvert, sur une ligne à part.

## 4. Réponses de Damien (10 décembre 2026)

1. **Arrivées par mois** : les membres archivés comptent. Le filtre de rang ne s'applique pas. Le filtre recruteur s'applique aux arrivées et aux départs (ceux de ses recrues). La période « Arrivés » ne s'applique pas : le graphique montre toujours les 12 derniers mois.
2. et 5. **Le mode TV est supprimé**, car il n'est pas utile. La question de `prefers-reduced-motion` dans le mode TV, ainsi que l'histogramme dans la diapo 3, n'ont donc plus d'objet.
3. **Les figures** : le doyen et la plus grande équipe sont visibles par tous, et les figures suivent les filtres.
4. **Les recruteurs** de la page Statistiques restent visibles par tous, comme aujourd'hui.
6. **Les deux clés en plus sont validées** : `activeMembersTotal` et `recruitmentAccess`. Le menu du haut reste filtré par rôle.
7. **La roadmap** : on coche « Statistiques » et on laisse « Roues » ouvert sur sa propre ligne.
