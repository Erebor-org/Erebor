# Lot 11 : les Roues, étape 0 (audit et plan)

> Branche `feature/roues`, créée depuis `main` à jour (`d0869be`, PR #77 fusionnée) le 15 décembre 2026. Spec : `docs/specs/11-roues.md`.
> Le paquet est commité en `962063d` (4 fichiers ajoutés, rien d'écrasé ; le zip n'est pas suivi).
> Aucun code n'est écrit à cette étape.

## 1. L'audit

### 1.1 Ce que font les trois vues aujourd'hui

**La roue des membres** (`views/WheelView.vue`, 663 lignes)

| # | Fonction | Comportement réel, cas limites | Devient |
|---|---|---|---|
| M1 | Chargement | `GET /characters/` (tout le registre : mules, pseudo Ankama, notes pour les enrôleurs), filtré `isArchived === false` côté front ; `GET /ranks`. Une erreur ne fait qu'un `console.error` : la page reste vide sans rien dire. | `GET /roues/membres` (§ 3), avec un message et « Réessayer » en cas d'erreur |
| M2 | Ordre | Celui du serveur : `rank.requiredDays` décroissant, puis arrivée, puis id. | Gardé (même `ORDER BY`) |
| M3 | Recherche | Sur le pseudo seul, sans casse mais avec accents. **Si rien ne correspond, la liste entière revient** (`filtered.length ? filtered : characters`). | Pseudo **ou classe**, sans casse ni accents ; « Aucun membre ne correspond » |
| M4 | Compteur | « n sélectionnés sur total » (cochés non éliminés). | « {n} cochés sur {total} » |
| M5 | Tout (dé)sélectionner | Un seul bouton. `allSelected` n'est **jamais vrai** dès qu'il y a un éliminé : le bouton reste « Tout sélectionner ». Les éliminés ne sont pas touchés. | Deux boutons « Tout cocher » / « Tout décocher » |
| M6 | Case par membre | Désactivée pour un éliminé. | Gardé, avec un vrai `<label>` |
| M7 | Portraits | Sur la roue, `getIcon(classe)` sans `who` : **toujours l'homme**. Dans la liste, `who` est passé mais sans `sex` : le sexe est deviné par la parité de l'id, pas lu. | `classIcon(classe, { id, sex })` avec le vrai sexe ; portrait cliquable (`MemberPortrait`) |
| M8 | Cocher par rang | Tous les rangs de `/ranks`, triés par id, avec l'effectif (**éliminés compris**, masqué à 0) et la description en `title`. Un clic coche les membres non éliminés du rang, le suivant décoche tout le rang. L'état de la puce n'est **pas resynchronisé** si l'on décoche à la main. | Gardé (même règle) ; la puce est pressée tant que **tous** les membres non éliminés du rang sont cochés (état dérivé, donc toujours juste) |
| M9 | Tirage | À partir de 2 parts. Liste figée au clic, `Math.floor(Math.random() * n)`, 5 ou 6 tours, 3,2 à 4 s en *ease-out* cubique. | `crypto.getRandomValues` avec rejet, 4,3 à 5 s en quartique (spec § 3.4) |
| M10 | Overlay | Pendant le tirage, un second `<canvas ref="wheelCanvas">` plein écran sur fond noir remplace le premier (même `ref`), « Tirage en cours… ». | Supprimé : la roue tourne sur place ; « Plein écran » devient un bouton (spec § 4.4) |
| M11 | Élimination | Le tiré est éliminé, ajouté **en tête** de l'historique, « Éliminé : X » sous le bouton. À 1 restant : gagnant et confettis. | Part en or 1,1 s, puis sortie ; « Les éliminés » numérotés dans l'ordre de sortie ; révélation du dernier debout |
| M12 | Tirage instantané | Case à cocher : le tiré gagne, personne n'est retiré. | Mode « Tirage direct » (même effet) |
| M13 | Annuler l'élimination | Rend la dernière, efface le gagnant et « Éliminé : X ». Marche aussi en mode instantané (sur les éliminations d'avant). | Gardé à l'identique |
| M14 | Réinitialiser | Vide **la sélection**, les éliminations, les puces de rang et le gagnant. | « Remettre tout le monde en lice » garde la sélection (**question 1**) ; « Tout décocher » vide la sélection |
| M15 | Gagnant | « 🎉 Gagnant : X 🎉 » et le portrait, avec `canvas-confetti`. **Bug** : après un premier tirage, décocher jusqu'à 1 membre affiche ce membre « gagnant », confettis compris. | Révélation sur le socle (§ 2.6), seulement après un tirage |
| M16 | Verrou | Route `meta.sealed` : `App.vue` remplace la page par `SealedNotice` ; `/characters/` est dans `sealed_paths`, donc 423. | Même mécanisme, sur `GET /roues/membres` ; lien vers la roue des classes en plus |
| M17 | Démontage | Aucune annulation de la boucle : quitter la page pendant un tirage laisse l'animation finir dans le vide, puis modifier l'état. | La scène est libérée, le tirage abandonné |

