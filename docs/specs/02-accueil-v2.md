# Spec 02 : accueil v2 (montagne agrandie, table ronde, icônes de rang, logo, fond pierre)

> Lot de suite au lot 01, déjà en production. Maquette validée : `docs/design/maquettes/accueil-v2.maquette.html` (artboard **D5 · Montagne-Porte** du canevas), capture `accueil-v2.png`. Extrait de référence 3D : `montagne-v2.reference.js`.
> **Rien de ce que l'accueil affiche aujourd'hui ne disparaît.** On change le décor, la montagne et des libellés.

## 1. Ce qui change, en bref

| # | Sujet | Aujourd'hui (lot 01) | Après |
|---|---|---|---|
| 1 | Montagne 3D | Pic sur une île, bloc dans la colonne de droite du héros | **Massif enneigé sur toute la largeur de la page**, porte d'Erebor qui brille en bas, sentier en lacets bien visible, **autel des légendes** au sommet |
| 2 | Jalons de la montagne | Pastilles rondes colorées | **Icônes de rang** (les 8 nouveaux logos) en sprites |
| 3 | Bloc « Le Conseil » | `WeekCard` kicker « La table ronde », titre « Le Conseil » | Kicker **« La direction »**, titre **« La table ronde »** |
| 4 | Icônes des 8 rangs d'ancienneté | Glyphes de `rankTiers.js` (sprout, binoculars…) | **Nouveaux logos SVG** (dossier `docs/design/assets/rangs/`) partout où un rang classique est montré |
| 5 | Logo du menu | Emblème SVG dessiné en ligne dans `NavigationBar.vue` | **Logo officiel d'Erebor** (`logo-erebor.png`) |
| 6 | Fond de page | Dégradé bordeaux | **Fond pierre du registre** : texture de pierre sombre, lueur rouge en haut, montagnes en illustration au bas de la page |
| 7 | Cartes | Dégradé bordeaux, liseré or | **Dalle de pierre** (texture, biseau, coins dorés), comme les cartes du registre |

## 2. La montagne v2

