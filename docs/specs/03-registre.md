# Spec 03 : le registre (page Membres) : salle 3D, liste, fiches

> Lot 2.2 de la roadmap. Route `/membres`, vue `RegistreView.vue` (l'ancienne `PrintMembers.vue` est supprimée depuis la fin de l'étape 3, et `/membres/gestion` redirige vers `/membres`). Le libellé de navigation « Membres » reste ; le titre de page devient « Le registre ».
> **Maquettes validées** :
> - `docs/design/maquettes/registre-salle.maquette.html` (artboard **G · Membres-Armée**) : la salle et la consultation ;
> - `registre-gestion.maquette.html` (artboard **H · Registre-Gestion**) : la même page avec tous les gestes de gestion (spec 04).
>
> **Captures** : `registre.png`, `registre-gestion.png`, `registre-fiche.png` si elle a été ajoutée, et les 4 étapes de l'inscription `registre-inscription-*.png` (fournies).
> **Extrait de référence 3D** : `salle-armee.reference.js`.
> **Fonds et cartes** : le fond pierre et les dalles posés au thème Royaume par la spec 02.

## 0. Règle d'or

**Toutes les fonctions actuelles de `/membres` restent**, mais certaines changent de place. Le tableau de correspondance (§ 6) doit être vérifié ligne à ligne à l'étape 0 et complété si l'audit trouve autre chose.

## 1. Structure de la page (de haut en bas)

1. **En-tête du registre** :
   - kicker « LE REGISTRE · {n} actifs » ;
   - titre gravé or (`.carved`) « L'armée de la montagne » ;
   - une phrase d'accroche ;
   - la **légende des 8 paliers**, avec l'icône de rang, le nom et l'effectif. Un clic filtre le palier, un second clic retire le filtre ; au survol, le bataillon s'éclaire dans la 3D ;
   - la ligne d'aide « Survole un personnage pour le reconnaître, clique pour ouvrir sa fiche. Une bannière filtre son bataillon. ».
2. **La salle de l'armée (3D)** : dalle de 720 px de haut sur desktop. Voir § 2.
3. **La frise des classes** : 19 portraits ronds (`assets/icon_classe/*.avif`) avec l'effectif de chaque classe, triés par effectif. Un clic filtre la classe ; les autres portraits s'estompent.
4. **La barre d'outils** : voir § 3. Les boutons de gestion sont décrits dans la spec 04.
5. **La liste** : cartes en dalle (§ 4), ou tableau (mode actuel « liste », restylé en style outil).
6. **Les archivés** : un onglet ou un interrupteur « Membres actifs / archivés », comme aujourd'hui (`ArchivedMembersTable*`), restylé.
7. **La fiche parchemin** (§ 5) : elle s'ouvre par-dessus la page au clic sur un personnage, une carte ou une ligne.
8. **Pied de page** : il ajoute la mention « Dofus et les illustrations de classes © Ankama Games. Site de fans non officiel. », reprise de la maquette. Elle est obligatoire, car on utilise des visuels Ankama.

## 2. La salle de l'armée (3D)

**Concept** : l'intérieur de la montagne, comme les mines de la Moria. Une grande salle taillée dans la roche, avec une voûte, des stalactites, des piliers aux bagues dorées, des braseros le long d'une allée au tapis rouge, et des rais de lumière qui tombent de la voûte. Au fond, la grande porte avec l'emblème d'Erebor ; l'emblème est aussi incrusté dans le sol au milieu du tapis. **Chaque membre actif est un personnage** de sa classe, en sprite animé (2 images), debout dans le **bataillon de son palier d'ancienneté**.

### Disposition (dans `buildScene`)
- **Les bataillons** :
  - 8 bataillons, un par palier, alternés à gauche (paliers pairs) et à droite de l'allée, du plus jeune (devant) au plus ancien (au fond) ;
  - grille de 3 à 8 colonnes selon l'effectif, espacement de 0,64 en largeur et 0,74 en profondeur. Si les bataillons d'un côté ne tiennent pas entre l'entrée et les marches de la porte (88 Seigneurs en décembre 2026), les écarts entre bataillons puis l'espacement des rangées se resserrent ;
  - chaque bataillon est sur une estrade légèrement plus haute que la précédente, avec un liseré à la couleur du palier ;
  - les petits bataillons sont alignés sur la même ligne extérieure que les grands.
