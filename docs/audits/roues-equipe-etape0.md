# Lot 11 (v9) : « Construis ton équipe », étape 0 (audit et plan)

> Branche `feature/roues-equipe`, créée le 16 décembre 2026 depuis `main` à jour (`ce40f42`, PR #80 fusionnée). Spec : `docs/specs/11-roues.md` (paquet v9, commité en `7491490` ; le zip n'est pas suivi, l'ancien zip des Roues est supprimé).
> Aucun code n'est écrit à cette étape.

## 0. Le point de départ : le lot 11 est déjà livré

- **La première version du lot 11 est en production** : PR #78 (`feature/roues`), fusionnée dans `main`. Elle comprend la roue 3D, le repli 2D, le bandeau, `GET /roues/membres` scellé, la révélation, les paillettes, la sauvegarde, la touche Espace, la roue des nombres, le retrait du code mort et de `canvas-confetti`, et la roadmap 2.8b. Le plan d'alors est `docs/audits/roues-etape0.md`.
- **La branche `feature/roues` existe encore**, en local et sur GitHub, déjà fusionnée. Je ne la recrée pas : ce lot part sur **`feature/roues-equipe`**.
- **Ce que la v9 change** (diff complet de la spec, hors § 5) :
  - la roue des classes devient « Construis ton équipe » : titre de la page, onglet « Équipe », libellé et description de la tuile dans `navigation.js` ;
  - le § 5 est réécrit en entier : 5.1 à 5.8, avec deux nouveautés côté serveur, la fiche de classe et `GET /roues/classes/{breedId}/stuffs` ;
  - les §§ 1 à 4, 6, 7 et 8 ne changent pas. Ils sont déjà livrés.
- **Les étapes 1 et 2 du prompt sont donc faites.** Je propose de ne pas les refaire. Le travail est l'étape 3, que je découpe autrement au § 9.
- **Un écart de la spec v9 avec une décision prise** : le § 4.5 donne encore les ornements 177 à 180 par palier. Or tu as choisi le 15 décembre **un ornement par rang d'ancienneté** (`RewardCatalog::RANK_ORNAMENTS`, livré et en production). Je garde ta décision et je corrige le § 4.5 de la spec (question 5).

## 1. L'audit de la roue des classes actuelle

`views/WheelClassesView.vue` (170 lignes), `utils/wheelClasses.js`, `components/roues/ClassResult.vue`, `composables/useDrawWheel.js`.

| # | Fonction aujourd'hui | Cas limites | Devient |
|---|---|---|---|
| C1 | Les 20 classes sur la roue, dans l'ordre du jeu, avec le portrait du pack | — | Les classes encore possibles sur la roue (§ 5.2, point 4) |
| C2 | Un clic sur une tuile retire ou remet la classe | Pendant un tirage, rien ne bouge | Étape 3, « Toutes, sauf… » |
| C3 | « Toutes » / « Aucune » | « Aucune » laisse la roue vide (bouton inactif) | « Toutes les classes » / « Seulement… » (grille vide) |
| C4 | Au moins 2 classes pour lancer, sinon « Garde au moins 2 classes. » | — | Même règle (voir § 6.3) |
| C5 | Les classes retirées sont gardées sur l'appareil (`erebor.roues.classes.v1`, `{ off }`) | Clés inconnues ignorées | Reprises une fois dans la nouvelle sauvegarde, en mode « Toutes, sauf… » (§ 5) |
| C6 | La classe tirée en pied sur son socle, plaque à son nom, ligne « Classe · rôle en quelques mots » | Sans pack : figure du dépôt, sinon portrait | La carte de l'équipe (même figure, même repli), avec le titre de la classe et ses 3 rôles Ankama |
| C7 | « Changer d'apparence » (l'autre sexe, affichage seul) | Revient au premier sexe à chaque tirage | Bouton ♂/♀ de la carte ; le sexe est **tiré** au tirage (§ 5.2) |
| C8 | « Relancer » | — | « Relancer » de la carte et du bilan, compté (§ 5.4) |
| C9 | **« Derniers tirages »** : les 6 dernières classes de la session, non sauvegardées | — | **Pas dans la spec v9 : question 7** |
| C10 | `CLASS_ROLES`, le rôle en quelques mots au survol (« Pièges, invisibilité ») | — | Remplacé par le titre de la classe et ses rôles Ankama |
| C11 | Ligne d'état `aria-live` (« Classe tirée : Iop ») | — | « Pandawa rejoint l'équipe… », « Personnage 3 sur 4 : 16 classes sur la roue » |
| C12 | Espace ou Entrée lance la roue (`useWheelHotkey`) | Pas dans un champ ni sur un bouton | Lance « Tirer le personnage n / N » ; inactif quand l'équipe est pleine ou la fiche ouverte |
| C13 | Sur téléphone, le volet du résultat s'ouvre après le tirage | — | La carte tirée défile dans la vue |
| C14 | Page ouverte pendant Erebordle | Aucun appel au serveur | Reste ouverte. Seule la partie « Dans la guilde » de la fiche est scellée (§ 7) |

