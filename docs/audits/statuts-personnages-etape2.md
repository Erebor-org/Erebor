# Lot 16, étape 2 : entrer sur le site

24 décembre 2026, branche `feature/statuts-personnages`.

## Ce qui change

- **« Qui frappe à la porte ? »** remplace la liste des membres sans compte, après une connexion par un Discord inconnu. Trois chemins : « Je suis dans la guilde », « J'ai quitté la guilde », « Je découvre le site ». `GET /register/characters` est supprimé.
- **Rôles Discord** : le site lit « membre » et « Invité » à chaque connexion et ne garde que deux réponses par oui ou non.
- **Retrouver sa fiche** : on tape son pseudo exact. Avec le bon rôle Discord, la fiche est reliée tout de suite. Sinon, une demande part, avec un seul message dans le salon recrutement.
- **Créer son personnage** : pseudo, serveur, classe, apparence, niveau, « Je cherche une guilde », avec la fiche en direct. Aucun message Discord.
- **L'inscription par mot de passe** reste, pour « Je suis dans la guilde » seulement, et passe toujours par un enrôleur.
- **`/sans-membre`** sert aussi à un compte déjà connecté : choisir son chemin, attendre la réponse, ou voir son personnage tant que le site n'est pas ouvert aux extérieurs.

## Les règles, côté serveur (`App\Member\EntryService`)

| Situation | Réponse |
|---|---|
| Pseudo introuvable, déjà relié, ou sur la blacklist | un seul message, le même pour les trois |
| Pseudo en double dans le registre | jamais relié d'office : un enrôleur vérifie |
| Discord en panne ou rôle non configuré | un enrôleur vérifie |
| Pseudo déjà pris sur Tylezia, à la création | « est dans le registre », avec « C'est moi » ou « Changer de pseudo » |
| Blacklist (pseudo ou pseudo Ankama), à la création | refus sans raison, message dans le salon de la blacklist |
| Demande en attente | ni seconde demande, ni personnage ; une fois refusée, tout est de nouveau possible |
| Voyageur reconnu ensuite comme membre | relié à sa fiche ; son personnage de voyageur est gardé, archivé, sans compte |

Limite : 10 essais par minute et par adresse IP, partagés par les trois routes et l'inscription. Le ticket Discord dure 30 minutes et ne sert qu'une fois.

## Choix à confirmer

- **L'identifiant du compte est tiré du pseudo** (« Brindille », puis « Brindille2 » s'il est pris). La maquette ne le demande plus.
- **« Pseudo déjà pris » confirme qu'un pseudo existe** : la spec le demande, et la limite de débit freine ceux qui voudraient parcourir le registre.
- **Un visiteur déjà connecté** qui revient avec un Discord inconnu arrive directement sur « Relier Discord à ton compte ».

## Ce qui attend l'étape 3

- Les demandes s'enregistrent, mais **personne ne peut encore les accepter** : la page `/portes` arrive à l'étape 3. Ne pas fusionner la branche avant.
- Le lien du message Discord mène à la fiche, en attendant `/portes`.
- Les deux réglages d'ouverture restent coupés : un ami ou un voyageur voit seulement `/sans-membre`.

## Vérifications

- PHPUnit : tous les chemins (`EntryTest`), la lecture des rôles (`KnpuDiscordGatewayTest`), le témoin et la matrice des droits. Reste `RewardTest::testOmegaAndRankTitles`, déjà en échec sur `main`. `DiscordAuthTest::testRateLimit` échoue quand les suites tournent en parallèle et passe seul.
- Vitest : 550 tests, dont les écrans de l'entrée.
- À l'écran, en 1440 et 375 px, **avec une API simulée** : la base de dev n'a pas la migration de l'étape 1.
- **Pas essayé** : une vraie connexion Discord avec les deux rôles.
