# Spec 11 : les Roues (roue des membres, des classes, des nombres)

> Roadmap : lot 2.8 (partie Roues). Maquettes : rangée **P** du canevas (artboards **P1 à P4** et le composant **Roue3D** ; P5 relève de la spec 08.1), https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d.
> Référence 3D : `docs/design/maquettes/roues-roue3d.reference.js`, le code WebGL de la maquette (géométrie, caméra, lumières, texture de la face, algorithme du tirage). Captures : `docs/design/maquettes/roues-*.png`.
>
> **Règle d'or : les roues des membres et des nombres gardent leur fonctionnement** (même tirage équitable, élimination ou tirage direct, cocher par rang, annuler, remettre en lice). **La roue des classes devient « Construis ton équipe »** (§ 5), toujours tirée à la roue. On améliore l'UX et l'UI, et on branche ce qui a été livré depuis : les portraits du jeu, les sexes, l'apparence (skin, titre, ornement), la couronne et l'ouverture de la fiche.

## 0. Les décisions (Damien, 15 décembre 2026)

| Sujet | Décision |
|---|---|
| Périmètre | **Restyle et UX seulement** pour les roues des membres et des nombres : pas de nouvelle option de tirage (voir § 10). La roue des classes est refondue (ligne suivante). |
| La roue | **Une vraie roue 3D** (Three.js), commune aux trois pages. C'est la seule scène 3D de ces pages. |
| Le gagnant | **Debout sur son socle**, en fausse 3D (`StandingFigure`). Il porte son skin, sa plaque, son titre, son ornement au-dessus de la tête et sa couronne s'il en a une. |
| Livrables | Maquettes (rangée P), cette spec, le prompt Claude Code. |
| Roue des classes | Elle devient **« Construis ton équipe »** (§ 5) : du solo au B8. On peut **fixer les classes dont on est sûr** et **ne laisser sur la roue que ses hésitations** ; la roue tire les places restantes. Chaque carte montre les rôles Ankama et la complexité en étoiles, et le bilan dit ce qui manque et si l'équipe est difficile. La roue et le hasard restent au centre. |
| Paliers et fiche (15 décembre, soir) | Un sélecteur **Leveling / Niveau 200** met l'élément conseillé sous chaque personnage (§ 5.7). Chaque classe a une **fiche** : rôles, ce que fait chaque voie élémentaire, éléments en leveling et à 200, Dofusbook des membres (mules comprises), liens vers les guides (§ 5.8). Les liens de stuffs du profil sont un lot à part (spec 08.1, maquette P5). |

## 1. Ce qui existe (audit du 15 décembre 2026, commit `ee120b2`)

- Il y a trois vues : `WheelView.vue` (663 lignes), `WheelClassesView.vue` (374) et `NumberWheelView.vue` (326).
  - Chacune recopie le dessin canvas 2D, l'animation et l'overlay plein écran.
  - Elles partagent `utils/wheelPalette.js`.
- Les routes sont `/roue/membres` (`sealed: true`), `/roue/classes` et `/roue/nombres`. Les anciennes `/wheel*` redirigent.
- Le code mort est `components/WheelCanvas.vue`, `stores/memberWheelStore.ts` et `services/characterService.ts` : aucune vue ne les importe.
- La roue des membres lit `GET /characters/` et `GET /ranks`. C'est lourd : mules, pseudo Ankama et notes arrivent alors qu'ils ne servent pas.
- Les défauts relevés :
  - le portrait est toujours celui de l'homme de la classe (`getIcon(className)` sans `who`) ;
  - pas d'apparence, pas de couronne, et le portrait n'ouvre pas la fiche ;
  - au-delà d'environ 40 membres, les pseudos sont illisibles ;
  - la sélection et les éliminations sont perdues au rechargement ;
  - pendant le tirage, un second `<canvas ref="wheelCanvas">` plein écran remplace le premier, et ça ne tient que par chance ;
  - `Math.random()` avec `Math.floor` ;
  - confettis et emojis 🎉 ;
  - ancien style (`glass-card`).

## 2. La structure commune

- **Les routes ne changent pas.** Les titres des pages sont « La roue des membres », « Construis ton équipe » (route `/roue/classes`) et « La roue des nombres ».
- **Les libellés changent** : dans `utils/navigation.js`, « Roue des classes » devient « Construis ton équipe », avec la description de la tuile de l'accueil.
- **Le cadre commun (`WheelPage`)** :
  - le fond Royaume ;
  - le sur-titre « LES ROUES · TIRAGES AU SORT », le h1 et une phrase ;
  - à droite, **les onglets** Membres / Équipe / Nombres : des liens, l'onglet actif en or plein, avec `aria-current="page"`.
- **La mise en page de bureau** a trois colonnes, **la roue au centre** :
  - à gauche, ce qu'on met dans la roue ;
  - au centre, la roue, le bouton « Lancer la roue » (avec le rappel `Espace`) et une ligne d'état ;
  - à droite, le résultat et ce qui s'y rapporte.
- **Sur téléphone** (maquette P4), dans l'ordre :
  - la roue en pleine largeur, puis le bouton ;
  - les deux colonnes repliées en volets dessous ;
  - le résultat en plein écran.
- **Le style** : `FramePanel` et dalles de pierre, `ButtonRoyal` (or pour lancer, contour pour le reste), Cinzel pour les titres, tokens de `docs/design/tokens.md`. Ni emoji ni `glass-card`.

## 3. La roue en 3D (`WheelStage3D`)

Un composant unique, utilisé par les trois pages.

### 3.1 Ce qu'il reçoit et renvoie

- **Props** :
  - `segments` : `[{ key, label, image? }]`, dans l'ordre d'affichage ;
  - `highlight` : l'index mis en valeur, ou -1 ;
  - `spinRequest` : `{ id, index }`. Un nouvel `id` lance l'animation vers `index`.
- **Événements** :
  - `done(index)` à l'arrêt ;
  - `tick(index)` quand la part sous le pointeur change (pour le bandeau).
- **Le parent choisit le résultat avant l'animation** (voir 3.4). La roue ne fait que montrer le tirage.

### 3.2 La scène

Les valeurs exactes sont dans `roues-roue3d.reference.js`.

- **Three.js**, chargé à la demande, comme la montagne et le socle de l'Apparence. **Un seul canvas 3D par page** : le gagnant est en fausse 3D.
- **La roue de la fortune d'Erebor**, posée sur un socle de pierre :
  - **la face** est une texture dessinée sur un canvas 2D (voir 3.3) ;
  - **le bord est en or**, en relief, avec un léger biseau ;
  - **un clou d'or** marque chaque séparation (60 parts au plus) ;
  - **le moyeu est un dôme d'or**, surmonté d'une gemme rouge ;
  - **le pied et le socle** sont en pierre appareillée, avec un liseré d'or.
- **La caméra** :
  - champ de 36° ;
  - la roue est tournée de 0,30 rad autour de l'axe vertical et de -0,11 rad vers l'arrière, pour qu'on voie l'épaisseur du bord ;
  - aucun mouvement à la souris.
- **Les lumières** :
  - une lumière chaude de face ;
  - un contre-jour rouge ;
  - un reflet bas ;
  - un liseré rouge sur les bords (même famille que la montagne).
- **Le pointeur** :
  - un battant d'or avec une gemme, en SVG par-dessus le canvas, placé à la projection du haut de la roue ;
  - **il bat** à chaque clou franchi (rotation de -22°, qui retombe).