**Qui importe quoi** :
- `useDrawWheel` sert aux classes et aux nombres. Il reste pour les nombres ;
- `wheelClasses.js` et `ClassResult.vue` ne servent qu'à la roue des classes. Ils sont supprimés (§ 8) ;
- `WheelCanvas`, `memberWheelStore`, `characterService`, `wheelPalette` et `canvas-confetti` ont déjà été retirés par le lot 11.

## 2. Les données des classes : dofusdb ou `classRoles.js` (question 4)

J'ai interrogé `api.dofusdb.fr/breeds` et `/breed-roles` le 16 décembre :
- **`complexity`** est là, et il est **identique aux étoiles de la spec pour les 20 classes**.
- **`breedRoles`** donne les 8 rôles d'Ankama avec un poids (de 0 à 12). Les 3 plus lourds forment **exactement les 3 rôles de la spec pour les 20 classes**, Zobal et Bellaphone compris. L'ordre diffère pour trois classes :
  - Osamodas : Invocation, Amélioration, Soin ;
  - Sram : Dégâts, Placement, Entrave ;
  - Roublard : Dégâts, Placement, Entrave.

  Il y a aussi des égalités, par exemple Féca Tank 8 et Protection 8.
- **Les titres** (« Berserker », « Sorcier sylvestre ») **n'y sont pas** : `description` est un paragraphe de présentation.
- `DofusdbSynchronizer` ne copie aujourd'hui que `shortName` et `breedSpellsId`.

**Ce que je propose** : tout ranger dans `utils/classRoles.js`, c'est-à-dire les rôles dans l'ordre de la spec, les étoiles, les titres, les éléments par palier (§ 5.7) et les voies (§ 5.8).
- La page reste sans appel serveur, donc ouverte pendant Erebordle.
- Un test Vitest fige les valeurs de la spec.
- Un commentaire date la vérification contre dofusdb.
- La synchronisation de `complexity` et `breedRoles` pourra venir plus tard (§ 10).

## 3. Les composants et utilitaires créés

### 3.1 Les fonctions pures (testées d'abord)