**La roue des classes** (`views/WheelClassesView.vue`, 374 lignes)

| # | Fonction | Comportement réel | Devient |
|---|---|---|---|
| C1 | Grille | 20 classes, portraits homme (`classIcons`), toutes cochées au départ ; clic pour retirer ou remettre ; « Tout sélectionner / désélectionner ». | Grille du pack, « Toutes » / « Aucune », « 18 sur 20 », `aria-pressed` |
| C2 | Tirage | Comme M9, liste figée ; résultat « 🎉 Classe gagnante » + portrait + confettis. | Classe en pied sur son socle, « Voir la femme / l'homme », derniers tirages |
| C3 | **Roue vide au repos (probable)** | Ni `onMounted` ni `watch` : rien ne dessine la roue avant le premier tirage. À la fin, `drawWheel(0)` dessine sur le canvas de l'overlay, qui disparaît aussitôt ; le petit canvas ne reçoit sans doute jamais rien. À confirmer à l'écran, sans incidence sur le plan. | La roue est toujours dessinée |
| C4 | Images | Une `new Image()` par part **à chaque image de l'animation**, et un `onload` qui dessine l'icône à l'angle d'une image passée. | Cache d'images, face redessinée une fois |
| C5 | Sauvegarde | Aucune. | Classes retirées gardées (`erebor.roues.classes.v1`) |

**La roue des nombres** (`views/NumberWheelView.vue`, 326 lignes)

| # | Fonction | Comportement réel | Devient |
|---|---|---|---|
| N1 | Plage | « Minimum » 6 et « Maximum » 30 par défaut. Le minimum est ramené à **1** au moins ; si le maximum passe sous le minimum, il est corrigé **en silence** à min + 1. **Aucune borne haute** : 1 à 1 000 000 fige l'onglet (la roue dessine un million de parts à chaque image). Un champ vidé donne `''`, compté comme 0 par la boucle. | « De » / « À », entiers de 0 à 9999, 200 nombres au plus, validation affichée (**question 2**) |
| N2 | Résumé | « Plage : 6 à 30 (25 nombres) ». | Gardé dans l'aide |
| N3 | Tirage | Comme M9 ; « 🎉 Nombre gagnant » + confettis. | Tablette de pierre, « tiré entre {De} et {À} », 8 derniers tirages |
| N4 | Roue vide au repos | Même cause que C3. | La roue est toujours dessinée |

**Commun aux trois** : `utils/wheelPalette.js` (couleurs des parts, dégradé, confettis, bord, moyeu, pointeur dessinés en 2D) ; onglets en `RouterLink` ; `glass-card` ; aucun `aria-live`, aucun raccourci clavier.

### 1.2 Qui importe quoi

