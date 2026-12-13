# Spec 07 : les statistiques (le recensement et le tableau du recrutement)

> Ce lot couvre le lot 2.8 (Statistiques) et la partie « dashboard recruteur » du lot 2.6.
>
> **Maquettes** (canevas) :
> - `docs/design/maquettes/statistiques.maquette.html`, artboard **J** ;
> - `recrutement.maquette.html`, artboard **K**. Elle contient un sélecteur « voir la page comme », **réservé à la maquette**.
>
> **Captures** : `docs/design/maquettes/stats-*.jpg` et `recrutement-*.jpg`.
>
> **Règle d'or : aucune fonction actuelle ne disparaît.** La page Statistiques est entièrement redessinée ; le tableau du recrutement est restylé sans changer ses données.

## 0. Commun aux deux pages

- **Les onglets.** Les deux pages forment le groupe « Statistiques » de la navigation (`navigation.js`). En haut à droite, des onglets « Vue d'ensemble · Recrutement » (`subnav`) passent de l'une à l'autre. L'onglet Recrutement n'apparaît qu'aux rôles qui y ont accès, selon le réglage « Ce que voient les Enrôleurs ».
- **Le style.** On garde le thème Royaume : fond pierre, panneaux en dalle (`FramePanel variant="pierre"`, sans effet de survol), titres en Cinzel et grand titre gravé or.
- **Les graphiques** (règles de data-visualisation, à respecter partout) :
  - **une couleur par rôle** :
    - l'or **`#b98b2e`** pour les quantités (barres, arrivées) ;
    - le rouge **`#c8404f`** pour les départs et ce qui part trop tôt ;
    - le dégradé d'or (du transparent à `#d6aa50`) pour les taux.
  - Ce couple a été **validé** sur le fond `#1c1012` : lisible pour les daltoniens, contrastes à 3:1 ou plus. Ne pas en ajouter d'autres ;
  - des **barres fines aux bouts arrondis** (4 px), partant de la ligne de base, avec une grille discrète et **un seul axe** ;
  - une **légende** dès que deux séries cohabitent, et les valeurs écrites dans les couleurs du texte, jamais dans celles des séries ;
  - une **bulle au survol** sur chaque barre ou colonne. Elle apparaît aussi au focus clavier ;
  - pour l'**accessibilité**, chaque graphique a un `aria-label` qui dit ce qu'il montre et une **vue tableau** (bouton « Voir en tableau », ou tableau masqué visuellement) avec les mêmes chiffres ;
  - les **réserves** sont écrites sur le graphique lui-même, par exemple « départs suivis depuis… ».
- **Les visuels.** Logos de rang (`rankTiers.js`), portraits de classe (`icon_classe`, Bellaphone avec son visuel provisoire) et portraits ronds des recruteurs.

## 1. La page Statistiques : « Le recensement d'Erebor » (`/statistiques`, `Statistiques.vue`)

Accès : tous les membres connectés (`ROLE_USER`), comme aujourd'hui.