| Fichier | Contenu |
|---|---|
| `utils/classRoles.js` | `ROLES` (8 : clé, libellé, icône, variable de couleur), `ELEMENTS` (Terre, Feu, Eau, Air, Multi), `CLASS_INFO[clé]` = `{ breedId, title, roles[3], stars, elements: { leveling[], lvl200[], multi }, ways: { terre, feu, eau, air } }`, `classesWithRole(role)` |
| `utils/teamState.js` | L'équipe comme état pur : `resize`, `addChosen`, `removeAt`, `clearDrawn`, `clearAll`, `poolFor(state, slot?)` (les classes sur la roue selon les doublons, le mode de l'étape 3 et la place relancée), `applyDraw`, `elementOf(slot, tier)`, `cycleElement`, `sanitizeTeamSave` |
| `utils/teamReport.js` | `ESSENTIALS[size]`, `teamReport(slots, size)` → `{ verdict, title, missing[], strengths[], rerollable[], fillers[], difficulty: { avg, word, alerts[] }, elementsCount }` |
| `utils/teamAdvice.js` | Les règles déclaratives des §§ 5.6 et 5.7 (`id`, `type`, `when(team)`, `text(team)`, `source: { label, url }`) et `adviceFor(team)` → 8 au plus (question 9) |
| `utils/teamProfile.js` | `teamProfile(slots)` → `{ points[{x,y,label}], team: {x,y}, sentence }`, avec les formules du § 5.6 bornées à ±1 et « équilibrée » sous ±0,2 |

### 3.2 Le composable

`composables/useTeamBuilder.js` contient l'état réactif, la sauvegarde (`useWheelSave`), la file des tirages et les relances.
- Il tire avec `pickIndex` **avant** l'animation, sur la roue figée au clic.
- La part tirée passe en or 0,9 s, puis le personnage rejoint l'équipe.
- Le sexe est tiré avec `pickIndex(2)`, et l'élément aussi si l'option est cochée.
- « Enchaîner » laisse 0,65 s entre deux tirages et s'arrête à l'équipe pleine ou au démontage.
- Sous `prefers-reduced-motion`, les tirages durent 0,5 s.

### 3.3 Les composants (`components/roues/`)

| Composant | Props | Événements |
|---|---|---|
| `TeamSizePicker` | `size`, `minSize` (nombre de classes choisies), `disabled` | `update:size` |
| `TeamCompositionBar` | `slots`, `size` | `remove(index)` |
| `TeamClassPicker` (étape 2, sélecteur en `dialog`) | `open`, `team`, `dupes`, `full` | `add(key)`, `info(key)`, `close` |
| `TeamWheelPool` (étape 3) | `mode`, `keys`, `team`, `dupes`, `remaining` | `update:mode`, `toggle(key)`, `addRole(role)`, `info(key)` |
| `TeamLevelPicker` | `tier` | `update:tier` |
| `TeamSlotCard` (`<article>`) | `slot`, `index`, `tier`, `showElement`, `drawing`, `next`, `canReroll` | `reroll`, `remove`, `clear`, `toggleSex`, `cycleElement`, `sheet`, `choose` |
| `RoleBadge` | `role`, `size` | — |
| `RoleCoverage` | `slots`, `complete`, `size` | — |
| `TeamReport` | `report`, `rerolls`, `pool` | `reroll(index, role?)` |
| `TeamAdvice` | `advice` | — |
| `TeamProfileMap` (SVG) | `profile` | — |
| `ClassSheet` (tiroir, § 6.2) | `classKey`, `open`, `returnFocus` | `close` |

- `WheelStage3D`, `WheelFallback2D`, `WheelTicker`, `wheelFace`, `wheelMath` et `useWheelHotkey` sont **réutilisés sans changement**.
- La figure en pied reprend celle de `ClassResult` : idle du pack, sinon figure du dépôt, sinon portrait. Elle devient un petit composant `ClassFigure`, et `ClassResult` disparaît.

### 3.4 La mise en page

`WheelPage` gagne deux emplacements facultatifs, sans rien changer aux deux autres roues :
- `#top`, en pleine largeur : la taille, les options, la barre de composition et les étapes 2 et 3 côte à côte ;
- `#bottom`, en pleine largeur : le bilan, la difficulté, les conseils et le profil.

Il gagne aussi une prop `layout`. Avec `'team'`, la page a deux colonnes : la roue à gauche (étape 4) et « Ton équipe » à droite (§ 5.2).