| Module | Importé par | Verdict |
|---|---|---|
| `components/WheelCanvas.vue` | personne (il importe le type de `memberWheelStore`) | mort |
| `stores/memberWheelStore.ts` | `WheelCanvas.vue` et `characterService.ts` (types seulement) | mort |
| `services/characterService.ts` | personne | mort |
| `utils/wheelPalette.js` | les trois vues | supprimé à l'étape 3 |
| `canvas-confetti` | les trois vues, rien d'autre (ni `@types`) | dépendance retirée à l'étape 3 |
| `config/classIcons.ts` | les vues + 9 autres composants | **gardé** (les vues n'en dépendront plus) |

### 1.3 Comment `PedestalStage` charge Three.js et libère sa scène

- `three` 0.171 est déjà une dépendance. La scène vit dans `src/three/pedestalScene.js` (`createPedestal(canvas, opts)` → `{ setSkin, setTilt, setRunning, destroy }`).
- Le composant teste WebGL (`webgl2` puis `webgl` sur un canvas jetable), puis fait `await import('@/three/pedestalScene')` dans `onMounted` : Three.js est un morceau à part, chargé seulement là. Échec du test, de l'import ou de la création → `status = 'fallback'` et `StandingFigure`.
- Pause : `IntersectionObserver` (marge 60 px) et `visibilitychange` appellent `setRunning(visible && !document.hidden)` ; sous `prefers-reduced-motion`, `setRunning` ne démarre jamais la boucle (une image fixe).
- Libération : `onBeforeUnmount` coupe l'observateur, retire l'écouteur, et `destroy()` arrête la boucle, coupe le `ResizeObserver`, puis parcourt la scène pour libérer géométries, matériaux et textures, et `renderer.dispose()`. Un drapeau `unmounted` évite de créer la scène si l'on quitte la page pendant l'import.
- `webglcontextlost` → `onError` → secours.

La roue suivra exactement ce modèle (`src/three/wheelScene.js`).

### 1.4 Comment le serveur déclare les routes scellées

- `config/services.yaml`, paramètre `app.taverne.sealed_paths` : une liste d'expressions (`^/characters(/|$)`, `^/members/`, `^/statistics(/|$)`…).
- `EventListener/ErebordleSealListener` (requête principale, priorité 4, après le pare-feu) : si le chemin correspond et que `SealGuard::isSealed($userId)` (une requête indexée), réponse **423** `{ "error": "sealed", "message": … }`. Le verrou ne vise que ce membre, droits de la table ronde compris.
- Côté navigateur : l'intercepteur de `config/axios.js` voit le 423 et appelle `setSealed(true)` ; `App.vue` affiche `SealedNotice` à la place des routes `meta.sealed` (`/roue/membres` l'est déjà). `SealedNotice` n'a ni slot ni prop de lien : il faudra en ajouter un (§ 2.8).
- Tests existants à imiter : `tests/Taverne/SealApiTest.php`.

### 1.5 Ce que coûte `AppearanceService::cards()` pour 150 à 300 comptes

- **Une requête SQL** pour tous les ids : `"user"` → `characters` (PK), `member_appearance` (PK user), deux `reward` (PK code) avec chacun un `EXISTS` sur `member_reward` (index unique `user_id, reward_code, season`), et `season_champion`. Avec 300 ids : une jointure par clé et 600 `EXISTS` indexés, de l'ordre de la milliseconde.
- **En PHP**, par carte : un `preg_match` et **un `is_file`** (`validSkin` ou `defaultSkin`) sur le pack. `DofusAssets::version()` lit son fichier une fois. 300 `stat` restent sous la milliseconde (cache de stat de PHP, disque local).
- Elle ne renvoie que les comptes reliés (clé : `user_id`). Il faut donc d'abord savoir quel personnage a quel compte (`"user".character_id`), ce que la requête principale donnera.
- Sa couronne se cherche par `user_id`, alors que celle du registre vient de `ChampionService::crowns()` (par personnage, en cache, membres sans compte compris). **On prend `crowns()`**, pour avoir « le même champ que dans le registre ».
- Volume réel (audit du 15 décembre) : **170 membres actifs** en dev.

### 1.6 Ce qu'on réutilise, tel quel ou presque

- `utils/classes.js` (`classIcon`, `classKey`, `classLabel`, `displaySex`, `BREED_IDS`, `CLASS_KEYS`) et `utils/dofusAssets.js` (`idle`, `classHead`). Le pack est servi **sur le même domaine** (`/dofus/…`) : les images ne « salissent » pas le canvas, la texture peut les lire.
- `StandingFigure` (skin, plaque, ornement au-dessus de la tête, halo, socle CSS). **Il n'a pas de respiration** : j'ajoute une prop `breathe` (faux par défaut, donc rien ne change ailleurs), coupée sous `prefers-reduced-motion`.
- `DofusOrnament` (`assetId`, `pseudo`, `titre`, `play: 'once'`). Les ornements 177, 178, 179 et 180 existent dans le pack (`ornaments.json`) : **178 est vérifié**.
- `MemberPortrait` (ouvreur commun `memberSheetStore.open(id, { list })`), `ChampionCrown`, `FramePanel`, `ButtonRoyal`, `Kicker`, `prefersReducedMotion()`, `taverneSeal.js`.
- `RewardCatalog::RANK_TITLES` (back) donne l'accord féminin des titres de rang (Exploratrice, Gardienne, Vétérane, Héroïne).

## 2. Le plan

### 2.1 Fichiers créés

**Utilitaires purs (testés en premier, étape 1)**

