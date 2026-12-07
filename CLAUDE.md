# CLAUDE.md

## Refonte « Royaume » : règles de design et de travail

- **Avant toute modification d'interface**, lire `docs/design/README.md`, puis `tokens.md`, `composants.md`, et `montagne-3d.md` pour la 3D. Ces documents font référence. Ne jamais inventer de couleurs ou de polices hors des tokens.
- Les maquettes de `docs/design/maquettes/` sont des **références visuelles et de comportement**. Ne pas les copier telles quelles : les traduire en composants Vue, Tailwind et tokens du dépôt.
- **Fausse 3D partout (SVG et CSS), plus au plus une scène en vraie 3D par page**, faite avec **Three.js** (aujourd'hui : la montagne de l'accueil). Chaque scène est chargée à la demande.
- **Deux types de pages** : les vitrines (relief et animations permis) et les outils (denses et lisibles, sans animation gênante).
- Tout mouvement respecte `prefers-reduced-motion`. Toute 3D a une version de secours. Rien n'est disponible uniquement dans la 3D.
- **Aucune fonctionnalité existante ne disparaît** : on réorganise ou on restyle, et toute suppression se demande d'abord.
- Les droits sont toujours vérifiés **côté serveur** (`access_control`, `IsGranted` ou Voter), et la navigation est filtrée côté front.
- **Un lot par branche et par PR.** Commencer en mode plan : audit, plan, validation par Damien, puis code. S'arrêter à chaque étape annoncée dans le prompt.
- À la fin d'un lot, cocher la case dans `docs/roadmap.md` (avec la date) et résumer dans la PR ce qui a changé, ce qui reste ouvert et ce qu'il faut configurer.
- Si une règle de rang ou de droits est ambiguë, **poser la question** plutôt que de supposer.
