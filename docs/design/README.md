# Direction artistique d'erebor-dofus.fr

> Validée en décembre 2026 (phase 0 de la refonte). Ce dossier est la référence de design pour Claude Code. En cas de doute entre ce dossier et une maquette, ce dossier l'emporte. S'il ne tranche pas, demander.

## L'idée en une phrase

Le site est **le royaume d'Erebor** : un univers sombre, rouge et or, où la progression d'un membre est **une ascension de la montagne**. Les 8 rangs d'ancienneté sont 8 jalons sur le sentier qui mène au sommet.

## Les fichiers de ce dossier

| Fichier | Contenu |
|---|---|
| `tokens.md` | Couleurs, typographies, espacements, ombres, ornements, animations : les valeurs exactes |
| `composants.md` | Les composants réutilisables et leur comportement |
| `montagne-3d.md` | Le bloc montagne en vraie 3D (WebGL) : rendu, interactions, performances, accessibilité |
| `maquettes/accueil-montagne-3d.maquette.html` | Source de la maquette validée de l'accueil (format d'un outil de maquettage : **à lire comme référence visuelle et de comportement, pas à copier tel quel**) |
| `maquettes/montagne3d.reference.js` | La montagne WebGL validée, extraite en module autonome sans dépendance : **point de départ du composant Vue** |

## Principes

1. **Univers « Royaume »** : fond noir bordeaux, accents or, rouge profond de la guilde, titres gravés (Cinzel), panneaux encadrés avec **coins dorés**.
2. **La fausse 3D est la base** de tout le site : perspective isométrique dessinée en SVG ou CSS, cartes qui basculent légèrement au survol, couches de parallaxe (nuages, braises). C'est léger et sans graphiste.
3. **Au plus une scène en vraie 3D par page**, faite avec **Three.js** (décision du 7 décembre 2026), chargée à la demande, avec une version de secours. Pour l'instant, une seule existe : **la montagne de l'accueil**. Chaque nouvelle scène se décide page par page.
4. **Deux types de pages** :
   - Les **pages vitrines** (accueil, profil…) ont droit au relief, aux animations et à la mise en scène.
   - Les **pages outils** (liste des membres, blacklist, avertissements, tri des inactifs, fantômes) gardent l'univers (couleurs, typos, cadres), mais restent **denses, lisibles et sans animation gênante**.
5. **Le membre est dans l'histoire** : on lui parle (« La montagne t'attend, Siisko »), on lui montre où il en est et ce qui vient ensuite.
6. **Toujours une sortie sobre** :
   - Tout mouvement respecte `prefers-reduced-motion`.
   - La 3D a une version de secours (si WebGL est indisponible ou trop lourd).
   - Toute information visible dans la 3D existe aussi en HTML (liste, texte).
7. **Accessibilité** :
   - Contraste du texte d'au moins 4.5:1 (3:1 pour le texte de 24 px et plus).
   - Vrais `<button>` et `<a>`, focus visible.
   - Cibles tactiles d'au moins 40 à 44 px.
   - `aria-label` sur les éléments graphiques porteurs de sens.
8. **Mobile** : toutes les pages fonctionnent à 375 px de large. La montagne y est rendue plus légère (voir `montagne-3d.md`).
9. **Aucune fonctionnalité existante supprimée** par la refonte : on la réorganise ou on la restyle.

## Ce qui est hors périmètre pour l'instant

Le « voyage d'arrivée » (histoire au défilement) et la « salle du trône » (hub isométrique) ont été maquettés puis **mis en pause**. Ne pas les implémenter.

## Images et marques

Les illustrations, icônes et sons de DOFUS appartiennent à Ankama. Depuis le lot 10 (14 décembre 2026), les visuels du jeu viennent **uniquement** du pack extrait du client Dofus 3 (`tools/dofus-assets/`, voir `assets/README.md`), jamais d'un autre site ; n'en ajouter aucun autrement. Le pied de page mentionne « Dofus et ses visuels © Ankama Games. Site de fans non officiel. »
