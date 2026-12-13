# Spec 09 : l'entraide (demandes d'aide, recherche de groupe, annuaire)

> Lot 3.2 de la roadmap. Écrit le 13 décembre 2026 avec Damien (Siisko, Meneur). S'appuie sur le lot 08 (profil d'entraide, en production depuis la PR #71).
>
> **Maquettes** : `docs/design/maquettes/entraide-*.maquette.html`, avec les captures `entraide-*.jpg` comme référence visuelle. Les sélecteurs « Démo » et « Voir la demande en tant que » des maquettes ne se codent pas. Les membres et demandes qu'elles montrent sont fictifs, mais les donjons, succès et métiers sont les vrais.

## Sommaire
0. Les décisions
1. Le vocabulaire
2. Le modèle de données
3. Les règles
4. Les droits
5. L'API
6. Les notifications (site, salon #entraide, message privé)
7. L'annuaire et « Je peux aider »
8. Les écrans
9. Les tests
10. Hors de ce lot

## 0. Les décisions (Damien, 13 décembre 2026)

| Sujet | Décision |
|---|---|
| Types de demande | **Donjon** (0 à N succès visés), **Métier** (craft, forgemagie : métier et niveau minimum), **Quête ou succès hors donjon** (objectif libre), **Autre activité** (Kolizéum, percepteurs, chasse au trésor, élevage, farm, autre). Une demande = un seul objectif. |
| Réponse | On **s'inscrit sur le site**. Les places sont comptées. |
| Acceptation | Choisie par l'auteur à chaque demande : **automatique** (premiers inscrits, jusqu'au nombre de places) ou **manuelle** (onglets En attente, Acceptées, Refusées). |
| Moment | Une **date et une heure**, ou « **dès que possible** ». |
| Clôture automatique | Demande datée : **4 heures après l'heure prévue**. « Dès que possible » : **7 jours après la création**. |
| Limite | **5 demandes ouvertes** par membre au plus (vérifié côté serveur). Pas de limite d'inscriptions. |
| Même créneau | Quand un membre est **accepté** sur une sortie, ses participations aux autres sorties **à moins de 2 heures d'écart** sont **retirées** automatiquement. |
| Rappel | **Message privé Discord** avant l'heure, à l'auteur et aux acceptés qui ont relié Discord. Délai choisi par chacun : 15 min, 30 min (défaut) ou 1 h, ou désactivé. |
| Salon Discord | **Un message par demande** dans **#entraide**, à la création, **sans mention**. Aucun autre message dans le salon. |
| Événements | Les demandes restent **séparées** des événements de guilde (lot 3.1). |
| Annuaire | Trois entrées : **par objectif** (donjon, succès, métier), **« Je peux aider »**, filtre **« Maintenant / Ce soir »**. |
| Contact | Contacter un membre depuis l'annuaire, c'est **l'inviter à une de mes demandes** (ou créer une demande et l'y inviter). Pas de messagerie sur le site. |
| Accueil | La carte « Bientôt · L'annuaire d'entraide » est remplacée par une carte Entraide (M6). |

Inspiration : le tableau d'annonces de Dofus 3.6 (devblog du 19 mai 2026). Le site ajoute la programmation à l'avance, l'entre-soi de la guilde et le croisement avec les profils du lot 08.

## 1. Le vocabulaire

À ajouter dans `src/Member/HelpVocabulary.php` (ou une classe `src/Entraide/EntraideVocabulary.php` si tu préfères isoler le lot ; dis-le dans le plan) :

**Types** : `DONJON` « Donjon et succès », `METIER` « Métier », `QUETE` « Quête ou succès hors donjon », `AUTRE` « Autre activité ».

**Activités** (type `AUTRE`) : `KOLIZEUM` « Kolizéum », `PERCEPTEURS` « Percepteurs », `CHASSE` « Chasse au trésor », `ELEVAGE` « Élevage », `FARM` « Farm », `AUTRE` « Autre ».

**Étiquettes** (vocabulaire fermé, par type) :

| Type | Codes et libellés |
|---|---|
| DONJON | `PASSAGE` « Passage (carry) », `MEME_NIVEAU` « Groupe de même niveau », `SUCCES` « Succès », `DECOUVERTE` « Découverte », `STRATEGIE` « Apprentissage de la stratégie », `FARM` « Farm (drop) », `TRANQUILLE` « Tranquille » |
| METIER | `CRAFT` « Craft d'un objet », `FORGEMAGIE` « Forgemagie », `RESSOURCES` « Je fournis les ressources », `CONSEILS` « Conseils » |
| QUETE, AUTRE | `DECOUVERTE` « Découverte », `RAPIDE` « Rapide », `TRANQUILLE` « Tranquille » |

