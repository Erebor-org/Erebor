# Spec 04 : le registre, gestion (inscription, mules, actions dans la fiche)

> Suite de la spec 03, même page `/membres`.
> **Maquette** : `docs/design/maquettes/registre-gestion.maquette.html` (artboard **H**). Elle contient un sélecteur « Voir la page comme : Membre / Enrôleur / Table ronde », **réservé à la maquette, à ne pas reproduire**.
> **Logique de référence** : `registre-flux.reference.js`, qui contient les comportements et les messages. **Tous les contrôles qui comptent sont refaits côté serveur.**

## 1. Qui voit quoi

| Geste | Rôle requis (serveur) | Aujourd'hui |
|---|---|---|
| Voir la salle, la liste, les fiches, la chronique publique | `ROLE_USER` | identique |
| Inscrire un membre, ajouter une mule | `ROLE_ADMIN` (Enrôleur et au-dessus) | identique |
| Modifier pseudo, classe, recrutement, note ; gérer les mules ; archiver et réintégrer | `ROLE_ADMIN` | identique |
| Voir la note de gestion | `ROLE_ADMIN` (le serveur filtre déjà `notes`) | identique |
| Signaler un fantôme (avec motif) et retirer son signalement | règle actuelle de `GhostController` | identique |
| Voir les avertissements d'un membre | `ROLE_SUPER_ADMIN` et au-dessus (« table ronde ») | identique |
| **Ajouter un avertissement depuis la fiche** | **`ROLE_SUPER_ADMIN`** (décision du 8 décembre 2026 ; avant : `ROLE_OWNERS`). L'auteur choisi doit porter un rang `lead`. | modifié à l'étape 3 |
| Outils du registre : liste noire, fantômes, archivage depuis le log | `ROLE_ADMIN` | identique |
| Outils : avertissements | `ROLE_SUPER_ADMIN` | identique |
| Outils : rangs de fonction | `ROLE_OWNERS` | identique |

- Le front masque ce que le rôle ne permet pas (`canManageMembers`, `canViewWarnings`, `canSeeGhosts`, déjà fournis par `provide`).
- Le serveur reste juge, et **aucune règle de droit ne change sans accord**.
- Dans la maquette, le bloc de la fiche s'intitule « Réservé aux recruteurs et à la table ronde ».

## 2. Barre d'outils de gestion (visible avec `ROLE_ADMIN`)