- **Les étendards** : un par bataillon, planté **à côté du bataillon, côté mur**, entre deux piliers, la toile tournée vers l'extérieur. L'**icône du rang** est sur la toile.
  - Au-dessus de chaque étendard, une **étiquette HTML sur une ligne** : icône, nom du palier, effectif. Elle est alignée vers le mur et ne recouvre ni personnage ni autre étendard. Elle est cliquable et filtre le palier.
  - En filtre actif, elle affiche « vus / total ».
- Dans la bulle de survol, la fiche et la carte, un membre de la table ronde ou un enrôleur montre le **logo de son rang de fonction** (spec 02 § 4).
- **La table ronde** : au fond de l'allée, devant les marches de la porte, au sol, sans estrade. Une petite table ronde, et autour d'elle, placés en arc, les membres aux rangs **« Vieux roi », « Main du roi » et « Conseiller »** (décision de Damien, 8 décembre 2026 ; le Troubadour reste dans le bataillon de son palier). Étiquette projetée « LA TABLE RONDE ».
- **Les enrôleurs** : à l'entrée de la salle, autour du **registre d'enrôlement** (un pupitre avec le livre ouvert, l'encrier et la plume). Ce sont les membres au rang « Enrôleur » (comparé sans accents : le rang s'écrit « Enroleur » en base). Au-delà de quatre, ils forment une rangée derrière le pupitre. Étiquette projetée « LES ENRÔLEURS · LE REGISTRE ».
- Un membre de la table ronde ou enrôleur **n'apparaît pas** dans les bataillons. Ses mules n'apparaissent nulle part dans la 3D.
- **Caméra** :
  - cadrage fixe : cible `[0, 0.2, -4.6]`, distance 17,5, tangage 0,4 ;
  - **aucun mouvement de caméra lié à la souris**. Damien l'a refusé (« donne envie de vomir ») ;
  - seul un très léger balancement est permis, et rien avec `reducedMotion`. Implémentation : caméra entièrement fixe (ni balancement, ni rapprochement au clic), ce qui permet de trier les personnages une seule fois ;
  - écran étroit : la caméra recule et monte pour garder la salle en largeur, et sa cible recule avec elle pour que le bas du cadre reste sur le sol (`cameraFor` dans `hallData.js`).
- **Ambiance** : lumière de braseros ambre doux, or patiné, tapis bordeaux sombre, couleurs de palier un peu grisées. Valeurs dans `cam` (`lightC`, `sunK`, `fogC`) et dans les shaders.

### Interactions
- **Survol** :
  - le personnage se soulève légèrement et une bulle HTML s'affiche : portrait, pseudo, « Classe · Rang », titre de direction s'il y en a un, ancienneté, « Clique pour ouvrir sa fiche » ;
  - le choix du personnage se fait à l'écran (rayon de 15 px, priorité au plus proche, les personnages filtrés passent en dernier).
- **Clic** : il ouvre la fiche (§ 5).
- **Filtres** (palier, classe, recherche, recruteur…) : les personnages hors filtre passent en gris et s'estompent, sans disparaître. Le personnage survolé ou sélectionné est éclairé.
- **Bouton** « Mettre en pause / Reprendre l'animation » en bas à droite.
- **Accessibilité** :
  - le canvas a un `aria-label` descriptif ;
  - **rien n'est disponible uniquement dans la 3D** : la liste en dessous donne accès à tout ;
  - version de secours sans WebGL (image fixe) ;
  - boucle en pause hors écran et quand l'onglet est caché.

