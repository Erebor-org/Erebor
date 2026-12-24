# Composants du thème « Royaume »

Ces composants doivent être **réutilisables** : ils servent à l'accueil maintenant, puis aux autres pages. Les ranger là où le dépôt range déjà ses composants communs. Réutiliser les composants existants quand ils font déjà le travail, en changeant seulement leur style : portraits de classe (`assets/icon_classe/*.avif`), `RankBadge` et `rankTiers.js`, les composants de `components/home/` (`StatCounter`, `PeopleDots`, `FlowCard`, `MonthlyFlowChart`, `ActivityFeed`, `RankUpsCard`, `GhostVoteStatus`).

Chaque composant est montré sur la page interne **`/styleguide`** (accessible au rôle `ROLE_OWNERS` uniquement, ou en développement seulement : à confirmer).

## Structure

- **`AppHeader`** : **c'est un restylage du `NavigationBar.vue` existant, pas une réécriture.** Garder tous les liens, conditions de rôle (dont la section GW2 de `ROLE_DAMS`), menus, `ThemeToggle` et notifications. Le style visé :
  - à gauche, l'emblème (montagne et couronne dorées) et « EREBOR » en Cinzel 22 px, `letter-spacing .18em` ;
  - au centre, la navigation en Cinzel 14 px, le lien actif en `--er-gold-light` souligné de 2 px or ;
  - à droite, l'avatar rond (fond `--er-red`, bordure or, initiale), le pseudo et le rang de fonction en or.
  - Bordure basse `rgba(212,166,72,.22)`.
  - La navigation reste **filtrée par rôle** comme aujourd'hui.
  - Sur mobile, elle se replie dans un menu.
- **`AppFooter`** : « EREBOR » en or à gauche, « Site de guilde non officiel · DOFUS et son univers © Ankama » à droite.
- **`PageShell`** : fond (dégradé radial du thème), conteneur max 1340 px, header et footer.

## Briques

- **`FramePanel`** : panneau `--er-panel` (ou dégradé), bordure `--er-line`, **coins dorés**. Option `lift` pour l'effet de survol (vitrines seulement).
- **`Kicker`** : le sur-titre en majuscules dorées.
- **`SectionTitle`** : un h2 Cinzel, avec un lien optionnel à droite (« Voir tout »).
- **`ButtonRoyal`** :
  - `primary` : fond or, texte `#1a0e0a`, Cinzel 700 ;
  - `secondary` : contour or, texte clair ;
  - `danger` : fond `--er-red` et bordure or.
  - Hauteur 46 à 50 px, rayon 0.
- **`RankDiamond`** : le losange de rang, avec 3 états (franchi, actuel, à venir). Il peut contenir l'icône du rang de `utils/rankTiers.js` (pousse, jumelles, hallebarde, bouclier…) pour rester cohérent avec `RankBadge`.
- **`RankList`** : la liste des 8 rangs en 2 colonnes, avec losange et nom. Au survol ou au focus d'un rang, il se met en surbrillance et la montagne réagit ; au clic, il est visité.
- **`AvatarStack`** : des avatars ronds qui se chevauchent (-8 px), avec « +N ».
- **`ProgressBar`** : un fond sombre, une bordure or fine et un remplissage en dégradé `#8e1b2a → #d4a648`.
- **`IsoIcon`** : de petites icônes isométriques en SVG (bloc avec bannière, parchemin, table ronde), comme dans la maquette, en 60 × 60.
- **`StatusPlate`** : la plaque de statut (lot 16), toujours une icône et un nom : losange or pour un membre (ou son rang, avec `label`), montagne argent pour un ami, bâton bronze pour un voyageur. Option `ink` sur parchemin. Le bord du portrait prend la même médaille.
- **`StatFigure`** : un grand chiffre en Cinzel 42 px avec sa légende. La valeur mise en avant est en or avec un léger halo.

## Blocs de l'accueil

- **`HeroAscension`** :
  - à gauche, sur-titre, h1 personnalisé, phrase de progression, `RankList` et boutons ;
  - à droite, **`Mountain3D`** (voir `montagne-3d.md`).
- **`WeekCard`** : une carte `FramePanel lift` avec `IsoIcon`, sur-titre, titre et contenu libre. Elle sert pour l'événement, les mouvements et la table ronde.
- **`RankStaircase`** : l'escalier des 8 rangs en **fausse 3D**, dessiné en SVG isométrique (marches de plus en plus hautes, la marche actuelle dorée avec un repère flottant). Sous chaque marche : le nom, la condition et le nombre de membres. Le code de calcul est dans la maquette (fonction `S(x, y, z)` et la boucle `steps`).
- **`ComingSoonCard`** : une carte à l'état « bientôt » pour une fonctionnalité pas encore développée. Elle garde le cadre et l'icône, montre un texte court et éventuellement un lien utile (par exemple le salon Discord). Elle disparaît quand la fonctionnalité arrive.
