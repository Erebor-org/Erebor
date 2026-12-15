# Ornement de rang par défaut (PR `feature/ornement-de-rang`)

Branche partie de `feature/roues` (PR #78), qui a ajouté un ornement par rang d'ancienneté. Spec : `docs/specs/10-mini-jeux.md`, § 6 « Où s'affiche l'apparence ». Captures : `docs/design/captures/ornement-de-rang/`.

## Ce qui change

- **Le titre et l'ornement du rang par défaut** : sans titre ni ornement équipé, chaque carte (`AppearanceService::cards`) montre ceux de la récompense RANG_* du rang d'ancienneté, accordés au féminin si besoin. Partout où l'apparence s'affiche : onglet Taverne de la fiche, profil, classements, podium et champions. Chacun n'est remplacé que par un titre ou un ornement choisi par le membre.
  - La carte dit d'où ils viennent (`titleFromRank`, `ornamentFromRank`) et donne `rankCode`.
  - Un titre ou un ornement équipé mais plus obtenu laisse revenir celui du rang.
  - Les classements masqués (« Un membre d'Erebor ») restent sans titre ni ornement.
- **Les rangs atteints sont débloqués sans avoir joué** : le catalogue (`GET /rewards`), la progression et la fiche les comptent comme obtenus (sans date), et `PUT /me/appearance` les accepte. Avant, les récompenses RANG_* n'étaient données qu'aux joueurs de la Taverne, au minuit de leurs parties.
- **Équiper son rang actuel n'enregistre rien** : le membre suit son rang et change d'ornement à la promotion. Un rang passé (Néophyte pour un Gardien) peut, lui, être choisi.
- **La page Apparence** : la prévisualisation montre le titre et l'ornement portés, avec « celui de ton rang » ; « Retirer » devient « Remettre celui du rang » ; la tuile du rang est marquée « Équipé ». La liste s'ouvre sur le filtre **Obtenus** au lieu de « Tout ».
- **Un service commun** `SeniorityRanks` (rang d'ancienneté, codes RANG_* atteints, titre et ornement), utilisé par les cartes, le catalogue et la roue (`WheelMembers` lui délègue). La roue ne change pas : elle reçoit toujours l'équipé à part du rang (`rankLook`) et garde sa ligne « on montre ceux de son rang ».

## Tests

- PHPUnit : `AppearanceApiTest::testCardsShowTheSeniorityRankUntilTheMemberChoosesOtherwise` (nouveau), `testEquipOnlyWhatIsOwnedAndSkinsOfTheMainClass` mis à jour, `WheelApiTest` (nombre de requêtes inchangé : la roue passe ses rangs aux cartes). Suite complète : 601 tests au vert.
- Vitest : `appearanceView.test.js` (nouveau) : rang par défaut, « Obtenus » à l'ouverture, choix puis retour au rang. Suite complète : 275 tests au vert.
- Vérifié à l'écran (navigateur intégré, base de dev) : page Apparence et podium des classements.

## Ce qui reste ouvert

- Il n'y a plus d'état « aucun titre » ni « aucun ornement » : sans choix, c'est celui du rang. À rediscuter si un membre veut une plaque nue.
- Les rangs de la table ronde (Conseiller, Main du roi…) n'ont pas de récompense : ces membres portent celle de leur rang d'ancienneté.
- `cards()` lit la table des rangs à chaque appel (une petite requête de plus sur les classements, le podium et la fiche).

## À configurer

- Rien. Pas de migration : la règle se calcule à la lecture.
