# Lot 12.2 : la course d'orientation (PR `feature/course-orientation`)

Spec : `docs/specs/12-2-course-orientation.md`. Audit et plan, avec les réponses de Damien : `docs/audits/course-orientation-etape0.md`. Maquettes : `docs/design/maquettes/evenements-course-*`. Captures : `docs/design/captures/course-etape4/`.

Un événement d'un autre type ne change pas. Une course se joue en individuel ou par équipes (lot 12.1).

## Ce qui change

### Les données et les règles (étape 1)

- **Une course** a de 1 à 12 étapes. Chaque étape est un personnage tenu en jeu par un **donneur** (un volontaire ou un gestionnaire), avec :
  - un indice, un indice de secours et une zone (facultatifs) ;
  - le lieu, la réponse et les coordonnées ;
  - un mot de passe.
- **Les coureurs** (un par équipe, ou un par présent) sont créés au **top départ**. Le top départ est refusé si :
  - les inscriptions sont encore ouvertes ;
  - une étape est incomplète ou sans donneur ;
  - un donneur court lui-même.
- **Une étape se valide de trois façons** :
  - par le **mot de passe**, que le coureur tape sur le site. La casse, les accents et les espaces ne comptent pas. Il a droit à 5 essais faux par minute ;
  - par le **donneur**, depuis sa station ;
  - **à la main**, par un gestionnaire.
  - La dernière validation s'annule, et l'annulation reste inscrite au fil.
- **Les aides** :
  - l'indice de secours arrive `course_backup_after_min` minutes après le début de l'étape (10 par défaut) ;
  - la zone arrive `course_zone_after_min` minutes après l'indice de secours vu (5 par défaut).
  - Le serveur décide de l'heure. Les décomptes du navigateur n'affichent que l'heure envoyée par le serveur.
- **L'abandon** se déclare par le coureur (le capitaine, par équipes) ou par l'animateur. Celui qui abandonne reste présent (points de participation) et se classe après les arrivés.
- **Le classement** se fait :
  - d'abord par chrono d'arrivée ;
  - puis par nombre d'étapes passées ;
  - puis par heure de la dernière validation.
  - La note des résultats est préremplie, par exemple « 36:04 · indice de secours ».
- **Après le top départ**, le nombre et l'ordre des étapes sont verrouillés. Les textes, le donneur et le mot de passe restent modifiables. Les équipes et les présents ne bougent plus.

### L'API et les droits (étape 2)

- **Les membres**, sous `/events/{slug}/…` :
  - la vue publique `course` ;
  - « Ma course » `course/mine` et ses actions : `code`, `backup`, `zone`, `abandon` ;
  - se proposer comme volontaire ou se retirer : `helpers` ;
  - « Ma station » `course/station` et sa validation.
- **La gestion** (`EVENT_MANAGE`), sous `/admin/events/{id}/course…` :
  - la régie, les réglages et les étapes ;
  - le top départ ;
  - valider, annuler, abandon ;
  - le message, la fin, le message de fin.
- **Rien ne fuit.** Chaque secret est semé avec un marqueur dans les tests, puis cherché dans chaque réponse et chaque message Discord :
  - un indice ne va qu'au coureur qui a atteint l'étape ;
  - un mot de passe ne va qu'au donneur de l'étape et aux gestionnaires ;
  - le parcours n'est dévoilé qu'après la publication, sans les mots de passe.
- **Le direct** répond avec un `ETag`, puis un 304 quand rien n'a changé. Il est en `Cache-Control: private, no-store` et `Vary: Authorization`, pour qu'aucun cache, ni Cloudflare ni le navigateur, ne ressorte une heure du serveur périmée.

### Discord, la cloche et le journal (étape 3)

