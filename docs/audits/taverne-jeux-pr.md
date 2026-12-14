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

1. **Release du pack** avec la liste blanche étendue (icônes des sorts et des objets, illustrations de classe) : `frontend/src/data/dofus-assets.json`, voir `tools/dofus-assets/README.md`. En dev, relancer `fetch.sh` puis **redémarrer les conteneurs backend et frontend** (sinon Vite répond aux nouveaux fichiers par la page HTML).
2. Migration : `php bin/console doctrine:migrations:migrate` (jamais `doctrine:schema:update --force` : des tables non mappées contiennent des données).
3. Synchro : `php bin/console app:dofusdb:sync`, pour les PA, éléments et rangs des sorts et les types d'objets.
4. Toujours en attente de la 10a : le salon #taverne, le flux n8n `taverne`, le rôle @Joueurs et `DISCORD_TAVERNE_ROLE_ID` (`docs/discord-taverne.md`).

## Ce qui reste ouvert

- La silhouette de Fragment Expert est noire sur un fond sombre : lisible, mais peu contrastée.
- La plupart des maillons de la Chaîne n'ont qu'une ressource commune : le jeu demande de connaître les recettes. On pourra privilégier les maillons à plusieurs ressources si c'est trop dur à l'usage.
- Panoplie montre le nom de la panoplie dès le départ (maquette et texte du jeu), et non le « nom barré » de l'ancienne version de la spec.
- La page des classements « Libre » n'a pas été vue dans le navigateur (scellée pendant une partie Erebordle de dev) ; l'API est couverte par les tests.
- 10c (duels) et 10d (skins animés) suivent.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
