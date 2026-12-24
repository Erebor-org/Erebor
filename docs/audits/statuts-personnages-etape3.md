# Lot 16, étape 3 : les portes, le menu, « Voir le site » et les réglages

24 décembre 2026, branche `feature/statuts-personnages`. Dernière étape du lot.

## Ce qui change

- **« Les portes »** (`/portes`), premier outil du menu, pour les enrôleurs et la table ronde, avec le nombre de demandes :
  - **Demandes à vérifier** : la fiche du registre d'un côté, le compte Discord de l'autre, « Valider » ou « Refuser ». Un pseudo en double demande de choisir la fiche. Un personnage sur la blacklist ne peut qu'être refusé.
  - **Reliés ces 30 derniers jours**, tout seuls ou par quelqu'un, avec « Délier » pour la table ronde.
  - **Voyageurs qui cherchent une guilde** : « Recruter » ou « Voir la fiche ».
  - **Amis de la Montagne**, avec leur période en guilde.
- **Recruter un voyageur** garde le même personnage et le même compte. L'enrôleur coche d'abord que c'est la bonne personne.
- **« Inscrire un membre »** reconnaît le pseudo d'un voyageur : « Oui, le recruter » ou « Ce n'est pas lui ». Dans le second cas, une fiche est créée et le voyageur est invité à changer de pseudo.
- **Le menu selon le statut** : un ami ou un voyageur a l'accueil court, « Construis ton équipe » (sans « Dans la guilde »), la roue des nombres et son profil. Pas de cloche, et la plaque de statut remplace le rang.
- **« Mon profil » d'un ami ou d'un voyageur** : son personnage à modifier, son mot de passe, son Discord. La fiche du registre d'un ancien membre se lit, sans se modifier.
- **« Voir le site »** sur la page d'attente, seulement si le site est ouvert aux voyageurs.
- **Utilisateurs** : le statut de chaque compte, un statut choisi par un Meneur (Ami, Voyageur ou automatique), et les deux réglages « Ouvrir aux amis » et « Ouvrir aux voyageurs », **coupés**.

## Choix à connaître

- Valider ou refuser n'envoie **aucun message Discord** : la personne le voit sur le site, dans la minute.
- Un compte d'enrôleur, de table ronde ou de Meneur ne se délie pas depuis `/portes` : un Meneur le fait dans Utilisateurs.
- Forcer un statut ne retire jamais l'accès d'un membre actif : le choix n'est donc proposé que pour les autres comptes.
- Recruté, un voyageur garde ses points d'avant, mais ils ne comptent pas dans les classements de la guilde.
- Les phrases évitent « recruté » ou « recrutée » : le site ne connaît pas toujours le genre.

## Vérifications

- **PHPUnit** : 906 tests, 2 échecs connus. `RewardTest::testOmegaAndRankTitles` échoue déjà sur `main`. `DiscordAuthTest::testRateLimit` échoue quand les suites tournent en parallèle et passe seul.
- **Vitest** : 570 tests, dont les adresses ouvertes à un voyageur, la page des portes, l'inscription et Utilisateurs. Construction de production sans erreur.
- **À l'écran**, en 1440 et 375 px, **avec une API simulée** : la base de dev n'a pas la migration de l'étape 1.
- **Pas essayé** : une vraie connexion Discord avec les deux rôles, ni le parcours complet sur une vraie base.