### Mise en page
- La rangée de texte (titre « La montagne t'attend, {pseudo}. », phrase d'accroche, légende des 8 paliers) passe **au-dessus** de la scène, sur toute la largeur du contenu.
- La scène 3D occupe **toute la largeur de la fenêtre** (bord à bord, hors du `max-width` du contenu), **900 px de haut** sur desktop, avec un fond dégradé crépuscule derrière le canvas (voir la maquette). Mobile : 520 px de haut, grille allégée (comme aujourd'hui).
- Étiquettes HTML projetées sur la scène : **« LA PORTE D'EREBOR »** (au-dessus de la porte) et **« L'AUTEL DES LÉGENDES »** (au-dessus de l'autel). Elles ne captent pas la souris.
- La bulle de survol et le panneau de visite (à droite) restent, avec **l'icône du rang** en en-tête.
- Le reste du héros (« toi », nuages, bouton pause, version de secours, Échap, focus) ne change pas.

### Rendu
Tout est dans `montagne-v2.reference.js`, méthode `init()`. À porter dans `frontend/src/three/mountainData.js` et `mountainScene.js`, **en gardant l'API publique** de `createMountain` et le composant `Mountain3D.vue`.
- **Relief** : massif large, rectangulaire, sans dessous visible. Pic concave au centre-arrière, contreforts couleur rouille, chaînes en arrière-plan, creux de lac devant avec plans d'eau. La grille passe de 150×150 à 240×130 sur desktop. Sur mobile, la réduire (environ 120×65).
- **Couleurs** : roche, rouille et neige. Le soleil est plus froid, et la brume va vers `(.2,.12,.14)` sur `smoothstep(14.,34.)`.
- **Porte** : la géométrie de la grande porte réduite (`GS = 0.42`) au pied du massif. Les braseros et la lueur dorée sont animés.
- **Autel** : petit dais au sommet (`AK = 0.3`), avec un rai de lumière étroit et additif.
- **Sentier** : lacets sur la face avant, de la porte au sommet (`pathXZ`). Ruban de 0,1 de large, halo de 0,32, liseré sombre dans le shader. L'or plein court jusqu'au palier du membre, avec des tirets au-delà, comme aujourd'hui.
- **Jalons** : `gl.POINTS` texturés par l'atlas `rangs-atlas.png` (8 cases de 128 px, dans l'ordre Néophyte → Légende). La taille et les états (passé, actuel qui pulse, à venir, survolé, visité) restent ceux d'aujourd'hui.
- **Caméra** : cible `[0, 1.9, -0.3]`, distance 12, tangage 0,08, balancement ±0,07. La souris garde l'orientation douce, sauf avec `reducedMotion`.

### Image de secours
- `assets/montagne-secours.webp` est à régénérer à partir de la nouvelle scène : une capture à 1440 px de large.

## 3. Renommage « Conseil » → « table ronde »

- `HomeView.vue` :
  - le `WeekCard` reçoit `kicker="La direction"` et `title="La table ronde"` ;
  - le message vide devient « Personne à la table ronde pour l'instant. ».
- `StyleguideView.vue` : mêmes libellés.
- `IsoIcon.vue` : le commentaire « Table ronde (le Conseil) » devient « Table ronde ».
- `docs/roadmap.md` : le lot 2.4 « Le Conseil » devient « La table ronde ».
- **La clé d'API `council` ne change pas**, pour ne rien casser. On ne renomme que ce qui est affiché. Note-le dans la PR.
- Cherche aussi « Conseil » dans les textes visibles : titres, aria-label, `title`, messages. Le rang « Conseiller » **garde son nom** : c'est le nom d'un rang, pas celui du groupe.

## 4. Nouveaux logos des rangs (8 d'ancienneté et 5 de fonction)

- **Fichiers** : `docs/design/assets/rangs/rang-{neophyte,explorateur,sentinelle,gardien,veteran,seigneur,hero,legende}.svg`. Il y a aussi des PNG en 128 px et l'atlas `rangs-atlas.png` pour la 3D.
- À copier dans `frontend/src/assets/rangs/`.
- **Un seul point d'entrée** : `rankTiers.js` (`getRankVisual`) renvoie désormais, pour un rang classique, l'URL du SVG (par exemple un champ `img`). `RankBadge`, `RankDiamond`, `RankList` et `RankStaircase` l'affichent. Les mêmes icônes servent aussi à la légende des paliers, à la bulle de la montagne, au panneau de visite et aux jalons 3D.
- **Rangs de fonction** (Enrôleur, Troubadour, Conseiller, Main du roi, Vieux roi) : ils ont aussi leur logo, dans la même famille dorée, avec un **détail rouge bordeaux** qui les distingue des rangs d'ancienneté :
  - `rang-enroleur.svg` : livre ouvert et plume ;
  - `rang-troubadour.svg` : luth ;
  - `rang-conseiller.svg` : parchemin scellé ;
  - `rang-main-du-roi.svg` : gantelet ;
  - `rang-vieux-roi.svg` : couronne.
  - Ils remplacent les glyphes actuels (flag, megaphone, scroll, gauntlet, crown) dans `rankTiers.js`.
  - Le rang est reconnu **par son nom** (la base n'a pas d'identifiant fixe). Un rang de fonction futur, sans logo, garde un glyphe générique.
  - Atlas : `rangs-fonction-atlas.png` (5 cases dans l'ordre ci-dessus) et `rangs-tous-atlas.png` (13 cases : les 8 rangs d'ancienneté, puis les 5 de fonction).
- Les SVG sont dorés avec un contour sombre. Ils doivent rester lisibles à 18 px sur fond clair (thème clair) : vérifie-le, et propose une variante si besoin.

## 5. Logo du menu

- `NavigationBar.vue` : remplacer les deux emblèmes SVG en ligne (`svg.brand-emblem`, lignes 186 et 196) par un `<img>` du logo d'Erebor, affiché en 46 px. Source : `logo-erebor-512.png` fourni (512 px, net sur écran haute densité), redimensionné au build ou via `srcset` ; `assets/erebor_logo.png` (100×110) est le même logo, garde-le si le rendu est net. Ajoute `alt=""`, car le mot « EREBOR » est déjà écrit à côté.
- Même logo en favicon si ce n'est pas déjà le cas : c'est une question, ne pas le faire sans réponse.

## 6. Fond pierre et cartes en dalle (thème Royaume)

À poser **au niveau du thème Royaume**, pas page par page, pour que le registre (spec 03) et les pages suivantes en profitent. **Le thème clair ne change pas.**
- **Fond de page** : lueur radiale rouge en haut (`ellipse 80% 40% at 60% 12%`), par-dessus la texture `pierre-sombre.webp` en mosaïque (512 px), sur `#0e0809`.
- **Illustration du bas de page** : `montagnes.webp`, calée en bas, sur 640 px de haut, opacité 0,55, sans capter la souris. Le contenu passe au-dessus (`position: relative`).
- **Cartes « dalle »** : texture `pierre.webp` sous un dégradé bordeaux vers noir, liseré or à 30 %, biseau (ombres internes) et coins dorés en L. Au survol, le liseré se renforce et un halo or apparaît. Les CSS exactes sont dans la maquette : classes `.realm`, `.slab`, `.slab::before`, `.peaks-bottom`, `.carved`. Les traduire en tokens et utilitaires, par exemple une variante `FramePanel variant="pierre"`, puis les documenter dans `tokens.md` et `/styleguide`.
- Sur l'accueil, deviennent des dalles : les 3 cartes « Cette semaine au royaume », le bandeau « La guilde ce mois-ci » et les 2 cartes « bientôt ».
- **Poids** : les textures pèsent 9, 20 et 27 Ko en WebP. Les servir depuis `frontend/src/assets/textures/`.

## 7. Critères d'acceptation

- La montagne remplit la largeur de la fenêtre de 1280 à 1920 px. Porte, sentier, autel et 8 jalons sont visibles sans défilement dans la scène.
- Les jalons montrent les icônes de rang, et le jalon du membre pulse.
- Clic et clavier ouvrent le panneau de visite. Échap le ferme.
- Le texte « Conseil » n'apparaît plus comme nom du groupe dirigeant, nulle part dans l'interface.
- Les nouveaux logos de rang apparaissent partout où un rang classique est affiché, sur l'accueil, les badges et `/styleguide`.
- Le logo d'Erebor est dans le menu, sur toutes les pages.
- En thème Royaume, l'accueil a le fond pierre et les cartes en dalle. Le thème clair reste lisible et inchangé.
- Il n'y a pas de régression de performance : 60 images/s sur un portable récent, boucle en pause hors écran. Le Lighthouse de `/home` ne baisse pas de plus de 5 points.
- Captures Playwright à 1440 et 375 px, comparées à `accueil-v2.png`.
