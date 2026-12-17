# Lot 12.1 : les équipes, pour tous les événements (PR `feature/equipes`)

Spec : `docs/specs/12-1-equipes.md`. Audit et plan, avec les réponses de Damien : `docs/audits/equipes-etape0.md`. Captures : `docs/design/captures/equipes-etape4/`.

Un événement individuel ne change pas : tout ce qui suit ne s'applique qu'aux événements « par équipes ».

## Ce qui change

### Les réglages et les règles (étape 1)

- **La participation** d'un événement :
  - elle est **individuelle** (comme avant) ou **par équipes** ;
  - par équipes, on règle la **formation** (équipes libres ou tirage au sort), puis « au moins » et « au plus » (de 1 à 8).
  - Elle ne change plus une fois des membres inscrits (409 `participation_locked`). Seule exception : au tirage, la taille change encore tant qu'aucun résultat n'est saisi.
- **Les équipes libres** :
  - un membre crée son équipe en s'inscrivant, et en est le capitaine ;
  - il invite les siens, ou ouvre l'équipe à tous ;
  - les places comptent les équipes ;
  - quitter son équipe, c'est se désinscrire. Le capitaine qui part passe la main au suivant, et une équipe vide est dissoute ;
  - l'inscription se fait toujours avec le personnage principal, aussi pour créer, rejoindre ou accepter une équipe.
- **Le tirage au sort** :
  - chacun s'inscrit seul ;
  - le jour J, l'animateur tire les équipes parmi les présents : `ceil(présents / max)` équipes, aussi égales que possible, et un capitaine tiré au hasard ;
  - il peut retirer au sort, déplacer un membre et nommer un capitaine jusqu'aux résultats ;
  - « Annoncer les équipes » part une seule fois.
- **Les résultats** :
  - une ligne par membre, comme avant, avec `team_id` ;
  - la place est celle de l'équipe, et chaque membre présent reçoit les points de cette place, plus la participation ;
  - le gain de l'équipe est partagé à parts égales, arrondi au millier inférieur ;
  - « remis » se coche membre par membre.
- **Le skin** : chacun dépose son skin, on ne vote ni pour soi ni pour un coéquipier, et le score d'une équipe est la somme des votes nets de ses skins.
- **Le loto** : si le numéro tombe sur la prospection d'un membre présent, toute son équipe gagne (`winner_team_ids`).
- **Le cache-cache devient la course d'orientation** (code `ORIENTATION`, boussole), partout.

### L'API et les droits (étape 2)

- **Les membres**, sous `/events/{slug}/…` :
  - créer, modifier, rejoindre ;
  - chercher des membres à inviter, inviter, annuler une invitation ;
  - accepter ou refuser une invitation ;
  - passer le capitanat, retirer un membre ou quitter.
- **La gestion** (`EVENT_MANAGE`), sous `/admin/events/{id}/teams…` :
  - créer, modifier, dissoudre ;
  - composer ;
  - tirer, annoncer ;
  - inscrire un membre dans l'équipe de son choix (réponse 8).
- **Le serveur vérifie tout** : capitaine, invité, places, clôture, personnage principal. Le balayage des routes de `EventApiAccessTest` couvre les nouvelles.

### La cloche, Discord et les échéances (étape 3)

- **La cloche** prévient pour :
  - une invitation, puis la réponse ;
  - un départ ou un retrait ;
  - un capitaine nommé ;
  - une équipe tirée ou dissoute ;
  - une équipe sous le minimum, la veille de la clôture (pour son capitaine) ;
  - les résultats, avec la place de l'équipe, la part de gains et les points.
