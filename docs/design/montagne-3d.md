# Bloc « Montagne 3D » (Three.js) de l'accueil

> Décision du 7 décembre 2026 : la scène est réalisée avec **Three.js** (et non en WebGL brut). Le module de référence est porté en Three.js en gardant ses shaders, sa géométrie et sa caméra, pour que le rendu reste identique. Quand l'utilisateur demande de réduire les animations, la 3D est **figée** (rendue, sans balancement, sans braises ni défilement du sentier).

> **Montagne v2 (lot 2.1b, 8 décembre 2026)** : la référence est désormais `maquettes/montagne-v2.reference.js` (spec `docs/specs/02-accueil-v2.md`). Le massif enneigé remplit toute la largeur de la fenêtre (900 px de haut, 520 px sous 768 px), sur un ciel crépuscule (`--m3d-sky`, local au composant). La porte d'Erebor brille au pied du sentier, l'autel des légendes est au sommet avec son rai de lumière, et les étiquettes HTML « La porte d'Erebor » et « L'autel des légendes » suivent la scène (`onFrame(markers, pois)`). Les jalons portent l'icône de leur rang (atlas `assets/rangs/rangs-atlas.png`, `flipY = false`, tailles 28 / 40 / 26 px). La bulle et le panneau de visite affichent cette icône. Caméra : cible `[0, 1.9, -0.3]`, distance 12 (3,8 en visite), tangage 0,08, balancement ±0,07. Grille : 240 × 130, ou 120 × 65 sur mobile. Si le membre est Légende, l'étiquette de l'autel passe à droite de la sienne (et se masque sous 640 px). Image de secours : capture de la scène v2 en 1440 × 900 (palier Gardien). Les sections ci-dessous décrivent la v1 : elles restent valables pour les interactions, l'architecture, les performances et l'accessibilité.

Référence v1 : `maquettes/montagne3d.reference.js`. C'est le rendu **validé**. Le porter fidèlement : relief, couleurs, lumières, sentier, jalons, caméra. Ne pas « améliorer » le rendu sans demande.

## Ce que l'on voit

- **Une vraie montagne au relief naturel**, générée par le code :
  - un pic principal et 4 sommets secondaires, avec des arêtes ;
  - les couleurs suivent le relief : herbe et terre sombres en bas, roche sur les pentes raides, neige en altitude (pas sur les parois trop pentues) ;
  - elle se dresse sur une **île rocheuse qui flotte**, à la côte irrégulière.
- **L'éclairage** : un soleil couchant chaud à droite, un contre-jour rouge à gauche et en arrière, une brume légère au loin.
- **Le sentier doré en lacets** monte jusqu'au sommet :
  - la partie déjà parcourue est en or plein ;
  - la suite est en tirets clairs qui défilent doucement vers le haut ;
  - un halo large et doux l'accompagne.
- **8 jalons** sont posés sur le sentier, un par rang d'ancienneté, de Néophyte en bas à Légende au sommet :
  - les rangs franchis sont dorés ;
  - le rang actuel est le plus grand, pulse, et porte l'étiquette HTML « RANG · TOI » ;
  - les rangs à venir sont clairs.
- **Des braises dorées** montent autour. **Des nuages** (en HTML et CSS, pas dans le WebGL) passent derrière et devant le bas de l'île.

## Interactions

| Action | Effet |
|---|---|
| Rien | La montagne se balance lentement (±0,3 rad) et flotte légèrement |
| Souris sur le bloc | Elle s'oriente doucement vers la souris |
| Survol d'un jalon (rayon de 22 px, 24 px en v2) ou d'un rang dans `RankList` | Le jalon grossit et une bulle HTML s'affiche : « PALIER n SUR 8 », le nom, le statut (« Palier franchi », « Tu es ici depuis… », « Dans 43 jours »), la condition et le nombre de membres, puis « Clique pour visiter ce palier » |
| Clic sur un jalon ou sur un rang de la liste | **Visite** : la caméra tourne et zoome sur le jalon. Un panneau s'ouvre avec la condition détaillée, le nombre de membres, quelques pseudos, un lien vers le registre filtré sur ce rang, les boutons « ← Descendre » et « Monter → », et « Revenir à la vue d'ensemble » |
| Bouton « Figer la montagne » | Arrête le balancement |
| Touche Échap pendant une visite | Retour à la vue d'ensemble (à ajouter : ce n'est pas dans la maquette) |

**Toutes les étiquettes, bulles et panneaux sont en HTML**, positionnés grâce aux positions écran des jalons que renvoie le module à chaque image (`onFrame`). Mettre à jour leur `transform` directement (une ref par élément), **sans passer par un état réactif à chaque image**.

## Architecture Vue proposée

- `useMountain(canvasRef, options)` : un composable qui enveloppe `createMountain`. Il gère le cycle de vie : création au montage, `destroy()` au démontage.
- `<Mountain3D :current-rank :ranks @visit>` : le composant qui contient le canvas, les nuages, l'étiquette « toi », la bulle de survol, le panneau de visite et le bouton pause.
- `RankList` (dans le héros) et `Mountain3D` partagent l'état du jalon survolé et du jalon visité, via des props et événements ou un petit store.
- `Mountain3D` est **chargé à la demande** (`defineAsyncComponent` ou import dynamique) pour ne pas alourdir le premier affichage.

## Performances

- **Une seule boucle `requestAnimationFrame`**, mise en pause :
  - quand le bloc sort de l'écran (`IntersectionObserver`) ;
  - quand l'onglet est caché (`visibilitychange`).
- **Résolution** : `devicePixelRatio` plafonné à 2. Grille de 150 sur ordinateur, **90 sur mobile ou sur un écran de moins de 768 px** (option `gridSize`). En v2 : 240 colonnes × 130 lignes, et 120 × 65 sur mobile.
- **Le maillage n'est calculé qu'une fois.** Si le calcul bloque l'affichage plus de 100 ms sur un petit appareil, le faire en Web Worker.
- **Libérer les ressources** (buffers, programmes, boucle) au démontage.
- **Perte du contexte WebGL** : afficher la version de secours.

## Version de secours (obligatoire)

Elle s'affiche quand :
- WebGL n'est pas disponible ou que le contexte est perdu ;
- l'utilisateur a demandé de réduire les animations (dans ce cas, **la 3D figée**, voir la décision en tête de page) ;
- l'appareil est très faible (facultatif).

Contenu : une illustration statique (le même rendu exporté en image une fois, ou la montagne isométrique en SVG de la maquette D1), **avec la même `RankList` et les mêmes informations**. Rien ne doit être disponible uniquement dans la 3D.

## Accessibilité

- Le canvas a `role="img"` et un `aria-label` qui décrit la scène et le rang du membre.
- Les interactions passent aussi par `RankList` : de vrais boutons, focus visible, Entrée pour visiter, Échap pour sortir.
- Le panneau de visite est un `<aside>` étiqueté, avec un focus déplacé dessus à l'ouverture et rendu à la fermeture.
- Le bouton pause a `aria-pressed`.
