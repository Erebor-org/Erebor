# Étape 0 : audit et plan (accueil v2 et registre)

> 8 décembre 2026. Audit fait sur `main` à `8b451dc`, avec la doc du lot (`bd1b720`). Aucun code n'a été modifié.
> Documents de référence : `docs/specs/02-accueil-v2.md`, `03-registre.md`, `04-registre-gestion.md`.

## 1. Ce que l'audit change dans les specs

### Accueil v2 (spec 02)
| Point de la spec | Réalité du code | Conséquence |
|---|---|---|
| `RankBadge`, `RankDiamond`, `RankList` et `RankStaircase` « affichent l'icône » | Seul `RankBadge` passe par `getRankVisual`. `RankDiamond` est un losange CSS, `RankList` l'utilise, `RankStaircase` dessine des marches SVG sans icône | Ces trois composants sont à modifier, pas seulement à brancher |
| `/styleguide` montre les badges | `RankBadge` n'y figure pas | L'ajouter à la section Rangs |
| Grille mobile « environ 120×65, comme aujourd'hui » | Aujourd'hui 90×90 (`useMountain.js:10`), et un test le vérifie | Je passe à 120×65 sur mobile et 240×130 sur desktop, tests mis à jour |
| Taille des jalons « inchangée » | La référence v2 passe de 16/26/15 px à 28/40/26 px (survol ×1,45) | Je suis la référence : une icône à 16 px serait illisible |
| Image de secours « à régénérer » | Aucun script ne la produit | Capture manuelle à 1440 px depuis le navigateur |
| Mention Ankama | Le pied de page dit déjà « DOFUS et son univers © Ankama » | Je remplace par la phrase de `assets/README.md` |
| « Le Conseil » dans `HomeView` et `StyleguideView` | Aussi en `StyleguideView.vue:43` (titre de section) et dans `docs/design/composants.md:41` | Les deux sont ajoutés au renommage |
| Favicon à décider | Il est **déjà** le logo d'Erebor (`scripts/generate-favicons.js` part de `erebor_logo.png`) | Question 6 presque réglée (voir § 5) |
| `Mountain3D.vue` | Format 780×660 en dur (`aspect-ratio`, nuages en %), texte alternatif « île rocheuse qui flotte » | Mise en page et texte alternatif à refaire pour le bord à bord |
| Atlas des jalons | Three.js retourne les textures par défaut (`flipY = true`), la référence non | `texture.flipY = false` |

### Registre (specs 03 et 04)
- **Notifications** : `/membres` n'utilise ni `ModernNotification` ni `CrudNotification`, mais `NotificationCenter.vue`. `ModernNotification` n'est importé nulle part.
- **Mules pour un simple membre** : `GET /mules` demande `ROLE_ADMIN`. Un simple membre voit donc « 0 mule » partout, et la recherche par mule ne marche pas pour lui. Or `GET /characters/` renvoie déjà les mules (archivées comprises) : le registre s'appuiera sur ce champ. Cela corrige le bogue et permet d'afficher les mules archivées grisées dans la fiche.
- **Avertissements et fantômes** : ils ne sont pas dans la charge utile des personnages. Ils viennent de `GET /warnings` (`ROLE_SUPER_ADMIN`) et de `GET /ghost/current` et `/ghost/totals` (`ROLE_ADMIN`). On garde ce fonctionnement.
- **Suppression d'un personnage** (`DELETE /characters/{id}`) : l'interface ne l'expose nulle part. Je ne l'ajoute donc pas, conformément à la spec 04.
- **Restauration d'une mule** : il n'existe aucun endpoint. `PUT /mule/archive/{id}` archive toujours, et le seul moyen de réactiver une mule est de désarchiver son principal (ce qui les réactive toutes).
- **Doublons** : `POST /characters` et `POST /mules` ne refusent pas un pseudo déjà présent (ni 409, ni contrainte unique en base).
- **Rôles et rangs** : aucun lien automatique. Les rôles (`ROLE_ADMIN`…) sont donnés à la main dans `/admin/users`. « Enrôleur » n'est qu'un libellé du rôle `ROLE_ADMIN`. Dans la salle 3D, les enrôleurs et la table ronde se calculent donc depuis le **rang de jeu** du personnage, pas depuis les rôles (voir la question 8).
- **Journal** : aucune page ne liste les `GuildEvent`. Le lien « Journal de guilde » du menu « Outils du registre » reste donc masqué jusqu'au lot 2.7, comme le prévoit la spec 04.
- **Bellaphone** : la classe n'existe ni dans le front ni dans le back (`Characters::CLASSES` la refuse en 400). Aucun membre ne peut donc être Bellaphone aujourd'hui. Le repli reste à prévoir pour plus tard.
- **Playwright** : il n'est pas dans le dépôt. Les captures du lot 01 ont été faites à la main.