- **Discord (#évènements, par n8n)** :
  - l'annonce dit « par équipes de 2 à 4 » ;
  - « Annoncer les équipes » envoie l'événement **`event_teams`** (12 équipes au plus, 👑 pour le capitaine, bouton `#equipes`) ;
  - les résultats donnent les équipes.
- **`app:events:echeances`** :
  - le rappel aux capitaines d'équipes incomplètes ;
  - à la clôture, les invitations sans réponse tombent.

### Les pages (étape 4)

- **La gestion** :
  - un bloc **Participation** dans Infos, avec deux cartes de formation, « Au moins » et « Au plus », la phrase du type et le verrou ;
  - les places s'appellent « Places (équipes) » ou « Places (joueurs) » ;
  - un onglet **Équipes**, seulement par équipes :
    - en équipes libres : la liste des équipes et le détail de celle qu'on choisit (nommer capitaine, déplacer, retirer, invitations en attente, ajouter un inscrit, renommer, ouvrir, dissoudre) ;
    - au tirage : ce que donne le tirage avec les présents, « Tirer au sort », les équipes en cartes, « Annoncer ».
  - Dans la liste, la pastille « Par équipes » et le badge « Équipes à régler ».
  - **Inscrits** est groupé par équipe. « Inscrire un membre » propose l'équipe (ou une nouvelle).
  - **Résultats** a une ligne par équipe : place, kamas de l'équipe, objets, note, la part de chacun et « remis » par membre.
- **La page de l'événement** :
  - la pastille « Par équipes · de 2 à 4 » ;
  - « Les équipes » à la place des participants (ancre `#equipes`), avec la mienne en or ;
  - la carte « Je participe » :
    - sans équipe : mes invitations, « Créer mon équipe », « Rejoindre une équipe ouverte » ;
    - membre : mon équipe et « Quitter l'équipe » ;
    - capitaine : en plus, le nom, « Ouverte à tous », « Inviter un membre », retirer, « Passer le capitanat » ;
    - au tirage : l'inscription seule, puis « Ton équipe » une fois les équipes annoncées.
  - Les résultats par équipe.
  - La barre du bas sur téléphone suit ces états.
- **Le skin** : la galerie groupée par équipe (la mienne d'abord), « Ton coéquipier » sans bouton de vote, puis le classement des équipes avec leurs skins.
- **Le loto** : les équipes avec la prospection de chacun ; l'équipe gagnante en vert (« Gagnante », « Équipe 2 gagne » dans les tirages) ; la règle du principe parle d'équipe.
- **Les cartes** de `/evenements`, le prochain événement et la carte de l'accueil portent « Par équipes ». En équipes libres, la carte compte aussi les équipes (« 3 équipes · 7 inscrits »).
- **Le profil** : « Les Wabbits, avec Kaelith et Mirelune » dans les participations.

## Choix à signaler

- **Un inscrit sans équipe**, retiré par l'animateur ou dont l'équipe est dissoute, ne crée ni ne rejoint une équipe lui-même : il attend que l'animateur le place, ou se désinscrit pour recommencer. La carte le lui dit.
- **Au tirage, les équipes restent cachées aux membres** jusqu'à « Annoncer les équipes ». Avant, la page montre les inscrits, comme un événement individuel.
- **L'état d'une équipe** (ouverte, sur invitation, il manque…) ne s'affiche que pendant les inscriptions. Après, seule « Gagnante » reste.

## Ce qui reste ouvert

- « En bref » affiche toujours « Discord : annonce, rappels et résultats dans #évènements », même quand l'annonce Discord est décochée. C'est un texte fixe du lot 12, hors de ce lot.
- La course d'orientation garde le déroulé d'un quiz jusqu'au lot 12.2.

## À configurer

- **Migrations** (Doctrine uniquement) : `Version20261217090000` (CACHE → ORIENTATION) et `Version20261217100000` (les équipes).
- **n8n** :
  - router le nouvel événement **`event_teams`** vers #évènements ;
  - les flux qui filtrent sur le type `CACHE` doivent filtrer sur `ORIENTATION`.

## Tests

- **PHPUnit** : 747 tests, dont `TeamApiTest` et `TeamNotificationsTest` (1 test ignoré, déjà présent avant).
- **Vitest** : 461 tests. `eventsTeams.test.js` et `teams.test.js` couvrent le bloc Participation, les états de la carte « Je participe », l'onglet Équipes et les résultats par équipe.
- **Captures** à 1440 et 375 px, faites avec des événements de capture dans la base de dev, supprimés ensuite.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
