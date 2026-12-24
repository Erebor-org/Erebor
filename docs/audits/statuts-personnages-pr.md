# Lot 16 : les statuts et un personnage pour tous (PR `feature/statuts-personnages`)

Spec : `docs/specs/16-statuts-personnages.md`. Bilans : `statuts-personnages-etape1.md`, `-etape2.md` et `-etape3.md`.

Le site connaît maintenant trois statuts : **Membre**, **Ami de la Montagne** (ancien membre) et **Voyageur**. Chacun a un personnage. Rien de la guilde ne s'ouvre aux deux derniers, et le site leur reste fermé tant qu'un Meneur ne l'ouvre pas.

## Ce qui change

- **Données** : la table `characters` devient `all_characters`. Une vue `characters` et un filtre Doctrine ne montrent que la guilde : les pages, les statistiques et les requêtes n8n existantes lisent la même chose qu'avant.
- **Droits** : le statut est calculé à chaque requête. `ROLE_USER` veut dire « membre ». Une route sans règle est refusée.
- **Entrer sur le site** : « Qui frappe à la porte ? » remplace la liste publique des membres sans compte. Avec le rôle Discord « membre », la fiche est reliée tout de suite ; sinon, un enrôleur vérifie.
- **`/portes`** : demandes à vérifier, comptes reliés récemment, voyageurs qui cherchent une guilde, amis.
- **Recruter un voyageur** garde son personnage et son compte. « Inscrire un membre » le propose aussi.
- **Amis et voyageurs**, une fois le site ouvert : accueil court, leur fiche, leur compte, « Construis ton équipe » sans « Dans la guilde », roue des nombres.
- **Utilisateurs** : statut, statut choisi, et les deux réglages d'ouverture.

## Ce qu'il faut configurer

- **Migration** `Version20261224120000`, lancée par le déploiement. Elle renomme la table et crée la vue, sans supprimer de donnée.
- **Rôles Discord** : `DISCORD_ROLE_MEMBER_ID` et `DISCORD_ROLE_FRIEND_ID` sont déjà dans `ops/helm/values.prod.yaml`.
- **Les deux réglages d'ouverture** restent coupés jusqu'aux lots 17 et 18 (page Utilisateurs, Meneurs).

## Ce qui reste ouvert

- L'identifiant du compte créé par Discord est tiré du pseudo (« Brindille », puis « Brindille2 ») : à confirmer.
- À essayer après la mise en ligne : une connexion Discord avec le rôle « membre », une avec « Invité », une sans rôle.
- 10 pseudos en double dans la base de dev : ils ne sont jamais reliés d'office, l'enrôleur choisit la fiche.
- La CI ne lance pas PHPUnit : le test témoin et la matrice des droits demandent `make test`.

## Vérifications

PHPUnit : 906 tests, 2 échecs connus (`RewardTest::testOmegaAndRankTitles`, déjà en échec sur `main` ; `DiscordAuthTest::testRateLimit`, qui passe seul). Vitest : 570 tests. Écrans relus en 1440 et 375 px avec une API simulée.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