### En-tête et filtres
- **L'en-tête** : le kicker « STATISTIQUES », le titre « Le recensement d'Erebor » et une phrase d'accroche.
- **Une barre de filtres sur une ligne** :
  - un **Rang** (tous les rangs, d'ancienneté ou de fonction) ;
  - un **Recruteur** ;
  - « **Arrivés** » en boutons groupés : Depuis toujours, 12 mois, 6 mois, 3 mois, Dates… Ce dernier montre deux champs de date, pour une période libre comme aujourd'hui ;
  - à droite, le périmètre : « 152 membres actifs, archivés exclus », ou « Filtré : n membres sur 152 ».
- Sous la barre, **les filtres actifs en puces**, chacune avec un ×, plus « Tout effacer ».
- **Nouveau** : le rang et le recruteur peuvent se **combiner**. Aujourd'hui, c'est l'un ou l'autre (`filter=byRole|byRecruiter`). Voir l'API ci-dessous.

### Les blocs, de haut en bas

| Bloc | Contenu | Source |
|---|---|---|
| **Chiffres clés** (4 dalles) | Membres (personnages principaux actifs), Personnages (avec les mules), Mules (et la moyenne par membre), **Ancienneté médiane** | existant, sauf la médiane (**nouveau**) |
| **Les paliers d'ancienneté** | Les 8 paliers avec leur logo, leur seuil (« à partir de 2 mois »), une barre, l'effectif et le pourcentage. **Un clic sur un palier filtre la page.** En dessous, les **rangs de fonction** en puces, avec leur logo et leur effectif | `memberRolesDistribution` (existant), réparti entre ancienneté et fonction grâce à `GET /ranks` |
| **Les figures de la guilde** | Le doyen, la dernière recrue, la plus grande équipe (le plus de mules), la classe la plus jouée, la classe la plus rare | **nouveau** (`records`) |
| **Les classes** | Les 20 classes en deux colonnes, triées par effectif : portrait, nom, barre, effectif et pourcentage, avec mise en avant au survol | `classCounts` (existant) |
| **Arrivées et départs, mois par mois** | Les 12 derniers mois en colonnes groupées (arrivées en or, départs en rouge), avec légende, totaux, et une bulle au survol (arrivées, départs, solde). Réserve : « les départs ne sont suivis que depuis le journal de la guilde, ouvert le … » | **nouveau** (`flows`) |
| **La taille des équipes** | B1 à B8 avec un libellé humain (Seul, Duo, Trio, Team de 4…), une barre, l'effectif et le pourcentage | `bootyCounts` (existant). Le titre « Butins » devient « La taille des équipes » |
| **Les recruteurs** | Classement en deux colonnes : position, portrait, nom, barre et nombre de recrues encore présentes, puis un bouton « Tableau du recrutement → » pour qui y a accès | `recruiterPerformance` (existant) |

Pied de page : « Chiffres au {date} · membres archivés exclus · un membre = un personnage principal ».

### API : on étend `GET /statistics`, sans rien casser

- **Paramètres.** On garde `filter`, `roleId`, `recruiterId`, `startDate` et `endDate`. On **accepte en plus `roleId` et `recruiterId` ensemble**, sans `filter` : les deux conditions s'appliquent. L'ancien comportement reste identique pour les anciens appels.
- **Nouvelles clés de réponse** :
  - `medianSeniorityDays` : la médiane de l'ancienneté des personnages filtrés ;
  - `records` : `{ elder: {id, pseudo, class, recruitedAt}, newest: {id, pseudo, class, recruitedAt, recruiter}, biggestTeam: {id, pseudo, class, mules} }`. La classe la plus jouée et la plus rare se déduisent côté front de `classCounts` ;
  - `flows` : `{ months: [{ month: 'YYYY-MM', arrivals, departures|null }] (12 derniers mois), departuresTrackedSince: 'YYYY-MM-DD' }`.
- **D'où viennent les arrivées et les départs** :
  - les **arrivées** comptent tous les personnages principaux **archivés compris** selon leur mois d'arrivée (`recruitedAt`). Le filtre recruteur s'applique ; le filtre de rang, non (un archivé n'a plus de rang utile) ; c'est **confirmé** (10 décembre 2026), et le filtre recruteur s'applique aussi aux départs ;
  - les **départs** viennent du journal `GuildEvent` (type `left`), regroupés par mois. Un mois antérieur au premier événement vaut `null` (« pas encore suivi »).
- **Performance.** Le contrôleur charge aujourd'hui les entités une à une. Il faut **passer en requêtes agrégées** (SQL ou DQL groupées, comme `HomeDashboardQueries`), sans N+1, avec les mêmes résultats.
- **Tests PHPUnit** : chaque filtre seul et combiné, la médiane (nombre de membres pair et impair), `flows` avant et après le début du journal, et `records` sur une guilde vide.
- **Aucune migration.**

## 2. Le tableau du recrutement (`/recrutement`, `RecruitmentDashboard.vue` et `components/recruitment/*`)

Accès : inchangé (`RecruitmentAccess` : toute la page, ses seules recrues, ou rien, selon le réglage des Meneurs). **L'API ne change pas** (`GET /recruitment/dashboard`).

| Aujourd'hui | Dans la maquette |
|---|---|
| Titre « Dashboard recrutement » et la note « Vous voyez uniquement vos recrues… » | Kicker « STATISTIQUES · RECRUTEMENT », titre « Le tableau du recrutement ». En périmètre restreint : « Tu vois **tes recrues** (pseudo) et ta place au classement. Les chiffres des autres recruteurs restent privés. » |
| Navigation par semaine (‹ ›, « Cette semaine ») | La même, dans un bloc « ‹ Semaine 50 · du 7 au 13 déc. › » ; « Cette semaine » n'apparaît que hors de la semaine en cours |
| Période (3, 6 ou 12 mois, depuis toujours) | Boutons groupés « Période » |
| Mode TV | **Supprimé** (décision du 10 décembre 2026) |
| Réglages des Meneurs (ce que voient les Enrôleurs, masquer les recruteurs partis, « Enregistré ») | Bouton « Réglages ▾ » (Meneurs seulement) qui déplie un panneau avec les deux réglages et « Enregistré automatiquement » |
| `WeekKpis` | Dalle « **La semaine** » (badge « en cours ») :<br>• 3 chiffres : Recrues (avec l'écart à la semaine d'avant et à la moyenne des 8 dernières), Départs et Bilan ;<br>• la liste des recrues de la semaine : portrait, pseudo, jour, recruteur, badge « toujours là » ou « parti » |
| `Leaderboard` | Dalle « **Les meilleurs recruteurs** » : la même règle (recrues restées plus de 2 mois), en **podium** pour les 3 premiers (portrait, nom, « n restées / n », marches or, argent et bronze), puis la liste. **En périmètre restreint : seulement « Ta place : 4e sur 7 »**, sans aucun autre nom |
| `RecruiterTable` | « **Par recruteur : qui reste ?** » : recruteur (« parti » s'il est archivé), recrues, toujours là, puis 3 colonnes « Après 2 semaines, 2 mois, 4 mois ». Chaque taux a une barre or, le pourcentage et « n / total ». « trop tôt » reste. La réserve « suivi depuis le {retentionSince} » est écrite dans l'en-tête |
| `Watchlist` | « **Recrues à surveiller** » (compteur) : une carte par recrue (portrait, pseudo, arrivée, recruteur). Étiquettes « n avertissement » (rouge) et « n signalements à la Veille » (or), puis le dernier avertissement ou motif. Vide : « Aucune recrue à surveiller. 👍 » |
| `DepartureHistogram` | « **Quand partent-ils ?** » : les 7 tranches en colonnes, **rouge avant 2 mois et or après** (légende avec les deux totaux), effectif au-dessus de chaque colonne, total et **médiane** dans l'en-tête, bulle au survol |
| `CohortTable` | « **Les recrues, mois par mois** » : une ligne par mois d'arrivée (recrues, toujours là), puis 3 cases 2 semaines, 2 mois, 4 mois en **carte de chaleur** (plus la case est dorée, plus les recrues sont restées), avec « % · n / total ». « trop tôt » reste en case vide. La légende est écrite sous le tableau |

### Mode TV (supprimé, décision de Damien du 10 décembre 2026)

> Le mode TV n'est pas utile : il est **supprimé** dans ce lot, avec son bouton, sa rotation et son actualisation. Le texte ci-dessous ne s'applique plus.

- **Plein écran** sur un fond sombre. En haut : logo, « EREBOR · RECRUTEMENT · {diapo} », points de navigation, « actualisé à … » et « Quitter (Échap) ».
- **4 diapos** qui tournent (rotation et actualisation automatiques, comme aujourd'hui), avec une barre de progression en bas :
  1. **la semaine** : très grand chiffre des recrues, départs et bilan, et le podium ;
  2. **les recruteurs** : taux à 2 mois en grandes barres ;
  3. **à surveiller** ;
  4. **mois par mois** : la carte de chaleur.
- Un clic passe à la diapo suivante.
- **En périmètre restreint, le mode TV ne montre aucun autre recruteur** : « Ta place » remplace le podium.

### À ne pas faire dans ce lot
L'**espace recruteur** (onglets « Mes recrues », « Toutes les recrues », « Messages » et la notification J+15, voir `claude/prompt-claude-code-espace-recruteur.md`) n'est **pas** dans ce lot. Le gabarit doit seulement pouvoir accueillir ces onglets plus tard, à côté de « Vue d'ensemble · Recrutement ».

## 3. Critères d'acceptation

- **Statistiques** :
  - tous les filtres actuels marchent, plus la combinaison rang et recruteur ;
  - un clic sur un palier filtre ;
  - les nouveaux blocs (médiane, figures, arrivées et départs) s'affichent ;
  - l'ancien appel `?filter=byRole&roleId=…` répond comme avant.
- **Recrutement** :
  - mêmes données qu'avant, bloc pour bloc ;
  - en périmètre restreint, **aucun nom d'un autre recruteur** n'apparaît, dans la page (test ou capture à l’appui ; le mode TV est supprimé) ;
  - les réglages des Meneurs s'enregistrent comme aujourd'hui.
- **Accessibilité** :
  - chaque graphique a sa vue tableau et sa bulle au clavier ;
  - focus visible, contrastes AA ;
  - `prefers-reduced-motion` respecté (barres sans animation de croissance).
- **Mobile, à 375 px** :
  - les dalles s'empilent ;
  - les classes et les recruteurs passent sur une colonne ;
  - les tableaux du recrutement passent en cartes ;
  - le graphique des 12 mois défile horizontalement ou passe en 6 mois.
- **Livraison** :
  - captures Playwright à 1440 et 375 px, comparées aux captures de maquette ;
  - lot 2.8 et partie recruteur du 2.6 cochés dans `docs/roadmap.md` ;
  - aucune migration ; jamais `doctrine:schema:update --force`.

## 4. Fonctions actuelles absentes des tableaux (ajout de l'étape 0, 10 décembre 2026)

Elles sont gardées. Le détail se trouve dans `docs/audits/statistiques-etape0.md`.

- **Statistiques** :
  - la période libre a une puce « Dates » avec un × ;
  - le pourcentage de chaque recruteur passe dans la bulle et la vue tableau ;
  - les 20 classes sont toutes affichées, ce qui remplace « Voir toutes les classes » ;
  - le bouton « Retour en haut » reste ;
  - l'état vide et la notification d'erreur restent.
- **Recrutement** :
  - « Le classement démarre le … » reste ;
  - en périmètre restreint, la phrase « n de vos recrues sont restées plus de 2 mois (sur n) » et le titre « Mes recrues » restent ;
  - la note des recrues exclues du suivi (`excluded`) reste ;
  - « partie le … » reste dans la liste de la semaine ;
  - « La moitié sont partis dans … » et la note des départs sans date (`undatedExcluded`) restent ;
  - les mois sans recrue restent dans les cohortes ;
  - le message 403 et « Réessayer » restent ;
  - le mode TV est supprimé (décision du 10 décembre 2026).
- **Le motif de veille** (« Plus vue en jeu depuis… ») de la maquette n'est pas renvoyé par `GET /recruitment/dashboard`. L'API ne change pas, donc on n'affiche que le dernier avertissement.
