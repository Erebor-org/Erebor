# Lenteurs en production : audit et plan (étape 0)

15 décembre 2026. Constat de Damien : depuis les dernières PR (entraide, Taverne), le site met jusqu'à
5 secondes à changer de page ou à réagir à un clic, surtout sur l'entraide et la Taverne.

Plan validé par Damien le 15 déc. 2026 (« Oui, étape 1 »). Branche `fix/performance`.

## 1. Mesures faites sur la prod (depuis le Mac, réseau du bureau, 12 h 30)

| Requête | Temps avant le 1er octet |
|---|---|
| `GET /register/characters` (public, 8 Ko) | 0,56 à 3,3 s ; total jusqu'à 2,9 s |
| `GET /taverne/today` sans jeton (401, PHP démarre puis refuse) | 0,54 à 1,9 s |
| `OPTIONS` (préflight CORS, nginx répond seul) | 0,44 s |
| `favicon.ico` déjà en cache chez Cloudflare (`cf-cache-status: HIT`) | 0,33 à 2,1 s |
| `/cdn-cgi/trace` d'erebor-dofus.fr (répondu par Cloudflare, sans jamais toucher le serveur) | 0,33 à **7,4 s** |
| `/cdn-cgi/trace` de discord.com, même PoP Cloudflare (CDG) | 0,03 s |
| google.com, wikipedia.org | 0,07 s |

Le réseau lui-même va bien (ping 6 ms, aucune perte vers l'IP Cloudflare du site).

Deux lectures :
- **Une part de la lenteur ne vient pas du code** : Cloudflare met 10 à 30 fois plus longtemps à
  répondre pour erebor-dofus.fr que pour d'autres sites, même pour une page qu'il sert lui-même.
  À confirmer depuis un autre réseau (chez soi), puis regarder le tableau de bord Cloudflare (§ 4).
- **L'autre part vient du serveur et du front**, et s'additionne : chaque page lance 4 à 7 appels,
  chacun paie ce coût réseau, plus un préflight CORS, plus le temps PHP.

## 2. Causes trouvées dans le dépôt, par impact

### Infrastructure (touche toutes les pages)

1. **5 processus PHP pour tout le site.** L'image `php:8.3-fpm-alpine` garde son pool par défaut
   (`pm.max_children = 5`), sur 1 pod limité à 1 CPU. Une page lance 4 à 7 appels, la cloche et le
   contrôle de déconnexion tournent en fond pour chaque membre connecté : dès qu'un appel est lent,
   les autres font la queue.
2. **Aucun préchauffage du cache Symfony.** `composer install --no-scripts`, pas de `cache:warmup` :
   le premier appel de chaque pod compile le conteneur et les proxys Doctrine. Pire : les CronJobs
   `taverne-minuit` et `entraide-echeances` tournent toutes les 5 minutes dans un conteneur neuf et
   recompilent tout à chaque passage, sur le même nœud.
3. **Les webhooks n8n/Discord bloquent la requête** jusqu'à 5 s (`NotificationService::notify`,
   `timeout => 5`, réponse attendue). Publier une demande d'entraide, proposer un passage, valider
   un compte : l'utilisateur attend n8n.
4. `server_version` absent de la config Doctrine : une requête de plus à chaque connexion (si
   `DATABASE_URL` ne porte pas `serverVersion`).
