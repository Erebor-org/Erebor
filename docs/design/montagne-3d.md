# Bloc « Montagne 3D » (Three.js) de l'accueil

> Décision du 7 décembre 2026 : la scène est réalisée avec **Three.js** (et non en WebGL brut). Le module de référence est porté en Three.js en gardant ses shaders, sa géométrie et sa caméra, pour que le rendu reste identique. Quand l'utilisateur demande de réduire les animations, la 3D est **figée** (rendue, sans balancement, sans braises ni défilement du sentier).

Référence : `maquettes/montagne3d.reference.js`. C'est le rendu **validé**. Le porter fidèlement : relief, couleurs, lumières, sentier, jalons, caméra. Ne pas « améliorer » le rendu sans demande.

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
| Survol d'un jalon (rayon de 22 px) ou d'un rang dans `RankList` | Le jalon grossit et une bulle HTML s'affiche : « PALIER n SUR 8 », le nom, le statut (« Palier franchi », « Tu es ici depuis… », « Dans 43 jours »), la condition et le nombre de membres, puis « Clique pour visiter ce palier » |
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
- **Résolution** : `devicePixelRatio` plafonné à 2. Grille de 150 sur ordinateur, **90 sur mobile ou sur un écran de moins de 768 px** (option `gridSize`).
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
