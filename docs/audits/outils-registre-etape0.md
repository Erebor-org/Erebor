# Lot 2.5, les outils du registre : audit et plan (étape 0)

> 9 décembre 2026, branche `feature/outils-registre`. Aucun code n'est modifié à cette étape.
> Spec : `docs/specs/05-outils-registre.md`. Ses compléments issus de cet audit sont au § 10 de la spec.

## 1. Synthèse

- Les 7 pages et les 8 vues ou composants audités (`CreateBlacklist`, `GhostMembers` + `ghost/*`, `ArchiveFromLog` + `ArchiveLog*`, `ManageWarnings`, `ViewWarnings`, `ManageSpecialRanks`, `ManageUsers`) sont en Options API (sauf `ManageUsers`, `GhostThread`, `VoteReasonModal`), en `glass-card` (avec `backdrop-filter`), avec `NotificationCenter` et `ConfirmModal` (ni Échap ni focus piégé).
- **Les droits serveur et front sont alignés**, à deux écarts près (§ 4). Aucun endpoint n'a besoin de changer pour la refonte, sauf l'endpoint de synthèse s'il est validé.
- **La spec contient quatre affirmations inexactes**, corrigées au § 10 de la spec :
  1. la recherche de la liste noire porte **déjà** sur les associés (pseudo et pseudo Ankama) ;
  2. on ne peut **pas** changer le personnage ni l'auteur d'un avertissement en modification (le `PUT /warnings/{id}` ne prend que la description) ;
  3. l'ajout d'un avertissement est ouvert par le serveur à **`ROLE_SUPER_ADMIN`** (décision du 8 décembre, déjà utilisée par la fiche du registre), pas aux seuls Meneurs ;
  4. les classes du thème s'appellent `.er-carved` et `.er-stone-in`.
- **Utilisateurs** n'est pas dans le menu `RegistreTools.vue` aujourd'hui (seulement dans la barre de navigation) : il faut l'y ajouter.

## 2. Inventaire des droits

| Outil | URL | Garde front (`router/index.js`) | Serveur | Écriture réservée |
|---|---|---|---|---|
| Liste noire | `/blacklist` | ADMIN, SUPER_ADMIN, OWNERS (l.40) | `access_control ^/blacklist` ROLE_ADMIN | — |
| Membres fantômes | `/fantomes` | idem (l.39) | `^/ghost` ROLE_ADMIN | seuil, clôture, suppression du message d'un autre : OWNERS (`GhostController::requireOwner`) |
| Archivage | `/archivage-log` | idem (l.41) | `^/archive-log` ROLE_ADMIN | — |
| Avertissements | `/warnings-management`, `/warnings/:id/:pseudo` | SUPER_ADMIN, OWNERS (l.42-43) | `^/warnings` SUPER_ADMIN | ajout : SUPER_ADMIN (dans la méthode) ; modification, suppression : OWNERS |
| Rangs de fonction | `/rangs-fonction` | OWNERS (l.62) | `#[IsGranted('ROLE_OWNERS')]` + `^/admin` | — |
| Utilisateurs | `/admin/users` | OWNERS (l.61) | `#[IsGranted('ROLE_OWNERS')]` + `^/admin/users` | — |

`/user/profile` renvoie les rôles effectifs (`EffectiveRoles`), donc `ROLE_DAMS` passe partout. Les contrôleurs de la liste noire, des fantômes et de l'archivage n'ont pas d'`IsGranted` : seul `access_control` les protège.

## 3. Fonctions absentes de la spec (à garder)

Le détail ligne à ligne est dans la spec, § 10. Les plus exposées à une perte :