Au moins une étiquette. Si la demande vise au moins un succès, `SUCCES` est ajouté d'office (et ne peut pas être retiré tant qu'un succès est choisi).

**Statuts d'une demande** : `OUVERTE`, `COMPLETE` (toutes les places prises), `CLOSE` (par l'auteur ou la table ronde), `EXPIREE` (clôture automatique).

**Statuts d'une participation** : `INVITE`, `EN_ATTENTE`, `ACCEPTE`, `REFUSE`, `RETIRE`.
Motif d'un retrait (`withdrawn_reason`) : `MEMBRE` (il s'est retiré ou désisté), `AUTEUR` (retiré du groupe par l'auteur), `CONFLIT_CRENEAU` (accepté ailleurs au même créneau), `CLOTURE` (demande close ou expirée).

**Créneaux et heures** (pour « Maintenant / Ce soir » et l'aide au choix de l'heure), heure de Paris : `MATIN` 6 h à 12 h, `APRES_MIDI` 12 h à 18 h, `SOIR` 18 h à minuit, `NUIT` minuit à 6 h. Si le lot 08 a déjà fixé d'autres bornes, garde les siennes et dis-le.

## 2. Le modèle de données

Migrations Doctrine uniquement. Toutes les dates en `timestamptz` (UTC en base, affichage en heure de Paris).

### `help_request`

| Colonne | Type | Notes |
|---|---|---|
| `id` | serial | |
| `author_id` | FK `user`, not null | |
| `author_character_id` | FK personnage, nullable | personnage de l'auteur affiché sur la carte (par défaut son principal) |
| `type` | varchar(10) | DONJON, METIER, QUETE, AUTRE |
| `dungeon_id` | FK `dofus_dungeon`, nullable | obligatoire si DONJON |
| `job_id` | FK `dofus_job`, nullable | obligatoire si METIER |
| `job_min_level` | smallint, nullable | 0 = peu importe, sinon 1 à 200 |
| `activity` | varchar(12), nullable | obligatoire si AUTRE |
| `objective` | varchar(80), nullable | obligatoire (3 caractères mini) si QUETE ou AUTRE |
| `slots` | smallint | 1 à 7 : places à pourvoir **sans** l'auteur (un groupe compte 8 personnages) |
| `min_level` | smallint | 0 = aucun |
| `acceptance` | varchar(8) | AUTO, MANUELLE |
| `when_mode` | varchar(4) | DATE, ASAP |
| `starts_at` | timestamptz, nullable | obligatoire si DATE ; dans le futur, au plus 30 jours |
| `expires_at` | timestamptz | `starts_at + 4 h` (DATE) ou `created_at + 7 jours` (ASAP) |
| `voice` | bool | vocal sur le Discord de la guilde |
| `description` | varchar(300), nullable | |
| `status` | varchar(8) | OUVERTE, COMPLETE, CLOSE, EXPIREE |
| `closed_by_id` | FK `user`, nullable | auteur ou membre de la table ronde |
| `closed_at` | timestamptz, nullable | |
| `discord_posted_at` | timestamptz, nullable | |
| `author_reminded_at` | timestamptz, nullable | rappel envoyé à l'auteur (ceux des inscrits sont dans `help_request_member`) |
| `created_at`, `updated_at` | timestamptz | |

Index : `(status, starts_at)`, `(status, expires_at)`, `(type, dungeon_id)`, `(type, job_id)`, `author_id`.

### `help_request_achievement`
`request_id` (FK, cascade), `achievement_id` (FK `dofus_achievement`). PK sur les deux. Chaque succès doit appartenir au donjon de la demande (contrôle serveur).

### `help_request_tag`
`request_id` (FK, cascade), `code` varchar(12). PK sur les deux. Code contrôlé contre le vocabulaire du type.

### `help_request_member`

| Colonne | Type | Notes |
|---|---|---|
| `request_id` | FK, cascade | |
| `user_id` | FK `user` | |
| `character_id` | FK personnage, nullable | personnage choisi ; nul tant que l'invitation n'est pas acceptée |
| `status` | varchar(10) | INVITE, EN_ATTENTE, ACCEPTE, REFUSE, RETIRE |
| `withdrawn_reason` | varchar(16), nullable | MEMBRE, AUTEUR, CONFLIT_CRENEAU, CLOTURE |
| `conflict_request_id` | FK `help_request`, nullable, `ON DELETE SET NULL` | la sortie qui a pris le créneau |
| `message` | varchar(200), nullable | mot de l'inscrit ou de l'invitation |
| `invited_by_id` | FK `user`, nullable | |
| `reminded_at` | timestamptz, nullable | rappel envoyé |
| `created_at`, `decided_at` | timestamptz | |

PK `(request_id, user_id)` : une seule participation par membre et par demande (on met à jour la ligne, on ne la duplique pas). Index `(user_id, status)`.

L'auteur **n'a pas** de ligne dans `help_request_member` : il est toujours dans le groupe. Le compte des places ne compte que les `ACCEPTE`.

### `member_notification`

| Colonne | Type | Notes |
|---|---|---|
| `id` | serial | |
| `user_id` | FK `user`, cascade | destinataire |
| `type` | varchar(24) | voir § 6 |
| `payload` | jsonb | texte prêt à afficher, ids utiles, image |
| `link` | varchar(255) | chemin du site |
| `read_at` | timestamptz, nullable | |
| `created_at` | timestamptz | |

Index `(user_id, read_at)`, `(created_at)`. Purge des notifications de plus de 30 jours par la commande du § 3.

### `member_profile` (existante) : deux colonnes en plus
- `dm_reminders` bool not null default true ;
- `dm_reminder_minutes` smallint not null default 30 (15, 30 ou 60).

### Journal
Clôture par la table ronde : une ligne dans le journal `guild_event` existant (même mécanisme que `ProfileEditJournal`), avec l'id de la demande et l'auteur.

## 3. Les règles

Toutes côté serveur, dans un service `src/Entraide/HelpRequestService.php` (ou nom proche). Chaque changement d'état se fait **dans une transaction**, avec un verrou sur la demande (`SELECT … FOR UPDATE`) pour que deux acceptations simultanées ne dépassent pas les places.

### Création
- Le membre doit être connecté et lié à un personnage actif.
- **5 demandes `OUVERTE` ou `COMPLETE` au plus** par auteur → sinon 422 `limit_reached`.
- Les champs obligatoires dépendent du type (§ 2). Succès : seulement ceux du donjon choisi. Étiquettes : vocabulaire du type, au moins une.
- `starts_at` : futur, au plus 30 jours ; arrondi à la minute.
- À la création : message #entraide (§ 6) et notifications « nouvelle demande qui te correspond » (§ 6).

### Inscription (« Je viens » / « Rejoindre le groupe »)
- Refusée si la demande n'est pas `OUVERTE`, si le membre est l'auteur, s'il a déjà une participation active (`INVITE` → passe par l'acceptation de l'invitation ; `EN_ATTENTE` ou `ACCEPTE` → 409).
- Le personnage choisi doit appartenir au membre (principal ou mule) et avoir au moins `min_level` → sinon 422 `level_too_low`.
- Acceptation `AUTO` : `ACCEPTE` directement s'il reste une place (sinon 409 `full`). `MANUELLE` : `EN_ATTENTE`.
- Un membre `REFUSE` ou `RETIRE` peut se réinscrire (la ligne repasse en `EN_ATTENTE` ou `ACCEPTE`).
- Notification à l'auteur.

### Décision de l'auteur
- `EN_ATTENTE` → `ACCEPTE` (s'il reste une place) ou `REFUSE`. `ACCEPTE` → `RETIRE` (motif `AUTEUR`). `REFUSE` → `ACCEPTE` possible (il a changé d'avis).
- L'auteur peut accepter un personnage sous le niveau minimum (l'écran l'avertit) : c'est son choix.
- Notification au membre.

### Invitation
- L'auteur invite un membre depuis sa demande (M3) ou depuis l'annuaire (M4, « Inviter ▾ »). La demande doit être `OUVERTE`. Pas d'invitation si le membre a déjà une participation active.
- Le membre accepte (avec son personnage) → **`ACCEPTE` directement**, sans validation de l'auteur, s'il reste une place ; sinon 409 `full`. Il décline → `RETIRE` (motif `MEMBRE`).
- Notification au membre invité, puis à l'auteur quand il répond.

### Retrait par le membre
- `EN_ATTENTE` ou `ACCEPTE` → `RETIRE` (motif `MEMBRE`). Notification à l'auteur.

### Le même créneau (retrait automatique)
- Deux demandes **datées** sont au même créneau quand `|starts_at A − starts_at B| < 2 h`. Valeur dans un paramètre (`app.entraide.conflict_window: 120` minutes). Les demandes « dès que possible » ne sont **jamais** concernées.
- Quand un membre **passe à `ACCEPTE`** sur une demande A (validation de l'auteur, entrée automatique, invitation acceptée), dans la même transaction : toutes ses participations `INVITE`, `EN_ATTENTE` ou `ACCEPTE` sur d'autres demandes `OUVERTE` ou `COMPLETE` au même créneau passent à `RETIRE`, motif `CONFLIT_CRENEAU`, `conflict_request_id = A`.
- Si une demande retirée était `COMPLETE`, elle repasse `OUVERTE`.
- Notifications : au membre (« Retiré de B : tu es accepté sur A au même créneau ») et à l'auteur de B (« X a quitté ta demande B : accepté sur une autre sortie au même créneau »).
- Les demandes **dont il est l'auteur** ne sont pas touchées : si un auteur s'inscrit ailleurs au même créneau, l'écran l'avertit seulement.
- **Avant de s'inscrire**, l'API de détail renvoie les conflits du membre (§ 5) pour afficher l'avertissement de M3.

### Places et statut
- Après chaque changement : nombre d'`ACCEPTE` = `slots` → `COMPLETE` ; sinon `OUVERTE` (si elle n'est ni close ni expirée).
- Notification à l'auteur quand la demande devient complète.

### Modification par l'auteur
- Modifiables : étiquettes, description, vocal, niveau minimum, places (pas sous le nombre d'acceptés), acceptation, date et heure.
- Non modifiables : type et objectif (donjon, succès, métier, texte). Pour changer d'objectif, on crée une autre demande.
- Changement d'heure : `expires_at` recalculé, `reminded_at` et `author_reminded_at` remis à nul, règle du même créneau rejouée pour chaque accepté (sans toucher les acceptés de cette demande-ci : ce sont les autres sorties qui perdent le membre, comme une nouvelle acceptation), notification aux inscrits.
- Pas de nouveau message dans #entraide.

### Clôture
- Par l'auteur, à tout moment : `CLOSE`. Par la table ronde (`ROLE_SUPER_ADMIN` et plus) : `CLOSE` + ligne de journal.
- Les participations actives passent `RETIRE` (motif `CLOTURE`) et les inscrits sont notifiés.
- Une demande close ou expirée reste visible 30 jours dans « Mes demandes › Terminées » de l'auteur et des acceptés.

### La commande `app:entraide:echeances` (toutes les 5 minutes)
Idempotente, sans effet de bord en double :
1. **Clôture** : `OUVERTE` ou `COMPLETE` avec `expires_at` passé → `EXPIREE`. Les acceptés restent `ACCEPTE` (historique) ; les `INVITE` et `EN_ATTENTE` passent `RETIRE` (motif `CLOTURE`), sans notification.
2. **Rappels** : pour chaque demande datée `OUVERTE` ou `COMPLETE`, l'auteur et chaque `ACCEPTE` dont `reminded_at` est nul et dont `starts_at − délai ≤ maintenant < starts_at` reçoivent un rappel (§ 6), puis `reminded_at` est rempli. Pour l'auteur, le rappel est noté dans `help_request.author_reminded_at`.
3. **Purge** : notifications de plus de 30 jours.

CronJob Helm sur le modèle de `ops/helm/templates/cronjobs/dofusdb-sync.yaml`, planning `*/5 * * * *`, `concurrencyPolicy: Forbid`.

## 4. Les droits

| Action | Qui |
|---|---|
| Voir le tableau, une demande, l'annuaire, « Je peux aider » | tout membre connecté (`ROLE_USER`) |
| Créer une demande | membre lié à un personnage actif |
| S'inscrire, se retirer, accepter ou décliner une invitation | le membre concerné |
| Accepter, refuser, retirer du groupe, inviter, modifier, clore | l'auteur |
| Clore pour modération | table ronde : `ROLE_SUPER_ADMIN` (Main du roi, Conseillers) et `ROLE_OWNERS` |
| Lire ses notifications | le destinataire seulement |

- L'ID Discord n'apparaît **jamais** dans les réponses de l'entraide (règle du lot 08 : réservé à la table ronde sur la fiche). Le pseudo Discord non plus.
- Les messages d'inscription ne sont visibles que de l'auteur et de l'inscrit.
- `access_control` à ajouter **avant** la règle par défaut : `^/help-requests`, `^/directory`, `^/notifications` → `ROLE_USER` ; `^/me/` existe déjà.

## 5. L'API

Préfixes à harmoniser avec `MeController` et `ReferentialController`. Réponses en JSON, erreurs `{ "error": code, "message": texte }` comme le lot 08.

**Demandes**
- `GET /help-requests?type=&when=ALL|TODAY|WEEK|ASAP&match=1&q=` : demandes `OUVERTE` et `COMPLETE` des autres membres, triées par `starts_at` (ASAP à la fin, par date de création). Chaque carte : objectif (nom, image du boss ou icône du métier), auteur (pseudo, classe, niveau, image), quand, étiquettes, succès (nom court), places (`accepted`, `slots`), avatars des acceptés, niveau minimum, acceptation, vocal, description, et `match` (raison en clair ou null, voir § 7).
- `POST /help-requests` : création (§ 3). Réponse : la demande complète.
- `GET /help-requests/{id}` : détail. Pour un membre : groupe, sa participation (`status`, personnage, message), ses **conflits de créneau** (`conflicts: [{ id, title, startsAt, myStatus }]`), et ses personnages éligibles (avec `tooLow`). Pour l'auteur, en plus : toutes les participations par statut, avec pour chaque membre sa relation à l'objectif (`CARRY`, `PARTANT`, `CHERCHE`, succès visés), sa dispo au créneau et `belowMinLevel` ; et la liste « Membres qui correspondent » (§ 7) avec `invited`.
- `PATCH /help-requests/{id}` : modification (auteur).
- `POST /help-requests/{id}/close` : clôture (auteur ou table ronde).
- `POST /help-requests/{id}/join` `{ characterId, message? }` ; `POST /help-requests/{id}/leave`.
- `POST /help-requests/{id}/members/{userId}/accept|refuse|remove` (auteur).
- `POST /help-requests/{id}/invite` `{ userId, message? }` (auteur).
- `POST /help-requests/{id}/invitation/accept` `{ characterId }` ; `POST /help-requests/{id}/invitation/decline`.

**Mes demandes**
- `GET /me/help-requests` : `{ mine: [...], joined: [...], invitations: [...], done: [...] }` (`done` : 30 derniers jours). `mine` porte `pendingCount` (badge « n à valider »).
- `GET /me/help-summary` : chiffres de la carte d'accueil : demandes qui me correspondent, inscriptions à valider, invitations reçues.
- `GET /me/dm-reminders`, `PUT /me/dm-reminders` `{ enabled, minutes }` (ou ajoute ces deux champs à la route du profil existante, si plus simple : dis-le).

**Annuaire**
- `GET /directory/dungeons/{id}?when=ANY|NOW|TONIGHT` : `{ carry: [...], partant: [...], cherche: [...], openRequest }`.
- `GET /directory/achievements/{id}?when=` : `{ targeting: [...], carry: [...], openRequest }`.
- `GET /directory/jobs/{id}?minLevel=&when=` : artisans `{ member, character, level }` triés par niveau décroissant.
- `GET /directory/dungeons/popular` : les donjons les plus renseignés (liste de gauche de M4, sans recherche).
- `GET /directory/can-help?when=ANY|TONIGHT` : les quatre blocs de M5.
- `POST /directory/offer-passage` `{ dungeonId, userIds[] }` : crée une demande DONJON à mon nom (étiquette `PASSAGE`, « dès que possible », places = nombre d'invités, acceptation manuelle) et invite ces membres. Soumise à la limite de 5.

Chaque membre renvoyé par l'annuaire : id, pseudo, classe, niveau, image, rang, `availableNow`/`availableTonight` selon le filtre, et un résumé de ses dispos (« Souvent là le soir : lun. mar. jeu. »). Membres actifs seulement (pas d'archivés, pas de blacklist).

**Notifications**
- `GET /notifications?limit=20` : `{ unread, items: [{ id, type, text, image, link, createdAt, read }] }`.
- `POST /notifications/read` `{ ids? }` (sans ids : tout marquer comme lu).

## 6. Les notifications

### Sur le site (la cloche)
Types et destinataires :

| Type | Destinataire | Texte (exemple) |
|---|---|---|
| `JOIN` | auteur | « Corbalt s'est inscrit à « Œil de Vortex » » |
| `ACCEPTED` / `REFUSED` | inscrit | « Tisonne a accepté ton inscription au Kolizéum de ce soir » |
| `REMOVED` | inscrit | « Siisko t'a retiré du groupe « Œil de Vortex » » |
| `LEFT` | auteur | « Pépin-Doré a quitté ta demande » |
| `CONFLICT_WITHDRAWN` | membre, et auteur de l'autre demande | « Retiré de « Salons privés de Klime » : tu es accepté sur « Chambre de Tal Kasha » au même créneau » |
| `INVITED` | invité | « Oxalis t'invite à « Brasserie du roi Dazak » » |
| `INVITATION_ANSWERED` | auteur | « Vorgan a accepté ton invitation » |
| `MATCH` | membres qui correspondent | « Nouvelle demande qui te correspond : Cour du Bouftou Royal » |
| `COMPLETE` | auteur | « « Œil de Vortex » est complète » |
| `CHANGED` / `CLOSED` | inscrits actifs | « Corbalt a déplacé « Chambre de Tal Kasha » à 21 h 30 » |
| `REMINDER` | auteur et acceptés | « Rappel : « Œil de Vortex » à 21 h » |

`MATCH` : envoyé à la création, aux membres pour qui `match` n'est pas nul (§ 7), au plus 30 membres, jamais à l'auteur. Une seule fois par demande.

La cloche (M6) : badge du nombre de non lues, panneau des 20 dernières, « Tout marquer comme lu ». Rafraîchie au chargement de page et toutes les 2 minutes (pas de temps réel dans ce lot).

### Salon #entraide (à la création)
Nouveau webhook n8n `entraide` dans `NotificationService` (URL à ajouter à la liste, sur le modèle des autres). Message construit par `src/Notification/EntraideNotifier.php` avec `DiscordPublisher::publish('entraide', 'help_request_created', $embed, $data, '/entraide/demandes/{id}', 'Erebor · Entraide')` :
- auteur de l'embed : « Siisko cherche de l'aide » ;
- titre : « DONJON · Œil de Vortex » (lien vers la demande) ;
- description : la description ou « Pas de description. » ;
- champs : Quand, Places (avec niveau minimum), Étiquettes, Succès ;
- vignette : image du boss ou icône du métier ;
- couleur : `DiscordPublisher::GOLD`.
Aucune mention. `discord_posted_at` rempli. Aucun autre message dans le salon (ni complète, ni close).

### Le rappel en message privé Discord
- **Prérequis** :
  - un **bot** ajouté à l'application Discord déjà utilisée pour la connexion (portail développeur, onglet Bot), invité sur le serveur Erebor avec le seul droit de base. Le jeton du bot est rangé **dans n8n**, jamais dans le site ni dans le dépôt ;
  - un webhook n8n `entraide_dm` (nouvelle URL dans `NotificationService`).
- **Le site** (`EntraideNotifier::remind`) envoie, pour chaque destinataire : `{ event: "help_request_reminder", discordId, embeds: [...], data: {...} }`. Seulement si le membre a un `discordId`, `discordInGuild` vrai et `dm_reminders` actif. La notification `REMINDER` de la cloche est créée **dans tous les cas**.
- **n8n** : ouvre la conversation privée (`POST /users/@me/channels` avec `recipient_id`), puis poste l'embed (`POST /channels/{id}/messages`), avec le nœud Discord en mode bot ou deux requêtes HTTP. Si Discord refuse (403, code 50007 : messages privés fermés ou membre sorti du serveur), n8n s'arrête sans réessayer : la cloche suffit. Espacer les envois si plusieurs rappels partent ensemble (limites de débit de Discord).
- **L'embed** : titre « ⏰ Œil de Vortex, dans 30 minutes », ligne « Vendredi 18 déc. · 21 h · ta demande » (ou « demande de Corbalt »), champ Groupe (pseudos des acceptés et de l'auteur), lien « Voir la demande sur erebor-dofus.fr », vignette du boss, couleur `DiscordPublisher::BLUE`.
- **Le réglage** : « Me rappeler mes sorties en message privé » et le délai (15 min, 30 min, 1 h) sur Mon profil, onglet Contact, et dans le panneau de M6. Si Discord n'est pas relié, le réglage est grisé avec un lien « Relier Discord ».
- **Documentation** : `docs/discord-bot-rappels.md` (créer le bot, l'inviter, le jeton dans n8n, le workflow `entraide_dm`, les erreurs).

## 7. L'annuaire et « Je peux aider »

Aucune nouvelle table : requêtes sur les tables du lot 08 (`member_dungeon`, `member_achievement_target`, `character_job`, `member_availability`, `member_tag`). Membres actifs seulement.

**« Me correspond »** (champ `match` des cartes et notification `MATCH`), dans cet ordre, la première raison trouvée :
1. DONJON : je fais passer ce donjon → « Tu fais passer ce donjon » ; je suis partant → « Tu es partant pour ce donjon » ; je le cherche → « Tu cherches ce donjon » ; je vise un des succès → « Tu vises ce succès ».
2. METIER : j'ai ce métier à `job_min_level` ou plus sur un de mes personnages → « Tu as ce métier ».
3. Pour toute demande datée, si aucune raison ci-dessus mais que j'ai un créneau de dispo au moment prévu et que la demande est de type AUTRE ou QUETE → « Tu joues à ce moment ».
4. Sinon `null`.
Mon personnage doit aussi respecter `min_level` (sinon pas de `match`).

**Disponibilité** : un membre est « dispo » à un moment s'il a une ligne `member_availability` pour ce jour et ce créneau (§ 1). « Maintenant » = jour et créneau actuels ; « Ce soir » = jour actuel, `SOIR`.

**Membres qui correspondent** (M3, auteur) : pour DONJON, ceux qui font passer, sont partants, cherchent ou visent un des succès ; pour METIER, ceux qui ont le métier au niveau ; pour QUETE et AUTRE, ceux qui ont le niveau minimum et sont dispo au créneau. Sans l'auteur ni ceux qui ont déjà une participation. Tri : dispo au créneau d'abord, puis nombre de relations, puis niveau.

**« Je peux aider »** (M5) :
1. les demandes ouvertes des autres avec `match` non nul ;
2. par donjon que **je fais passer** : les membres qui le cherchent (avec « a déjà posté une demande » si c'est le cas, et le lien) ;
3. les succès visés par d'autres dans les donjons que je fais passer ou où je suis partant, triés par nombre de membres ;
4. les membres dont un `HELP_NEED` correspond à un de mes `HELP_OFFER`.
Le filtre « Dispo ce soir » garde, dans chaque bloc, les membres (ou auteurs) dispo ce soir.

**Performance** : ces requêtes tournent sur ~150 membres actifs : des requêtes SQL simples suffisent, sans cache. Vérifie qu'aucune vue ne fait de requête par membre (pas de N+1).

## 8. Les écrans

Style Royaume, composants existants (`FramePanel`, boutons, puces, `seg`, `ClassDropdown`, `RankBadge`). Les maquettes donnent les textes exacts, les états et les couleurs.

**Navigation**
- Nouvelle entrée « **Entraide** » dans `NavigationBar.vue`, entre Membres et Outils, vers `/entraide`.
- **Cloche** à gauche de l'avatar, badge rouge du nombre de non lues, panneau déroulant (M6). Sur mobile, dans la barre du haut.
- Sous-navigation commune aux quatre vues : Tableau, Annuaire, Je peux aider, Mes demandes (badge rouge : inscriptions à valider + invitations), et le bouton « + Poster une demande ».

| Maquette | Route | Contenu |
|---|---|---|
| **M1** `entraide-tableau` | `/entraide` | Cartes en 3 colonnes (image du boss ou du métier, ou icône pour quête et autre ; type ; titre ; sous-titre ; quand ; vocal ; niveau min ; étiquettes et succès ★ ; description ; jauge de places ; auteur ; avatars des acceptés ; badge « ✓ raison » en haut à droite, bordure bleue). Filtres : type, quand, « Me correspond », recherche. État vide. |
| **M2** `entraide-poster` | `/entraide/poster` | Assistant en 5 étapes, cliquables une fois atteintes ; aperçu de la carte et « Dans la guilde : n membres correspondent » à droite. 1 Type (4 tuiles). 2 Objectif : donjon (suggestions = mes donjons cherchés et partants, recherche par nom ou boss, compte des membres concernés), succès à cocher avec « n le visent » ; métier (20 tuiles avec le nombre d'artisans, niveau min) ; texte libre (et activité pour AUTRE). 3 Étiquettes, vocal. 4 Places (1 à 7), niveau min, « Premiers inscrits » / « Je choisis », date (7 prochains jours, marqués « tes dispos ») et heure, ou « dès que possible », panneau du créneau (mes dispos, membres souvent là), note sur le rappel et la règle des 2 heures. 5 Description (300) et aperçu Discord. Écran de succès : « Voir ma demande et inviter ». Préremplissage par paramètres d'URL (`?dungeon=&tag=PASSAGE&invite=12,34`) depuis l'annuaire. |
| **M3** `entraide-demande` | `/entraide/demandes/:id` | En-tête (image, type, statut, raison, titre, quand, niveau, entrée, vocal, étiquettes) ; succès visés avec description et « n autres le visent » ; auteur (lien vers sa fiche) et description. Colonne de droite : le groupe (auteur, acceptés, places libres) ; **membre** : choix du personnage (trop bas grisé), message, avertissement de créneau, « Je viens » / « Rejoindre le groupe », états En attente et Acceptée (retrait de l'autre sortie, heure du rappel, /w et Discord… **sans** ID Discord) ; **auteur** : Modifier, Clore (confirmation). Sous la grille, pour l'auteur : onglets d'inscriptions (relation, dispo, message, avertissement de niveau, Accepter / Refuser / Retirer du groupe) et « Membres qui correspondent » (Inviter, « ✓ Invité »). |
| **M4** `entraide-annuaire` | `/entraide/annuaire` | À gauche : Donjon / Succès / Métier, recherche ou donjons populaires, succès du donjon, grille des métiers et niveau min, filtre « Peu importe / Maintenant / Ce soir ». À droite : en-tête de l'objectif, lien vers une demande déjà ouverte, groupes de membres en 2 colonnes (relation, dispo, succès visés, métier et personnage) avec « Inviter ▾ » (mes demandes ouvertes, ou « + Nouvelle demande avec X » → M2 prérempli). |
| **M5** `entraide-je-peux-aider` | `/entraide/je-peux-aider` | Résumé de ma fiche et lien « Compléter ma fiche » ; filtre ; les quatre blocs du § 7 ; « Je viens » / « Rejoindre », « Proposer un passage » (→ `POST /directory/offer-passage`), « Voir qui » (→ M4 sur ce succès), « Voir sa fiche ». |
| **M6** `entraide-mes-demandes` | `/entraide/mes-demandes` | Onglets Mes demandes (badge « n à valider », Gérer, Clore), Mes inscriptions (Retirer, Me désister), Invitations (Accepter, Décliner), Terminées. Colonne : la carte d'accueil, le réglage et l'aperçu du message privé, l'aperçu du message #entraide (ces deux aperçus sont **pour la maquette** : sur le site, garde seulement le réglage). La cloche ouverte. |
| **M7** `entraide-mobile` | — | 375 px : cartes en une colonne, filtres en pastilles qui défilent, « Poster » collé en bas ; assistant une étape par écran, navigation collée en bas ; détail avec « Je viens » collé en bas. Cibles de 44 px. |

**Accueil** (`HomeView.vue`) : la `ComingSoonCard` « L'annuaire d'entraide » devient une carte Entraide : titre selon la priorité (inscriptions à valider, sinon invitations, sinon « n demandes te correspondent »), trois lignes chiffrées (`GET /me/help-summary`), « Voir le tableau » et « Poster ». La carte « Événements » reste « Bientôt ».

**Fiche publique** (L1, onglet Entraide) : ajoute un bouton « Inviter à ma demande ▾ » (même menu que M4), sauf sur sa propre fiche.

## 9. Les tests

PHPUnit (backend), avec les doubles existants (`HttpRecorder`, `FakeDiscordGateway`), et une horloge pilotable (`ClockInterface` de Symfony) pour les échéances.

**Création et validation**
- Chaque type avec ses champs obligatoires ; succès d'un autre donjon refusé ; étiquette hors vocabulaire refusée ; `SUCCES` ajouté d'office ; `starts_at` passé ou à plus de 30 jours refusé.
- La 6ᵉ demande ouverte est refusée ; après une clôture, on peut en recréer une.
- Le message #entraide part une fois, avec la bonne forme (enregistré par `HttpRecorder`), sans mention.

**Inscriptions et places**
- AUTO : acceptation directe jusqu'aux places, puis 409 ; passage à COMPLETE ; un retrait rouvre.
- MANUELLE : EN_ATTENTE, acceptation, refus, retrait par l'auteur ; impossible d'accepter au-delà des places.
- Personnage sous le niveau refusé à l'inscription ; personnage d'un autre membre refusé.
- Invitation : acceptée → ACCEPTE sans validation ; déclinée → RETIRE ; impossible si déjà inscrit.
- Deux acceptations concurrentes sur la dernière place : une seule passe (test du verrou, ou au minimum du contrôle dans la transaction).

**Même créneau**
- Accepté sur A (21 h) : sa participation à B (20 h, ACCEPTE) passe RETIRE / CONFLIT_CRENEAU, B redevient OUVERTE si elle était complète, deux notifications.
- C à 23 h 05 (2 h 05 d'écart) : non touchée. D « dès que possible » : non touchée.
- Ses demandes d'auteur ne sont pas touchées.
- Changement d'heure de A qui crée un conflit : rejoué.

**Échéances**
- Expiration à `starts_at + 4 h` et à `created_at + 7 jours` ; EN_ATTENTE et INVITE retirés sans notification.
- Rappel au bon moment selon le délai de chacun, une seule fois (deux passages de la commande), pas de rappel si `dm_reminders` est faux (mais la notification de la cloche existe), pas d'appel `entraide_dm` sans `discordId` ou hors du serveur.
- Changement d'heure : `reminded_at` remis à nul.
- Purge des notifications de plus de 30 jours.

**Droits**
- Un membre ne peut ni accepter, ni inviter, ni modifier, ni clore la demande d'un autre ; la table ronde peut clore (et le journal est écrit) ; un membre ne lit pas les notifications d'un autre ; les messages d'inscription ne sont visibles que de l'auteur et de l'inscrit ; aucun `discordId` dans les réponses de l'entraide.

**Annuaire**
- Donjon, succès, métier : les bons groupes, le filtre Maintenant / Ce soir, les membres archivés exclus.
- `match` : chaque raison, et l'absence de `match` sous le niveau minimum.
- `offer-passage` : crée la demande et les invitations, respecte la limite.

**Front** : les vues se chargent, le parcours complet de M2 (donjon et métier), l'inscription et l'acceptation en M3, la cloche. Captures à 1440 et 375 px à chaque arrêt.

## 10. Hors de ce lot
- Les événements de guilde (lot 3.1) et le lien éventuel entre une demande et un événement.
- Une messagerie entre membres sur le site.
- Le temps réel (WebSocket, Mercure) pour la cloche.
- D'autres messages privés Discord (invitation reçue, inscription acceptée), avec un réglage par type.
- Les statistiques d'entraide (qui aide le plus, donjons les plus demandés) : à ajouter plus tard aux statistiques.
