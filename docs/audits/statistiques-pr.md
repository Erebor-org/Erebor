# PR : Statistiques, le recensement d'Erebor et le tableau du recrutement

Branche `feature/statistiques` → `main`. Titre proposé : « Statistiques : le recensement d'Erebor et le tableau du recrutement ».

Lot 2.8 (Statistiques) et partie « dashboard recruteur » du lot 2.6. Spec : `docs/specs/07-statistiques.md`, audit et décisions : `docs/audits/statistiques-etape0.md`.

## Ce qui a changé

**API `GET /statistics` (étape 1)**
- Requêtes SQL agrégées au lieu du chargement des entités. Les résultats sont identiques, vérifiés sur 160 personnages aléatoires et 6 cas.
- Les filtres `roleId` et `recruiterId` se combinent. L'ancien appel `?filter=byRole|byRecruiter` répond comme avant.
- Nouvelles clés : `medianSeniorityDays`, `records` (doyen, dernière recrue, plus grande équipe) et `flows` (arrivées et départs sur 12 mois, départs suivis depuis le journal). S'ajoutent `activeMembersTotal` et `recruitmentAccess`.
- Tests PHPUnit : `StatisticsQueriesTest` et `StatisticsControllerTest`.

**Page `/statistiques`, « Le recensement d'Erebor » (étape 2)**
- Filtres combinés (rang, recruteur, période d'arrivée) avec puces.
- Blocs : chiffres clés, paliers d'ancienneté cliquables et rangs de fonction, figures de la guilde, les 20 classes, arrivées et départs, taille des équipes, recruteurs.
- Composants de graphique partagés dans `components/charts` : chaque graphique a une bulle au survol et au clavier, et une vue tableau.
- Les couleurs de graphique de la spec sont en tokens.

**Page `/recrutement`, « Le tableau du recrutement » (étape 3)**
- Restylée bloc par bloc, avec les mêmes données.
- Podium, carte de chaleur en contraste AA, tableaux en cartes sur mobile.
- « Réglages ▾ » des Meneurs repliable.
- **Mode TV supprimé**, décision du 10 décembre 2026.
- En périmètre restreint, aucun nom d'un autre recruteur n'apparaît : nouveau test serveur `testRestrictedScopeNeverSendsAnotherRecruiterName`.

**Droits** : inchangés. `RecruitmentAccess` reste seul juge, et le serveur filtre tout.

## Captures

Elles sont faites avec des données de test injectées dans le navigateur, car la base de dev n'était pas joignable. Aucune de ces données n'est dans le code.
- `docs/design/captures/statistiques-etape2/` : recensement à 1440 et 375 px.
- `docs/design/captures/statistiques-etape3/` : recrutement Meneur à 1440 et 375 px, Enrôleur restreint à 1440 px.

## Ce qui reste ouvert

- Les deux pages restent à vérifier avec les vraies données de la guilde.
- Roadmap : « 2.6 Tableau de bord de la direction » et « 2.8b Roues » restent ouverts.
- Le motif de veille n'est pas renvoyé par `GET /recruitment/dashboard`, donc seul le dernier avertissement est affiché.
- La carte de chaleur a deux paliers (sous et à partir de 50 %) pour garder le texte lisible. À valider visuellement.

## À configurer

Rien : pas de migration, pas de variable d'environnement, pas de nouveau réglage.

## Tests

- PHPUnit : 350 tests, tous verts.
- Vitest : 120 tests, tous verts.
- ESLint et `vite build` : OK.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
