# Lot 12.1 : les équipes, étape 0 (audit et plan)

> 17 décembre 2026, branche `feature/equipes` (depuis `main` 392890a). Spec : `docs/specs/12-1-equipes.md`. Aucun code à cette étape.

## 1. Ce qui suppose « un membre = un participant » dans le lot 12

| Endroit | Ce qui est individuel | Ce qu'il faut en `TEAM` |
|---|---|---|
| `Registration` | unique `(event_id, user_id)` ; `status`, `present`, `prospection` | **inchangé** + `team_id`. La contrainte garantit déjà « une seule équipe par membre ». |
| `RegistrationService::isFull()` / `countRegistered()` | compte les inscrits (`REGISTERED`) contre `capacity` | en `FREE` : compter les **équipes non dissoutes** ; en `INDIVIDUAL` et `DRAW` : inchangé. |
| `RegistrationService::enrol()` | inscrit seul, liste d'attente si plein | en `FREE` : refusé (« crée ou rejoins une équipe ») ; pas de liste d'attente (le plein est celui de l'équipe ou de l'événement). En `DRAW` : inchangé. |
| `RegistrationService::remove()` | désinscrit, promeut le premier de la liste d'attente | en `FREE` : aussi sortir de l'équipe (capitaine transmis au plus ancien, dissolution si dernier, invitations de l'équipe dissoute qui tombent). |
| `RegistrationService::adminRegister()` | inscrit un membre, même complet | en `FREE` : voir la question 8. |
| `ResultsService::presents()` | les présents par compte | inchangé (une ligne par membre) ; on ajoute `teamsPresent()` qui groupe les présents par équipe. |
| `ResultsService::proposal()` | places par membre ; gains par `prizeShares()` sur les membres | en `TEAM` : places **par équipe** (loto : équipes gagnantes ; skin : somme par équipe ; sinon classement saisi), `prizeShares()` sur les équipes, puis part de chaque membre présent arrondie au millier inférieur. |
| `ResultsService::save()` | lignes `{userId, place, kamasWon, itemsWon, note}` | en `TEAM` : lignes `{teamId, place, kamasWon, itemsWon, note}` ; le serveur écrit une ligne `Result` par membre présent, avec `team_id`. |
| `ResultsService::close()` | republie les lignes saisies | en `TEAM` : repasse par les lignes d'équipe. |
| `ResultsService::setDelivered()` | par membre | **inchangé** (« remis » par membre). |
| `EventScoring::prizeShares()` | clé de ligne → kamas, arrondi au millier **le plus proche** | réutilisé tel quel avec des clés d'équipe ; la part du membre est un arrondi **inférieur** (spec § 7). |
| `SkinService::vote()` | refuse son propre skin | refuse aussi le skin d'un **coéquipier**. |
| `SkinService::tally()` | classement par skin | inchangé ; on ajoute `teamTally()` (somme des nets des skins non exclus par équipe, places avec ex æquo). |
| `LotoService::record()` | gagnants = présents qui ont le numéro | inchangé pour `winner_user_ids` ; en `TEAM`, `winner_team_ids` = équipes de ces gagnants. |
| `Draw` | `winner_user_ids` | + `winner_team_ids`. |
| `EventView::detail()` | `participants`, `waitlistMembers`, `me.registration` | + réglages, `teams`, `myTeam`, `myInvites` ; `me.canRegister` faux en `FREE`. |
| `EventView::skins()` / `draws()` | par auteur / par gagnant | + l'équipe de chaque skin / gagnant, `teammate` sur les skins de mon équipe. |
| `EventView::cards()` | `registered` / `capacity` | + `participation`, `teamMin`, `teamMax`, et `teams` (nombre d'équipes) en `FREE`. |
| `EventView::adminList()` (`pending`) | ce qui attend une action | + « Équipes à régler ». |
| `EventHistory` | place, points, gains par membre | + `team` (nom) et `teammates` (« avec … »). |
| `EventAnnouncements::closed()` | cloche et Discord par membre | cloche par membre (place de l'équipe, part, points), Discord par équipe. |
| `CommunityEventNotifier` | annonce, résultats | « par équipes de 2 à 4 » dans l'annonce ; résultats par équipe ; nouveau message « équipes annoncées ». |
| `EventDeadlines` | veille de clôture, clôture | + rappel aux capitaines d'équipes incomplètes, invitations qui tombent. |
| `EventRankingQueries`, `EventSeasonRewards` | somme des points par membre | **inchangés** (spec § 7). |

**Le chemin d'inscription aujourd'hui** : `EventMembers::main()` (personnage principal actif, sinon `no_character`), puis `EventLock::run()` (transaction + `SELECT … FOR UPDATE` sur la ligne de l'événement), puis `EventMoment::registrationOpen()`, puis le plein, puis la création ou la reprise de la ligne `Registration` (une seule par membre, reprise en fin de file). Créer, rejoindre et accepter passeront **par ce même chemin** : je sors le corps de `enrol()` dans une méthode appelée **sous le verrou** (`enrolLocked(e, user, character, prospection, ?team)`), que `TeamService` appelle dans son propre `lock->run()`. Ainsi le plein d'équipes, la taille de l'équipe et « déjà inscrit » sont vérifiés dans la même transaction.

## 2. Le renommage (§ 6 bis), en premier et à part

- **Piège** : `community_event.type` est un `VARCHAR(10)` et `ORIENTATION` fait 11 caractères. La migration élargit la colonne à 16, puis fait l'`UPDATE`.
- **Le vote du prochain type** : ses options sont des **libellés libres** (`community_event_type_option.label`), pas des codes. Rien à migrer : comme un titre, c'est l'animateur qui l'a écrit.
- **Le journal** : `guild_event.payload->>'type'` vaut `CACHE` pour les `event.*` déjà écrits. La migration le met aussi à jour (pour la chronique).
- **n8n** : le webhook `evenements` reçoit `type`. Si un flux n8n filtre sur `CACHE`, il faut le changer (à vérifier par Damien).
- Code : `EventVocabulary::ORIENTATION`, `utils/events.js` (libellé, glyphe `compass` dans `EventTypeIcon.vue`), `utils/eventsManage.js` (phrase d'aide), intro de `EventsView.vue`, commentaire de `CommunityEvent`, `EventApiTest` et `EventAnnouncementsTest`, `manageResults.test.js`, spec 12 (§ 0 et § 2).

## 3. La migration des équipes

`Version20261217…` (Doctrine uniquement, `migrations:execute`, jamais `schema:update`) :

- `community_event` : `participation VARCHAR(12) NOT NULL DEFAULT 'INDIVIDUAL'`, `team_formation VARCHAR(8) NULL`, `team_min SMALLINT NULL`, `team_max SMALLINT NULL`, **`teams_announced_at TIMESTAMPTZ NULL`** (ajout : « Annoncer les équipes » une seule fois, puis cloche aux seuls concernés). Les événements existants deviennent `INDIVIDUAL`, le reste à `NULL` : aucun autre changement.
- `community_event_team` : `id`, `event_id` (cascade), `number`, `name VARCHAR(40) NULL`, `captain_user_id` (→ `user`, `ON DELETE SET NULL`), `open BOOLEAN DEFAULT false`, **`kamas_won BIGINT NULL`** (ajout : le gain d'équipe saisi, sinon 800 000 / 3 redeviendrait 798 000 au rechargement), `created_at`, `dissolved_at` ; unique `(event_id, number)`.
- `community_event_team_invite` : `id`, `team_id` (cascade), `user_id` (cascade), `invited_by` (set null), `created_at`, `answered_at`, `accepted` ; **index unique partiel** `(team_id, user_id) WHERE answered_at IS NULL` (une invitation ouverte par membre et par équipe).
- `community_event_registration` : `team_id` (`ON DELETE SET NULL`) + index.
- `community_event_result` : `team_id` (`ON DELETE SET NULL`) + index.
- `community_event_draw` : `winner_team_ids JSON NULL`.
- `down()` complet.

## 4. Le service des équipes (`App\Events\TeamService`)

Tout passe par `EventLock::run()`. Méthodes :

- **Membre** : `create(e, user, ?name, ?prospection)`, `join(e, team, user, ?prospection)`, `invite(e, team, captain, invitee)`, `cancelInvite`, `accept(e, invite, user, ?prospection)`, `refuse`, `leave(e, user)` (= se désinscrire), `remove(e, team, captain, member)`, `passCaptain`, `update(e, team, captain, {name?, open?})`, `invitable(e, captain, q)`.
- **Animateur** : `adminCreate`, `adminUpdate` (nom, capitaine), `dissolve`, `compose(team, userIds)` (un membre déplacé quitte son ancienne équipe), `draw(e)`, `announce(e)`.
- **Règles** : `FREE` seulement pour les actions des membres (en `DRAW`, ils s'inscrivent seuls) ; jusqu'à la clôture (après : l'animateur seul) ; une seule équipe par membre ; équipe pleine à `team_max` ; plus de place d'équipe → refus clair, sans liste d'attente ; une invitation tombe si l'équipe se remplit ou si l'invité entre dans une autre équipe ; le capitaine qui part passe le rôle au plus ancien (`registeredAt`), le dernier qui part dissout.
- **Le tirage** : présents (`present !== false` ; skin : déposé et non exclu), `n = ceil(présents / team_max)` équipes, tailles `floor`/`ceil` réparties, ordre par `random_int` (Fisher-Yates), capitaine tiré au hasard ; retirer au sort supprime les équipes tirées précédentes (l'événement n'est pas terminé) ; avertissement si une équipe est sous `team_min`. Le hasard passe par une petite interface injectable pour que les tests soient déterministes.
- **État d'une équipe** (pour l'API) : `complete` (= `team_max`), `open`, `invite` (sur invitation), `short` (il en manque n pour `team_min`), `dissolved` ; « à régler » = sous `team_min` après la clôture.

**Les réglages** (`EventService::update`) : `participation`, `teamFormation`, `teamMin`, `teamMax` validés (1 à 8, `min ≤ max`, formation obligatoire en `TEAM`) ; 409 `participation_locked` s'il y a une inscription **active** (les désinscrits ne comptent pas), sauf la taille en `DRAW` tant que les équipes ne sont pas tirées.

## 5. Les services du lot 12, en `TEAM`

- `RegistrationService` : `isFull()` selon la formation ; `enrol()` refusé en `FREE` ; `remove()` appelle `TeamService` pour la sortie d'équipe ; `setPresent()` inchangé.
- `ResultsService` : `proposal()` et `save()` en deux branches (`INDIVIDUAL` inchangé mot pour mot ; `TEAM` par équipe), points de la place pour chaque membre présent, gains partagés (`floor` au millier), équipe sous le minimum non classable (refus explicite à la saisie).
- `SkinService` : vote refusé pour un coéquipier ; `teamTally()`.
- `LotoService::record()` : `winner_team_ids`.
- `EventHistory` : équipe et coéquipiers (depuis `result.team_id`, ou `registration.team_id` pour les événements à venir).
- `EventScoring` : inchangé (une méthode `memberShare(teamKamas, n)` en plus).

## 6. Les routes et leurs droits

Membres, dans un nouveau `EventTeamController` (`ROLE_USER`, comme `EventController`) ; **le rôle de capitaine est vérifié par `TeamService`** (403 `not_captain`), jamais par le front :

| Route | Qui |
|---|---|
| `POST /events/{slug}/teams` | tout membre avec un principal, pas déjà inscrit |
| `PATCH /events/{slug}/teams/{teamId}` | capitaine |
| `POST /events/{slug}/teams/{teamId}/join` | tout membre, équipe ouverte |
| `GET /events/{slug}/teams/invitable?q=` | capitaine |
| `POST /events/{slug}/teams/{teamId}/invites` · `DELETE …/invites/{inviteId}` | capitaine |
| `POST /events/{slug}/invites/{inviteId}/accept` · `…/refuse` | l'invité seul |
| `PUT /events/{slug}/teams/{teamId}/captain` | capitaine |
| `DELETE /events/{slug}/teams/{teamId}/members/{userId}` | capitaine (retirer) ou soi-même (quitter) |

Gestionnaires, dans un nouveau `AdminEventTeamController`, sous `#[IsGranted(CommunityEventVoter::MANAGE)]` (`ROLE_ANIMATEUR` ou `ROLE_SUPER_ADMIN` ; **`ROLE_ADMIN` seul est refusé**) : `GET`/`POST /admin/events/{id}/teams`, `PATCH`/`DELETE …/teams/{teamId}`, `PUT …/teams/{teamId}/members`, `POST …/teams/draw`, `POST …/teams/announce`. `PUT /admin/events/{id}` accepte les réglages.

## 7. Discord, la cloche, les échéances

- Cloche (`member_notification.type` fait 24 caractères au plus) : `EVENT_TEAM_INVITE`, `EVENT_TEAM_ANSWER`, `EVENT_TEAM_LEFT`, `EVENT_TEAM_CAPTAIN`, `EVENT_TEAM_SHORT`, `EVENT_TEAMS_DRAWN`, `EVENT_TEAM_DISSOLVED` ; les résultats gardent `EVENT_RESULTS` avec la place de l'équipe, la part et les points.
- Discord : `event_published` dit « par équipes de 2 à 4 » ; nouveau `event_teams` (équipes annoncées) ; `event_results` par équipe. Toujours par n8n, aucun jeton.
- Échéances : le rappel aux capitaines d'équipes incomplètes part dans le passage « veille de la clôture » (marqué par `reminded_close_at`, déjà là : une seule fois) ; à la clôture, les invitations sans réponse tombent (`answered_at` renseigné, `accepted` nul) ; « à régler » est calculé, pas stocké.

## 8. Le front

- `utils/events.js` : `ORIENTATION` ; une fonction `teamLabel(e)` (« Par équipes · de 2 à 4 » / « de 2 »).
- **Gestion** : `ManageParticipation.vue` (le bloc dans `ManageInfos`), `ManageTeams.vue` (onglet, avec `ManageTeamsFree.vue` et `ManageTeamsDraw.vue`), `ManageList.vue` (« Par équipes », « Équipes à régler »), `ManageRegistrations.vue` et `ManageResults.vue` groupés par équipe.
- **Page** : `TeamsPanel.vue` (à la place de `ParticipantsPanel` en `TEAM`), `TeamRegistrationPanel.vue` (la carte « Je participe » : sans équipe, membre, capitaine, tirage), `TeamInvitePicker.vue` (recherche de membres invitables), `ResultsPanel.vue` par équipe, `SkinGallery.vue` (groupée, « Ton coéquipier », classement des équipes), `LotoDraw.vue` (groupé, équipe gagnante en vert).
- **Cartes** : « Par équipes » sur `EventCard`, `HomeEventsCard`, `NextEventHero`.
- **Profil** : `EventHistoryCard.vue` (« avec … »).
- Tokens et composants du dépôt seulement ; pas de données des maquettes dans le code.

## 9. Les risques

1. **Les événements individuels déjà en base** : défaut `INDIVIDUAL`, colonnes d'équipe nulles ; chaque branche nouvelle est derrière `isTeam()` ; les tests du lot 12 doivent passer sans modification (sauf le renommage du code `CACHE`).
2. **Le renommage** : colonne trop courte (traité), journal (traité), flux n8n éventuels (à vérifier), un onglet ouvert avec l'ancien front qui enverrait `CACHE` reçoit « Type inconnu » jusqu'au rechargement.
3. **La concurrence** : créer, rejoindre, accepter passent sous le verrou de l'événement, comme l'inscription.
4. **Les arrondis** : la part au millier inférieur laisse un reste (800 000 / 3 → 3 × 266 000) ; l'écran montre la part et le total réellement versé.
5. **Un compte supprimé** : sa ligne de résultat reste (`user_id` nul) ; s'il était capitaine, `captain_user_id` devient nul et le rôle passe au plus ancien à la prochaine action (ou l'animateur le nomme).
6. **La saison** : des coéquipiers ont les mêmes points, donc plus d'ex æquo au classement de saison ; les règles d'ex æquo du lot 12 s'appliquent sans changement.

## 10. Les réponses de Damien (17 décembre 2026)

Elles l'emportent sur les sections précédentes et sur la spec.

1. **Une équipe d'un seul membre** est permise pendant les inscriptions, en attente de coéquipiers (qui la rejoignent ou acceptent une invitation), avec le rappel de la veille aux capitaines. À la clôture, une équipe sous le minimum passe « à régler » : l'animateur la complète (en y plaçant des inscrits) ou la dissout. Compléter une équipe libre au hasard reste hors du lot (spec § 13).
2. **Loto, deux équipes gagnantes** : partage à parts égales entre les équipes, puis entre les membres présents de chacune.
3. **Après « Annoncer les équipes »**, une modification ne renvoie la cloche qu'aux membres concernés (ceux de l'ancienne et de la nouvelle équipe).
4. **Le renommage** en course d'orientation (`ORIENTATION`) se fait d'abord, dans son propre commit.
5. **`docs/specs/12-evenements.md`** est mise à jour avec les écarts déjà actés (cagnotte, tirage du loto, images en base), dans un commit de docs à part.
6. **`open`** : `true` = l'équipe se rejoint sans invitation ; `false` (défaut) = sur invitation. La spec § 3 avait une coquille.
7. **Le minimum se compte sur les présents** : une équipe qui a moins de `team_min` membres présents n'est pas classée (ses présents gardent la participation).
8. **Quand l'animateur inscrit un membre en équipes libres, il choisit l'équipe que le membre veut** (une équipe existante, ouverte ou non, tant qu'elle n'est pas pleine, ou une nouvelle équipe dont il devient capitaine). Pas d'inscrit sans équipe en `FREE`.
9. **Skin tiré au sort** : les équipes se tirent parmi les skins déposés (non exclus), après la clôture du dépôt. Tant qu'elles ne sont pas annoncées, le vote est refusé (« Le vote ouvre dès que les équipes sont annoncées ») et l'animateur est prévenu ; une fois le vote ouvert, on ne retire plus au sort.
10. **Les réglages de participation** se verrouillent dès qu'il y a une inscription **active** ; le changement de type garde sa règle du lot 12.