- **Liste noire** : le pseudo Ankama d'un associé (saisi et affiché) ; Modifier et Supprimer directement sur la ligne ; plusieurs lignes dépliables à la fois ; les erreurs serveur affichées dans le formulaire ; Entrée pour ajouter un associé.
- **Fantômes** : l'historique par membre (« Voir les mois précédents », motifs de chaque lead) ; les 3 colonnes du registre (3 derniers mois, depuis toujours, ce mois-ci) ; « n signalements, n leads l'ont vu actif » ; la confirmation de clôture qui liste les retenus, et le 409 ; la pagination à 24 ; la tuile « Signaler » grisée après « vu actif » ; la modération des messages par le Meneur.
- **Archivage** : le retrait d'**une seule mule** (aujourd'hui une carte par personnage et par mule) ; l'écran final avec le compteur d'introuvables et les trois listes ; le nombre de doublons ; la note « les mules suivent leur personnage » ; les règles de l'ajout manuel.
- **Avertissements** : la recherche porte aussi sur la classe et l'auteur ; « Inconnu » pour un auteur supprimé ; le compteur 0/1000 ; les deux états vides.
- **Rangs de fonction** : la recherche globale de la page (filtre dans chaque dalle) ; pseudo Ankama et jours d'ancienneté sur chaque ligne ; le rang actuel du candidat ; « n jours : le rang d'ancienneté est X ».
- **Utilisateurs** : « Réinitialiser les filtres » ; la déconnexion forcée automatique après un changement de rôle ou de personnage ; le retour au personnage précédent si le serveur refuse (409, 400).

## 4. Écarts et bugs existants

1. **Ajout d'avertissement** : la spec et `ManageWarnings` le réservent aux Meneurs, le serveur et la fiche du registre l'ouvrent à la table ronde. À trancher (question 6).
2. **Bug** : après un ajout ou une modification dans `ManageWarnings`, la réponse n'a pas `character.class` : l'icône casse et la **recherche plante** (`class.toLowerCase()` sur `undefined`). La refonte le corrige côté front.
3. **Bug** : dans `CreateBlacklist`, les erreurs s'affichent en vert (type `success` par défaut).
4. Les messages de validation `{errors:[…]}` du serveur sont perdus (seul `.error` est lu). `apiError` de `registreApi.js` gère déjà les deux formes.
5. `ManageUsers` affiche « Aucun personnage » pour un compte lié à un personnage **archivé** (il lit la liste des actifs au lieu de `user.character`), et « Utilisateur » pour un compte `ROLE_DAMS` seul.
6. `ManageUsers` change le rôle sans revenir en arrière si le serveur refuse.
7. Texte périmé dans les fantômes : l'état vide renvoie au bouton « Signaler comme fantôme » de l'ancienne page Membres, supprimée.
8. `/warnings/:id/:pseudo` lit ses paramètres une seule fois (`created`) ; le pseudo n'est pas encodé dans le lien de `ManageWarnings`.

## 5. Plan

### 5.1 Gabarit commun

`components/registre/tools/RegistreToolsLayout.vue`, utilisé par chaque vue (pas de route imbriquée : les URL restent à plat, la garde du routeur ne change pas).

```
RegistreToolsLayout          slots : default ; props : tool (clé), title, intro, badge?
├─ « ← Le registre »         RouterLink /membres
├─ ToolsRail                 colonne (≥ 1024 px) : icône, nom, aide, compteur
│                            sous 1024 px : <select> « Outil : … » qui navigue (voir 5.4)
├─ en-tête                   kicker « OUTILS DU REGISTRE », h1 .er-carved, phrase, badge (Bêta)
├─ <slot />                  l'outil
└─ RegistreToasts            une seule pile de toasts
```

- **La liste des outils** sort de `RegistreTools.vue` vers `utils/registreTools.js` (clé, URL, nom, aide, icône SVG, rôles), lue par le menu du registre **et** par la colonne : une seule source, plus l'entrée Utilisateurs (OWNERS).
- Le fond pierre et les montagnes du haut reprennent `.rg-page` du registre ; pas de 3D, pas d'animation sauf les transitions courtes et l'apparition des panneaux, coupées par `prefers-reduced-motion`.

### 5.2 Composants partagés (`components/registre/tools/`)

