# CLAUDE.md

## Refonte « Royaume » : règles de design et de travail

- **Avant toute modification d'interface**, lire `docs/design/README.md`, puis `tokens.md`, `composants.md`, et `montagne-3d.md` pour la 3D. Ces documents font référence. Ne jamais inventer de couleurs ou de polices hors des tokens.
- Les maquettes de `docs/design/maquettes/` sont des **références visuelles et de comportement**. Ne pas les copier telles quelles : les traduire en composants Vue, Tailwind et tokens du dépôt.
- **Fausse 3D partout (SVG et CSS), plus au plus une scène en vraie 3D par page**, faite avec **Three.js** : la montagne de l'accueil et la salle de l'armée du registre. Chaque scène est chargée à la demande. **Aucun mouvement de caméra lié à la souris** dans une scène où l'on doit viser quelque chose (la salle).
- **Deux types de pages** : les vitrines (relief et animations permis) et les outils (denses et lisibles, sans animation gênante).
- Tout mouvement respecte `prefers-reduced-motion`. Toute 3D a une version de secours. Rien n'est disponible uniquement dans la 3D.
- **Aucune fonctionnalité existante ne disparaît** : on réorganise ou on restyle, et toute suppression se demande d'abord.
- Les droits sont toujours vérifiés **côté serveur** (`access_control`, `IsGranted` ou Voter), et la navigation est filtrée côté front.
- **Un lot par branche et par PR.** Commencer en mode plan : audit, plan, validation par Damien, puis code. S'arrêter à chaque étape annoncée dans le prompt.
- À la fin d'un lot, cocher la case dans `docs/roadmap.md` (avec la date) et résumer dans la PR ce qui a changé, ce qui reste ouvert et ce qu'il faut configurer.
- Si une règle de rang ou de droits est ambiguë, **poser la question** plutôt que de supposer.
- **Vocabulaire** : le groupe dirigeant s'appelle « la table ronde », jamais « le Conseil » dans l'interface. Le rang « Conseiller » garde son nom.
- **La Veille** (ex-« Membres fantômes », 9 décembre 2026) : jamais « fantôme » ni 👻 dans l'interface ni dans Discord. On « met un membre sous veille », il est « retenu par les leads », un lead indique l'avoir « vu jouer », et l'on parle d'« exclusion à discuter ». L'adresse est `/veille` (`/fantomes` redirige) ; les noms internes (`ghost…`) ne changent pas.
- **Visuels Ankama** (personnages de classe) : usage de site de fans, avec la mention « © Ankama Games » dans le pied de page. Voir `docs/design/assets/README.md`.
- Les logos des rangs d'ancienneté se trouvent dans `frontend/src/assets/rangs/`, et l'on passe toujours par `rankTiers.js` pour les afficher.
