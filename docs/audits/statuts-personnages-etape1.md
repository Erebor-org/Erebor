# Lot 16, étape 1 : le modèle et les droits

24 décembre 2026, branche `feature/statuts-personnages`. Aucun écran ne change.

## Ce qui est en place

- **Table et vue** : `characters` devient `all_characters` ; `characters` est une vue limitée à la guilde. Le SQL existant et les deux requêtes n8n n'ont pas bougé, sauf le `GROUP BY` de `GhostBoard::registry()`.
- **Doctrine** : le filtre `guild_only` fait la même chose pour l'ORM. Seul `App\Member\AllCharacters` le lève. `PseudoRegistry` lit `all_characters` en SQL, exprès : un pseudo n'existe qu'une fois sur Tylezia.
- **Contraintes en base** : un membre a toujours un rang, une date et un pseudo Ankama ; un extérieur n'a ni rang, ni date, ni enrôleur.
- **Recruter** : `Characters::joinGuild()` fait entrer la même ligne dans la guilde. Il n'y a pas de chemin inverse.
- **Statut** : `MemberAccess` calcule Membre, Ami ou Voyageur à chaque requête. `ROLE_USER` veut dire « membre » et n'est plus donné d'office.
- **Réglages** : `access.open_to_friends` et `access.open_to_travelers`, coupés. Leur bouton arrive à l'étape 3.
- **Routes** : une route sans règle est refusée à tout le monde. `tests/Access/access-matrix.txt` liste le droit de chaque route.
- **Demandes à vérifier** : la table `membership_request` existe, rien ne l'écrit encore.

## Les preuves

- **Le témoin** (`GuildWitnessTest`) : toute l'API est lue avant et après l'arrivée d'un voyageur au compte bien rempli. Les réponses sont identiques, sauf le compteur des comptes à côté de la page Utilisateurs. Recruté, il apparaît : le test sait donc voir une fuite. Les commandes planifiées, leurs messages Discord et les requêtes n8n sont vérifiés aussi.
- **La matrice** (`AccessMatrixTest`) : un visiteur, un voyageur et un ami essaient toutes les routes, réglages allumés. Un voyageur ou un ami n'atteint que son propre compte.
- **La migration**, jouée sur une copie locale des personnages de dev : 170 actifs, 52 archivés, 89 mules et les mêmes rangs, avant et après. Retour arrière et reprise essayés. 10 pseudos en double, laissés tels quels.

## Choix à connaître

- **Forcer un statut ne ferme jamais la porte à un membre actif** : cela départage seulement Ami et Voyageur.
- **Le rôle Discord « membre » ne donne pas accès à lui seul** : il faut une fiche dans la guilde.
- **Un extérieur archivé ne bloque plus son pseudo.**

## Avant de lancer cette branche en local

La base de dev n'a pas la migration : sans elle, le backend de cette branche répond en erreur. `make migrate-local` l'applique. Le code de `main` continue ensuite de marcher sur la vue, sauf le registre de la Veille (`GROUP BY`), corrigé ici.

Pendant le déploiement en production, l'ancien code tourne quelques instants sur la vue : même limite, le temps que le nouveau pod démarre.

## Limite connue

La CI ne lance pas PHPUnit : le témoin et la matrice ne protègent que si l'on lance `make test`.