- **« + Inscrire un membre »** : ouvre le registre d'enrôlement (§ 3).
- **« + Ajouter une mule »** : ouvre la modale de mule (§ 4).
- **« Outils du registre ▾ »** : un menu qui regroupe les pages existantes :
  - Journal de guilde (le fil `GuildEvent` existant, si une page le montre ; sinon le lien est masqué jusqu'au lot 2.7) ;
  - Liste noire (`/blacklist`) ;
  - Membres fantômes (`/fantomes`) ;
  - Archivage depuis le log (`/archivage-log`) ;
  - Avertissements (`/warnings-management`) ;
  - Rangs de fonction (`/rangs-fonction`) ;
  - chaque entrée filtrée par rôle.
- **Archivés** : bouton **« Réintégrer »** sur chaque ligne. Il appelle `PUT /characters/{id}/unarchive`, ouvre une confirmation et affiche un message.
- **Messages** : un toast parchemin en bas de l'écran (`RegistreToasts.vue`, `useToasts`) annonce chaque action réussie, ou l'échec avec le message du serveur (décision du 8 décembre 2026).

## 3. Le registre d'enrôlement (inscrire un membre)

Remplace `ImportMember/ImportMemberModal` (onglet « Nouveau personnage »), en **réutilisant la logique** de `MainCharacterForm`, `MulesManager`, `MuleForm` et `RecruiterSelector`. C'est un livre ouvert de 1120 px sur deux pages : le formulaire à gauche, la **fiche qui se remplit** à droite en aperçu vivant.

### Les 4 étapes (onglets numérotés, chacun validé avant de passer au suivant)
Captures de référence : `docs/design/maquettes/registre-inscription-{1-personnage,2-recrutement,3-mules,4-note}.png`.
1. **Le personnage** : pseudo en jeu, pseudo Ankama, puis classe dans une grille de 19 portraits.
2. **Le recrutement** :
   - date d'arrivée, aujourd'hui par défaut, jamais dans le futur ;
   - recruteur, choisi parmi des cartes (portrait, pseudo, rang) issues de `GET /characters/recruiters` ;
   - une ligne affiche **le palier de départ, calculé depuis la date** avec `seniority.js` : « Il commencera au palier Vétéran (ancienneté reprise) ».
3. **Les mules** (facultatives, « tu peux passer cette étape ») : pseudo, classe, et « Même compte Ankama que {principal} », coché par défaut, qui recopie le pseudo Ankama. Ajout et retrait libres.
4. **La note** (facultative) : note de recrutement, visible seulement des enrôleurs et de la table ronde.

À droite, l'aperçu « La fiche se remplit » se met à jour à chaque frappe : portrait de classe, pseudo, classe, icône et nom du palier, date d'arrivée, recruteur, mules, note. Sous le formulaire, une ligne d'état (« À compléter : le recrutement. » ou « Tout est prêt. ») et les boutons Précédent / Suivant / « Sceller l'inscription » (actif seulement quand tout est valide).

**Fin** : bouton « Sceller l'inscription ». Il appelle `POST /characters` avec les mules (inchangé), puis toast « Sceau apposé : {pseudo} rejoint la guilde. ». La fiche du nouveau membre s'ouvre.

### Contrôles en direct (pendant la saisie, avant l'envoi)
- **Liste noire** : pseudo ou pseudo Ankama, pour le principal et les mules. Avertissement rouge (« Ce pseudo est sur la liste noire », ou « Ce compte Ankama est sur la liste noire d'Erebor »), et l'étape est bloquée.
  - Aujourd'hui le front charge toute la liste noire (`GET /blacklist`, `utils/blacklist.js`). Garder cette logique, et le serveur re-contrôle.
- **Déjà dans le registre (actif)** : « {pseudo} est déjà dans le registre ({rang}) » avec un lien vers sa fiche. L'étape est bloquée.
- **Ancien membre archivé** : « {pseudo} a déjà été membre et a été archivé », avec le bouton **« Le réintégrer plutôt »**. Il appelle `unarchive`, garde l'historique et ferme le registre.
  - **Besoin serveur** : un moyen de savoir qu'un pseudo est connu, actif ou archivé. Proposition : `GET /characters/lookup?pseudo=…` (`ROLE_ADMIN`), qui renvoie `{status: 'active'|'archived'|'unknown', id, rank}`.
  - Côté `POST /characters`, refuser un pseudo actif en double avec un 409 clair, si ce n'est pas déjà le cas : **à vérifier**.

## 4. Ajouter une mule à un membre existant

Remplace l'onglet « Ajouter une mule » (`ExistingCharacterMuleForm`).
1. **Chercher le personnage principal** par pseudo, avec un champ de recherche et des suggestions (portrait, rang).
2. Saisir le pseudo de la mule, et « Même compte Ankama » coché par défaut.
3. Choisir la classe dans la grille.
4. Contrôles en direct : liste noire, doublon.
5. Envoyer avec `POST /mules`, inchangé.

Depuis une fiche, « + Ajouter une mule » ouvre la même modale, avec le principal déjà choisi.

## 5. Les actions dans la fiche (bloc de gestion et éditions en place)

Toutes les éditions se font **dans la fiche**, en place. Il n'y a plus de modales séparées, mais les composants existants peuvent être réutilisés et restylés.

| Action | Interface | Endpoint (existant sauf mention) |
|---|---|---|
| Renommer | bouton « Renommer » à côté du pseudo, champ, puis Valider ou Annuler | `PUT /characters/{id}/update-pseudo` |
| Changer de classe | bouton « Changer de classe », grille de 19, confirmation implicite au clic | `PUT /characters/{id}/update-class` |
| Corriger le recrutement | « Corriger le recrutement » : date, recruteur, puis Enregistrer | `PUT /characters/{id}/update-recruitment` |
| Note de gestion | « Modifier », zone de texte, puis Enregistrer | `PUT /characters/{id}` (`notes`) |
| Mules : renommer, changer la classe | menu « ⋯ » de chaque mule | `PUT /mules/{id}/update-pseudo`, `PUT /mules/{id}/update-class` |
| Mule : en faire le principal | menu « ⋯ », puis une confirmation qui explique l'échange | `POST /characters/{characterId}/switch-with-mule/{muleId}` |
| Mule : archiver | menu « ⋯ », puis une confirmation (« La mule restera visible, grisée, sur la fiche de… ») | `PUT /mule/archive/{id}` |
| Mule archivée : restaurer | bouton « Restaurer » sur la ligne de la mule | **nouveau** : `PUT /mules/{id}/unarchive` (`ROLE_ADMIN`, refusé si le principal est archivé) |
| Avertissements | compteur ; « Voir le détail » (liste : date, motif, auteur) ; « Tout voir » vers `/warnings/:id/:pseudo` | `GET /warnings/character/{id}` |
| Ajouter un avertissement | « + Avertir » : motif d'au moins 5 caractères, plus des motifs suggérés en puces | `POST /warnings` (droits : voir § 1) |
| Signaler comme fantôme | « Le signaler comme fantôme », puis « Pourquoi ? » (au moins 10 caractères, compteur), puis Envoyer ; « Retirer mon signalement » ensuite | `POST` et `DELETE /ghost/characters/{id}/vote` (même règle de motif que le serveur) |
| Archiver le membre | « Archiver le membre », puis une confirmation qui dit que les mules partent avec lui | `PUT /characters/{id}/archive` |
| Chronique | « Voir la chronique » | **nouveau** : voir § 6 |

- Le bouton **Supprimer** un personnage (`DELETE /characters/{id}`) existe côté API. Si l'interface actuelle l'expose quelque part, il **reste**, dans le menu de la fiche, avec une double confirmation. Sinon, ne pas l'ajouter.
- Après chaque action :
  - la fiche, la carte et la 3D se mettent à jour **sans recharger toute la page** : mise à jour locale, comme aujourd'hui, ou rechargement ciblé ;
  - un toast confirme l'action.

## 6. Nouveau : la chronique d'un membre

- **Endpoint** : `GET /characters/{id}/chronicle` (`ROLE_USER`). Il renvoie une liste datée, la plus récente d'abord, de `{date, type, text, actor?}`.
- **Sources** :
  - l'arrivée : `recruitedAt` et le recruteur ;
  - les montées de palier **calculées** depuis les seuils, avec la même logique que `HomeDashboardQueries` ;
  - les `GuildEvent` du personnage : départ, retour, changement de rang, mule ajoutée, partie ou revenue, changement de principal ;
  - les avertissements et signalements fantômes ne sont **pas** inclus pour un simple membre. Pour `ROLE_SUPER_ADMIN` et au-dessus, demander à Damien s'il les veut dans la chronique.
- **Bonus à proposer** (sans migration, `type` est une chaîne et `payload` du jsonb) : enregistrer aussi `renamed`, `class_changed` et `recruitment_corrected` dans `GuildEventListener`, pour que la chronique montre ces gestes. **À valider avant de coder.**
- Requête sans N+1. Tests PHPUnit : un membre sans événement, un membre avec mules, un membre archivé puis réintégré.

## 7. Critères d'acceptation (gestion)

- Chaque geste du tableau § 5 fonctionne, est refusé par le serveur sans le bon rôle (test PHPUnit ou fonctionnel pour chaque endpoint touché), et met à jour la fiche, la liste et la 3D.
- L'inscription bloque la liste noire, les doublons actifs et la date future, et propose la réintégration d'un archivé.
- L'ajout de mule fonctionne depuis la barre d'outils et depuis la fiche.
- Aucune fonction de l'ancienne page n'est perdue : relire le tableau de la spec 03 § 6 dans la PR, case par case.
- **Aucune migration de schéma** n'est attendue. Si une semble nécessaire, demander d'abord. **Ne jamais lancer `doctrine:schema:update --force`**.

## 8. Ce qui a été fait (étape 3, 8 décembre 2026)

- **API** : `GET /characters/lookup` (`ROLE_ADMIN`), `GET /characters/{id}/chronicle` (`ROLE_USER`, avertissements et signalements fantômes seulement pour `ROLE_SUPER_ADMIN`), `PUT /mules/{id}/unarchive`, `POST /warnings` ouvert à `ROLE_SUPER_ADMIN`.
- **Pseudo unique** : `POST /characters`, `POST /mules` et les deux renommages répondent **409** si le pseudo est déjà porté par un personnage ou une mule, actif ou archivé (comparaison sans casse ni espaces). Des doublons anciens peuvent exister en base : ils ne sont pas touchés, mais on ne peut plus en créer.
- **Journal** : `GuildEventListener` enregistre aussi `renamed`, `class_changed` (personnages et mules) et `recruitment_corrected` (date ou recruteur réellement changés).
- **Chronique** : montées de palier déduites comme sur l'accueil, pour tous les membres (y compris ceux qui portent un rang de fonction). Une mule partie ou revenue avec son principal ne fait pas de ligne à part.
- **Front** : `EnrolmentBook`, `MuleForm`, `SheetManagement`, `SheetMules`, `SheetChronicle`, `ClassPicker`, `RegistreTools`, `RegistreToasts`, `RegistreDialog`, `useRegistreActions`.
- **Tests** : `RegistreApiTest` (12 tests) et deux routes de plus dans `MemberAccessTest`.
- **Aucune migration**.