Sur téléphone, l'ordre est le suivant :
- la barre de composition ;
- les étapes 2 et 3 en volets ;
- la roue et son bouton ;
- l'équipe, 2 cartes par rangée ;
- le bilan.

### 3.5 Les couleurs

`CLAUDE.md` interdit les couleurs hors des tokens.
- **Les éléments ont déjà des tokens** : `--er-el-terre`, `--er-el-feu`, `--er-el-eau` et `--er-el-air`, qui diffèrent des valeurs de la spec (`#c9a27a`…). Je prends les tokens, et j'ajoute `--er-el-multi` (l'or).
- **Les 8 couleurs de rôle** du § 5.1 entrent dans `tokens.md` et dans la feuille des tokens, en `--er-role-degats` … `--er-role-invocation`, avec les valeurs de la spec.

## 4. La route `GET /roues/classes/{breedId}/stuffs`

- **Contrôleur** : une méthode dans `WheelController`, comme `GET /roues/membres` (tu l'as choisi le 15 décembre). Le service est `App\Wheel\WheelClassStuffs`.
- **Droits** : `^/roues` est déjà en `ROLE_USER` dans `security.yaml`. On ajoute `'^/roues/classes/\d+/stuffs$'` à `app.taverne.sealed_paths` (423 pendant Erebordle).
- **Un `breedId` inconnu donne 404**. La correspondance passe par `Characters::BREEDS` inversé.
- **Les requêtes** (deux, quel que soit le nombre de membres) :
  1. `count` : les personnages principaux non archivés de la classe, plus les mules non archivées de la classe ;
  2. les stuffs : `played_character_profile` joint au personnage non archivé de la classe, avec `dofusbook_url IS NOT NULL`, triés par niveau décroissant puis par mise à jour, 6 au plus.
- **La réponse** : `{ count, stuffs: [{ characterId, pseudo, level, element, label, url }] }`.
  - `element` vient de `elements` : un seul élément donne son nom, plusieurs donnent « Multi », aucun donne `null`.
  - `label` vaut « Dofusbook du membre ».
  - Les URL qui ne sont pas en `https://` sont écartées.
  - Ni pseudo Ankama, ni notes, ni Discord.
- **Le lien Dofusbook du lot 08** (question 6) est dans la table `played_character_profile`, colonne `dofusbook_url`, à côté de `level` et `elements` (JSONB : TERRE, FEU, EAU, AIR, NEUTRE). Il y a une ligne par personnage joué : `character_id` ou `mule_id`, exactement l'un des deux. Quand le lot 08.1 sera livré, ses stuffs mis en avant passeront devant.
- **Côté front**, la réponse est gardée 5 minutes en mémoire, par classe. Un 423 n'affiche qu'une ligne dans la fiche (« Les stuffs des membres reviennent après ta partie d'Erebordle »), pas l'avis de page : la route `/roue/classes` n'est pas `sealed`.
- **Les tests PHPUnit** : 401 hors connexion, 6 au plus, sans archivés, sans pseudo Ankama, 423 pendant une partie, 404 sur une classe inconnue, et le compte avec les mules.

## 5. La sauvegarde : `erebor.roues.equipe.v1`

```json
{
  "v": 1,
  "size": 4,
  "dupes": false,
  "drawElement": false,
  "goal": "poly",
  "tier": "leveling",
  "pool": { "mode": "only", "keys": ["xelor", "ouginak"] },
  "slots": [
    { "cls": "bellaphone", "sex": 1, "ei": 0, "pick": null, "chosen": true },
    { "cls": "pandawa", "sex": 0, "ei": 1, "pick": "air", "chosen": false }
  ],
  "rerolls": 2
}
```

- `ei` est le rang dans la liste conseillée (§ 5.7). `pick` est l'élément choisi à la main (« ton choix »), sinon `null`.
- **La lecture tolère les erreurs** (`useWheelSave` existe déjà) :
  - les classes inconnues sont retirées ;
  - `size` est ramené entre 1 et 8 ;
  - les places au-delà de la taille sont coupées ;
  - les classes choisies passent devant ;
  - les doublons sont retirés si l'option est décochée ;
  - `ei` est ramené dans la liste ;
  - `goal` est ignoré sous B6.
- **La reprise** : s'il n'y a pas encore de sauvegarde d'équipe mais qu'il reste `erebor.roues.classes.v1` avec des classes retirées, elles deviennent le mode « Toutes, sauf… ». L'ancienne clé est ensuite effacée.

## 6. La roue, la fiche, le focus et le clavier

### 6.1 La face et la texture

Rien ne change : `drawWheelFace` dessine sur un canvas 2D, qui devient une `CanvasTexture` redessinée seulement quand les parts, les images ou la part en valeur changent. Les seuils sont ceux des §§ 3.2 et 3.3 du plan précédent. La roue de l'équipe a de 2 à 20 parts : portrait et libellé.

### 6.2 La fiche de classe

- C'est un `<dialog>` en tiroir de 520 px, plein écran sous 768 px.
- **Le focus** va sur le nom de la classe à l'ouverture et reste dans le tiroir. ✕ et Échap ferment, et le focus revient au bouton d'origine (« Fiche », ou le « i » d'une tuile).
- Le tiroir ne charge Three.js d'aucune façon : la seule scène 3D reste la roue.
- Les liens externes s'ouvrent avec `target="_blank" rel="noopener"`.

### 6.3 Les cas limites du tirage

- **Il faut 2 parts au moins**, comme aujourd'hui.
- Avec une seule classe possible, la ligne d'état le dit : « Une seule classe possible : choisis-la à l'étape 2, ou remets des classes sur la roue. »
- Une relance qui laisserait la roue vide est inactive (§ 5.4).

### 6.4 La touche Espace

`useWheelHotkey` reste dans la page et se retire au démontage. La touche est inactive :
- pendant un tirage ;
- quand l'équipe est pleine ;
- quand le sélecteur ou la fiche est ouvert.

### 6.5 Le mouvement

Sous `prefers-reduced-motion`, rien ne pulse : ni la place suivante, ni la pièce de l'élément. Les tirages durent 0,5 s.

## 7. Le repli 2D et l'absence de WebGL

C'est le même repli que les autres roues (`WheelFallback2D`) : même tirage, même bandeau, même ligne d'état. Tout le reste de la page est du HTML ou du SVG, donc rien n'est disponible uniquement dans la 3D.

## 8. Ce qui est supprimé

- `components/roues/ClassResult.vue` ;
- `utils/wheelClasses.js`, avec `CLASS_ROLES` et `classTitle` ;
- `utils/__tests__/wheelSimple.test.js` (la partie classes) ;
- `views/__tests__/wheelSimpleViews.test.js` (la partie classes), réécrit pour l'équipe ;
- la liste « Derniers tirages », **seulement si tu es d'accord** (question 7).

Rien d'autre : les routes `/roue/*` et les redirections `/wheel*` restent.

## 9. Le découpage proposé

L'étape 1 (la roue) et l'étape 2 (la roue des membres) sont livrées. Le lot devient :

| Sous-étape | Contenu | Arrêt |
|---|---|---|
| **3a** | `classRoles`, `teamState`, `teamReport`, `teamAdvice`, `teamProfile` et leurs tests, sans interface | — |
| **3b** | Tokens de rôles, libellés (onglet, tuile, h1), `WheelPage` en `layout="team"`, la page « Construis ton équipe » complète (taille, options, barre, étapes 2 et 3, roue, cartes, rôles, bilan, difficulté, conseils, profil, palier, éléments, sauvegarde, Espace) et les tests des vues | **Captures intermédiaires**, si tu veux voir la page avant la fiche |
| **3c** | La fiche de classe et `GET /roues/classes/{breedId}/stuffs`, avec les tests PHPUnit et Vitest | — |
| **3d** | Code mort, spec corrigée (§ 4.5 et nombre de conseils), roadmap **2.8d** datée, résumé de PR | **Captures demandées** à 1440 et 375 px, puis la PR |

La roue des nombres (§ 6) est déjà conforme à la v9 : il n'y a rien à refaire, je reprends seulement sa capture.

## 10. Les risques

- **La densité sur téléphone** : B8, les étapes 2 et 3 et le bilan font une page longue. D'où les étapes en volets, 2 cartes par rangée, et le bilan après l'équipe.
- **Les images** : 8 figures en pied au plus, chargées paresseusement, plus 20 portraits sur la roue. C'est bien moins que la roue des membres.
- **Les performances de la roue** : la roue de l'équipe a 20 parts au plus. La roue des membres a été mesurée à 60 images/s à 150 parts lors de la première version.
- **Sans WebGL** : le repli existe déjà et il est testé.
- **Les contenus éditoriaux** :
  - les conseils et les textes des voies sont écrits avec nos mots, et chacun a sa source ;
  - la tierlist « Team de 4 » date de Dofus 2.73 : la règle le dit dans son texte ;
  - il manque les liens exacts (question 8).
- **Le Bellaphone** : il n'a ni éléments ni voies (question 4).
- **La reprise de la sauvegarde** : elle n'a lieu qu'une fois, et l'ancienne clé est effacée ensuite.

## 11. Les questions

1. **« Remettre tout le monde en lice » garde la sélection** : tu l'as validé le 15 décembre, et c'est livré.
2. **Nombres de 0 à 9999, 200 au plus** : validé le 15 décembre et livré.
3. **La route** : `WheelController`, validé le 15 décembre. La nouvelle route des stuffs y va aussi.
4. **dofusdb** : les étoiles et les rôles y sont (identiques à la spec), pas les titres. Je propose `utils/classRoles.js` pour tout (§ 2). **Le Bellaphone** : as-tu ses éléments (leveling et 200) et ses voies ? Sans eux :
   - sa carte affiche « éléments à venir » ;
   - l'option « La roue tire aussi l'élément » ne lui en tire pas ;
   - sa fiche dit « à venir ».
5. **Les ornements du gagnant sans apparence** : la spec v9 donne encore 177 à 180, mais tu as choisi le 15 décembre un ornement par rang d'ancienneté, ce qui est livré. Je garde ta décision et je corrige le § 4.5. D'accord ?
6. **Le lien Dofusbook** est dans `played_character_profile.dofusbook_url`. Il existe aussi pour les **mules**. Les 6 stuffs de « Dans la guilde » prennent-ils aussi les Dofusbook des mules (avec le pseudo de la mule), ou seulement ceux des personnages principaux ? Le compte, lui, inclut les mules, comme le dit la spec.
7. **« Derniers tirages »** (les 6 dernières classes tirées de la session) n'est pas dans la spec v9. L'équipe et ses relances le remplacent. Je le retire ?
8. **Les liens externes** ne sont pas dans la spec : les 5 stuffs d'XP `d-bk.net` (niveaux 50, 80, 130, 168, 199), et les pages Breakflip et Huzounet citées comme sources. Peux-tu me les donner ? Sinon, je les cherche et je les liste dans la PR pour que tu les valides.
9. **Le nombre de conseils** : le § 5.6 dit 8 au plus, mais le § 9 dit 6 dans les tests. Je prends 8 et je corrige le § 9.
10. **Les couleurs des éléments** : je garde les tokens existants (`--er-el-*`) plutôt que les valeurs de la spec, et j'ajoute les 8 couleurs de rôle aux tokens (§ 3.5). D'accord ?
11. **Les captures intermédiaires** après 3b : tu les veux, ou j'enchaîne jusqu'à 3d ?