| Composant | Rôle |
|---|---|
| `ToolTable.vue` | tableau en grille : en-tête Cinzel doré, filet or, colonnes passées en prop (`grid-template-columns`), ligne dépliable (slot `detail`), états vide, chargement et erreur avec « Réessayer ». Sous 720 px, chaque ligne devient une carte empilée (libellé de colonne devant chaque valeur). |
| `ToolPanel.vue` | panneau de formulaire en dalle (`FramePanel variant="pierre"`, sans survol) qui s'ouvre au-dessus de la liste : titre, ×, slot, pied Annuler / action. Échap ferme, le focus va au premier champ et revient au bouton. |
| `ToolConfirm.vue` | confirmation en dalle, construite sur `RegistreDialog` (Teleport, focus piégé, Échap) avec une variante `pierre` (le parchemin reste pour les dialogues du registre). Bouton bordeaux pour l'action qui engage, état « en cours ». |
| `ToolChip.vue` | puce (avec × optionnel), puce-filtre pressée (`aria-pressed`) avec effectif, étiquette de statut (rouge, or, neutre). |
| `MemberCell.vue` | portrait de classe, pseudo, logo du rang via `rankTiers.js` (et `seniority.js` pour l'ancienneté). |
| `ToolField` (classes) | `.er-stone-in` + libellé Cinzel ; boutons via `ButtonRoyal` (primary or, danger bordeaux, secondary contour), avec une taille `sm` de 34 px pour les tableaux. |

Les toasts passent par `useToasts` et `RegistreToasts`. Les appels passent par des services (`registreApi.js` existant, plus `blacklistApi.js`, `warningsApi.js`, `adminApi.js`) avec `apiError`.

### 5.3 Les outils

- **Liste noire** : `views/CreateBlacklist.vue` réécrite sur le gabarit. Les associés gardent leur pseudo Ankama (deux champs). En modification, le panneau montre les associés en lecture et renvoie à la ligne dépliée pour les changer (le `PUT` ne les gère pas).
- **Archivage** : `ArchiveFromLog.vue` en 3 étapes ; on garde une carte par élément (personnage ou mule) avec son ×, regroupées par personnage (« mule de X » sous son principal). Le rang et le nombre de mules sont pris dans la liste `GET /characters/` déjà chargée pour l'ajout manuel : pas de changement d'API. « Annuler » revient à l'étape 1 **en gardant le texte collé**.
- **Fantômes** : `GhostMembers.vue` réécrite en `<script setup>`, `GhostThread` et `VoteReasonModal` restylés (la modale passe sur `ToolConfirm`/`RegistreDialog` : Échap et focus piégé). Registre des signalés : onglets « Ce mois-ci », « 3 derniers mois », « Depuis toujours » (le 3e onglet garde la vue qui sert à décider « à exclure »). Historique par membre gardé (« Mois précédents » dans la carte).
- **Avertissements** : une vue `views/WarningsTool.vue` pour les deux URL (filtre membre via `route.params`, avec `watch`) ; `ManageWarnings.vue` et `ViewWarnings.vue` disparaissent en tant que fichiers si tu le valides. Données : `GET /warnings`, filtrées côté client. Motifs fréquents : la constante `SUGGESTED` de `SheetManagement.vue` sort dans `utils/warningReasons.js` et sert aux deux endroits. « Ouvrir sa fiche » : `/membres?fiche={id}`, à ajouter au registre (lecture du paramètre au chargement), sans toucher aux droits.
- **Rangs de fonction** : dalles par rang dans l'ordre Vieux roi, Main du roi, Conseiller, Enrôleur, Troubadour, puis les autres ; recherche globale gardée ; panneau « Attribuer » avec cartes de rang à logos.
- **Utilisateurs** : puces de rôle avec effectifs, tableau, légende ; personnage lié lu dans `user.character` (corrige le cas archivé) ; un compte `ROLE_DAMS` affiche « Meneur » (son rôle effectif) sans que DAMS soit jamais proposé ; retour au rôle précédent si le serveur refuse.

### 5.4 Mobile (375 px)

- **Colonne des outils** : sous 1024 px, elle devient une barre en haut : « ← Le registre » puis un `<select>` natif « Outil : Liste noire (12) » qui navigue. Le `<select>` natif est accessible au clavier et au lecteur d'écran sans code en plus.
- **Tableaux** : sous 720 px, chaque ligne devient une carte (`ToolTable`), actions en bas de la carte sur toute la largeur ; cibles de 44 px.
- **Barres d'outils** : recherche sur toute la largeur, filtres et bouton principal en dessous.
- Fantômes : la colonne de droite (registre, manches) passe sous les cartes.

### 5.5 Découpage (un commit par sous-étape)

1. Étape 1a : `registreTools.js`, `RegistreToolsLayout`, `ToolsRail`, composants partagés, menu du registre branché dessus.
2. Étape 1b : Liste noire. 1c : Archivage. Captures 1440 et 375.
3. Étape 2a : Fantômes. 2b : Avertissements (fusion), lien « Ouvrir sa fiche ». Captures.
4. Étape 3a : Rangs de fonction. 3b : Utilisateurs. 3c : endpoint de synthèse et tests (si validé), tests de refus manquants, roadmap, tableau avant → après.

## 6. Risques

- **Perte de fonction à la réécriture** : 4 vues de 400 à 1 070 lignes. Parade : chaque sous-étape coche la liste du § 10 de la spec avant le commit.
- **Modales `fixed` dans un conteneur à `transform` ou `backdrop-filter`** : tout passe par `Teleport` (`RegistreDialog`).
- **Base de données partagée** : les essais (signalement, archivage, avertissement) touchent la base de dev commune. Je ne lance **aucune action d'écriture** sur de vraies données pendant les vérifications ; les flux d'écriture se testent par PHPUnit, et visuellement jusqu'à la confirmation seulement.
- **Connexion pour les captures** : je ne peux pas générer de JWT ; il faudra te connecter dans le panneau du navigateur avec un compte Meneur, puis, si possible, un compte Enrôleur et un compte table ronde pour vérifier le filtrage.
- **Droits** : le front ne fait que masquer. Les tests ajoutés couvrent les refus manquants (SUPER_ADMIN sur `PUT`/`DELETE /warnings`, `/admin/*` ; ADMIN sur `/ghost/close`).
- **Badge Bêta** : présent en deux endroits (page et navigation), à garder en phase.
- **Copies iCloud** (« fichier 2.vue ») : vérifier `git status` avant chaque commit.

## 7. Réponses de Damien (9 décembre 2026)

« OK pour tout » sur les 11 propositions :
1. Compteurs : endpoint `GET /registre/outils/resume`, testé par rôle.
2. `ViewWarnings.vue` fusionnée dans la vue des avertissements, URL gardée.
3. URL actuelles gardées, pas de `/membres/outils/…`.
4. Motifs fréquents : la liste `SUGGESTED`, en constante partagée.
5. Badge Bêta gardé (page et navigation).
6. La table ronde peut **ajouter** un avertissement depuis l'outil ; modifier et supprimer restent aux Meneurs.
7. Fantômes : « Archiver » seulement quand le membre est **à exclure** (règle actuelle).
8. Registre des signalés : onglets « Ce mois-ci », « 3 derniers mois », « Depuis toujours ».
9. Archivage : « Annuler » revient à l'étape 1 en gardant le texte.
10. `/membres?fiche={id}` ouvre la fiche.
11. Captures : Damien se connecte dans le panneau du navigateur ; aucune écriture sur la base partagée.

Trois ajouts demandés :
- **Supprimer le signalement d'un autre lead** (fantômes) : **Meneurs seulement** (`ROLE_OWNERS`), avec confirmation, refus serveur testé. Étape 2.
- **Pseudo de qui archive** un membre ou une mule dans la notification Discord (archivage unitaire d'un personnage, d'une mule ; l'archivage depuis le log le donnait déjà). Étape 1.
- **Pseudo de qui inscrit sur la liste noire**, dans l'interface et dans Discord. **Migration validée** : colonnes nullables `blacklist.created_by_id` (vers `user`, mise à NULL si le compte est supprimé) et `blacklist.created_at`. Les anciennes entrées affichent « — ». Étape 1.
