# PR : la Taverne, 10b : les cinq autres jeux et le mode libre de tous

Branche `feature/taverne-jeux` → `main`, partie de `feature/taverne-socle` (10a), qui n'est pas encore fusionnée : **fusionner la 10a d'abord**, ou ouvrir cette PR sur `feature/taverne-socle`. Titre proposé : « Taverne 10b : Sortdle, Fragment, Panoplie, Chaîne d'artisan, Avis de recherche et mode libre ».

Lot 10 (spec `docs/specs/10-mini-jeux.md`, plan et décisions `docs/audits/taverne-etape0.md`), deuxième des quatre PR.

## Ce qui a changé

**Le socle commun (étape 1)**
- Synchro dofusdb étendue : coût en PA, niveau, rang et éléments des sorts ; types d'objets (`dofus_item_type`). Migration `Version20261215090000`.
- Une norme pour les 7 jeux (décision du 14 décembre, « le même nombre d'essais partout ») : **15 essais ratés** au plus, indices gratuits après **4, 8 et 12 essais ratés**, barème 50 − 5 par essai raté, 10 au minimum. Seuls les essais **ratés** comptent : une pièce de Panoplie juste, un maillon fermé ou un sort du bonus ne coûtent rien.
- Parties en plusieurs étapes (Sortdle, Panoplie, Chaîne d'artisan) : chaque essai garde son étape et dit s'il est juste.
- Images préparées par le serveur et servies par jeton (10 minutes, ce membre, cette partie) : floue (Sortdle), déformée (Sortdle Expert), découpée (Fragment), silhouette. Jamais le nom du fichier ni l'image d'origine. Cache disque versionné.
- `DailyPlay` devient le cadre des 7 jeux : carte « Jouer », plateau, saisie et liste propres à chaque jeu.

**Les cinq jeux du jour (étapes 2 à 5)**
- **Avis de recherche** : une affiche « Recherché » (zone et niveau dès « Jouer », puis famille, butin et silhouette sur l'affiche). **Pas de prime.** Cibles : recherchés et boss qui ont une zone.
- **Fragment** : un morceau d'image (boss de donjon, ou l'illustration du dieu d'une classe), qui s'élargit à chaque essai raté.
- **Sortdle** : l'icône floue d'un sort ; la classe (grille des 20 portraits), puis le nom du sort en 3 essais pour +10. La classe trouvée, la partie est acquise : « Garder mes points » ou minuit la termine gagnée.
- **Panoplie** : le nom d'une panoplie (niveau 100 à 200) et ses emplacements ; chaque pièce juste remplit le sien. Indices : niveau, types des emplacements, premières lettres.
- **Chaîne d'artisan** : quatre objets reliés par trois maillons ; pour chacun, une **ressource commune** aux deux recettes. Chaîne déduite du premier objet tiré, jusqu'au niveau 100 ; forgemagie et élevage exclus. Indices : métiers, quantités, premières lettres. La table des recettes est gardée en cache (`taverne.cache`, `config/packages/cache.yaml`).

**Le mode libre des 7 jeux (étape 6)**
- Difficultés (`FreeRunService::DIFFICULTIES`) : Sortdle **Facile** (les 11 premiers sorts de chaque classe), **Difficile**, **Expert** (icône déformée qui ne se précise jamais) ; Fragment **Normal** et **Expert** (silhouette seule, dernier indice : longueur du nom) ; les autres, Normal.
- Sortdle libre s'arrête à la classe ; dans Panoplie et la Chaîne, chaque pièce ou maillon compte une bonne réponse.
- Records et classements « Libre » par jeu et difficulté ; onglet « Records du mode libre » sur les 7 jeux.
- Bascule « Du jour / Libre · 90 s » en haut de chaque page, liens « Mode libre » sur les cartes et dans la colonne.
- Le récap et l'ouverture #taverne couvrent les 7 jeux (`AVAILABLE_GAMES` retiré).

**Hors Taverne : le tri par défaut de la page Membres** (demande du 14 décembre)
- Le registre trie par défaut sur « Rang : direction, puis ancienneté » : Vieux roi, Main du roi, Conseiller, Enrôleur, Troubadour, puis Légende → Néophyte ; dans un même rang, les plus anciens d'abord (`rankHierarchy`, `utils/registre.js`). Les autres tris restent proposés.

**Droits et triche** : inchangés dans leur principe. Le serveur juge chaque essai, tient le chrono du mode libre et ne renvoie la réponse qu'à la fin de la partie du membre. Les images du plateau sont relues sur la partie gardée, jamais sur le jeton. Aucune adresse dofusdb, aucun ID Discord.

## Tests

- Backend : 560 tests (PHPUnit), dont `SortdleTest`, `PanoplieTest`, `ArtisanTest`, `AvisFragmentTest`, et le mode libre et le récap des nouveaux jeux.
- Front : 177 tests (Vitest), ESLint et build sans erreur.
- Chaque jeu essayé en dev, à 1440 et 375 px ; les parties, la Renommée et les récompenses de test ont été supprimées après coup.

## Captures

`docs/design/captures/taverne-10b/` : la Taverne et ses 7 jeux, Sortdle, Panoplie, Chaîne, Avis et Fragment en mode libre (1440 px) ; Chaîne, Sortdle Expert et la carte de départ de Panoplie (375 px).

## À configurer à la mise en ligne

### Damien (GitHub, Discord, n8n)

1. **Release du pack** : vérifier que la Release `dofus-assets-2026-12-14` existe sur le dépôt, avec le fichier `dofus-assets-2026-12-14.zip` (empreinte dans `frontend/src/data/dofus-assets.json`). C'est le zip de la 10a : la 10b n'y ajoute rien, elle sert seulement plus de dossiers du même pack (icônes des sorts et des objets, illustrations de classe). Sans elle, la CI échoue à l'étape « Fetch the Dofus visuals pack ».
2. **Ordre des fusions** : la 10a (`feature/taverne-socle`) avant cette PR, ou cette PR seule, qui la contient.
3. **Discord et n8n**, en attente depuis la 10a (`docs/discord-taverne.md`) : le salon #taverne, le rôle @Joueurs, son id dans la variable GitHub Actions `DISCORD_TAVERNE_ROLE_ID`, et le flux n8n `https://n8n.neitosden.fr/webhook/taverne`. Sans eux, les jeux marchent ; seuls les messages Discord ne partent pas.

### Hébergement (runner, registre, Kubernetes)

Rien à changer dans Helm : les CronJobs `taverne-minuit`, `taverne-nuit` et `dofusdb-sync` sont activés dans `ops/helm/values.prod.yaml`, les migrations passent dans l'initContainer `db-migrate` (`bin/deploy-migrate.sh`, jamais `doctrine:schema:update --force`), et le catalogue des récompenses est réécrit à chaque déploiement.

- **Runner auto-hébergé** : `curl` et `unzip` sont nécessaires à `tools/dofus-assets/fetch.sh`.
- **Registre** : les images nginx et symfony prennent chacune environ **156 Mo** de plus (près de 20 000 fichiers WebP) ; les pods mettent un peu plus de temps à tirer l'image.
- **Réseau sortant des pods** : `api.dofusdb.fr` (synchro) et `n8n.neitosden.fr` (messages #taverne).
- **Une fois, après le premier déploiement : la synchro dofusdb complète.** `bin/deploy-migrate.sh` ne remplit que des tables vides et ne lit jamais les objets, panoplies et recettes : sans ce passage, **Panoplie et la Chaîne d'artisan n'ont pas de données jusqu'au 1er du mois suivant** (4 h UTC), et si la 10a est déjà en prod, les PA, niveaux et rangs des sorts (Sortdle Facile et ses indices) restent vides.
  ```
  kubectl -n erebor get cronjobs     # nom exact, probablement erebor-dofusdb-sync
  kubectl -n erebor create job --from=cronjob/erebor-dofusdb-sync dofusdb-sync-initial
  ```
  Aucun redémarrage ensuite : un jeu sans énigme est tiré quand un membre l'ouvre, et le cache des recettes suit les données.

### Vérifier après le déploiement

- `https://erebor-dofus.fr/dofus/VERSION` répond `2026-12-14` (et non la page HTML du site : le pack serait absent de l'image).
- Sortdle montre une icône floue, Fragment un morceau d'image : ces images sont faites par PHP (GD avec WebP, déjà dans l'image de prod) et mises en cache dans `var/cache`. Leurs jetons sont signés : ils marchent quel que soit le nombre de pods.
- `kubectl -n erebor get jobs` : un `taverne-minuit` toutes les 5 minutes, un `taverne-nuit` par nuit.

### Le passage d'un jour à l'autre

- Tout est à l'heure de **Paris**, calculée par le code (heure d'été comprise), pas par le fuseau du cluster.
- Les énigmes sont tirées **la veille** : à 00 h 00 pile, le site montre celles du nouveau jour, sans attendre le CronJob.
- `taverne-minuit` (toutes les 5 minutes) : au premier passage du jour, il clôt en « perdue » les parties de la veille restées en cours, tire le lendemain, clôt la saison le 1er du mois, puis envoie le récap et l'ouverture sur #taverne. Chaque étape n'est faite qu'une fois par jour (table `taverne_run`) ; passé 1 h du matin, l'ouverture n'est plus envoyée.
- `taverne-nuit` (2 h 30 UTC, soit 3 h 30 l'hiver et 4 h 30 l'été) : récompenses, rareté, progression de la veille.
- Si les CronJobs ne tournent pas, les jeux s'affichent quand même (tirage à la demande), mais les parties de la veille ne sont pas closes, aucun message ne part et les récompenses attendent.

En dev, après `fetch.sh`, **redémarrer les conteneurs backend et frontend** : sinon Vite répond aux nouveaux fichiers par la page HTML.

## Ce qui reste ouvert

- La silhouette de Fragment Expert est noire sur un fond sombre : lisible, mais peu contrastée.
- La plupart des maillons de la Chaîne n'ont qu'une ressource commune : le jeu demande de connaître les recettes. On pourra privilégier les maillons à plusieurs ressources si c'est trop dur à l'usage.
- Panoplie montre le nom de la panoplie dès le départ (maquette et texte du jeu), et non le « nom barré » de l'ancienne version de la spec.
- La page des classements « Libre » n'a pas été vue dans le navigateur (scellée pendant une partie Erebordle de dev) ; l'API est couverte par les tests.
- 10c (duels) et 10d (skins animés) suivent.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