- `utils/wheelMath.js`
  - `pickIndex(n, rng = cryptoUint32)` : `limit = floor(2³² / n) · n`, on retire tant que `x ≥ limit`, puis `x % n`. `cryptoUint32()` lit `crypto.getRandomValues(new Uint32Array(1))`, repli `Math.floor(Math.random() · 2³²)`.
  - `targetAngle(theta, k, n, turns, jitter)` : `base + 2π·turns + (2π − (k + ½)·part) + jitter`, avancé d'un tour tant qu'il ne dépasse pas `theta`.
  - `indexAt(theta, n)` : `floor(((−θ) mod 2π) / part)`, borné à `n − 1`.
  - `easeOutQuart(t)`, `spinPlan({ theta, k, n, reduced, rng })` → `{ from, to, duration }` (5 ou 6 tours et 4,3 à 5 s ; 0 tour et 0,5 s si réduit ; écart dans ±30 % de la part).
- `utils/wheelFace.js`
  - `faceLayout(n, hasImages)` → `{ showImages, showLabels, showSeparators, pegs }` : seuils 48, 80, 120 et 60 clous.
  - `sliceColors(n)` : bordeaux / pierre, la dernière en bronze si `n` est impair.
  - `drawWheelFace(ctx, segments, { size, highlight, images })` : le dessin de `paint()` de la référence. `images` est une `Map` url → image chargée (ou absente : l'initiale sur fond clair). Aucune lecture du DOM : testable avec un faux contexte.
- `composables/useWheelSave.js` : `useWheelSave(key, { version, sanitize })` → `{ load(), save(state) }`. `try/catch` partout, JSON abîmé ou `localStorage` indisponible = état vide ; `sanitize` retire les ids disparus.

**La roue (étape 1)**

- `three/wheelScene.js` : `createWheel(canvas, { face, reducedMotion, onError })` → `{ setFaceDirty(), setPegs(n), render(theta), pointerAnchor(), resize(), destroy() }`. Pas de boucle à l'intérieur : la boucle est dans le composant (une seule pour la 3D et le repli).
- `components/roues/WheelStage3D.vue`
  - Props : `segments: [{ key, label, image? }]`, `highlight: Number = -1`, `spinRequest: { id, index } | null`, `size` (largeur maximale, 560 par défaut), `ariaLabel` (facultatif).
  - Événements : `done(index)`, `tick(index)`.
  - Contient le canvas de la face (hors DOM), le canvas 3D, le pointeur SVG et le bandeau. Sans WebGL, il affiche `WheelFallback2D` à la place du canvas 3D, avec la même boucle, le même pointeur et le même bandeau.
  - Expose `focus()` n'est pas nécessaire : la roue n'est pas focalisable (`role="img"`).
- `components/roues/WheelFallback2D.vue` : props `face` (le canvas de la face), `theta`, `size` ; dessine la face tournée dans un anneau d'or (CSS). Pas de boucle propre.
- `components/roues/WheelTicker.vue` : props `segment` (`{ label, image? }` ou null), `spinning` ; `aria-live="off"`.

**Les pages (étapes 2 et 3)**

- `components/roues/WheelPage.vue` : fond Royaume, `Kicker` « LES ROUES · TIRAGES AU SORT », h1, phrase, onglets (liens, `aria-current="page"`). Slots `left`, `center`, `right` ; sous 1024 px, `left` et `right` deviennent des volets repliables (bouton `aria-expanded`), la roue en tête.
- `components/roues/WheelPanel.vue` (petit habillage commun d'une colonne : `FramePanel variant="pierre"`, titre, volet sur mobile). Je le crée seulement si les trois pages le partagent vraiment.
- `components/roues/WheelWinner.vue` : la révélation (props `winner`, `mode`, `open` ; événements `close`, `replay`, `sheet`).
- `components/roues/WinnerCard.vue` : le gagnant rappelé dans « Le tirage » (petite figure, ornement et titre, pseudo, « Revoir la révélation »).
- `components/roues/ClassResult.vue` : la classe tirée en pied, « Voir la femme / l'homme ».
- `components/roues/NumberTablet.vue` : la tablette de pierre gravée.
- `components/roues/GoldSparkles.vue` : les paillettes d'or en CSS (quelques secondes, rien sous `prefers-reduced-motion`).
- `composables/useWheelHotkey.js` : l'écoute d'Espace et d'Entrée (§ 2.7).
- Côté back : `Controller/WheelController.php`, `Wheel/WheelMembers.php` (les requêtes), `tests/Controller/WheelApiTest.php`.

### 2.2 `GET /roues/membres`

- **Contrôleur dédié `WheelController`** (proposition, **question 3**) : `CharactersController` fait déjà 950 lignes, et la roue a ses propres règles (pas de notes, pas de pseudo Ankama). `#[Route('/roues/membres', methods: ['GET'])]`, `#[IsGranted('ROLE_USER')]`, plus `- { path: ^/roues, roles: ROLE_USER }` dans `access_control`.
- **Verrou** : `'^/roues/membres(/|$)'` ajouté à `app.taverne.sealed_paths`. Les roues des classes et des nombres n'appellent pas le serveur.
- **Requêtes** (3 SQL, plus la couronne en cache) :
  1. Les membres : `characters c JOIN ranks r LEFT JOIN "user" u ON u.character_id = c.id WHERE c.is_archived = false`, même ordre qu'aujourd'hui. Colonnes : id, pseudo, class, sex, recruited_at, rank id/nom, user id. Les mules sont dans leur propre table : elles n'y sont pas.
  2. Les rangs : id, nom, description, `required_days`, `lead` (pour les puces et le rang d'ancienneté).
  3. `AppearanceService::cards($userIds)` : une requête pour tous les comptes reliés.
  4. `ChampionService::crowns()` : en cache.
- **Le rang d'ancienneté** est calculé en PHP avec la règle de l'accueil (`HomeDashboardQueries::myProgress`, `utils/seniority.js`) : le rang classique (non lead, avec un seuil) au seuil le plus haut atteint, avec au moins 1 jour.
- **Réponse** : celle de la spec, plus `rankLook`, calculé côté serveur pour qu'il n'y ait qu'une règle :

```json
{
  "members": [
    { "characterId": 12, "pseudo": "…", "class": "sadida", "breedId": 10, "sex": 1,
      "rank": { "id": 5, "name": "…" },
      "appearance": { "skin": "101_2", "title": "…", "ornament": 58 },
      "rankLook": { "title": "Vétérane", "ornament": 179 },
      "crown": { "rank": 1, "season": "2026-11" } }
  ],
  "ranks": [{ "id": 1, "name": "…", "description": "…" }]
}
```

  - `appearance` est `null` sans compte relié ; `ladderHidden` n'y change rien.
  - `rankLook` : le titre de rang accordé au sexe affiché (`RewardCatalog::RANK_TITLES`) et l'ornement du palier (**question 4**). `null` si aucun palier n'est atteint.
  - Ni pseudo Ankama, ni notes, ni mules, ni Discord, ni date d'arrivée.
- **Tests PHPUnit** (`WheelApiTest`) : champs exacts (et absents) ; archivés exclus ; 401 sans jeton ; 423 pendant une partie d'Erebordle ; `appearance` null sans compte ; `rankLook` selon l'ancienneté et le sexe ; nombre de requêtes constant entre 2 et 30 membres reliés (compteur du middleware des lenteurs).

### 2.3 La sauvegarde sur l'appareil

| Clé | Contenu | Règles |
|---|---|---|
| `erebor.roues.membres.v1` | `{ "v": 1, "selected": [12, 40], "eliminated": [40], "mode": "elimination" }` | `eliminated` dans l'ordre de sortie ; ids disparus ignorés ; un éliminé est forcément coché ; `mode` inconnu → `elimination`. Écrit à chaque changement (pas pendant un tirage). Après un rechargement, s'il ne reste qu'un membre en lice après au moins une élimination, il est montré comme gagnant dans « Le tirage » (sans rejouer la révélation). |
| `erebor.roues.classes.v1` | `{ "v": 1, "excluded": ["zobal"] }` | On garde les classes **retirées** : une classe ajoutée au jeu plus tard sera incluse. Clés inconnues ignorées. |

- Les « derniers tirages » des classes (6) et des nombres (8) vivent en mémoire, dans le module : ils survivent au passage d'un onglet à l'autre, pas au rechargement (« de la session »).
- La plage des nombres n'est pas sauvegardée (la spec ne le demande pas).

### 2.4 La face, dessinée puis envoyée en texture

1. Un canvas 2D de 1024 × 1024 px, hors du DOM, créé une fois par roue.
2. `drawWheelFace` le remplit. On attend `document.fonts.load('700 40px Cinzel')` pour le premier dessin, puis on redessine une fois les polices prêtes.
3. Les images passent par un cache (une `Image` par adresse). Quand l'une arrive, on demande un redessin, regroupé à l'image suivante (une seule fois même si 50 portraits arrivent ensemble). Une image en erreur reste l'initiale.
4. Le redessin n'a lieu que si la **clé** change : libellés, adresses des images, part en valeur, images chargées.
5. Côté Three.js : une `CanvasTexture` (sRGB, mipmaps, anisotropie au maximum permis, 8 au plus, car la face est vue de biais) ; après un redessin, `texture.needsUpdate = true`. Le repli 2D lit le même canvas.
6. Les clous (60 au plus) sont un `InstancedMesh`, refait seulement quand le nombre de parts change.

**La scène** reprend la référence : profils du bord, du moyeu et de la gemme (géométrie construite comme `lathe()` et `box()`, autour de l'axe Z), caméra 36° (œil `(0, 0.32, 4.7)`, cible `(0, -0.3, 0)`), inclinaison `ry(0.30)·rx(-0.11)`. Pour garder le même rendu, **le shader de la référence est porté en `ShaderMaterial`** (trois lumières, contre-jour rouge, liseré, pierre appareillée), comme on l'a fait pour la montagne. Le pointeur est un SVG placé à la projection de `(0, 1.03, 0.14)`, recalculée au redimensionnement ; son battement est un `transform` posé directement sur l'élément, sans état réactif.

### 2.5 Le repli 2D

- Quand : pas de WebGL, import de Three.js en échec, création en échec, ou contexte perdu.
- Quoi : `WheelFallback2D`, la même face qui tourne à plat dans un anneau d'or, le même pointeur (en haut), le même bandeau, le même tirage, les mêmes événements.
- Sous `prefers-reduced-motion`, la 3D reste (figée au repos, tirage en 0,5 s sans tour complet).
- Il sera visible sur `/styleguide` avec un interrupteur « Forcer le repli », pour le tester sans couper WebGL.

### 2.6 La révélation et son focus

- `WheelWinner` est rendu **dans le bloc de la roue** (par-dessus la roue, le bouton et le bandeau). Sur téléphone (< 768 px), il prend tout l'écran : il est alors téléporté dans `body`, pour ne pas tomber dans le piège du `position: fixed` sous un `backdrop-filter`.
- `role="dialog"` et `aria-labelledby` sur le pseudo. Sur bureau, la révélation n'enferme pas le focus (`aria-modal="false"`) : la page reste utilisable. Sur téléphone, elle le garde (`aria-modal="true"`, Tab tourne entre ses trois boutons).
- À l'ouverture, le focus va sur le pseudo (`h2 tabindex="-1"`). À la fermeture (Échap, « Revoir la roue », « Relancer », « Nouveau tirage »), il revient au bouton « Lancer la roue » (ou au bouton « Relancer » qui vient d'être pressé s'il lance un tirage).
- « Voir sa fiche » : si l'on est en plein écran, on en sort d'abord (la fiche s'ouvre hors du bloc), puis `memberSheetStore.open(id)`.
- Contenu (spec § 4.5) : sur-titre, `StandingFigure` (skin ou pose par défaut, `breathe`), plaque avec titre et ornement **au-dessus de la tête** (`DofusOrnament`, joué une fois), pseudo en Cinzel doré et couronne, « Classe · Rang », paillettes, trois boutons, et la ligne « Aucun titre ni ornement équipé : on montre ceux de son rang. » quand il le faut.

### 2.7 La touche Espace (et Entrée)

- `useWheelHotkey({ canSpin, spin })` ajoute un écouteur `keydown` sur `window` au montage de la page et le retire au démontage. Rien dans `App.vue`.
- Il agit si : touche Espace ou Entrée, sans Ctrl, Alt, Méta ni répétition ; la cible n'est ni un champ (`input`, `textarea`, `select`, `[contenteditable]`), ni un bouton ou un lien, ni un élément à rôle interactif ; aucune fiche ni révélation ouverte ; `canSpin()` vrai. Alors `preventDefault()` (pas de défilement) et `spin()`.

### 2.8 Le verrou d'Erebordle côté page

- Rien ne change dans le routeur : `/roue/membres` garde `meta.sealed`.
- `SealedNotice` reçoit un slot facultatif `actions` sous « Reprendre ma partie ». `App.vue` y met « Aller à la roue des classes » quand la route est `Wheel`. Les autres pages scellées ne changent pas.

### 2.9 Ce qui est supprimé

- À l'étape 3 : `components/WheelCanvas.vue`, `stores/memberWheelStore.ts`, `services/characterService.ts`, `utils/wheelPalette.js`, la dépendance `canvas-confetti`, et les styles propres aux trois anciennes vues.
- Comportements qui disparaissent (remplacés, pas perdus) : l'overlay noir pendant le tirage (→ bouton « Plein écran »), la case « Tirage instantané » (→ mode « Tirage direct »), « Réinitialiser » (→ « Remettre tout le monde en lice » + « Tout décocher », **question 1**), le minimum ramené à 1 sur la roue des nombres (→ 0 à 9999, **question 2**).
- Les routes `/roue/*` et les redirections `/wheel*` restent. `config/classIcons.ts` reste (9 autres composants l'utilisent).

### 2.10 Les risques

| Risque | Parade |
|---|---|
| **200 parts** | Sans libellé, sans séparation au-delà de 120 et sans clou au-delà de 60 : la face coûte 200 arcs, une seule fois. Le rendu par image ne dépend pas du nombre de parts (une texture). Le bandeau ne change que quand la part sous le pointeur change. |
| **Mobile** | DPR plafonné à 2 ; texture 1024 (5,6 Mo avec mipmaps) ; pause hors écran et onglet caché. Mesure des images par seconde en émulation mobile à l'étape 1 ; si c'est trop lent, DPR à 1,5 et pas d'antialiasing sur pointeur tactile. Le plein écran par élément n'existe pas sur Safari iPhone : le bouton y est masqué. |
| **WebGL absent ou perdu** | Repli 2D complet (§ 2.5). Rien n'est disponible seulement dans la 3D : la liste, la ligne d'état et le bandeau sont en HTML. |
| **Onglet caché pendant un tirage** | Le résultat est déjà fixé. Un minuteur émet `done` à la fin prévue même si la boucle est en pause, pour que la page ne reste pas bloquée « La roue tourne… ». |
| **Départ de la page pendant un tirage** | Le composant libère tout ; la page ne modifie plus son état après le démontage (drapeau). |
| **Poids** | Three.js est déjà un morceau à part (montagne, socle, salle). La roue ne l'ajoute à aucune autre page. |
| **Polices** | Si Cinzel n'est pas prête, la face est dessinée en Georgia puis redessinée. |

### 2.11 Les étapes

1. **La roue** : `wheelMath`, `wheelFace`, `useWheelSave` et leurs tests ; `wheelScene`, `WheelStage3D`, `WheelFallback2D`, `WheelTicker` ; démo `/styleguide` (2, 12, 48, 80, 150 parts, une part en valeur, repli forcé). Arrêt avec captures à 12 et 150 parts, images d'un tirage et mesures d'images par seconde.
2. **La roue des membres** : `GET /roues/membres` et ses tests ; `WheelPage`, la vue des membres (§ 4 de la spec), `WheelWinner`, `WinnerCard`, `GoldSparkles`, `useWheelHotkey`, sauvegarde ; tests des vues. Arrêt avec captures à 1440 et 375 px.
3. **Classes et nombres**, suppression du code mort et de `canvas-confetti`, roadmap (2.8b), captures, PR.

Un commit par sous-étape, rien sur `main`.

## 3. Les questions

1. **« Remettre tout le monde en lice » garde la sélection** (l'ancien « Réinitialiser » la vidait aussi ; on vide maintenant la sélection avec « Tout décocher ») : d'accord ?
2. **La roue des nombres** : bornes de 0 à 9999 (aujourd'hui, le minimum est ramené à 1 et il n'y a pas de maximum) et 200 nombres au plus : d'accord ?
3. **`GET /roues/membres`** : je propose un contrôleur dédié `WheelController` plutôt qu'une méthode de `CharactersController` (950 lignes, autres règles de champs). D'accord ?
4. **Les ornements de rang** (Recrue 177, Membre 178, Vétéran 179, Héros de guilde 180) sont aussi les récompenses d'entraide `ENTRAIDE_1` à `_4`. Les montrer par défaut ne donne rien au membre (c'est un affichage, rien n'est écrit), mais ça brouille un peu le sens de ces récompenses. Les deux voies :
   - **les garder** (ma préférence : ce sont les seuls ornements « de guilde » du pack, et 178 existe bien) ;
   - ou prendre des ornements qui ne sont la récompense de rien. Sur les 179 du pack, le catalogue des récompenses (`RewardCatalog`) en utilise 67 : **112 sont libres** (1 à 95 presque tous, 109, 125, 138, 152 à 167 en partie, 175, 181 à 186). Je ne veux pas t'en proposer quatre sans les avoir regardés : si tu choisis cette voie, je te fais une planche d'aperçus des libres et tu choisis.
5. **Titre ou ornement équipé à moitié** : un membre qui a un titre mais pas d'ornement (ou l'inverse). Je propose de compléter seulement ce qui manque (son titre avec l'ornement de son rang), avec une ligne adaptée (« Aucun ornement équipé : on montre celui de son rang. »). D'accord ?
6. **`rankLook` calculé par le serveur** (titre accordé et ornement du palier) plutôt que par le front, pour n'avoir qu'une règle, testée en PHPUnit : d'accord ?

## 4. Les réponses de Damien (15 décembre 2026)

1. « Remettre tout le monde en lice » garde la sélection : **oui**.
2. Nombres de 0 à 9999, 200 au plus : **oui**.
3. Contrôleur dédié `WheelController` : **oui**.
4. **Un ornement par rang d'ancienneté**, pour que chacun ait un ornement sans jouer aux mini-jeux : les 8 récompenses `RANG_*` (série « Assiduité », aujourd'hui un titre seul) reçoivent chacune un ornement **différent**, de plus en plus prestigieux de Néophyte à Légende, choisi parmi les ornements libres du pack. Il devient équipable dans la page Apparence, et c'est lui que la roue montre par défaut (`rankLook.ornament`). Les ornements d'entraide 177 à 180 restent aux récompenses d'entraide. Damien choisit les 8 sur une planche d'aperçus (fin de l'étape 1). Le changement se fait **dans `feature/roues`** (catalogue `RewardCatalog`, synchronisé par `RewardCatalogWriter`, avec ses tests), à l'étape 2.
5. Titre ou ornement équipé à moitié : on complète **seulement ce qui manque**, avec une ligne adaptée.
6. `rankLook` calculé par le serveur : **oui**.

## 5. Étape 1 : la roue (15 décembre 2026)

- Commits `0c72764` (`wheelMath`), `4ee749d` (`wheelFace`, `useWheelSave`), `24b2231` (scène Three.js, `WheelStage3D`, `WheelFallback2D`, `WheelTicker`, démo `/styleguide#sg-wheel`). 30 nouveaux tests Vitest ; toute la suite passe.
- Le guide de style a déjà la montagne : pour garder une scène 3D par page, on y affiche l'une **ou** l'autre (bouton « Afficher la roue » / « Afficher la montagne »).
- Captures : `docs/design/captures/roues-etape1/` (12 et 150 parts, 48 parts à 375 px, un tirage en 7 images, le repli à plat à 375 px).
- Mesures (navigateur de l'app, Mac, DPR 2, pendant un tirage) : **60 images/s** à 12 et à 150 parts, image la plus longue 19 ms ; en émulation mobile (375 × 812, DPR 2) : **60 images/s** aux deux tailles. L'émulation ne bride pas le processeur : à revérifier sur un vrai téléphone d'entrée de gamme.
- Le morceau `wheelScene` pèse 5,5 Ko (Three.js est déjà un morceau partagé).
- Planche des 112 ornements libres : `ornements-libres-1.png` à `-6.png` (rendus par `DofusOrnament`, numéro sous chacun).

## 6. Les ornements des rangs (choisis par Damien le 15 décembre 2026)

Néophyte 1, Explorateur 7, Sentinelle 22, Gardien 23, Vétéran 21, Seigneur 125, Héro 74, Légende 80 (`RewardCatalog::RANK_ORNAMENTS`). Les membres qui ont déjà la récompense d'un rang reçoivent son ornement d'office (même code) ; le catalogue est réécrit au déploiement (`bin/deploy-migrate.sh` lance `app:taverne:catalogue`).

## 7. Étape 2 : la roue des membres (15 décembre 2026)

- Commits `acabf86` (ornements des rangs), `5150fed` (`GET /roues/membres`, 5 tests PHPUnit, ajouté à `SealApiTest`), `3df581d` (cadre, révélation, état du tirage), `97672ac` et `690c4dc` (la vue). Vitest : 253 tests ; PHPUnit : 600 tests.
- `GET /roues/membres` : 3 requêtes SQL quel que soit le nombre de membres (testé de 2 à 30), plus les couronnes en cache.
- Les puces « Cocher par rang » suivent la spec : triées par id de rang (l'ordre de la table `ranks`, pas celui de l'ancienneté).
- Corrigé pendant les captures : la part tirée passait en or pendant la rotation (dévoilait le tirage) ; elle ne passe en or qu'à l'arrêt.
- Captures : `docs/design/captures/roues-etape2/` (1440 et 375 px : repos, tirage, arrêt en élimination, révélation directe, dernier debout, gagnant rappelé, volet, page scellée).

## 8. Étape 3 : classes, nombres, ménage (15 décembre 2026)

- Commits `13956f0` (roues des classes et des nombres, `useDrawWheel`, `ClassResult`) et `841b4a7` (code mort et `canvas-confetti` retirés). Vitest : 272 tests.
- Captures : `docs/design/captures/roues-etape3/`.