## 2. Tableau de correspondance complet de `/membres` (spec 03 § 6, complété)

Légende des droits : **U** = `ROLE_USER`, **A** = `ROLE_ADMIN`, **SA** = `ROLE_SUPER_ADMIN`, **O** = `ROLE_OWNERS`. Droit du serveur, puis ce que le front affiche.

### Consultation
| # | Aujourd'hui | Où | Droits | Dans le registre |
|---|---|---|---|---|
| 1 | Onglets Actifs / Archivés, avec une recherche mémorisée par onglet | `SearchHeader` | U | Onglets « Actifs · n / Archivés · n » (maquette) |
| 2 | Recherche : pseudo, **pseudo du recruteur**, **nom du rang**, mules actives | `PrintMembers:490` | U | Recherche « pseudo ou mule », qui garde aussi le recruteur et le rang. Accents gérés (aujourd'hui la regex est cassée) |
| 3 | Recherche sur les archivés (pseudo, recruteur, rang) | `PrintMembers:537` | U | Même recherche sur l'onglet Archivés |
| 4 | Filtre Rang (tous les rangs portés, y compris de fonction) | `PrintMembers:49` | U | Filtres avancés |
| 5 | Filtre Ancienneté et `?anciennete=` (lu **et** réécrit dans l'URL, casse corrigée) | `PrintMembers:58, 1103-1122` | U | Légende des paliers, étendards, puce, et filtres avancés. L'URL est gardée dans les deux sens |
| 6 | Filtre Recruteur | `PrintMembers:67` | U | Barre d'outils |
| 7 | Mules min / max | `PrintMembers:76` | U | Filtres avancés |
| 8 | Avertissements min / max | `PrintMembers:84` | SA | Filtres avancés, si `canViewWarnings` |
| 9 | Signalements fantôme min / max | `PrintMembers:92` | A | Filtres avancés, si `canSeeGhosts` |
| 10 | Plage de dates d'arrivée | `PrintMembers:100` | U | Filtres avancés. La borne de fin devient inclusive quel que soit le fuseau |
| 11 | Tri : pseudo, rang, recruteur, arrivée, mules, avertissements (SA), fantôme (A), plus le sens ↑/↓ | `PrintMembers:110, 606` | U | Barre d'outils : plus anciens, derniers arrivés, pseudo, mules, avertissements. **Ajouts pour ne rien perdre** : rang, recruteur et fantôme dans le même menu ; sens dans les filtres avancés |
| 12 | Puces des filtres actifs, retirables une à une | `PrintMembers:132` | U | Puces, plus « Tout effacer ». La puce de date devient lisible |
| 13 | « Réinitialiser les filtres » (n'efface aujourd'hui que la date et le tri) | `PrintMembers:144` | U | « Tout effacer », qui efface vraiment tout |
| 14 | Compteur « N membres trouvés » | `PrintMembers:156` | U | Identique |
| 15 | Bascule Fiches / Liste (lit `localStorage` sans jamais l'écrire) | `ViewToggle` | U | Bascule « Fiches / Tableau », choix mémorisé |
| 16 | Bouton « Retour en haut » | `PrintMembers:242` | U | Gardé, restylé |
| 17 | Toutes les fiches affichées d'un coup | | U | Cartes par paquets de 24 avec « Afficher 24 de plus » (maquette). Le tableau reste complet |
| 18 | Fiche : portrait de classe, badge de rang, pseudo | `MembersTable` | U | Carte en dalle, puis fiche parchemin |
| 19 | Pseudo Ankama masqué, bouton afficher / masquer | `MembersTable:53` | U | Fiche, « Compte Ankama » masqué par défaut avec un bouton « Afficher » |
| 20 | Tuiles Recruteur et Arrivée | `MembersTable:67` | U | Carte (« Recruté par ») et fiche |
| 21 | Tuile Mules, qui déplie la liste des mules | `MembersTable:80` | U | Carte « n mules », et liste dans la fiche |
| 22 | Tuile Avertissements, lien vers `/warnings/:id/:pseudo` | `MembersTable:86` | SA | Badge sur la carte, bloc de gestion de la fiche avec « Tout voir » |
| 23 | Pastille 👻 « Signalé N fois ces derniers mois » | `MembersTable:11` | A | Badge « Fantôme · n » sur la carte, compteur dans la fiche |
| 24 | Vue Liste : colonnes avatar, personnage, rang, recruteur, arrivée, mules, avertissements, actions, ligne dépliable | `MembersTableList` | U | Mode Tableau, mêmes colonnes. Un clic sur une ligne ouvre la fiche |
| 25 | Archivés : portrait gris, pseudo, classe, rang, recruteur | `ArchivedMembersTable*` | U | Cartes ou tableau des archivés |
| 26 | Liens entrants (`NavigationBar`, `HomeView`, montagne avec `?anciennete=`) | | U | Inchangés |

### Gestion
| # | Aujourd'hui | Endpoint | Droits (serveur) | Dans le registre |
|---|---|---|---|---|
| 27 | « Ajouter un personnage », onglet Nouveau personnage (pseudo, Ankama, date, recruteur, classe, **notes**, mules) | `POST /characters` | A | Registre d'enrôlement en 4 étapes. **Le champ Notes n'est pas dans la maquette** : je l'ajoute à l'étape 3 pour ne pas le perdre |
| 28 | Onglet « Ajouter une mule » (pseudo, **pseudo Ankama libre**, classe, principal) | `POST /mules` | A | Modale « Ajouter une mule ». La case « Même compte Ankama » décochée laisse saisir un autre compte |
| 29 | « + Ajouter une mule » depuis la fiche, principal pré-rempli | `POST /mules` | A | Même modale, ouverte depuis la fiche |
| 30 | Contrôle liste noire en direct (front) et au serveur | `GET /blacklist` | A | Gardé. La liste ne se charge plus pour un simple membre (aujourd'hui, 403 dans la console) |
| 31 | Renommer un personnage | `PUT /characters/{id}/update-pseudo` | **U + propriétaire, ou A** | Fiche, « Renommer » (front : gestion seulement, comme aujourd'hui) |
| 32 | Changer la classe d'un personnage | `PUT /characters/{id}/update-class` | **U + propriétaire, ou A** | Fiche, grille de 19 |
| 33 | Renommer une mule, changer sa classe | `PUT /mules/{id}/update-*` | **U + propriétaire, ou A** | Menu « ⋯ » de la mule |
| 34 | Corriger le recrutement (date, recruteur parmi **tous les actifs**) | `PUT /characters/{id}/update-recruitment` | A | Fiche, « Corriger le recrutement ». La date n'est plus décalée d'un jour (bogue `toISOString`) |
| 35 | Note de gestion : lire, éditer | `PUT /characters/{id}` | A | Fiche, bloc de gestion |
| 36 | Archiver un membre, avec confirmation | `PUT /characters/{id}/archive` | A | Fiche, « Archiver le membre » |
| 37 | Restaurer un archivé | `PUT /characters/{id}/unarchive` | A | « Réintégrer » sur chaque archivé, et dans sa fiche |
| 38 | Échanger principal et mule, avec confirmation | `POST /characters/{id}/switch-with-mule/{muleId}` | A | Menu de la mule, « En faire le principal » (passe par axios, plus de faux message de réussite) |
| 39 | Archiver une mule | `PUT /mule/archive/{id}` | A | Menu de la mule, « Archiver » |
| 40 | Signaler comme fantôme (motif de 10 à 1000 caractères), retirer son signalement | `POST` et `DELETE /ghost/characters/{id}/vote` | A (et règles `GhostRules`) | Bloc de gestion de la fiche |
| 41 | Compteur de votes fantômes du mois | `GET /ghost/current` | A | Bloc de gestion de la fiche |
| 42 | Notifications de réussite ou d'échec (`NotificationCenter`, 4 s) | | | Toasts (question 5). Chaque échec affiche enfin un message |

### Ce qui n'existe pas aujourd'hui et que le registre ajoute
Salle 3D, frise des classes, fiche parchemin, ascension, chronique, menu « Outils du registre » (aucun lien vers ces pages aujourd'hui), restauration de mule (si validée), contrôles de doublon, aperçu vivant de l'inscription.

### Bogues actuels corrigés au passage (ils disparaissent avec la réécriture)
Mules à 0 pour un simple membre ; réinitialisation incomplète ; recherche sans accents ; faux « switch réussi » après une erreur ou une correction de recrutement ; date décalée d'un jour ; pseudo absent des confirmations ; erreurs silencieuses ; choix de vue non mémorisé ; liste noire chargée pour tout le monde.

## 3. Tableau des droits (spec 04 § 1), vérifié

| Geste | Spec 04 | Code réel | Écart |
|---|---|---|---|
| Voir salle, liste, fiches | U | `GET /characters/` est **public** (même sans compte). Le front exige d'être connecté | Aucun pour l'interface. Voir le risque R4 |
| Inscrire, ajouter une mule | A | A | — |
| Renommer, changer de classe (principal et mules) | A | **U s'il est propriétaire du personnage**, sinon A | Le serveur est plus permissif que la spec. Le front ne l'expose qu'à la gestion. Je ne change rien |
| Corriger le recrutement, note, archiver, réintégrer, échanger | A | A | — |
| Voir la note | A | A (filtrée à la main dans `formatCharacter`) | — |
| Signaler un fantôme | « règle actuelle » | A, plus les refus de `GhostRules` (archivé, soi-même, recrue de moins d'un mois, déjà « vu actif ») | La règle des recrues de moins d'un mois sera rappelée dans la fiche |
| Voir les avertissements | SA | SA | — |
| Créer un avertissement | O (question) | O, **et l'auteur doit avoir un rang `lead`** (sinon 400) | Contrainte en plus : l'auteur est le personnage du compte connecté, il doit être de rang `lead` |
| Outils : liste noire, fantômes, archivage depuis le log | A | A | — |
| Outils : avertissements | SA | SA | — |
| Outils : rangs de fonction | O | O | — |
| Nouveaux : lookup, chronique | A, U | à créer | Sous `^/characters/` (U), donc `#[IsGranted('ROLE_ADMIN')]` explicite sur lookup |

## 4. Plan

### Branches
- `feature/accueil-v2` (PR 1) puis `feature/registre` (PR 2), créées depuis `docs/registre-accueil-v2` pour avoir les specs et les assets. Si tu préfères fusionner d'abord la PR de doc, je les crée depuis `main` (question 10).

### Étape 1 : accueil v2
**1a, socle**
- `frontend/src/assets/rangs/` (8 SVG, `rangs-atlas.png`), `assets/textures/` (3 WebP), `assets/logo-erebor-512.png`.
- `rankTiers.js` : `getRankVisual` renvoie aussi `img` pour les 8 rangs classiques. `RankBadge` affiche `img` s'il existe, sinon le glyphe actuel. `RankDiamond`, `RankList` et `RankStaircase` reçoivent l'icône. Test vitest sur `getRankVisual`.
- Lisibilité à 18 px sur fond clair : vérifiée en capture, variante proposée si besoin.
- Thème Royaume (`index.css`, seulement sous `[data-theme="royaume"]`) : tokens `--er-stone-*`, fond pierre et lueur sur `#app`, illustration des montagnes en bas de page (`pointer-events: none`), titre gravé (`.er-carved`). `FramePanel variant="pierre"` (texture, biseau, coins dorés, survol). Documenté dans `tokens.md`, `composants.md` et `/styleguide` (avec `RankBadge`).
- `NavigationBar.vue` : `<img>` du logo à la place des deux `svg.brand-emblem`, 46 px, `srcset` 1x/2x.
- « La table ronde » : `HomeView`, `StyleguideView` (2 endroits), commentaire d'`IsoIcon`, `composants.md`. La clé `council` et les classes `council-*` restent.
- Pied de page : nouvelle mention Ankama.

**1b, montagne v2**
- `mountainData.js` : relief en massif (NX×NZ, sans dessous), lac, couleurs, `pathXZ` en lacets, géométries de la porte et de l'autel, POI.
- `mountainScene.js` : programmes porte, lueurs, rai additif, jalons texturés par l'atlas, caméra v2, `getPois()` pour les étiquettes. **L'API de `createMountain` est inchangée** ; seul ajout, les POI passent dans `onFrame`.
- `Mountain3D.vue` : bord à bord, 900 px desktop, 520 px mobile, étiquettes « La porte d'Erebor » et « L'autel des légendes », icône du rang dans la bulle et le panneau, nouveau texte alternatif.
- `HomeView.vue` : texte au-dessus, scène hors du `max-width`. Les 3 cartes de la semaine, le bandeau du mois et les 2 cartes « bientôt » passent en dalle.
- Tests `mountainData.test.js` réécrits (sommets, pic, lacets, grilles 120×65 et 240×130).
- Image de secours recapturée à 1440 px.

### Étape 2 : le registre, consultation
**Arborescence**
```
views/PrintMembers.vue              → coquille de la page (garde le nom de route)
components/registre/
  RegistreHeader.vue                → kicker, titre gravé, légende des paliers
  ClassFrieze.vue                   → frise des 19 classes
  RegistreToolbar.vue               → onglets, recherche, classe, recruteur, tri, bascule, boutons de gestion
  AdvancedFilters.vue               → filtres avancés et puces
  MemberSlab.vue / MemberGrid.vue   → cartes en dalle, « Afficher 24 de plus »
  MemberTable.vue                   → mode tableau (colonnes actuelles)
  ArchivedList.vue                  → archivés, cartes et tableau, « Réintégrer »
  MemberSheet.vue                   → fiche parchemin (focus piégé, Échap, précédent/suivant)
    SheetFigure.vue, SheetAscent.vue, SheetMules.vue, SheetChronicle.vue
    SheetManagement.vue             → bloc « Réservé aux recruteurs et à la table ronde » (étape 3)
  RegistreToast.vue                 → selon la question 5
  ArmyHall3D.vue                    → la salle, étiquettes HTML, bulle, secours, pause
composables/
  useRegistre.js                    → chargement (personnages + mules incluses, rangs, avertissements, fantômes), mises à jour locales
  useRegistreFilters.js             → état des filtres, synchro `?anciennete=`, tri, liste filtrée (partagée par la liste et la 3D)
  useHall.js                        → comme useMountain : import() à la demande, IntersectionObserver, visibilitychange, reduced-motion, secours
three/
  hallData.js                       → géométrie pure (salle, bataillons, étendards, placements) : testable sans WebGL
  hallScene.js                      → createHall(canvas, opts) : rendu, picking, filtres, pause
  __tests__/hallData.test.js
services/registreApi.js             → tous les appels de la page (axios, plus de fetch natif)
utils/classes.js                    → dictionnaire des 19 classes et repli (aujourd'hui dupliqué 3 fois)
```
- Les anciens composants (`MembersTable*`, `Archived*`, `ImportMember/*`, `NotesModal`…) **restent dans le dépôt** tant que la PR n'est pas validée. Je les supprime à la fin seulement si tu le confirmes, quand plus rien ne les importe (`GhostMembers`, `ManageSpecialRanks` et `ProfileView` utilisent `RankBadge`, qui reste).
- La salle et la liste lisent la **même** liste filtrée : un seul calcul, deux affichages.

**La salle 3D : performances**
- Géométrie de la salle (environ 30 000 triangles) fusionnée en **un seul** `BufferGeometry`, matériau `RawShaderMaterial` porté de `pLit`. Noms d'uniforms distincts entre vertex et fragment (`t` / `tf`), comme le recommande la référence.
- Personnages : **un seul maillage** de quads (6 sommets par personnage, attributs centre, coin, case de l'atlas, état), un appel de dessin. Pour éviter le scintillement : `alphaTest` (rejet sous 0,5) **avec** écriture de profondeur pour le corps, plus un tri stable (profondeur, puis index) de l'index buffer. Comme la caméra est fixe (léger balancement seulement), le tri n'est refait que si l'ordre change, pas à chaque image.
- Étiquettes et bulle en HTML, placées à chaque image par refs, sans état réactif (comme la montagne).
- Survol : projection à l'écran des 150 à 300 centres (CPU, négligeable), rayon de 15 px, plus proche d'abord, filtrés en dernier.
- Filtres : un attribut d'état par personnage (normal, estompé, survolé, sélectionné), mis à jour seulement quand le filtre change.
- Pause hors écran et onglet caché, pas de caméra liée à la souris, balancement coupé avec `reducedMotion`. Mobile : 480 px de haut, caméra plus haute, rendu à `devicePixelRatio` plafonné à 1,5.
- Secours sans WebGL : image fixe (capture de la salle, ou `members_bg.webp` en attendant).

### Étape 3 : le registre, gestion
**API (backend)**
- `GET /characters/lookup?pseudo=` : `#[IsGranted('ROLE_ADMIN')]`, comparaison `LOWER(TRIM)`, cherche dans les personnages **et les mules**. Renvoie `{status: active|archived|unknown, kind: character|mule, id, pseudo, rank, mainId?}`. Route déclarée avant `/characters/{id}`.
- `GET /characters/{id}/chronicle` : U. Fusion de l'arrivée, des montées déduites (même règle que `HomeDashboardQueries`, extraite dans un service partagé pour ne pas la recopier) et des `GuildEvent` du personnage et de ses mules. Deux requêtes, sans N+1.
- Selon tes réponses : 409 sur doublon actif dans `POST /characters` et `POST /mules`, `PUT /mules/{id}/unarchive`, nouveaux types de `GuildEvent`.
- Tests PHPUnit sur la base de `DatabaseTestCase` : chronique (sans événement, avec mules, archivé puis réintégré), lookup (refus U, les trois statuts), doublons, et les nouvelles routes de gestion ajoutées à `MemberAccessTest::managementRoutes()`.
- Aucune migration, jamais `doctrine:schema:update --force`.

**Réutilisation de la logique des formulaires**
- J'extrais la logique de `MainCharacterForm`, `MuleForm`, `MulesManager` et `RecruiterSelector` en composables (`useCharacterDraft`, `useBlacklistCheck` sur `utils/blacklist.js`, `useRecruiters`), puis le registre d'enrôlement et la modale de mule les utilisent. La validation (date ≥ 2000-01-01 et ≤ aujourd'hui, champs requis, liste noire) est reprise à l'identique, plus les messages de `registre-flux.reference.js`.
- `useCharacterDraft` calcule le palier de départ avec `utils/seniority.js`.
- Les éditions de la fiche réutilisent les appels existants, regroupés dans `registreApi.js`.

## 5. Risques
- **R1, scintillement et performances de la salle** : traité par `alphaTest` et un tri stable ; à mesurer sur mobile. Plan de repli : passer les personnages en `Points` si le maillage coûte trop.
- **R2, PR 2 très grosse** : la page actuelle fait environ 6 000 lignes réparties sur 25 composants. Je m'arrête après 2a, 2b et 3, avec un commit par sous-étape.
- **R3, montagne bord à bord** : le canvas passe d'environ 780 px à 1920 px de large et 900 px de haut. Il faudra peut-être plafonner le `devicePixelRatio` pour tenir 60 images/s.
- **R4, données publiques** : `GET /characters/` est accessible **sans compte** et renvoie les pseudos Ankama. Le bouton « Afficher » de la fiche n'est qu'un masquage visuel. Hors du périmètre du lot, mais à signaler (question 9).
- **R5, rôles côté front** : ils sont lus dans `localStorage` et jamais revérifiés sur `/membres`. Le serveur protège déjà tout ; je ferai un `syncRoles()` au chargement de la page.
- **R6, défauts serveur hors périmètre** : la route `characters_with_lead` est déclarée deux fois ; `GET /characters/{id}/mules` sérialise des entités brutes (fuite possible des notes) ; `RanksRepository::findRankForDays` ne filtre pas les rangs `lead`. Je ne les touche pas sans ton accord.
- **R7, captures** : pas de Playwright dans le dépôt (question 11).

## 6. Questions
1. **Créer un avertissement depuis la fiche** : `ROLE_OWNERS` (règle actuelle) ou `ROLE_SUPER_ADMIN` ? Dans les deux cas, l'auteur doit aujourd'hui avoir un rang `lead` : on garde cette règle ?
2. **Rangs spéciaux** (Enrôleur, Troubadour, Conseiller, Main du roi, Vieux roi) : ils gardent leurs glyphes actuels en attendant leurs logos ?
3. **Chronique** : avertissements et signalements fantômes visibles pour la table ronde (SA et plus) ? Et enregistrer `renamed`, `class_changed`, `recruitment_corrected` dans `GuildEventListener` ?
4. **Restaurer une mule archivée** : je crée `PUT /mules/{id}/unarchive` (A, refusé si le principal est archivé) ?
5. **Notifications** : `/membres` utilise `NotificationCenter` (et non `ModernNotification` / `CrudNotification`, inutilisés ici). Nouveau toast sobre pour le registre, ou `NotificationCenter` restylé pour tout le site ?
6. **Favicon** : il est déjà généré depuis le logo d'Erebor (100×110). Je le régénère depuis la version 512 px, plus nette, ou on laisse ?
7. **Bellaphone** : la classe est refusée par le serveur aujourd'hui. Silhouette générique en repli suffit, et on ajoute la classe plus tard ?
8. **Qui est où dans la salle** : enrôleurs = personnages au rang dont le drapeau `recruiter` est vrai (ou seulement le rang nommé « Enrôleur ») ? Table ronde = rangs `lead` + Troubadour + tout rang sans seuil sauf Enrôleur, comme dit la spec ?
9. **Doublons** : `POST /characters` et `POST /mules` acceptent un pseudo déjà actif. Je les fais répondre 409 ?
10. **Branches** : `feature/accueil-v2` et `feature/registre` depuis `docs/registre-accueil-v2`, ou tu fusionnes d'abord la doc dans `main` ?
11. **Captures** : j'ajoute Playwright en dépendance de dev (captures 1440 et 375 reproductibles), ou je les fais depuis le navigateur intégré comme au lot 01 ?
12. **Hors périmètre** (R4, R6) : on les laisse pour un lot à part ?

## 7. Réponses de Damien (8 décembre 2026)
1. **Avertissement depuis la fiche** : ouvert à `ROLE_SUPER_ADMIN`. L'auteur doit toujours avoir un rang `lead`.
2. **Rangs de fonction** : les 5 logos sont fournis (paquet v2). Il n'y a pas de rang « Secrétaire » (donnée fictive de la maquette). Un rang de fonction inconnu garde un glyphe générique.
3. **Chronique** : avertissements et signalements fantômes visibles à partir de `ROLE_SUPER_ADMIN`, **filtrés côté serveur** pour `ROLE_USER`. On enregistre aussi `renamed`, `class_changed` et `recruitment_corrected` dans `GuildEventListener`.
4. **Restauration d'une mule** : on crée l'endpoint.
5. **Notifications** : nouveau système de toasts au style parchemin, comme le reste.
6. **Logo** : le plus net possible (menu et favicon, à partir du 512 px).
7. **Bellaphone** : silhouette générique grisée en attendant l'asset.
8. **Salle 3D** : enrôleurs = rang « Enrôleur » ; table ronde = rangs « Vieux roi », « Main du roi » et « Conseiller ». Les autres membres (Troubadour compris) sont dans le bataillon de leur palier d'ancienneté.
9. **Pseudo unique** : refus (409) d'un pseudo déjà pris, personnage ou mule, à la création et au renommage.
10. **Branches** : une branche de travail à part ; tout sera fusionné sur `main` à la fin.
11. **Captures** : la méthode la plus légère, le navigateur intégré (pas de Playwright).
12. **Sécurité** (R4, R6) : traitée en parallèle, dans une session et une branche séparées.

## 8. Relecture du tableau de correspondance (fin de l'étape 3, 8 décembre 2026)

Chaque ligne du § 2, case par case. « Navigateur » : vérifié dans le navigateur intégré sur la base de développement, sans écriture. « PHPUnit » : écriture vérifiée par les tests du serveur.

| # | Fonction | Où dans le registre | État |
|---|---|---|---|
| 1–3 | Onglets, recherches actifs et archivés | Barre d'outils | Fait (2a), navigateur |
| 4–14 | Filtres, tri, puces, « Tout effacer », compteur | Barre d'outils, filtres avancés | Fait (2a), navigateur |
| 15–17 | Bascule mémorisée, retour en haut, cartes par 24 | Page | Fait (2a), navigateur |
| 18–25 | Cartes, fiche, Ankama masqué, recruteur, arrivée, mules, avertissements, fantôme, tableau, archivés | Cartes, tableau, fiche | Fait (2a) ; « Tout voir » des avertissements est dans la fiche (3b) |
| 26 | Liens entrants, `?anciennete=` | Inchangés | Fait (2a) |
| 27 | Ajouter un personnage, avec la note | Registre d'enrôlement, étape 4 « La note » | Fait, navigateur (sans sceller) ; PHPUnit (409, doublon dans l'inscription) |
| 28 | Ajouter une mule, pseudo Ankama libre | « + Ajouter une mule », case « Même compte » décochée | Fait, navigateur (sans envoyer) ; PHPUnit (409) |
| 29 | Ajouter une mule depuis la fiche | « + Ajouter une mule » dans la fiche, principal choisi | Fait |
| 30 | Liste noire en direct | Enrôlement et mule ; chargée seulement à l'ouverture d'un formulaire de gestion | Fait ; le serveur re-contrôle |
| 31–33 | Renommer, changer de classe (personnage et mules) | Fiche, menu « ⋯ » | Fait, navigateur (contrôle de doublon) ; PHPUnit (409, journal) |
| 34 | Corriger le recrutement | Bloc de gestion | Fait ; la date part telle quelle (plus de décalage d'un jour) ; PHPUnit (journal) |
| 35 | Note de gestion | Bloc de gestion | Fait |
| 36 | Archiver un membre | Bloc de gestion, confirmation (focus sur « Annuler ») | Fait, navigateur (confirmation annulée) |
| 37 | Réintégrer un archivé | Cartes et tableau des archivés, fiche, enrôlement (« Le réintégrer plutôt ») | Fait, navigateur (affichage) ; PHPUnit |
| 38 | Échanger principal et mule | Menu « ⋯ », confirmation ; toast seulement en cas de réussite | Fait |
| 39 | Archiver une mule | Menu « ⋯ », confirmation | Fait ; restauration ajoutée (PHPUnit) |
| 40–41 | Signaler un fantôme, retirer, compteur de la manche | Bloc de gestion | Fait, navigateur (formulaire) |
| 42 | Notifications | Toasts parchemin, échecs avec le message du serveur | Fait |

**Non vérifié dans le navigateur** : les écritures elles-mêmes (sceller une inscription, renommer, archiver, échanger…), pour ne pas modifier la base de développement. Elles sont couvertes côté serveur par PHPUnit ; côté front, chaque geste passe par le même `useRegistreActions` (appel, toast, rechargement).

**Ancienne page supprimée** (accord de Damien, 8 décembre 2026) : `PrintMembers.vue` et les 17 composants qui ne servaient qu'à elle sont retirés. `/membres/gestion` redirige vers `/membres`, et le menu « Outils du registre » n'apparaît plus pour un simple membre, qui n'a aucun outil.