- **Au repos**, la roue tourne très lentement (0,07 rad/s). Elle s'arrête :
  - après le premier tirage ;
  - quand une part est mise en valeur ;
  - sous `prefers-reduced-motion`.
- **Les performances** :
  - le rendu est en pause hors écran (`IntersectionObserver`) et quand l'onglet est caché ;
  - DPR plafonné à 2 ;
  - libération propre au démontage ;
  - la texture est redessinée seulement quand les parts, les images ou la part en valeur changent.

### 3.3 La face : lisible de 2 à 200 parts

Le dessin est une fonction pure, testable : `utils/wheelFace.js`, `drawWheelFace(ctx, segments, options)`.

- **Les couleurs des parts** alternent bordeaux et pierre sombre. Si le nombre de parts est impair, la dernière est bronze, pour que deux voisines n'aient jamais la même couleur. Les séparations sont en or.
- **La part en valeur** (résultat, élimination en cours) passe en or, avec le texte foncé.

| Nombre de parts | Ce qui est dessiné |
|---|---|
| 2 à 48 | portrait (cercle cerclé d'or) **et** libellé, en Cinzel, dans le sens du rayon, tronqué avec « … » |
| 49 à 80 | portrait seul |
| plus de 80 | parts colorées seules, sans séparations dorées au-delà de 120 |

- **Le libellé seul**, quand aucune part n'a d'image (roue des nombres), suit les mêmes seuils. Sans image, le libellé prend toute la longueur du rayon.
- **Le bandeau « Sous le pointeur »**, sous la roue, montre le portrait et le libellé de la part sous le pointeur. Il défile pendant le tirage et s'arrête sur le résultat. **Il rend toutes les tailles de roue lisibles.** Il est marqué `aria-live="off"` : c'est la ligne d'état qui annonce le résultat.
- **Les portraits** :
  - membres : `classIcon(classe, { id, sex })`, donc homme ou femme selon le personnage ;
  - classes : le portrait du pack ;
  - sans pack ou en cas d'erreur, l'initiale sur fond clair.

### 3.4 Le tirage (inchangé dans son principe, sûr dans sa mise en œuvre)

- **Le résultat est tiré avant l'animation**, sur la liste figée au moment du clic, avec `crypto.getRandomValues` et un rejet pour éviter le biais du modulo. Prévoir un repli sur `Math.random` si l'API manque.
- **L'angle d'arrivée** :
  - `cible = base + 2π·tours + (2π − (k + ½)·part) + écart` ;
  - `tours` vaut 5 ou 6 ;
  - `écart` est tiré dans ±30 % de la part, pour ne pas toujours s'arrêter au milieu.
  - La part sous le pointeur vaut `floor(((−θ) mod 2π) / part)`. Un test vérifie que l'arrivée tombe toujours sur `k`.
- **La durée** est de 4,3 à 5 s, en *ease-out* quartique.
- **Sous `prefers-reduced-motion`** : 0,5 s, aucun tour complet, ni paillettes ni battement.
- **Sans WebGL**, la même face est dessinée à plat (canvas 2D, roue cerclée d'or), avec le même pointeur, le même bandeau et le même tirage.

## 4. La roue des membres (`/roue/membres`, maquette P1)

### 4.1 Les données : `GET /roues/membres` (nouveau, `ROLE_USER`, scellé pendant Erebordle)

Une réponse légère, à la place de `GET /characters/` et de `GET /ranks`, au même endroit que le verrou d'Erebordle (423 « sealed »). Elle contient **les personnages principaux actifs**, pas les archivés ni les mules :

```json
{
  "members": [
    { "characterId": 12, "pseudo": "Kaelith", "class": "sadida", "breedId": 10, "sex": 1,
      "rank": { "id": 5, "name": "Vétéran" },
      "appearance": { "skin": "101_2", "title": "Score glorieux", "ornament": 58 },
      "crown": { "rank": 1, "season": "2026-11" } }
  ],
  "ranks": [{ "id": 1, "name": "Néophyte", "description": "…" }]
}
```

- `appearance` vient de `AppearanceService::cards()`, en **une seule requête** pour tous les comptes reliés.
  - Un personnage sans compte relié reçoit `appearance: null`. Le front affiche alors la pose par défaut de sa classe et de son sexe, avec **le titre et l'ornement de son rang** (§ 4.5).
  - `ladderHidden` ne masque **pas** l'apparence ici : c'est un réglage des classements.
- **Aucun pseudo Ankama, aucune note, aucun identifiant Discord.**
- `crown` est le même champ que dans le registre.

### 4.2 La colonne « Les participants »

- **Le compteur** « {n} cochés sur {total} ».
- **La recherche** porte sur le pseudo **ou la classe**, sans casse ni accents.
- **« Tout cocher » et « Tout décocher »**.
- **« Cocher par rang »** :
  - les puces de rangs **de `ranks` (le rang enregistré, comme aujourd'hui)**, triées par id, chacune avec son effectif ;
  - un clic coche ou décoche les membres de ce rang qui ne sont pas éliminés ;
  - la puce reste pressée tant qu'elle est active.
- **Le filtre d'affichage** Tous / Cochés / Éliminés.
- **La liste** affiche, pour chaque ligne :
  - une case à cocher (avec son vrai `<label>`) ;
  - le **portrait cliquable**, qui ouvre la fiche (`MemberPortrait`, spec 10.1 § 10) ;
  - le pseudo et la couronne ;
  - « Classe · Rang » ;
  - pour un éliminé : ligne barrée, case désactivée et badge « sorti 3ᵉ ».
  - La ligne cochée a un filet d'or à gauche.
- **Rien ne bouge pendant un tirage** : cases, puces et mode sont inactifs.
- **La sauvegarde** : la sélection, les éliminations (dans l'ordre) et le mode sont gardés **sur l'appareil**.
  - Clé `erebor.roues.membres.v1` dans `localStorage`, lue et écrite dans un `try/catch`.
  - Les ids qui n'existent plus sont ignorés.
  - Une ligne le dit : « Ta sélection et les éliminations restent si tu recharges la page. »

### 4.3 Le centre : la roue

- **Les parts** sont les cochés non éliminés, dans l'ordre de la liste.
- **« Lancer la roue »** est actif à partir de 2 parts. Sinon, la ligne d'état dit « Coche au moins 2 membres pour lancer la roue. »
- **La ligne d'état** (`aria-live="polite"`) affiche, selon le moment :
  - « 12 en lice · 2 éliminés » ;
  - « La roue tourne… » ;
  - « {pseudo} quitte la roue… » ;
  - « Tiré au sort : {pseudo} » ;
  - « Dernier debout : {pseudo} ».
- **En élimination**, la part tirée passe en or 1,1 s, puis elle disparaît de la roue et rejoint la liste des éliminés.

### 4.4 La colonne « Le tirage »

- **Le mode**, en deux boutons (Élimination / Tirage direct), avec une phrase d'explication. Il **remplace la case « Tirage instantané »**, sans rien changer à son effet :
  - Élimination : on retire le tiré jusqu'au dernier debout ;
  - Tirage direct : le tiré gagne, personne n'est retiré.
- **« Annuler la dernière élimination »**, comme aujourd'hui.
- **« Remettre tout le monde en lice »** : vide les éliminations et le gagnant, **et garde la sélection**. L'ancien « Réinitialiser » vidait aussi la sélection : on le fait maintenant avec « Tout décocher ».
- **« Plein écran »** (pour un stream) : `requestFullscreen` sur le bloc de la roue, Échap pour sortir. Il remplace l'overlay noir actuel.
- **« Les éliminés »**, numérotés dans l'ordre de sortie, le dernier marqué « dernier ».

### 4.5 La révélation du gagnant

**Quel que soit le mode, le gagnant est toujours montré avec son titre et son ornement** (décision du 15 décembre) :
- en tirage direct, après chaque tirage ;
- en élimination, quand il n'en reste qu'un.

**Le titre et l'ornement affichés** :
- ceux que le membre a équipés (page Apparence) ;
- **sinon, ceux de son rang d'ancienneté**, calculé comme sur l'accueil :
  - le titre est le nom du rang (« Néophyte » … « Légende ») ;
  - l'ornement est celui du rang (décision du 15 décembre, qui remplace le tableau par paliers 177 à 180 de la v8) : un ornement par rang d'ancienneté, rangé dans `RewardCatalog::RANK_ORNAMENTS` (Néophyte 1, Explorateur 7, Sentinelle 22, Gardien 23, Vétéran 21, Seigneur 125, Héro 74, Légende 80) ;

  - Une ligne discrète le dit : « Aucun titre ni ornement équipé : on montre ceux de son rang. »
- Pour un membre qui n'a pas de compte relié, c'est la même règle.

**Elle s'ouvre sur le bloc de la roue** (pas une fenêtre de toute la page). On y voit :

- le sur-titre « LE SORT A DÉSIGNÉ » (direct) ou « LE DERNIER DEBOUT » (élimination) ;
- **`StandingFigure`** avec :
  - le skin du membre, sinon la pose par défaut de sa classe et de son sexe ;
  - **la plaque, le titre et l'ornement au-dessus de la tête** (`DofusOrnament`, joué une fois), jamais par-dessus ;
  - le halo, le socle en fausse 3D et la respiration ;
- le pseudo en Cinzel doré, avec la couronne ;
- « Classe · Rang » ;
- **des paillettes d'or** (CSS, quelques secondes) **à la place de `canvas-confetti`**. Retirer la dépendance si plus rien ne l'utilise ;
- trois boutons :
  - « Voir sa fiche » (ouvreur commun) ;
  - « Revoir la roue » (ferme la révélation) ;
  - « Relancer » (direct) ou « Nouveau tirage » (élimination : remet tout le monde en lice).
- **Le focus** va sur le pseudo à l'ouverture et revient au bouton « Lancer » à la fermeture. Échap ferme.
- **Après la révélation, le gagnant reste affiché** dans la colonne « Le tirage », sous le sur-titre « LE GAGNANT » (élimination) ou « LE DERNIER TIRÉ » (direct). On y voit :
  - la petite figure sur son socle ;
  - l'ornement avec le titre au-dessus ;
  - le pseudo et le titre ;
  - le bouton « Revoir la révélation ».

  Il disparaît au tirage suivant, quand on change la sélection, et quand on remet tout le monde en lice.

## 5. Construis ton équipe (`/roue/classes`, maquette P2)

> Décision du 15 décembre : la roue des classes devient **« Construis ton équipe »**. **La roue et le hasard restent au cœur du jeu** : chaque personnage de l'équipe est tiré par la roue, jamais choisi dans une liste. Inspiration : le *Team Builder* de yusonara.com (rôles par classe, bilan de la composition).

La route reste `/roue/classes`. L'onglet et le menu s'appellent maintenant « Équipe » et « Construis ton équipe ».

### 5.1 Les rôles des classes

Les **rôles officiels d'Ankama** sont trois par classe, avec un vocabulaire de 8 rôles : Dégâts, Tank, Protection, Soin, Placement, Entrave, Amélioration, Invocation. On les range dans `utils/classRoles.js` (une table, testée).

| Classe | Rôles | ★ | | Classe | Rôles | ★ |
|---|---|---|---|---|---|---|
| Féca | Tank, Protection, Entrave | 2 | | Sacrieur | Tank, Dégâts, Placement | 1 |
| Osamodas | Invocation, Soin, Amélioration | 4 | | Pandawa | Placement, Dégâts, Tank | 3 |
| Enutrof | Entrave, Invocation, Amélioration | 2 | | Roublard | Dégâts, Entrave, Placement | 5 |
| Sram | Dégâts, Entrave, Placement | 2 | | Zobal | Tank, Protection, Dégâts | 3 |
| Xélor | Placement, Entrave, Dégâts | 5 | | Steamer | Soin, Placement, Dégâts | 4 |
| Ecaflip | Dégâts, Amélioration, Soin | 4 | | Eliotrope | Placement, Dégâts, Soin | 5 |
| Eniripsa | Soin, Amélioration, Entrave | 1 | | Huppermage | Dégâts, Placement, Amélioration | 4 |
| Iop | Dégâts, Amélioration, Placement | 1 | | Ouginak | Dégâts, Tank, Entrave | 2 |
| Crâ | Dégâts, Entrave, Amélioration | 1 | | Forgelance | Dégâts, Placement, Protection | 3 |
| Sadida | Invocation, Entrave, Soin | 3 | | Bellaphone | Dégâts, Placement, Amélioration | 2 |

- **★ : la complexité, de 1 à 5 étoiles**, celle de l'écran de création de personnage (relevé de Damien, 15 décembre 2026) :
  - 1, très accessible ;
  - 2, accessible avec un peu de fond ;
  - 3, intermédiaire ;
  - 4, exigeante ;
  - 5, très complexe.

  Elle sert de repère : la communauté la nuance selon les mises à jour et le mode de jeu.
- **Rôles et étoiles vérifiés le 15 décembre 2026** sur la page « Classes & Sorts » de duffus.fr, qui reprend les données du jeu. Elle confirme le relevé des étoiles de Damien, corrige les rôles du Zobal (Tank, Protection, **Dégâts**) et donne ceux du Bellaphone (2 étoiles ; Dégâts, Placement, Amélioration).
- **Le titre de chaque classe**, sous son nom sur les cartes (même source) :

  | Classe | Titre | | Classe | Titre |
  |---|---|---|---|---|
  | Féca | Protecteur | | Sacrieur | Berserker |
  | Osamodas | Invocateur de créatures | | Pandawa | Bagarreur assoiffé |
  | Enutrof | Chasseur de trésors | | Roublard | Expert en explosifs |
  | Sram | Assassin | | Zobal | Guerrier lunatique |
  | Xélor | Maître du temps | | Steamer | Technomage |
  | Ecaflip | Combattant imprévisible | | Eliotrope | Créateur de portails |
  | Eniripsa | Guérisseur | | Huppermage | Mage élémentaliste |
  | Iop | Guerrier téméraire | | Ouginak | Barbare |
  | Crâ | Archer | | Forgelance | Champion immortel |
  | Sadida | Sorcier sylvestre | | Bellaphone | Héraut draconique |

  En production, prendre ces titres, les rôles et les étoiles dans les données de classe de dofusdb (synchronisation des référentiels) s'ils y sont ; sinon, les ranger dans `utils/classRoles.js`.
- **Chaque rôle a une icône et une couleur.** On les distingue aussi par le texte et la clarté, jamais par la teinte seule :

  | Rôle | Couleur | Icône |
  |---|---|---|
  | Dégâts | `#f08a7a` | épée |
  | Tank | `#d2a679` | rempart |
  | Protection | `#8fb6d8` | bouclier |
  | Soin | `#9be07a` | cœur et croix |
  | Placement | `#f6dc97` | flèches |
  | Entrave | `#c9a2ee` | cadenas |
  | Amélioration | `#f2a65a` | flèche montante |
  | Invocation | `#7fd8cc` | étincelle |

### 5.2 Le déroulé

1. **« Combien de personnages ? »** Huit boutons : **Solo (1), Duo (2), Trio (3), B4, B5, B6, B7, B8**. B4 est choisi par défaut.
   - Changer de taille garde d'abord les classes choisies, puis les personnages tirés.
   - Une taille plus petite coupe l'équipe par la fin.
   - Les tailles plus petites que le nombre de classes choisies sont inactives.
2. **Les options**, sur la même ligne que la taille :
   - **« Une classe peut sortir plusieurs fois »** : décochée par défaut. Une classe tirée ou choisie n'est alors plus sur la roue.
   - **« La roue tire aussi l'élément »** (décochée par défaut ; § 5.7).
   - **« But de l'équipe »**, en B6 et plus seulement : **Polyvalente** (succès, donjons, quêtes, avec possibilité de faire jouer une plus petite équipe) ou **Farm** (des classes simples qui frappent fort, doublons bienvenus). C'est la distinction du guide « Les teams de 8 » de Huzounet.
3. **La barre de composition** est toujours visible, sous les options. Elle se lit comme une phrase : **« Ta B4 = Bellaphone + Zobal + Sacrieur + la roue »**.
   - **Une case dorée** est une classe choisie par le joueur (« ton choix »), avec ✕ pour la retirer.
   - **Une case bleue** est une classe tirée (« tirée »), avec ✕ pour vider la place.
   - **Une case en pointillés**, avec un dé, est une place que la roue tirera (« à tirer »).

   C'est elle qui rend évident ce qui est choisi et ce qui reste au hasard.

   Ensuite viennent **deux étapes côte à côte, numérotées 2 et 3**, chacune avec un titre sous forme de question et une phrase d'aide.

   **Étape 2 · « Tu as déjà des classes en tête ? »** (facultative)
   - Un seul bouton : **« + Choisir une classe »**. Il ouvre un sélecteur des 20 classes (portrait, nom, étoiles).
   - Un clic ajoute la classe à l'équipe, devant les classes tirées. Le sélecteur reste ouvert pour en ajouter une autre, et se ferme quand l'équipe est pleine ou avec « Terminé ».
   - Une classe déjà dans l'équipe est grisée, avec le badge « Dans l'équipe ».
   - Une ligne d'aide résume : « 3 classes choisies, 1 place pour la roue », « Aucune classe choisie : la roue tirera toute l'équipe » ou « L'équipe est pleine : retire une classe (✕) pour en choisir une autre ».
   - **Chaque place vide de l'équipe** a aussi un petit bouton **« ou je la choisis »**, qui ouvre le même sélecteur.

   **Étape 3 · « La roue tire la dernière place parmi… »** (le titre suit le nombre de places restantes)
   - Trois boutons :
     - **« Toutes les classes »** (par défaut) ;
     - **« Toutes, sauf… »** : un clic sur une classe la retire de la roue (grisée, badge « Retirée ») ;
     - **« Seulement… »** : un clic sur une classe la met sur la roue (dorée). C'est le choix pour **les hésitations**.
   - La grille n'apparaît qu'avec les deux derniers modes, avec la consigne du mode.
   - **En mode « Seulement… », des raccourcis par rôle** : « les classes qui apportent : Soin, Tank, Protection, Placement… ». Un clic met sur la roue toutes les classes qui ont ce rôle (sauf celles déjà dans l'équipe). L'idée vient du filtre « Profil recherché » du Team Builder de yusonara.com.
   - Les classes déjà dans l'équipe y sont inactives (sauf avec les doublons).
   - **La ligne de résumé** (`aria-live`) dit tout : « Tu joues Bellaphone, Zobal, Sacrieur. La roue tire le dernier personnage parmi 2 classes : Xélor, Ouginak. »

   **Pourquoi ce découpage** : la version précédente n'avait qu'une grille et un sélecteur de mode (« Je la joue » / « Sur la roue ou non »). On ne comprenait pas ce que faisait un clic. Ici, **une action = un endroit** : choisir, c'est l'étape 2 ; régler le hasard, c'est l'étape 3. La barre de composition montre le résultat.

   Exemples :
   - « Bellaphone, Zobal et Sacrieur en B4, j'hésite entre Xélor et Ouginak » : B4 ; à l'étape 2, choisir Bellaphone, Zobal et Sacrieur ; à l'étape 3, « Seulement… », Xélor et Ouginak ; puis lancer la roue.
   - « Bellaphone et Eniripsa en B6 » : B6 ; à l'étape 2, Bellaphone et Eniripsa ; à l'étape 3, laisser « Toutes les classes » ; puis « Enchaîner les 4 tirages ».
4. **La roue** (étape 4, à gauche) contient les classes encore possibles et **tire seulement les places restantes**.
   - Le bouton dit **« Tirer le personnage 2 / 4 »**.
   - Le résultat est tiré avant l'animation (§ 3.4).
   - La part tirée passe en or 0,9 s, puis **le personnage rejoint l'équipe** et sa classe quitte la roue.
   - **« Enchaîner les N tirages restants »** lance les tirages suivants l'un après l'autre, avec la même animation et une pause de 0,65 s entre deux. Ce sont toujours des tirages de roue.
5. **« Ton équipe »** (à droite, « Ton duo », « Ton trio », « Ta team B6 »…) montre une carte par place, 4 par rangée. Sur chaque carte :
   - le numéro de la place ;
   - **le personnage en pied sur son socle**, avec un **sexe tiré au hasard** au moment du tirage. Le bouton ♂/♀ change l'affichage ;
   - le nom de la classe et ses étoiles ;
   - **ses trois rôles en badges** (icône et nom) ;
   - **« Relancer »** (personnages tirés seulement).

   Les places vides montrent un « ? » : la prochaine en pointillés dorés, qui pulse doucement, les suivantes estompées.

   **Ce qui change sur les cartes** :
   - une **carte choisie** porte le badge doré « Choisie » et le bouton « Retirer » ; elle n'a pas de « Relancer » ;
   - une **carte tirée** porte le badge « Tirée », avec « Relancer » et ✕ (vider la place) ;
   - toutes les cartes affichent **la complexité en étoiles** ;
   - avec l'option, toutes les cartes montrent **l'élément** (pastille colorée et nom). Un clic le change : Terre, Feu, Eau, Air, Multi.

   Deux boutons en haut :
   - « Retirer tout ce qui a été tiré » garde les classes choisies ;
   - « Tout vider ».
6. **« Les rôles de l'équipe »** affiche, en direct, les 8 rôles avec leur compte (« ×3 ») et des petites barres.
   - Un rôle absent est grisé.
   - Une fois l'équipe complète, **un rôle essentiel absent passe en rouge, en pointillés**.

### 5.3 Le bilan (quand l'équipe est complète)

**Les rôles essentiels dépendent de la taille** :

| Taille | Essentiels |
|---|---|
| Solo | des dégâts ; de la survie (soin, tank ou protection) |
| Duo | des dégâts ; du soin ou de la protection ; du contrôle (placement ou entrave) |
| Trio | des dégâts ; du soin ou de la protection ; du placement ; de l'entrave |
| B4 et plus | des dégâts ; du soin ; un tank ou de la protection ; du placement ; de l'entrave |
| B5 et plus | en plus : de l'amélioration |

**Le verdict** :
- **« Équipe complète »** (vert) : rien ne manque ;
- **« Presque »** (or) : il manque un essentiel ;
- **« Il manque des rôles »** (rose) : il en manque deux ou plus.

Le titre le dit en clair : « Il manque du soin et de l'entrave ».

**Trois colonnes** :
- **Il manque** : chaque essentiel absent, avec une phrase. Par exemple « Du soin : personne ne soigne : les longs combats et les boss coûteront cher en potions. »
- **Points forts** : les rôles tenus deux fois ou plus (« Dégâts ×3 : de quoi finir les combats vite. »), ou « Polyvalence » s'il n'y en a aucun.
- **À toi de jouer** :
  - le conseil ;
  - les classes encore sur la roue qui apporteraient ce qui manque ;
  - **un bouton doré « Relancer {classe} parmi les classes « {rôle manquant} » »** : la roue retourne pour ce personnage, avec seulement les classes qui apportent ce rôle. C'est toujours un tirage, mais orienté vers ce qui manque ;
  - **des boutons « Relancer {classe} »** pour les personnages **tirés** qui font doublon (aucun de leurs rôles n'est unique dans l'équipe), trois au plus. **Les classes choisies par le joueur ne sont jamais proposées.** S'il n'y a rien à relancer, le conseil propose de remettre sur la roue une classe qui couvre le manque.

  Si rien ne manque : « Ton équipe est prête. Tu peux quand même relancer un personnage pour le plaisir. »
- **Le compteur de relances** (« 2 relances ») est affiché à droite du verdict.

**La difficulté de l'équipe** est un bandeau sous les trois colonnes :
- la moyenne des étoiles (« ★★☆☆☆ 2,3 / 5 ») ;
- un mot : accessible jusqu'à 2, intermédiaire jusqu'à 3,4, exigeante au-delà ;
- des alertes :
  - en solo, une classe de 4 ou 5 étoiles : « Xélor est très complexe : compte du temps pour le maîtriser » ;
  - en groupe, **deux classes de 4 ou 5 étoiles ou plus** : « 2 classes exigeantes à jouer ensemble : Xélor (5★), Huppermage (4★) » ;
  - en groupe, une seule classe à 5 étoiles : « Roublard (5★) demandera le plus d'attention ».

**Les conseils et le profil** suivent, sous la difficulté (§ 5.6).

### 5.4 Relancer un personnage

- **« Relancer »**, sur une carte ou dans le bilan, **refait tourner la roue pour cette place seulement**.
  - La roue contient les classes possibles, **sauf la classe actuelle de cette place** (et sauf les autres membres de l'équipe sans doublons).
  - Pendant le tirage, la carte est cerclée d'or.
  - Le résultat remplace la classe de la place.
  - Le bilan se recalcule.
- Il n'y a pas de limite aux relances. Elles sont comptées.
- Le bouton est inactif si la roue serait vide (toutes les autres classes retirées).

### 5.5 Sauvegarde et accessibilité

- **Gardés sur l'appareil** (`erebor.roues.equipe.v1`) : la taille, l'équipe (classe, sexe, élément, choisie ou tirée), l'option élément, le but de l'équipe, le mode de la roue (toutes, sauf, seulement) et ses classes, les doublons et le nombre de relances.
- **La ligne d'état** annonce le résultat : « Pandawa rejoint l'équipe… », puis « Personnage 3 sur 4 : 16 classes sur la roue ».
- **Chaque carte** est un `<article>` avec un `aria-label` (« Place 2 : Pandawa »).
- **Les badges de rôle** ont un texte, pas seulement une couleur.
- **Sous `prefers-reduced-motion`** : pas de pulsation, des tirages de 0,5 s.

### 5.6 Les conseils et le profil de l'équipe

Le but est de conseiller le joueur **le plus finement possible**, sans jamais présenter une opinion comme un fait : **chaque conseil affiche sa source** : le site et le titre du guide, sans lien depuis que les liens vers Huzounet et Breakflip ont été retirés (16 décembre).

**« Conseils pour ton équipe »** liste 8 conseils au plus. Chacun a un type, une icône et une bordure de couleur :
- **✓ synergie** (vert) ;
- **! vigilance** (jaune) ;
- **i information** (bleu).

Les règles sont **déclaratives**, dans `utils/teamAdvice.js` : identifiant, type, condition (classes présentes ou absentes, taille de l'équipe), texte à trous, source (libellé). Une fonction pure les évalue, et chaque règle a son test.

**Les règles de départ** :

| Règle | Condition | Exemple de texte | Source |
|---|---|---|---|
| Roublard avec placeur | Roublard et (Pandawa, Xélor ou Eliotrope), en groupe | « Roublard + Pandawa : de quoi pousser les monstres dans le mur de bombes. » | Breakflip, « Choisir son duo de classe » (placer et taper) |
| Roublard sans placeur | Roublard sans aucun des trois, en groupe | « Ton Roublard n'a pas de placeur (Pandawa, Xélor ou Eliotrope) pour envoyer les monstres dans ses bombes. » (vigilance) | idem |
| Crâ et ralentisseur | Crâ et (Enutrof ou Sadida) | « Crâ + Enutrof : les monstres avancent au ralenti pendant que le Crâ tire de loin. » | idem (profiter de la distance) |
| Mêlée tenue | (Féca, Zobal ou Pandawa) et (Iop, Sacrieur, Ouginak ou Ecaflip) | « Féca tient la mêlée pendant que Sacrieur frappe. » | idem (foncer dans la mêlée) |
| Protéger et frapper | Eniripsa et une classe de dégâts | « Eniripsa + Iop : l'un frappe, l'autre le garde en vie. » | idem (protéger et frapper) |
| Trop de classes « solo » | 3 personnages ou plus, dont 2 au moins parmi Ouginak, Xélor, Huppermage et Sram | « Ouginak et Xélor jouent surtout pour eux-mêmes : vérifie qui soutient les autres. » (vigilance) | Breakflip, « Comment choisir sa classe » |
| Classes de groupe | 2 au moins parmi Roublard, Pandawa, Eliotrope, Zobal et Eniripsa | « Pandawa et Zobal donnent leur pleine mesure en groupe. » | idem |
| Classe de groupe jouée seule | solo avec une de ces cinq classes | « Eniripsa brille surtout avec des alliés : en solo, il te manquera de l'autonomie au début. » (vigilance) | idem |
| Classe autonome | solo avec Sram, Ouginak, Xélor ou Huppermage | « Sram se débrouille très bien seul. » | idem |
| Équipe facile | groupe, moyenne de 2 étoiles ou moins, aucune alerte de difficulté | « Équipe facile à prendre en main : idéale pour découvrir ou jouer à plusieurs écrans. » (information) | étoiles de complexité |

- **Les conseils de la table ronde** sont des règles de même forme, avec la source « Conseil de la table ronde ». Ce sont les mises en garde que les guides ne donnent pas, par exemple une classe qui s'accorde mal avec une autre. **Damien et la table ronde les écrivent** dans ce fichier, par PR, au début. Une page d'administration viendra plus tard (§ 10).
- **On n'invente aucun conseil** : une règle sans source n'entre pas dans le fichier.

**« Le profil de l'équipe »** est une petite carte en SVG, à deux axes :
- **vertical** : Dégâts en haut, Soutien en bas ;
- **horizontal** : Contrôle à gauche, Encaisse à droite.

Les positions sont **calculées par nous**, d'après les rôles Ankama du § 5.1 :
- `x = ((Tank + Protection) − 0,6 × (Placement + Entrave + Invocation)) / (1,2 × n)` ;
- `y = (Dégâts − Soin − 0,5 × Amélioration) / (1,1 × n)` ;
- les deux sont bornés à ±1.

Sur la carte :
- un point gris par personnage, avec son nom au survol ;
- un gros point doré pour l'équipe ;
- une phrase : « Ton équipe penche vers les dégâts et le contrôle. », ou « … est équilibrée » sous ±0,2.

L'idée de cette carte vient de la « matrice » du Team Builder de yusonara.com (Dégâts, Soutien, Utilitaire, Tanking), **mais on n'en reprend aucune donnée ni aucun texte** : ses placements de classes sont un travail éditorial à eux.

### 5.7 L'élément de chaque personnage et le palier de niveau

- **Chaque carte montre un élément**, avec une ligne en dessous : « conseillé en leveling », « conseillé à 200 » ou « ton choix ».
- **Le palier** : au-dessus des cartes, « Éléments conseillés pour : **Leveling** (1 à 199) | **Niveau 200** (équipe) ». Par défaut, Leveling. Changer de palier change l'élément de toutes les cartes, sauf celles où le joueur a choisi lui-même.
- **Un clic sur l'élément** passe au suivant (Terre, Feu, Eau, Air, Multi). La carte affiche alors « ton choix », et le palier ne la touche plus.
- **L'option « La roue tire aussi l'élément »** (décochée par défaut) : la roue tire la classe, puis un élément au hasard parmi ceux conseillés pour le palier. Sans l'option, la carte prend le premier élément conseillé. Pas de seconde roue : l'élément apparaît avec une petite animation de pièce qui se retourne.
- On garde pour chaque personnage un **rang** dans la liste conseillée (`ei`), et non le nom de l'élément : c'est ce qui permet de changer de palier sans perdre le tirage.
- **Les éléments conseillés** viennent du guide « Les éléments des classes » de Huzounet : la colonne « leveling » pour le leveling, la colonne « équipe » pour le niveau 200. Multi y figure quand le guide le conseille. Le guide couvre 19 classes : **le Bellaphone n'y est pas encore**. En leveling, on lui conseille Eau ou Feu (décision du 16 décembre) ; à 200, c'est encore à venir. Ils sont rangés dans `utils/classRoles.js` :

  | Classe | Leveling | À 200 | Multi | | Classe | Leveling | À 200 | Multi |
  |---|---|---|---|---|---|---|---|---|
  | Féca | Eau, Feu | Feu, Multi | 3/4 | | Sacrieur | Eau, Terre | Eau, Terre | 1/4 |
  | Osamodas | Feu, Air | Terre, Feu, Air | 0/4 | | Pandawa | Eau, Air | Air, Terre | 0/4 |
  | Enutrof | Eau, Terre | Eau, Multi | 3/4 | | Roublard | Feu, Terre | Feu, Terre | 0/4 |
  | Sram | Terre, Air | Air, Eau | 2/4 | | Zobal | Terre, Eau | Eau, Air, Multi | 2/4 |
  | Xélor | Feu, Multi | Feu, Multi | 4/4 | | Steamer | Feu, Terre | Feu, Multi | 4/4 |
  | Ecaflip | Air, Eau | Feu, Eau | 3/4 | | Eliotrope | Feu, Air | Feu, Multi | 2/4 |
  | Eniripsa | Eau, Feu, Air | Air, Feu, Multi | 0/4 | | Huppermage | Terre | Terre, Multi | 4/4 |
  | Iop | Terre, Eau, Air | Terre, Feu | 2/4 | | Ouginak | Eau | Air, Eau | 0/4 |
  | Crâ | Eau, Terre | Multi | 4/4 | | Forgelance | Feu, Eau | Eau, Feu, Multi | 2/4 |
  | Sadida | Eau, Feu, Air | Air, Multi | 3/4 | | Bellaphone | Eau, Feu | à venir | à venir |

  Pour débuter, Huzounet conseille plutôt un seul élément par personnage et le plus d'éléments différents dans l'équipe.
**Les couleurs** des éléments : Terre `#c9a27a`, Feu `#f08a5a`, Eau `#6fb3e0`, Air `#9be07a`, Multi `#e8c46a`. Elles sont toujours accompagnées du nom.
- **Le bilan** compte les éléments sous le profil (« Feu ×2, Terre ×1, Eau ×1 ») et ajoute un conseil (§ 5.6).

**Les règles de conseils ajoutées** (en plus du tableau du § 5.6) :

| Règle | Condition | Exemple de texte | Source |
|---|---|---|---|
| Modèle de B4 | B4 complète | « Ta B4 suit le modèle classique : un placeur-tank (Pandawa), un soutien polyvalent (Eniripsa), un gros DPT (Crâ), plus un personnage hybride. » Si une pièce manque, la même règle dit laquelle (information). | Huzounet, « La team de 4 » |
| Un seul élément | groupe, élément activé, un seul élément pour tous (hors Multi) | « Tout le monde frappe en Feu : les monstres qui résistent à cet élément te bloqueront. Varie les éléments au début. » (vigilance) | Huzounet |
| Éléments variés | 3 éléments ou plus | « 3 éléments couverts (Feu, Terre, Eau) : tu t'adaptes aux monstres très résistants. » | Huzounet |
| Soin par l'élément | équipe sans rôle Soin, avec un Enutrof ou un Sram | « Pas de soigneur ? Ton Enutrof peut jouer Feu : ses sorts soignent en masse. » (ou le Sram en Eau, qui soigne en zone en mêlée) (information) | Huzounet, « Les éléments des classes » |
| Repère d'archétype | B4 complète : Eliotrope et Iop ; Pandawa et Huppermage ; Pandawa et Forgelance ; Pandawa et Roublard ; Pandawa et Sadida ; Pandawa, Crâ et Enutrof ; sinon 3 classes de mêlée ; sinon pas de Pandawa et beaucoup de contrôle | « Ta B4 ressemble à une « team Crâ », la solution la plus stable et polyvalente. » (information) | Huzounet, tierlist « Team de 4 » **(Dofus 2.73 : à revoir à chaque grosse mise à jour)** |
| Farm technique | B6 et plus, but Farm, des classes à 4 ou 5 étoiles | « Pour une team de farm, mieux vaut des classes simples : Xélor et Eliotrope demandent de l'attention à chaque tour. » (vigilance) | Huzounet, « Les teams de 8 » |
| Farm simple | B6 et plus, but Farm, aucune classe à 4 ou 5 étoiles | « Des classes simples à jouer : parfait pour farmer à 8 sans prise de tête. » | idem |

Pour le modèle de B4 :
- **placeur-tank** : Pandawa, Sacrieur, Zobal, Forgelance ou Féca ;
- **soutien polyvalent** : Eniripsa, Enutrof, Osamodas, Sadida, Steamer ou Ecaflip ;
- **gros DPT** : une classe dont le premier rôle est Dégâts, ou Crâ, Sadida, Iop, Sram, Xélor, Roublard.

On affiche 8 conseils au plus.

### 5.8 La fiche de classe

**Pourquoi** : en savoir plus sur une classe avant de la garder ou de la relancer, sans quitter la page.

- **Où l'ouvrir** : le bouton « Fiche » de chaque carte de l'équipe. Les tuiles des étapes 2 et 3 l'ouvrent aussi, par un appui long ou un petit bouton « i » au survol et au focus (pas par le clic, qui choisit déjà la classe).
- **Comment elle s'affiche** : un tiroir à droite (520 px) sur ordinateur, plein écran sur téléphone, avec ✕ et Échap pour fermer et le focus rendu au bouton d'origine. La maquette la montre sous les cartes, pour qu'on la voie dans le canevas.
- **Ce qu'elle contient** (maquette P2, fiche du Sacrieur) :
  - **l'en-tête** : portrait, nom, titre, étoiles de complexité, les 3 rôles Ankama ;
  - **« Les éléments »** : une ligne par voie (Terre, Feu, Eau, Air), avec ce qu'elle fait en quelques mots, « Leveling » (oui ou –), « À 200 » (oui ou –), puis la note multi-élément sur 4. Source affichée : « D'après le guide « Les éléments des classes » de Huzounet, résumé avec nos mots » ;
  - **« Dans la guilde »** : le nombre de membres qui jouent la classe (personnages et mules actifs), et jusqu'à 6 Dofusbook de membres pour cette classe (pseudo, élément et niveau, lien). **Les mules comptent, et l'on montre leur stuff** (décision du 16 décembre) : un badge « mule » les distingue, les personnages principaux passent en premier, puis le niveau le plus haut. Les stuffs mis en avant (lot 08.1) passeront en premier ; en attendant, on prend le lien Dofusbook du profil d'entraide (lot 08) ;
  - **« Pour aller plus loin »** : Duffus (page « Classes & Sorts »), Yusonara (Guide de classe et Team Builder), Dofusbook. Ces sites n'ont pas d'adresse stable par classe : on pointe vers leurs pages générales.
  - **Retirés le 16 décembre** : les stuffs d'XP en sagesse, le lien vers les stuffs PvM de Huzounet, et les liens vers Huzounet et Breakflip.
- **Les textes « ce qu'elle fait »** sont écrits avec nos mots, d'après Huzounet. On ne recopie ni ses phrases ni les données de Yusonara (qui se réserve ses données). Ils sont rangés dans `utils/classRoles.js` :

  | Classe | Terre | Feu | Eau | Air |
  |---|---|---|---|---|
  | Pandawa | mêlée, vol de vie | zone à courte portée | distance, poussée, poison | distance, poussée, retrait de PM |
  | Féca | grande zone à courte portée | longue portée, retrait de PM en zone | éloigne, retrait de portée | tacle en mêlée, retire des dégâts |
  | Crâ | poussée de zone, vol de vie | beaucoup de sorts de zone | retrait de PA et de PM en zone | poussée, marquage |
  | Enutrof | retrait de portée, gros dégâts | soin de masse, tue les invocations | retrait de PM de masse, grande poussée | retrait de PA, poussée, pods |
  | Forgelance | zone courte, attire | gros dégâts proches, vulnérabilité | zone à longue portée, attire | zone à mi-distance, poussée |
  | Eniripsa | marquage, zone, poussée | soin et zone à longue portée | soin proche, attire, désenvoûte | soin à longue portée, retrait de PM |
  | Iop | mêlée à toutes les portées | marquage multi-cible, zones qui attirent | mêlée solide, boucliers | courte et longue portée, retrait de PM |
  | Sacrieur | zone en mêlée, vol de vie de masse | zone courte, poussée, limite les soins | courte portée, attire pour les zones | mêlée, un peu de placement |
  | Sram | cible unique, plus fort sous 50 % de vie | zone, poussée | soin de masse en mêlée, survie | poison, petites zones, tacle |
  | Ouginak | mêlée, vol de vie, encaisse | retrait de PM, poussée, zone courte | longue portée, poison, pousse ou attire | mêlée, meilleur avec d'autres mêlées |
  | Osamodas | zone courte, placement, encaisse | soin et dégâts à longue portée, désenvoûte | zone courte renforcée, poison | longue portée, poussée |
  | Ecaflip | mi-distance, poussée, retrait de PA et de PM | zone et soin à longue portée | longue portée, zone en ligne | courte portée, éloigne |
  | Steamer | placement des tourelles, dégâts autour | tourelles faciles, zone renforcée | longue portée, poussée | tacle, zone courte |
  | Huppermage | marquage, poussée à longue portée | protection, vol de vie, désenvoûte | vol de vie en mêlée, survie | zone, placement, grands déplacements |
  | Zobal | zone en mêlée, vol de vie, retrait de PM | cible unique, retrait de portée, désenvoûte | poussée en ligne, retire des dégâts | zone à longue portée, retrait de PA |
  | Eliotrope | longue portée, attire, retrait de portée | zone, soin | sans ligne de vue, poison, poussée | retrait de PM, poussée |
  | Sadida | zone à longue portée, plus fort près des arbres | poison à longue portée, gros retrait de PM | vol de vie à courte portée | contagion, poison, zones |
  | Roublard | explosions renforcées, désenvoûte | mur de bombes, vol de vie en zone | zone courte, retrait de PA | longue portée, poussée, retrait de PM |
  | Xélor | cible unique par symétrie, désenvoûte | zone à longue portée, gros vol de vie | courte portée, retrait et récupération de PA | cible unique à longue portée, vol de vie de zone |
  | Bellaphone | à venir | à venir | à venir | à venir |

- **Les données de la guilde** : `GET /roues/classes/{breedId}/stuffs` (`ROLE_USER`, scellé pendant Erebordle comme `GET /roues/membres`). Réponse : `{ count, stuffs: [{ characterId, pseudo, mule, level, element, label, url }] }`, 6 stuffs au plus, membres actifs seulement, jamais de pseudo Ankama. Pour une mule, `characterId` est celui de son personnage principal. Seuls les liens en `https://www.dofusbook.net/` sont rendus. Chargé à l'ouverture de la fiche, avec un cache de 5 minutes.
- **Les liens externes** s'ouvrent dans un nouvel onglet (`rel="noopener"`). Aucun contenu de ces sites n'est chargé dans la page.

## 6. La roue des nombres (`/roue/nombres`, maquette P3)

- **« De » et « À »** : des champs numériques avec des boutons − et +.
  - Ce sont des entiers de 0 à 9999.
  - Les valeurs par défaut ne changent pas : **6 et 30**. La maquette montre 1 à 30 : ce sont des données fictives.
- **Les raccourcis** : 1 à 6, 1 à 10, 1 à 20, 1 à 100. La puce de la plage en cours est pressée.
- **La validation est affichée dans le panneau** (`role="alert"`), et le bouton est inactif tant qu'elle n'est pas réglée :
  - « À » doit être plus grand que « De » ;
  - **200 nombres au plus**.
- **L'aide** explique ce qui se passe au-delà de 48 nombres : les libellés disparaissent de la roue, et le bandeau prend le relais.
- **À droite** :
  - le nombre tiré, **gravé en grand sur une tablette de pierre** ;
  - « tiré entre {De} et {À} » ;
  - les 8 derniers tirages.

## 7. Le verrou d'Erebordle

La roue des membres reste **scellée** pendant une partie d'Erebordle : `GET /roues/membres` répond 423, et la page affiche l'avis commun (`SealedNotice`, maquette P4) avec « Reprendre ma partie » et un lien vers la roue des classes. **« Construis ton équipe » et la roue des nombres restent ouvertes.**

## 8. L'accessibilité et le clavier

- **Espace ou Entrée** lance la roue quand le focus n'est ni dans un champ ni sur un bouton. L'écoute vit dans la page, pas dans l'application, et se retire au démontage.
- **La roue** porte `role="img"` et un `aria-label` (« Roue de tirage, 12 parts »). Le résultat est annoncé par la ligne d'état.
- **Les cibles tactiles** font 44 px au moins. **Les contrastes** sont de 4,5:1 au moins (le texte sur l'or est foncé).
- **`prefers-reduced-motion`** coupe la rotation au repos, les tours complets, les paillettes, le battement du pointeur et la respiration du personnage.

## 9. Le code

- **À créer** :
  - `components/roues/` : `WheelPage.vue`, `WheelStage3D.vue` (Three.js, chargé à la demande), `WheelFallback2D.vue`, `WheelTicker.vue`, `WheelWinner.vue` (révélation membre), et pour l'équipe `TeamSizePicker.vue`, `TeamCompositionBar.vue` (la barre « Ta B4 = … »), `TeamClassPicker.vue` (étape 2), `TeamWheelPool.vue` (étape 3 : Toutes, Toutes sauf…, Seulement…), `TeamSlotCard.vue`, `RoleBadge.vue`, `RoleCoverage.vue`, `TeamReport.vue`, `TeamAdvice.vue` et `TeamProfileMap.vue`, `TeamLevelPicker.vue` (le palier, § 5.7) et `ClassSheet.vue` (la fiche, § 5.8) ;
  - `utils/classRoles.js` (rôles et étoiles de complexité des 20 classes, icônes et couleurs), `utils/teamAdvice.js` (règles de conseils sourcées) et `utils/teamProfile.js` (les deux axes du profil) et `utils/teamReport.js` (fonction pure : rôles essentiels selon la taille, verdict, points forts, personnages à relancer, classes qui combleraient un manque) ;
  - `utils/wheelFace.js` (dessin de la face) ;
  - `utils/wheelMath.js` : `pickIndex(n, rng)`, `targetAngle(theta, k, n, turns, jitter)`, `indexAt(theta, n)`, `easeOutQuart` ;
  - `composables/useWheelSave.js` (lecture et écriture de `localStorage`, en tolérant les erreurs).
- **Les trois vues** sont réécrites avec ces pièces. `router/index.js` et `utils/navigation.js` ne changent pas, sauf le libellé si besoin.
- **Le back** : la route `GET /roues/membres` (contrôleur dédié ou `CharactersController`, à dire dans le plan), dans la liste du verrou d'Erebordle.
- **À supprimer** : `components/WheelCanvas.vue`, `stores/memberWheelStore.ts`, `services/characterService.ts`, `utils/wheelPalette.js`, et `canvas-confetti` s'il n'a plus d'usage.
- **Les tests**, avec Vitest et PHPUnit :
  - `wheelMath` :
    - pour n de 2 à 200 et 1 000 tirages simulés, l'arrivée tombe toujours sur `k` ;
    - `pickIndex` reste dans les bornes et ne biaise pas (une distribution sur un générateur figé) ;
    - `indexAt` est cohérent avec `targetAngle` ;
  - `wheelFace` : les seuils 48, 80 et 120 (portraits, libellés, séparations), et les couleurs des voisines toujours différentes ;
  - `teamReport` :
    - chaque taille, de 1 à 8, avec des équipes calculées à la main (complète, presque, bancale) ;
    - les personnages à relancer ;
    - les classes proposées ;
    - le titre en français correct (« Il manque du soin et de l'entrave ») ;
  - `classRoles` : 20 classes, 3 rôles chacune, tous dans les 8 rôles connus ;
  - l'équipe :
    - sans doublons, une classe tirée n'est plus sur la roue ;
    - relancer une place n'offre jamais sa classe actuelle ;
    - changer de taille coupe l'équipe ;
    - « Enchaîner » s'arrête à l'équipe complète ;
    - une classe choisie n'est jamais sur la roue ni proposée à la relance, et reste devant les classes tirées ;
    - la roue respecte le mode de l'étape 3 (toutes, toutes sauf, seulement) ;
    - « ou je la choisis » sur une place vide ouvre le sélecteur de l'étape 2 ;
    - les tailles plus petites que le nombre de classes choisies sont inactives ;
    - les alertes de difficulté (solo, deux classes à 4 ou 5 étoiles, une seule à 5) ;
    - l'élément tiré fait partie des éléments conseillés pour la classe et le palier ; un clic passe à l'élément suivant et marque « ton choix » ;
    - changer de palier change l'élément des cartes, sauf celles marquées « ton choix » ;
    - la fiche : 4 voies par classe (le Bellaphone affiche « à venir »), « Leveling » et « À 200 » cohérents avec le tableau du § 5.7, fermeture par Échap avec retour du focus ;
    - le but de l'équipe n'apparaît qu'en B6 et plus ;
  - `teamAdvice` : chaque règle du § 5.6 se déclenche et ne se déclenche pas (une équipe pour chaque cas) ; 8 conseils au plus ; chaque conseil a une source ;
  - `teamProfile` : une équipe tout en dégâts en haut, une équipe de soutien en bas, une équipe de tanks à droite, une équipe vide « équilibrée ».
  - `useWheelSave` : JSON abîmé, ids disparus, `localStorage` indisponible ;
  - les vues :
    - le bouton est inactif sous 2 parts ;
    - rien ne bouge pendant un tirage ;
    - annuler une élimination ;
    - remettre en lice garde la sélection ;
    - la validation de la plage des nombres ;
  - l'API :
    - les champs de `GET /roues/membres` (pas de pseudo Ankama, pas de mules, pas d'archivés) ;
    - 401 hors connexion ;
    - 423 pendant une partie d'Erebordle ;
    - `appearance` null sans compte relié ;
    - une seule requête pour les apparences ;
    - `GET /roues/classes/{breedId}/stuffs` : 6 au plus, sans archivés ni pseudo Ankama, les mules comptées et montrées, 423 pendant Erebordle, 404 sur une classe inconnue.

## 10. Hors de ce lot (idées notées, non retenues pour l'instant)

- **D'autres options de tirage** :
  - plusieurs gagnants d'un coup ;
  - des filtres par classe, recruteur ou ancienneté calculée ;
  - les mules dans la roue.
- **Le défi complet** : tirer aussi un skin et un élément par personnage (le sexe est déjà tiré dans « Construis ton équipe »).
- **Partager une équipe tirée** (lien ou message Discord) et **l'enregistrer dans son profil d'entraide**.
- **Une page d'administration des conseils de la table ronde** (créer, modifier, désactiver une règle).
- **D'autres idées tirées du Team Builder de yusonara.com**, à refaire avec nos propres données :
  - placer chaque personnage sur une ligne de portée (tank, courte, moyenne, longue) ;
  - **choisir le rôle principal** de chaque personnage parmi ses trois rôles, comme le builder le permet (« rôle principal », « rôles secondaires »). Le bilan pèserait alors davantage le rôle principal ;
  - les builds Tank ;
  - **le rôle d'une classe dépend de son élément** : le Team Builder et Huzounet associent un rôle à chaque couple classe-élément (l'Eniripsa soigne dans plusieurs éléments, l'Ecaflip en Feu, l'Enutrof soigne en masse en Feu). Notre modèle s'en tient aux trois rôles par classe, plus le conseil « soin par l'élément » ;
  - **plus de paliers de niveau** : le « Guide de classe » de yusonara.com distingue moins de 100, 100 à 180 et 180 à 200. Nous n'avons que deux paliers (Huzounet : leveling, niveau 200) ; un troisième demanderait nos propres données ;
  - un guide des duos par classe (duo similaire, équilibré, antinomique).
- **Le tirage officiel côté serveur**, journalisé (`guild_event`) et annoncé sur Discord via n8n, pour les événements de guilde. Il s'appuierait sur le lot 3.1 (événements).