### Port technique
- Même méthode que la montagne : **Three.js** (déjà en dépendance), dans `frontend/src/three/hallScene.js` et `hallData.js`, plus un composable `useHall` et un composant `<ArmyHall3D>`, **chargés à la demande**.
- Les étiquettes (étendards, table ronde, enrôleurs, bulle) sont du HTML positionné à chaque image via des refs, sans état réactif à chaque image, comme pour la montagne.
- **Les personnages** :
  - atlas `docs/design/assets/personnages/armee-atlas.webp`, 2048×1024 px ;
  - cases de 128×256 px, 16 par ligne ;
  - la case `2·i + f` correspond à la classe d'index `i` (ordre de `meta().classes` dans la référence : iop, cra, eniripsa, sram, xelor, ecaflip, enutrof, sadida, osamodas, feca, sacrieur, pandawa, roublard, zobal, steamer, eliotrope, huppermage, ouginak, forgelance) et à l'image `f` (0 ou 1) ;
  - billboards toujours face caméra, alpha prémultiplié ;
  - **tri de profondeur stable**, qui corrige le scintillement vu dans la maquette.
- **Bellaphone** (ou classe inconnue) : la classe manque dans l'atlas et dans les 19 icônes. Repli validé : une silhouette grisée (dans la salle, la forme d'une case de l'atlas en gris ; dans la fiche, `assets/personnages/silhouette.svg`).
- **Performances** :
  - 150 à 300 personnages en un seul maillage de quads (un appel de dessin), triés une fois de l'arrière vers l'avant ;
  - la géométrie de la salle, environ 10 000 triangles à facettes, fusionnée en un seul buffer ;
  - objectif de 60 images/s sur un portable récent, et 30 en mobile ;
  - sur mobile, la salle est plus basse (480 px) et la caméra un peu plus haute.

## 3. Barre d'outils et filtres

- **Toujours visibles** :
  - recherche (pseudo **ou mule**) ;
  - classe ;
  - recruteur ;
  - tri : plus anciens, derniers arrivés, pseudo A→Z, nombre de mules, avertissements (ce dernier pour qui peut voir les avertissements) ;
  - affichage cartes ou tableau ;
  - actifs ou archivés.
- **Puces de filtres actifs** retirables une à une, plus « Tout effacer ». La puce de palier vient de la légende ou des étendards.
- **« Filtres avancés »** (panneau dépliable) : il reprend **tous les filtres actuels** qui n'ont pas leur place dans la barre :
  - rang ;
  - ancienneté, y compris le filtre d'URL `?anciennete=` ;
  - mules min et max ;
  - avertissements min et max (si `canViewWarnings`) ;
  - signalements fantôme min et max (si `canSeeGhosts`) ;
  - plage de dates ;
  - ordre croissant ou décroissant.
- Les filtres pilotent **à la fois** la liste et la 3D.

## 4. Cartes de la liste

Ce sont des dalles de pierre qui se soulèvent au survol. Chaque carte contient :
- le portrait de classe dans un médaillon de pierre ;
- le pseudo et la classe ;
- l'icône de rang, le rang et l'ancienneté (« 1 an et 3 mois ») ;
- le titre de direction s'il y en a un ;
- « {n} mules » et « Recruté par {x} » ;
- pour qui a le droit : badge d'avertissements et badge « Fantôme · {n} signalements ».

Grille de 4 à 5 colonnes sur desktop, 1 sur mobile. Le mode tableau garde les colonnes actuelles de `MembersTableList`, restylées.

## 5. La fiche parchemin

Une lettre de parchemin de 900 px de large, avec grain, bords et sceau de cire, qui s'ouvre par-dessus la page. Elle se ferme avec Échap, la croix ou un clic hors de la lettre, et le focus est piégé dedans.

### Colonne de gauche
- **Le personnage de la classe en pied, animé** : entrée, puis respiration lente. Il est posé sur un socle, avec un halo doré et quelques étincelles.
- Le nom de la classe en dessous.
- Visuels : `docs/design/assets/personnages/perso-{classe}.webp`.