5. API sur un autre domaine (`api.erebor-dofus.fr`) : chaque adresse nouvelle (essai d'un jeu,
   recherche à chaque frappe, fiche d'une demande) coûte un aller-retour `OPTIONS` en plus.

### Taverne (serveur)

6. **`GET /taverne/today` ≈ 80 requêtes SQL** : par énigme (8) un select, la partie du membre et un
   `count(*)` ; la progression des récompenses (≈ 15 requêtes) ; les réponses d'hier recalculées à
   chaque appel (dont la Chaîne d'artisan, une requête par ingrédient), alors qu'elles ne changent
   plus après minuit.
7. **Une énigme absente relance le tirage du jour à chaque appel** (`PlayService::todayPuzzle` →
   `PuzzleDrawer::drawDay`, erreur avalée par `TodayView`). Le tirage de la Chaîne d'artisan
   parcourt toutes les recettes. Si un jeu n'a pas de vivier, chaque visite le refait.
8. **Le « meilleur rang en mode libre » balaie toute la table `taverne_play`** (fenêtre `rank()`
   sur toutes les parties libres de tout le monde), à chaque `/today`, `/rewards`, fin de partie.
   Faible aujourd'hui, croît avec le nombre de parties.
9. **Le tampon du référentiel** (`Eligibility::stamp`, 9 `count(*)` sur les tables dofus, 4 de plus
   pour l'Artisan) recalculé à chaque recherche (à chaque frappe), chaque essai, chaque `/today`.
10. **Des milliers de `is_file`** par requête (`DofusAssets::has` sans mémoire ; Sortdle vérifie
    chaque icône de sort, Fragment chaque illustration).
11. Recherche de noms en `translate(lower(name))` : aucun index possible, balayage complet de
    `dofus_monster` / `dofus_item` à chaque frappe.
12. Plateau de la Chaîne d'artisan : une requête par ingrédient (30 à 40 par affichage et par essai).
13. Classements recalculés à chaque appel (seul le podium du mois est en cache).

### Entraide (serveur)

14. Aperçu (`POST /help-requests/preview`, à chaque changement du formulaire) et publication :
    profil de **tous** les membres chargé, jointure `ON … OR …` qui force des boucles imbriquées.
15. `/me/help-summary` (sur chaque page de l'entraide) construit les cartes complètes juste pour
    les compter.
16. Publier avec des invités : une requête `POST` par invité, l'une après l'autre (front).

### Front (toutes les pages)

17. **Transition de 300 ms sur tous les éléments** (`index.css`, règle `*`) : chaque clic, onglet,
    bouton désactivé « glisse » pendant 300 ms ; le navigateur suit des transitions sur des milliers
    de nœuds.
18. **Fiche d'un membre hors du registre** (portrait cliqué dans la Taverne, les Classements,
    l'entraide) : attend `/user/profile`, puis charge **toute la guilde** (`/characters/`, rangs…),
    puis 1 à 2 appels de plus.
19. `/user/profile` appelé en double ou en série (App + Accueil au démarrage, verrou d'Erebordle,
    profil suivi de `/user/check-disconnect` en série).
20. Rien n'est gardé d'une page à l'autre : `/taverne/today` relu sur l'accueil et la Taverne,
    `/me/help-summary` relu sur chaque page de l'entraide, Classements avec un appel en double.
21. Page Apparence : les 181 ornements (883 images, 15 Mo) montés d'un coup.
22. Démarrage : le site attend la sonde du pack Dofus (jusqu'à 1,5 s) avant de s'afficher ; chunk
    principal de 1,08 Mo (20 vues importées d'office, chart.js entier, confettis).
23. Après un déploiement, un onglet ouvert ne peut plus charger les pages Taverne/Entraide (anciens
    chunks supprimés) : un clic « ne fait rien » jusqu'au rechargement.
24. « Mes demandes » relit toute la liste après chaque clic au lieu de reprendre la réponse.

## 3. Plan : une branche `fix/performance`, une étape à la fois

**Étape 1 : infra (le plus gros gain, sans toucher au comportement)**
- Pool PHP-FPM : `pm = dynamic`, `max_children = 20` (≈ 60 Mo chacun, tient dans les 2 Gi),
  journal des requêtes lentes (> 2 s, avec la pile) sur la sortie d'erreur : on voit dans Lens ce
  qui est lent, en vrai.
- `cache:warmup` dans l'image (pod et CronJobs démarrent chauds).
- nginx de l'API : temps de réponse PHP dans le journal d'accès (`$request_time`,
  `$upstream_response_time`).
- `serverVersion` Doctrine ; `axios` avec un délai maximum (15 s) au lieu d'un chargement infini.

**Étape 2 : les notifications hors de la requête**
- `NotificationService` envoie après la réponse (`kernel.terminate`, comme les récompenses), délai
  ramené à 3 s. Pas de worker Messenger à déployer.
- Invitations de l'entraide envoyées en parallèle.

**Étape 3 : Taverne côté serveur**
- `/today` : comptes et parties du membre en une requête groupée chacune ; réponses d'hier en
  cache jusqu'à minuit ; tirage tenté une fois par jour et par jeu (plus de tirage à chaque visite).
- Tampon du référentiel et manifeste des fichiers du pack en cache (invalidés par la synchro et la
  version du pack).
- Rang libre limité aux jeux du membre ; plateau de l'Artisan chargé en une requête ; classements en
  cache 60 s ; noms « repliés » indexés pour la recherche (colonne + index trigramme, migration
  rejouable).

**Étape 4 : entraide côté serveur**
- Profils des membres : jointure sans `OR`, cache court ; `/me/help-summary` en simple comptage.

**Étape 5 : front**
- Retirer la transition globale, la garder sur les seuls éléments interactifs (survol des boutons,
  liens, cartes) : même rendu au survol, plus de retard après un clic.
- `/user/profile` partagé (un seul appel en vol, gardé 60 s) ; fiche d'un membre sans attendre le
  profil, puis une route légère `GET /members/{id}/sheet` au lieu de toute la guilde.
- Données gardées entre les pages et rafraîchies en fond (`today`, résumé de l'entraide, apparence,
  classements) ; « Mes demandes » mise à jour sur place.
- Apparence : ornements chargés à l'approche de l'écran ; démarrage sans attendre la sonde ; toutes
  les pages en chargement différé, chart.js allégé ; rechargement automatique sur un chunk disparu.

**Étape 6 (à décider) : l'API sur le même domaine**
- `erebor-dofus.fr/api/…` relayé par nginx vers Symfony : plus aucun préflight CORS, une seule
  connexion TLS. Touche nginx, le build du front, la passerelle et Cloudflare ; `api.erebor-dofus.fr`
  reste en place (OAuth Discord, vignettes des ornements).

Chaque étape : tests verts (backend, vitest), vérification dans le navigateur, mesure avant/après,
arrêt pour validation. Aucune fonctionnalité ne disparaît.

## 4. À vérifier par Damien

1. **Cloudflare** (tableau de bord, zone erebor-dofus.fr) : Workers routes, règles WAF / « Bot Fight
   Mode », « Under Attack », Rocket Loader, règles de page. Et refaire la mesure depuis chez soi :
   `curl -s -o /dev/null -w "%{time_starttransfer}\n" https://erebor-dofus.fr/cdn-cgi/trace`
   (au-dessus de 0,1 s de façon répétée : le problème est chez Cloudflare, pas dans le site).
2. **Où est la base de prod ?** (hôte de `DATABASE_URL`) Dans le cluster, chaque requête SQL coûte
   moins d'1 ms ; ailleurs, les ≈ 80 requêtes de `/today` coûtent cher, et des connexions
   persistantes deviennent utiles.
3. **Ressources du nœud** : peut-on donner 2 CPU au conteneur Symfony, ou 2 répliques ?

## 5. Étape 1 faite (15 déc. 2026)

- Pool PHP-FPM à 20 processus (`backend/docker/php/zz-erebor-pool.conf`), vérifié dans l'image
  construite (`php-fpm -tt`).
- Cache Symfony préparé dans l'image (`cache:warmup`, 1,3 s au build) : une commande console démarre
  en 0,09 s dans un conteneur neuf, CronJobs compris.
- `server_version: '16'` dans `doctrine.yaml` (plus de question à la base à chaque connexion).
- Journal des appels lents : au-delà d'1 s (`app.perf.slow_ms`), une ligne JSON « Appel lent »
  dans les journaux du conteneur `symfony` avec `route`, `ms`, `sqlQueries`, `sqlMs`,
  `dbConnections`, `dbConnectMs`, `memoryMb` (`SlowRequestListener`, `App\Perf\TimingMiddleware`).
- Journal d'accès de l'API avec `rt=` (durée vue par nginx) et `urt=` (temps de PHP), conteneur
  `nginx`.
- `axios` : délai maximum de 30 s par appel.

Mesure : l'image construite répond à `GET /taverne/today` sans jeton (401) en **3 à 5 ms** derrière
nginx en local, contre **0,5 à 1,9 s** pour la même réponse en prod. L'écart ne vient pas du
démarrage de PHP : réseau, Cloudflare, passerelle du cluster ou file d'attente des 5 processus. Les
journaux `rt=` / `urt=` diront, après déploiement, ce qui revient au serveur.

À lire dans Lens après le déploiement (conteneur `symfony`, chercher « Appel lent ») : si `sqlMs`
fait l'essentiel de `ms`, la base est en cause (nombre de requêtes ou distance) ; si `dbConnectMs`
est élevé, la base est loin du cluster.

## 6. Étape 2 faite (15 déc. 2026)

- `NotificationService` (seul point d'envoi vers n8n) : pendant un appel HTTP, les messages sont
  gardés et partent après la réponse (`kernel.terminate`, une fois `fastcgi_finish_request` passé),
  tous ensemble. Le membre n'attend plus n8n. Hors appel HTTP (CronJobs, commandes), envoi immédiat
  comme avant. Le corps du message est construit au moment de l'appel, pas à l'envoi.
- Délai gardé à 5 s par message (et non 3 s comme prévu) : le membre n'attend plus, et un délai plus
  court ferait perdre des messages quand n8n est lent.
- Le journal « Appel lent » mesure le temps vu par le membre, sans les envois (il passe avant).
- Publication d'une demande d'entraide : les invitations (7 au plus) partent ensemble ; le serveur
  les range une à une sur le verrou de la demande.
- En test, `NotificationService` est maintenant câblé comme en prod (pile des requêtes, journal) :
  les tests HTTP existants vérifient les messages après `kernel.terminate`.

## 7. Étape 3 faite (15 déc. 2026) : la Taverne côté serveur

Mesures sur la base de dev (≈ 35 ms par aller-retour SQL ; en prod, une base dans le cluster est
bien plus proche, mais le nombre de requêtes compte de la même façon). « Régime normal » = cache
chaud, ce que vit la prod entre deux minuits.

| Appel | Avant | Après |
|---|---|---|
| `GET /taverne/today` (régime normal) | 55 requêtes, 2,0 s | 18 requêtes, 0,7 s |
| `GET /taverne/today` (premier appel du jour) | 73 requêtes, 4,9 s | 40 requêtes, 2,9 s |
| Plateau de la Chaîne d'artisan (affichage, chaque essai) | 9 requêtes, 0,35 s | 1 à 2 requêtes, 0,03 à 0,08 s |
| Recherche (chaque frappe), premier appel d'un processus | 4 requêtes dont les 9 comptages du référentiel | 1 requête (tampon gardé 60 s) |

- 3a : énigmes du jour, parties du membre et nombres de joueurs lus en une requête chacun
  (`PlayService::todayPuzzles`, `playsOf`, `playerCounts`) ; réponses d'hier en cache jusqu'au
  lendemain (5 min si la liste est vide) ; `progressOf(brief: true)` sans la courbe ni les totaux
  de toujours.
- 3b : une énigme qui manque n'est retirée qu'une fois par 5 minutes (`DRAW_RETRY_SECONDS`), au lieu
  de relancer le tirage à chaque visite et à chaque partie.
- 3c : un seul tampon du référentiel (`App\Taverne\ReferentialStamp`) pour Eligibility, la Chaîne
  d'artisan et la Panoplie, gardé 60 s (`app.taverne.stamp_ttl`, 0 en test). Une synchro dofusdb se
  voit en moins d'une minute.
- 3d : ressources du plateau de l'Artisan lues d'un coup ; meilleur rang du mode libre calculé sur
  les seuls classements où le membre a joué (index `idx_taverne_play_ladder` déjà en place).

Écartés après mesure :
- Manifeste des fichiers du pack : un `is_file` coûte quelques microsecondes sur le disque du
  conteneur.
- Index trigramme pour la recherche : une requête de 40 à 130 ms sur la base de dev, et
  il faudrait l'extension `pg_trgm` en prod.
- Cache des classements : 2 requêtes, 80 ms.

## 8. Étape 4 faite (15 déc. 2026) : l'entraide côté serveur

Mesures sur la base de dev, qui n'a aucune demande d'entraide (comme la prod, ouverte le 14 déc.) :
ce qui reste, c'est le coût de chaque page même vide.

| Appel | Avant | Après |
|---|---|---|
| `GET /me/help-summary` (badge des onglets, chaque page de l'entraide) | 12 requêtes, 0,43 s | 3 requêtes, 0,13 s |
| `GET /help-requests` (tableau) | 10 requêtes, 0,39 s | 1 requête, 0,05 à 0,09 s |
| `GET /directory/can-help` (« Je peux aider ») | 18 requêtes, 0,63 à 0,87 s | 9 requêtes, 0,33 s |
| `GET /me/help-requests` (« Mes demandes ») | 13 requêtes, 0,52 s | 4 requêtes, 0,17 s |

- `HelpRequestView::cards` ne lit plus rien quand il n'y a aucune carte (profil du lecteur,
  fiches).
- `HelpRequestView::matchCount` : le badge compte les demandes où le membre a sa place sans
  construire les cartes (profil du lecteur et succès des demandes seulement).
- « Je peux aider » réutilise le profil du lecteur déjà lu par le contrôleur.
- `EntraideMembers::snapshots` (aperçu de l'assistant, publication, détail pour l'auteur : tous les
  membres) : les jointures `ON p.character_id = c.id OR p.mule_id = m.id` deviennent deux branches
  `UNION ALL`, même résultat (`SnapshotTest`).

## 9. Étape 5 faite (15 déc. 2026) : le front

Vérifié dans le navigateur en local (compte de Siisko, sans aucun clic qui écrit) : accueil,
Taverne, Classements, Apparence, Mes demandes, registre, Veille, statistiques, sans erreur.

| Point | Avant | Après |
|---|---|---|
| Paquet JS principal | 1,08 Mo | 523 Ko (190 Ko compressé) |
| Affichage au démarrage | après la sonde du pack Dofus (jusqu'à 1,5 s) | tout de suite |
| `/user/profile` | au démarrage (×2), à chaque page de gestion, avant la fiche d'un membre | une fois toutes les 30 s au plus |
| Classements, premier affichage | 2 appels | 1 appel ; une période déjà vue s'affiche tout de suite |
| Apparence, onglet Ornements | toutes les images d'un coup | à l'approche de l'écran (9 → 37 sur 56 au fil du défilement) |
| Mes demandes, après un clic | le bouton attend la relecture de toute la liste | la ligne part dès la réponse ; relecture en fond |
| Transitions | 300 ms sur tous les éléments | 150 ms sur liens, boutons, onglets et champs ; rien sous `prefers-reduced-motion` |

- Après un déploiement, un onglet resté ouvert recharge la page une fois (morceau introuvable) au
  lieu de laisser le clic sans effet (`router.onError`, `vite:preloadError`).
- La carte Taverne de l'accueil partage l'état du jour avec la Taverne.
- Laissé tel quel, après mesure : la fiche d'un membre hors du registre charge `/characters/`
  (2 à 3 requêtes, 0,2 s sur la base de dev) ; un point d'accès dédié n'apporterait presque rien.
  Ce qui la ralentissait, c'était la relecture du profil avant chaque chargement.
- L'Apparence n'est pas gardée d'une page à l'autre : une partie peut débloquer une récompense, la
  page la relit donc à chaque visite (un appel).
- Reste pour l'étape 6 : chaque appel à l'API part vers un autre domaine et paie une requête
  `OPTIONS` préalable (visible sur chaque changement de classement).

## 10. Étape 6 faite (15 déc. 2026) : l'API sur le domaine du site

- nginx (`frontend/nginx/conf.d/front.conf`) relaie `erebor-dofus.fr/api/…` directement à
  PHP-FPM, avec `SCRIPT_NAME=/api/index.php` : Symfony prend `/api` pour préfixe et route la suite
  comme sur `api.erebor-dofus.fr`. Rien à changer dans la passerelle : les deux domaines arrivent
  déjà sur le même nginx.
- Le build du front appelle `/api` (`VITE_API_BASE`, par défaut `/api` dans
  `frontend/docker/Dockerfile.prod` ; vide pour revenir à l'ancien domaine). La variable GitHub
  `VITE_API_URL` ne change pas.
- La connexion Discord part toujours d'`api.erebor-dofus.fr` (`VITE_AUTH_URL`) : son cookie d'état
  est posé sur le domaine où Discord renvoie (`DISCORD_REDIRECT_URI`). La liaison depuis le profil
  reçoit déjà son adresse du serveur.
- `api.erebor-dofus.fr` reste en place (Discord, liens déjà envoyés, onglets restés ouverts).

Testé avec l'image de prod construite en local et la conf nginx du dépôt : sous `/api` et sur
`api.erebor-dofus.fr`, mêmes réponses (401 sans jeton, « Invalid JWT Token » avec un faux jeton,
405 sur une mauvaise méthode, 404 sur une route inconnue, corps JSON transmis), et plus aucun
en-tête CORS sous `/api`. Le paquet construit avec `VITE_API_URL=/api` n'appelle plus que `/api`,
sauf le bouton Discord.

Gain attendu en prod : la requête `OPTIONS` avant chaque appel qui porte le jeton (soit la moitié
des allers-retours, chacun à 0,3 s ou plus d'après les mesures de Cloudflare du § 1) et la seconde
connexion TLS.
