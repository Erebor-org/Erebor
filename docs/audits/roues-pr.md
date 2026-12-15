# Lot 11 : les Roues (PR `feature/roues`)

Spec : `docs/specs/11-roues.md`. Audit et suivi : `docs/audits/roues-etape0.md`. Captures : `docs/design/captures/roues-etape1/`, `roues-etape2/`, `roues-etape3/`.

## Ce qui change

- **Une roue 3D commune** (`WheelStage3D`, Three.js chargé à la demande) avec son repli 2D sans WebGL, le bandeau « Sous le pointeur » et une face lisible de 2 à 200 parts. Le tirage est fait avant l'animation (`crypto.getRandomValues`, rejet contre le biais) ; la part tirée ne passe en or qu'à l'arrêt.
- **Le cadre commun** (`WheelPage`) : sur-titre, onglets Membres / Classes / Nombres, trois colonnes, volets sur téléphone. Espace ou Entrée lance la roue.
- **La roue des membres** (`/roue/membres`) :
  - nouvelle route `GET /roues/membres` (`WheelController`, `ROLE_USER`, scellée pendant Erebordle), sans pseudo Ankama, notes, mules ni Discord, 3 requêtes quel que soit le nombre de membres ;
  - recherche, cocher par rang, filtre, portraits par sexe qui ouvrent la fiche, couronne ;
  - élimination ou tirage direct, annuler, remettre en lice (garde la sélection), plein écran, liste des éliminés ;
  - révélation en pied avec skin, plaque, titre et ornement au-dessus de la tête (ceux du rang d'ancienneté par défaut), paillettes d'or ;
  - sélection, éliminations et mode gardés sur l'appareil.
- **Un ornement par rang d'ancienneté** (`RewardCatalog::RANK_ORNAMENTS`), ajouté aux récompenses RANG_*.
- **La roue des classes** (`/roue/classes`) : les 20 classes du pack, rôle au survol, classes retirées gardées sur l'appareil, la classe tirée en pied (« Changer d'apparence » montre l'autre apparence), les 6 derniers tirages.
- **La roue des nombres** (`/roue/nombres`) : de 0 à 9999, 200 nombres au plus, raccourcis, validation dans le panneau, le nombre gravé sur une tablette, les 8 derniers tirages. La plage par défaut reste 6 à 30.
- **Retirés** : `WheelCanvas.vue`, `memberWheelStore.ts`, `characterService.ts`, `wheelPalette.js` (plus importés) et la dépendance `canvas-confetti`. Les routes `/roue/*` et les redirections `/wheel*` ne changent pas.

## Tests

- PHPUnit : `WheelApiTest` (champs, archivés et mules exclus, rankLook, ornement et couronne, 401, 423, nombre de requêtes), `SealApiTest`, `RewardTest`.
- Vitest : `wheelMath`, `wheelFace`, `useWheelSave`, `useMemberWheel`, `useDrawWheel`, `useWheelHotkey`, `wheelSimple`, et les vues (membres, classes, nombres).

## Ce qui reste ouvert

- Les puces « Cocher par rang » sont triées par id de rang (comme dit la spec), pas par ancienneté.
- Le titre et l'ornement par défaut suivent le rang d'ancienneté calculé, qui peut différer du rang enregistré.
- La plage de la roue des nombres n'est pas gardée sur l'appareil (la spec ne le demande pas).

## À configurer

- Rien de neuf. Le catalogue des récompenses (ornements des rangs) est réécrit au déploiement par `bin/deploy-migrate.sh` (`app:taverne:catalogue`) ; les membres qui ont déjà une récompense de rang reçoivent son ornement.
