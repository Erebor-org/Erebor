# Spec 11 : les Roues (roue des membres, des classes, des nombres)

> Roadmap : lot 2.8 (partie Roues). Maquettes : rangée **P** du canevas (artboards **P1 à P4** et le composant **Roue3D**), https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d.
> Référence 3D : `docs/design/maquettes/roues-roue3d.reference.js`, le code WebGL de la maquette (géométrie, caméra, lumières, texture de la face, algorithme du tirage). Captures : `docs/design/maquettes/roues-*.png`.
>
> **Règle d'or : les roues gardent leur fonctionnement.** Mêmes trois roues, mêmes routes, même tirage équitable, élimination ou tirage direct, cocher par rang, annuler, remettre en lice. On améliore l'UX et l'UI, et on branche ce qui a été livré depuis : les portraits du jeu, les sexes, l'apparence (skin, titre, ornement), la couronne et l'ouverture de la fiche.

## 0. Les décisions (Damien, 15 décembre 2026)

| Sujet | Décision |
|---|---|
| Périmètre | **Restyle et UX seulement.** Pas de nouvelle option de tirage dans ce lot (voir § 10). |
| La roue | **Une vraie roue 3D** (Three.js), commune aux trois pages. C'est la seule scène 3D de ces pages. |
| Le gagnant | **Debout sur son socle**, en fausse 3D (`StandingFigure`). Il porte son skin, sa plaque, son titre, son ornement au-dessus de la tête et sa couronne s'il en a une. |
| Livrables | Maquettes (rangée P), cette spec, le prompt Claude Code. |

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

- **Les routes ne changent pas.** Les trois pages gardent leur URL et leur titre : « La roue des membres », « La roue des classes », « La roue des nombres ».
- **Le cadre commun (`WheelPage`)** :
  - le fond Royaume ;
  - le sur-titre « LES ROUES · TIRAGES AU SORT », le h1 et une phrase ;
  - à droite, **les onglets** Membres / Classes / Nombres : des liens, l'onglet actif en or plein, avec `aria-current="page"`.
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
  - l'ornement dépend du palier :

    | Rangs | Ornement |
    |---|---|
    | Néophyte, Explorateur | Recrue (177) |
    | Sentinelle, Gardien | Membre (178, `assetId` à vérifier) |
    | Vétéran, Seigneur | Vétéran (179) |
    | Héro, Légende | Héros de guilde (180) |

  - Une ligne discrète le dit : « Aucun titre ni ornement équipé : on montre ceux de son rang. »
  - Ces ornements sont aussi des récompenses d'entraide (spec 10) : à confirmer à l'étape 0. La maquette, qui n'a pas l'ornement Membre, met Recrue jusqu'à Gardien.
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

## 5. La roue des classes (`/roue/classes`, maquette P2)

- **À gauche, « Les classes »** :
  - la grille des 20 classes, chacune avec son portrait du pack et son nom ;
  - une classe retirée est grisée, une classe incluse est cerclée d'or et cochée ;
  - le nom et le rôle s'affichent au survol (`title` et `aria-pressed`) ;
  - « Toutes » et « Aucune », et le compteur « 18 sur 20 » ;
  - **les classes retirées sont gardées sur l'appareil** (`erebor.roues.classes.v1`).
- **Au centre**, la roue avec le portrait et le nom de chaque classe. Il faut 2 classes au moins.
- **À droite, « La classe tirée »** :
  - **la classe en pied sur son socle** : la pose d'attente du pack (`idle(breedId, sexe, 0)`), sinon `classFigure`, sinon le portrait ;
  - la plaque avec le nom de la classe ;
  - le bouton **« Changer d'apparence »** (affichage seulement, le tirage ne change pas). Le libellé reste neutre et ne nomme pas l'apparence montrée (Damien, 15 décembre 2026) ;
  - « Relancer » ;
  - **« Derniers tirages »** : les 6 derniers résultats de la session.
- La part de la classe tirée reste en or jusqu'au tirage suivant.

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

La roue des membres reste **scellée** pendant une partie d'Erebordle : `GET /roues/membres` répond 423, et la page affiche l'avis commun (`SealedNotice`, maquette P4) avec « Reprendre ma partie » et un lien vers la roue des classes. **Les roues des classes et des nombres restent ouvertes.**

## 8. L'accessibilité et le clavier

- **Espace ou Entrée** lance la roue quand le focus n'est ni dans un champ ni sur un bouton. L'écoute vit dans la page, pas dans l'application, et se retire au démontage.
- **La roue** porte `role="img"` et un `aria-label` (« Roue de tirage, 12 parts »). Le résultat est annoncé par la ligne d'état.
- **Les cibles tactiles** font 44 px au moins. **Les contrastes** sont de 4,5:1 au moins (le texte sur l'or est foncé).
- **`prefers-reduced-motion`** coupe la rotation au repos, les tours complets, les paillettes, le battement du pointeur et la respiration du personnage.

## 9. Le code

- **À créer** :
  - `components/roues/` : `WheelPage.vue`, `WheelStage3D.vue` (Three.js, chargé à la demande), `WheelFallback2D.vue`, `WheelTicker.vue`, `WheelWinner.vue` (révélation membre) et `ClassResult.vue` ;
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
    - une seule requête pour les apparences.

## 10. Hors de ce lot (idées notées, non retenues pour l'instant)

- **D'autres options de tirage** :
  - plusieurs gagnants d'un coup ;
  - des filtres par classe, recruteur ou ancienneté calculée ;
  - les mules dans la roue.
- **Le défi reroll** : tirer aussi le sexe, un skin de la classe et un élément.
- **Le tirage officiel côté serveur**, journalisé (`guild_event`) et annoncé sur Discord via n8n, pour les événements de guilde. Il s'appuierait sur le lot 3.1 (événements).