- **Discord (#évènements, par n8n)** :
  - `event_course_started` au top départ ;
  - `event_course_arrival` à chaque arrivée, rien à chaque étape ;
  - `event_course_results` à la publication (à la place de `event_results`) : le message de fin, le classement avec les chronos et les gains, puis le parcours dévoilé si l'animateur le dévoile. Jamais de mot de passe ni de réponse.
  - Le tout est décrit dans `docs/discord-evenements.md`.
- **La cloche** prévient :
  - le donneur qu'il tient une étape ;
  - les coureurs et les donneurs au top départ ;
  - les coureurs quand l'animateur envoie un message.
  - La cloche des résultats reste celle du lot 12.
- **Le journal** de la guilde : `course.started`, `course.finished`.

### Les pages (étape 4)

- **La page de l'événement** (`/evenements/:slug`) :
  - avant le départ : le compte à rebours, le principe en 4 temps et les personnages à trouver (si l'animateur les montre) ;
  - **« Ma course »** pendant la course :
    - la frise des étapes ;
    - le chrono, les aides et la place ;
    - l'indice sur parchemin ;
    - l'indice de secours puis la zone, avec leurs décomptes ;
    - le champ du mot de passe ;
    - l'abandon ;
    - sur téléphone, « Ma course » passe en tête, avec un bouton « Mon indice » ;
  - le **classement en direct**, pour ceux qui ne courent pas (si l'animateur le rend public) ;
  - « Aider à l'orga » ;
  - à la fin : les résultats, le parcours dévoilé et « Ta course ».
- **« Ma station »** (`/evenements/:slug/station`), pour le donneur :
  - le mot de passe en grand ;
  - les coureurs à valider, le plus ancien d'abord ;
  - un onglet par personnage tenu.
- **La gestion** :
  - l'onglet **Parcours** : les étapes à glisser, les délais des aides, les 3 interrupteurs (départs décalés, noms visibles, direct public), les volontaires, et « Prêt » ou ce qui manque ;
  - l'onglet **En direct** :
    - le top départ ;
    - le tableau coureurs × étapes, coloré après 10 et 20 minutes sur une étape ;
    - « À surveiller » et le fil ;
    - le message ;
    - valider, annuler, abandon ;
    - terminer la course ;
  - dans **Résultats** : le message de fin et « Dévoiler le parcours », enregistrés avant la publication.
- Le direct est interrogé **toutes les 5 secondes**, avec `If-None-Match`. Il se met en pause quand l'onglet est caché et corrige l'écart d'horloge avec `serverNow`.

### La répétition (étape 5)

`CourseRehearsalTest` rejoue une course entière par l'API, horloge pilotée :
- le scénario : 3 étapes, la 2 tenue par un volontaire ; deux équipes de 2, puis la même course en individuel avec un troisième coureur qui abandonne ;
- le top départ ;
- l'indice de secours demandé trop tôt, puis à 10 minutes, et la zone 5 minutes plus tard ;
- une validation par mot de passe (tapé en capitales avec des espaces), une par le donneur depuis sa station, une à la main ;
- une validation faite par erreur, puis annulée ;
- deux arrivées, puis la fin ;
- le classement proposé, le message de fin et la publication ;
- le parcours dévoilé sans mot de passe ;
- les messages Discord, le journal et la cloche du donneur.

## Choix à signaler

- **Pendant la course, « Ma course » remplace le panneau d'inscription du coureur.** Ce panneau répétait « Ton équipe ». Une fois les résultats publiés, « Ma course » et le classement en direct laissent la place aux résultats, au parcours dévoilé et à « Ta course ».
- **Le choix du donneur propose aussi les gestionnaires inscrits.** S'ils courent, le top départ refuse (`holder_runs`) et « Prêt » le dit.
- **Le direct est en `no-store`** (et non `no-cache`, comme prévu à l'étape 0). Avec `no-cache`, le navigateur ressortait sa copie (même `ETag`) avec un `serverNow` périmé, et les décomptes reculaient d'un coup après un rechargement.

## Ce qui reste ouvert

- **La limite de 5 mots de passe faux par minute est comptée par pod** (`cache.app` en fichiers). Il y a 1 pod aujourd'hui. Avec plusieurs pods, la limite serait multipliée d'autant.
- **Les mots de passe sont en clair en base**, comme validé : ils restent visibles dans une sauvegarde `pg_dump`.
- **La course n'a été jouée qu'en test et dans la base de dev**, jamais avec de vrais téléphones ni avec les envois n8n réels.

## À configurer

- **Migration** (Doctrine uniquement, jamais `schema:update`) : `Version20261217120000`. Elle est additive : 5 tables (`community_event_course_step`, `_helper`, `_runner`, `_log` et `community_event_checkpoint`), plus des colonnes `course_*` sur `community_event`.
- **nginx** : `Access-Control-Expose-Headers` expose maintenant `ETag`. Il faut **redéployer l'image front** pour que le direct reçoive ses 304 en prod. La config nelmio de dev autorise `If-None-Match`.
- **Cloudflare** : vérifier qu'aucune règle ne met `/api/events/*/course*` en cache (voir le § 4 de `docs/audits/performance-etape0.md`). Le `no-store` doit suffire.
- **n8n** : router `event_course_started`, `event_course_arrival`, `event_course_results` et `event_course_results_corrected` vers #évènements, comme les autres événements du webhook `evenements`.

## Tests

- **PHPUnit** : 792 tests (1 test ignoré, déjà présent avant). Les tests de la course :
  - `CourseRulesTest`, `CourseRouteTest`, `CourseServiceTest` et `CourseMigrationTest` pour les règles et la migration ;
  - `CourseApiTest` pour les droits, les fuites, le 304 et les actions de la régie ;
  - `CourseAnnouncementsTest` pour Discord, la cloche et le journal ;
  - `CourseRehearsalTest` pour la répétition.
- **Vitest** : 489 tests. `eventsCourse.test.js`, `useLivePoll.test.js` et `MyCourse.test.js` couvrent :
  - les décomptes des aides et les états de « Ma course » ;
  - le tri du classement en direct ;
  - la liste de « Ma station » ;
  - les couleurs de la régie ;
  - le direct avec `ETag`.
- **ESLint** : propre sur les fichiers du lot. Les 5 erreurs restantes sont dans d'anciens fichiers que ce lot ne touche pas (`Notification.vue`, `Pagination.vue`…).
- **Captures** à 1440 et 375 px, faites avec des événements de capture dans la base de dev, supprimés ensuite.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