### Colonne de droite
- **En-tête** : kicker (palier ou titre), pseudo en encre, « Classe · **Rang** », titre de direction.
- **Informations** :
  - « Dans la guilde depuis » (durée et date) ;
  - « Recruté par » ;
  - « Compte Ankama » (masqué par défaut, avec un bouton « Afficher ») ;
  - « Prochain palier » (nom et date estimée, ou « Au sommet »).
- **L'ascension** : les 8 paliers avec leur icône. Les paliers atteints sont en or, le palier actuel est marqué, ceux à venir sont estompés.
- **Les mules** : portrait, pseudo, classe, et l'état archivé.
- **La chronique** : repliée par défaut. C'est la liste datée des événements du membre (arrivée, montées de palier, mules ajoutées ou parties, changements de principal, départs et retours…). Source : voir spec 04, nouvel endpoint.
- **Le bloc « Réservé aux recruteurs et à la table ronde »** : il n'est visible qu'avec les droits de gestion et est décrit dans la spec 04.
- **Navigation** : « ← Fiche précédente / Fiche suivante → » dans l'ordre de la liste filtrée, et le sceau avec la position (« 12 / 152 »).

## 6. Correspondance avec l'existant (à vérifier à l'étape 0)

| Aujourd'hui | Dans le registre |
|---|---|
| Vue cartes `MembersTable` et vue liste `MembersTableList`, `ViewToggle` | Cartes en dalle et tableau, avec l'interrupteur « Affichage » |
| Filtres rang, ancienneté (+ `?anciennete=`), recruteur, mules, avertissements, fantômes, plage de dates, tri et ordre, puces, réinitialiser | Barre d'outils et « Filtres avancés » (§ 3) |
| Membres archivés (`ArchivedMembersTable*`), désarchiver | Interrupteur « Actifs / archivés » ; « Réintégrer » sur chaque archivé (spec 04) |
| Modale d'inscription `ImportMember/*` | Registre d'enrôlement (spec 04) |
| Ajout de mule à un personnage existant | Modale « Ajouter une mule » (spec 04) |
| `EditablePseudo`, `ClassDropdown`, `NotesModal`, `UpdateRecruitmentModal`, `ArchiveModal` | Actions dans la fiche (spec 04) |
| Échange principal / mule (`switch-with-mule`) | Menu de la mule dans la fiche, « En faire le principal » (spec 04) |
| Archivage d'une mule | Menu de la mule, « Archiver » (spec 04) |
| Vote fantôme, motif, compteurs | Bloc de gestion de la fiche (spec 04) |
| Lien vers les avertissements d'un membre (`/warnings/:id/:pseudo`) | Bloc de gestion de la fiche : liste et lien « Tout voir » (spec 04) |
| Liens vers les pages admin | Menu « Outils du registre » (spec 04) |
| Image de fond `members_bg.webp` | Remplacée par le fond pierre. Garder le fichier, il peut servir à la version de secours de la 3D |

## 7. Critères d'acceptation (consultation)

- **La 3D** :
  - les membres actifs apparaissent dans la salle, chacun dans le bataillon de son palier, avec la bonne classe ;
  - la table ronde et les enrôleurs sont à leur place ;
  - à 1440×900, tout tient dans le cadre sans recouvrement d'étiquettes ;
  - aucun scintillement, aucun mouvement de caméra à la souris.
- **Les filtres** : légende, étendards, classe, recherche et filtres avancés agissent sur la liste **et** la 3D, et l'URL `?anciennete=` fonctionne encore.
- **La fiche** : elle s'ouvre depuis la 3D, une carte ou une ligne. Navigation précédente et suivante, clavier complet, Échap.
- **Pour un simple membre** : il n'y a ni note, ni avertissement, ni bloc de gestion. Le serveur ne renvoie déjà pas les notes ; c'est à vérifier.
- **Qualité** :
  - Lighthouse de `/membres` à 80 ou plus en performance sur desktop, avec la 3D chargée à la demande ;
  - mention Ankama dans le pied de page ;
  - captures Playwright à 1440 et 375 px, comparées aux captures de maquette.
