# Spec 12.1 : les équipes, pour tous les événements

> Lot 12.1, après le lot 12 (fusionné le 16 décembre 2026, PR #82, `main` 41e060a). Maquettes : rangée **R** du canevas (R1 à R4), https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d. Captures : `docs/design/maquettes/equipes-*.jpg`.
>
> **Le principe** : chaque événement, quel que soit son type, se joue **en individuel** (comme aujourd'hui) **ou par équipes**, au choix de l'animateur. Par équipes, les équipes sont **libres** (un membre crée la sienne et invite) ou **tirées au sort** le jour J. L'inscription, la page, les résultats, les gains et Discord suivent ce choix.
>
> La course d'orientation (l'ancien « cache-cache », renommé dans ce lot, § 6 bis) vient ensuite, au lot 12.2 (`docs/specs/12-2-course-orientation.md`), et s'appuie sur ces équipes.

## 0. Les décisions (Damien, 16 décembre 2026)

| Sujet | Décision |
|---|---|
| Pour qui | **Tous les types** : quiz, concours de skin, tournoi, Loto Skeunk, course d'orientation, autre. |
| Optionnel | **Toujours** : la participation est « individuelle » par défaut. Rien ne change pour un événement individuel. |
| Formation | Deux façons, au choix de l'animateur pour chaque événement : **équipes libres** (un membre crée son équipe à l'inscription, invite les siens, ou rejoint une équipe ouverte) et **tirage au sort** (chacun s'inscrit seul, l'animateur tire les équipes parmi les présents). |
| Points de saison | **Chaque membre reçoit les points de la place de son équipe**, plus la participation (comme les pilotes d'une écurie). |
| Gains | Le gain de l'équipe est partagé à parts égales entre ses membres. |
| Concours de skin | **Un skin par membre** ; le score de l'équipe est la somme des votes nets de ses skins. |
| Loto Skeunk | Chaque membre déclare sa prospection ; **si le numéro tombe sur l'un d'eux, toute l'équipe gagne** et partage. |

## 1. Ce qui existe (audit du 16 décembre, `main` 41e060a)

- Tout est individuel :
  - `community_event_registration` : unique `(event_id, user_id)`, `present`, `prospection` ;
  - `community_event_result` : une ligne par membre, unique `(event_id, user_id)` ;
  - `community_event_skin_entry` : unique `(event_id, user_id)` ;
  - `community_event_draw.winner_user_ids`.
- Le calcul se fait dans :
  - `ResultsService::proposal()` (présents, places, points par `EventScoring`, gains d'après la répartition de `PotService`) ;
  - `SkinService` (votes, classement) ;
  - `LotoService::record()` (l'animateur saisit le numéro, le serveur désigne les gagnants : réponse 3 de l'étape 0).
- `RegistrationService` gère les places (`capacity`, en joueurs) et la liste d'attente.
- **Les écarts déjà actés au lot 12** (`docs/audits/evenements-etape0.md`, § 6 à 8) restent valables : cagnotte saisie par l'animateur, tirage du loto saisi par l'animateur, images en base.

## 2. Les réglages de l'événement

Sur `community_event` :

| Colonne | Valeurs | Rôle |
|---|---|---|
| `participation` | `INDIVIDUAL` (défaut), `TEAM` | Le choix. |
| `team_formation` | `FREE`, `DRAW` (null en individuel) | Équipes libres ou tirage au sort. |
| `team_min`, `team_max` | 1 à 8, `team_min ≤ team_max` (défaut 2 et 4) | La taille d'une équipe. |

- **Les places** (`capacity`) comptent **les équipes** en `FREE`, **les joueurs** en `INDIVIDUAL` et en `DRAW`. L'écran le dit (« Places (équipes) » ou « Places (joueurs) »).
- **On peut changer ces réglages tant que personne n'est inscrit** (sinon 409, avec un message clair). La taille peut encore changer en `DRAW` jusqu'au tirage.
- La carte de l'événement (liste, accueil, Discord) affiche « Par équipes · de 2 à 4 » (ou « Par équipes de 2 » si min = max).

## 3. Le modèle de données

**Migrations Doctrine uniquement.**

| Table | Colonnes | Contraintes |
|---|---|---|
| `community_event_team` | `id`, `event_id`, `number` (ordre de création ou du tirage), `name` (40, null = « Équipe n » ou « L'équipe de {capitaine} »), `captain_user_id` → `user`, `open` (bool, false : rejoignable sans invitation), `created_at`, `dissolved_at` | unique `(event_id, number)` ; une équipe d'un événement terminé n'est jamais supprimée |
| `community_event_team_invite` | `id`, `team_id`, `user_id`, `invited_by`, `created_at`, `answered_at`, `accepted` (bool, null = sans réponse) | une invitation ouverte par membre et par équipe |
| `community_event_registration` | **+ `team_id`** → `community_event_team` (null, `ON DELETE SET NULL`) | un membre dans une seule équipe par événement (c'est déjà vrai : une inscription par membre) |
| `community_event_result` | **+ `team_id`** (null) | pour grouper et afficher ; les ex æquo restent possibles entre équipes |
| `community_event_draw` | **+ `winner_team_ids`** (json, null) | le loto par équipes |

**Le capitaine** est un membre de l'équipe. S'il quitte l'équipe, le rôle passe au plus ancien membre. Le dernier membre qui part dissout l'équipe (`dissolved_at`), qui libère sa place.

## 4. Les équipes libres (`FREE`)

**Jusqu'à la clôture des inscriptions** :
- **Créer une équipe** (nom facultatif) : cela inscrit le membre, avec son personnage principal (règles du lot 12), comme capitaine. Refusé s'il n'y a plus de place (« Plus de place pour une nouvelle équipe : rejoins une équipe ouverte »). **Pas de liste d'attente d'équipes.**
- **Inviter** (capitaine) : un membre actif avec un personnage principal, pas déjà dans une équipe de l'événement. L'invité le voit dans sa cloche et sur la page, et **accepte** (il est inscrit dans l'équipe) ou **refuse**. Une invitation tombe si l'équipe est pleine ou si l'invité rejoint une autre équipe.
- **Rejoindre une équipe ouverte** directement, tant qu'il reste de la place.
- **Pour le capitaine** : renommer, ouvrir ou fermer l'équipe, retirer un membre, passer le rôle de capitaine, annuler une invitation.
- **Quitter l'équipe** = se désinscrire (règles du lot 12).
- **Pas d'inscription seule** : en `FREE`, on crée une équipe ou on en rejoint une. Une équipe d'un seul membre est permise tant que `team_min` le permet, ou en attente de coéquipiers.
- **L'animateur** (onglet Équipes, R1) peut tout faire : créer une équipe, ajouter un inscrit, déplacer un membre, nommer un capitaine, renommer, dissoudre.

**La veille de la clôture** : cloche au capitaine d'une équipe sous `team_min` (« il en faut 2 avant la clôture, demain à 20 h »).

**À la clôture** : une équipe sous `team_min` est signalée « à régler » dans la liste de la gestion. L'animateur la complète ou la dissout. **Une équipe sous le minimum ne peut pas être classée.**

## 5. Le tirage au sort (`DRAW`)

- **L'inscription est individuelle**, comme aujourd'hui (places en joueurs, liste d'attente). La page dit : « Les équipes (de 2 à 4) seront tirées au sort le jour J, parmi les présents ».
- **Le tirage** (onglet Équipes, R1), parmi les présents (`present` différent de `false`) :
  - le nombre d'équipes est `ceil(présents / team_max)` ;
  - les tailles sont aussi égales que possible (16 en 3 au plus : 4 de 3 et 2 de 2) ;
  - l'ordre vient de `random_int` ;
  - le capitaine est tiré au hasard ;
  - si une équipe passe sous `team_min`, l'écran le dit et l'animateur ajuste la taille ou les équipes.
- **On peut retirer au sort et modifier** (glisser un membre, nommer un capitaine) jusqu'aux résultats. **« Annoncer les équipes »** envoie Discord et la cloche, une fois ; une modification ensuite renvoie la cloche aux membres concernés.
- Les équipes tirées s'appellent « Équipe 1 », « Équipe 2 »… Leur capitaine peut les renommer.

## 6. Les types d'événement par équipes

| Type | Par équipes |
|---|---|
| Quiz, tournoi, autre | L'équipe joue ensemble en jeu ou en vocal. **L'animateur classe les équipes.** |
| Concours de skin | **Chaque membre dépose son skin**, comme aujourd'hui. On ne vote **ni pour soi ni pour ses coéquipiers**. Le score de l'équipe est la somme des votes nets de ses skins (pénalités déduites, skin exclu à 0). Un membre sans skin (ou exclu) est absent : pas de points. |
| Loto Skeunk | Chaque membre déclare sa prospection. La roue va de la plus petite à la plus grande prospection des présents (inchangé). **Si le numéro est celui d'un membre présent, son équipe gagne.** Deux équipes touchées se partagent la cagnotte à parts égales entre équipes, puis entre les membres de chacune. `winner_user_ids` garde les membres qui avaient le numéro, et `winner_team_ids` les équipes. |
| Course d'orientation | Son déroulé arrive au lot 12.2. Jusque-là, comme un quiz. |

## 6 bis. Le cache-cache devient la course d'orientation

Décision de Damien du 17 décembre : le type « Cache-cache » s'appelle désormais **« Course d'orientation »**, partout.
- **Le code du type** passe de `CACHE` à `ORIENTATION` :
  - `EventVocabulary` ;
  - `utils/events.js`, avec le libellé « Course d'orientation » et une boussole (`compass`) à la place de l'œil ;
  - une migration qui fait `UPDATE community_event SET type = 'ORIENTATION' WHERE type = 'CACHE'`, et la même chose pour les options du vote du prochain type si elles portent ce code.
- **Les textes** :
  - la phrase d'intro de `/evenements` (« … Loto Skeunk, courses d'orientation… ») ;
  - la phrase d'aide du type dans la gestion (« Des étapes à indices : un personnage par étape, tenu en jeu par un donneur. ») ;
  - les commentaires, les tests et les fixtures qui disent « cache-cache ».
- **Les specs** : `docs/specs/12-evenements.md` (§ 0 et § 2).
- Un événement déjà en base garde son titre (c'est l'animateur qui l'a écrit).

## 7. Les résultats, les points et les gains

- **Une ligne de résultat par membre**, comme aujourd'hui, avec `team_id` : la page, l'historique du profil et le classement de saison restent par membre.
- **La place** est celle de l'équipe ; **les points** sont ceux de la place (barème du lot 12) **pour chaque membre présent de l'équipe**, plus la participation. Deux équipes ex æquo ont la même place.
- **Les gains** : le gain de l'équipe est proposé d'après la répartition de la cagnotte (inchangé), puis **partagé à parts égales entre ses membres présents, arrondi au millier inférieur**. L'animateur peut le modifier. « Remis » se coche membre par membre.
- **`ResultsService::proposal()` en `TEAM`** :
  - le loto : l'équipe gagnante ;
  - le skin : la somme par équipe ;
  - sinon : le classement déjà saisi, puis les équipes non classées.
- **La saisie** (`PUT /admin/events/{id}/results`) accepte en `TEAM` des lignes par équipe (`teamId`, `place`, `kamasWon` de l'équipe, `itemsWon`, `note`). Le serveur écrit les lignes par membre.
- **Le classement de saison** ne change pas (il additionne les points de chaque membre). L'historique du profil ajoute « avec Kaelith et Mirelune » et le nom de l'équipe.

## 8. L'API

**Les membres** :

| Méthode et route | Rôle |
|---|---|
| `GET /events/{slug}` | En plus : `participation`, `teamFormation`, `teamMin`, `teamMax`, les équipes (nom, capitaine, membres, nombre, ouverte, état : complète, ouverte, sur invitation, il manque n), `myTeam`, `myInvites`. |
| `POST /events/{slug}/teams` | Créer mon équipe (`{name?}`) et m'inscrire (`{prospection}` pour le loto). |
| `PATCH /events/{slug}/teams/{teamId}` | Capitaine : `{name?, open?}`. |
| `POST /events/{slug}/teams/{teamId}/join` | Rejoindre une équipe ouverte (`{prospection}` pour le loto). |
| `GET /events/{slug}/teams/invitable?q=` | Capitaine : les membres qu'on peut inviter. |
| `POST /events/{slug}/teams/{teamId}/invites` · `DELETE .../invites/{inviteId}` | Capitaine : inviter (`{userId}`), annuler. |
| `POST /events/{slug}/invites/{inviteId}/accept` · `.../refuse` | L'invité. |
| `PUT /events/{slug}/teams/{teamId}/captain` | Capitaine : passer le rôle (`{userId}`). |
| `DELETE /events/{slug}/teams/{teamId}/members/{userId}` | Capitaine : retirer ; soi-même : quitter (= se désinscrire). |

**Les gestionnaires** :

| Méthode et route | Rôle |
|---|---|
| `PUT /admin/events/{id}` | En plus : `participation`, `teamFormation`, `teamMin`, `teamMax` (409 s'il y a des inscrits, sauf la taille en `DRAW` avant le tirage). |
| `GET /admin/events/{id}/teams` | Les équipes, leurs membres, les invitations, les équipes à régler. |
| `POST /admin/events/{id}/teams` · `PATCH` / `DELETE .../teams/{teamId}` | Créer, renommer, nommer le capitaine, dissoudre. |
| `PUT /admin/events/{id}/teams/{teamId}/members` | Composer une équipe (liste des membres inscrits) ; un membre déplacé quitte son ancienne équipe. |
| `POST /admin/events/{id}/teams/draw` | Le tirage au sort (`DRAW`). |
| `POST /admin/events/{id}/teams/announce` | Discord et cloche. |

## 9. Les écrans

- **La gestion, Infos (R1)** : un bloc **Participation** sous le type :
  - Individuelle ou Par équipes ;
  - par équipes : la formation (deux cartes avec leur explication), « au moins » et « au plus », les places (équipes ou joueurs) ;
  - une phrase qui dit comment le type se joue par équipes ;
  - « Modifiable tant que personne n'est inscrit ».
- **La gestion, onglet Équipes (R1)**, seulement par équipes :
  - en équipes libres : la liste des équipes (nom, membres, état), et le détail de celle qu'on choisit (nommer capitaine, déplacer, retirer, invitations en attente, ajouter un inscrit, renommer, dissoudre) ;
  - au tirage : la taille, ce que donne le tirage avec les présents, « Tirer au sort », les équipes en cartes, « Annoncer ».
- **La gestion, la liste** : « Par équipes » sur les événements concernés, et « Équipes à régler » dans ce qui attend une action.
- **Inscrits et Résultats (R4)** : groupés par équipe ; une ligne de résultat par équipe (place, équipe, note, gain de l'équipe, part de chacun, points, « remis » par membre).
- **La page de l'événement (R2)** :
  - la pastille « Par équipes » ;
  - « Les équipes » (cartes avec membres, capitaine, état) à la place des participants ;
  - à droite, selon le cas :
    - **sans équipe** : les invitations reçues, « Créer mon équipe », « Rejoindre une équipe ouverte » ;
    - **dans une équipe** : ses membres, « Quitter » ;
    - **capitaine** : le nom, les membres, les invitations en attente, « Inviter un membre », « Ouverte à tous », « Passer capitaine », « Quitter » ;
    - **au tirage** : l'inscription seule, puis « Ton équipe » une fois les équipes annoncées ;
  - les résultats par équipe.
- **Le concours de skin (R3)** : la galerie groupée par équipe, « Ton coéquipier » sur les skins de son équipe (sans bouton), le classement des équipes avec le détail de leurs skins.
- **Le loto (R4)** : les participants groupés par équipe avec leur prospection ; l'équipe gagnante en vert.
- **Le profil** : « avec … » dans les participations.

## 10. Discord et la cloche

- **#évènements** :
  - l'annonce dit « par équipes de 2 à 4 » et comment s'inscrire ;
  - en `DRAW`, « Annoncer les équipes » publie les équipes et leurs capitaines ;
  - les résultats donnent les équipes (nom et membres).
- **La cloche** :
  - invitation reçue, invitation acceptée ou refusée (pour le capitaine), membre parti ou retiré ;
  - capitaine nommé ;
  - équipe sous le minimum, la veille de la clôture (pour le capitaine) ;
  - équipes tirées ;
  - équipe dissoute ;
  - résultats (place de l'équipe, part de gains, points).

## 11. Les échéances

Dans `app:events:echeances` :
- la veille de la clôture, le rappel aux capitaines d'équipes incomplètes (une fois) ;
- à la clôture, les invitations sans réponse tombent et les équipes sous le minimum passent « à régler ».

## 12. Les tests

**PHPUnit** :
- **réglages** : changement refusé avec des inscrits ; places en équipes ou en joueurs ;
- **équipes libres** :
  - créer, inviter, accepter, refuser, rejoindre, quitter (le capitaine change, la dernière sortie dissout) ;
  - plein (équipe et événement) ;
  - une seule équipe par membre ;
  - invitation qui tombe ;
  - après la clôture ;
- **tirage** : tailles équilibrées (16 en 4 : 4 × 4 ; 16 en 3 : 4 × 3 et 2 × 2 ; 14 en 3 : 4 × 3 et 1 × 2), seulement les présents, capitaine dans l'équipe ;
- **droits** : le capitaine seul gère son équipe ; un membre ne touche pas aux autres équipes ;
- **skin** : vote refusé pour un coéquipier ; somme par équipe avec pénalité et exclusion ;
- **loto** : une équipe gagne par un membre présent ; deux équipes se partagent ; un absent ne fait pas gagner ;
- **résultats** :
  - points de la place pour chaque membre ;
  - gains partagés et arrondis ;
  - ex æquo entre équipes ;
  - équipe sous le minimum non classée ;
  - le classement de saison inchangé pour un événement individuel ;
- **les événements individuels existants ne changent pas** : les tests du lot 12 passent tels quels.

**Vitest** :
- le bloc Participation ;
- les états de la carte « Je participe » (sans équipe, membre, capitaine, tirage) ;
- l'onglet Équipes ;
- les résultats par équipe.

## 13. Hors de ce lot

- Des équipes permanentes, réutilisées d'un événement à l'autre.
- Un classement des équipes sur la saison.
- Une liste d'attente d'équipes.
- Un mélange des deux formations (équipes libres complétées au hasard).
