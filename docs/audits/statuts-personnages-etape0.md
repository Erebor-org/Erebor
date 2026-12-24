# Lot 16, étape 0 : audit et plan (statuts et personnages)

24 décembre 2026, branche `feature/statuts-personnages`, depuis `main` efe3e2e. Aucun code écrit. Spec : `docs/specs/16-statuts-personnages.md`.

## 1. Ce qui bloque : le correctif des accès n'est pas dans le dépôt

La spec s'appuie sur `App\Security\MemberAccess`, sur « la règle du correctif » pour les rôles de gestion et sur la page V8. Après `git fetch`, rien de tout cela n'existe, dans aucune branche locale ou distante. Seul un test s'appelle `MemberAccessTest` (7 décembre).

Aujourd'hui, `User::getRoles()` ajoute toujours `ROLE_USER`. **Un compte sans personnage, ou dont le personnage est archivé, lit donc encore le registre, l'annuaire, la Taverne et les événements.** De plus, `POST /register` accepte un compte sans personnage.

## 2. Les lectures de `characters`

109 lignes SQL dans `backend/src` (28 fichiers ou dossiers), 9 lectures dans `backend/n8n/`, et une quarantaine d'accès par l'ORM.

| Portée | Où | Avec un personnage extérieur |
|---|---|---|
| **La guilde seule** (la grande majorité) | `Dashboard/*` (36), `GhostBoard` (8), `RegistreToolsController`, `ChronicleQueries`, `Wheel/*`, `Entraide/*`, classements, rareté, récap et tirages de la Taverne, `AdminEventController`, `TeamView`, les deux requêtes n8n ; ORM : liste des membres, recruteurs, leads, rangs de fonction, avertissements, Veille, archivage par le log | Ne doit jamais apparaître |
| **Tous les personnages** | `PseudoRegistry` (2), le choix du personnage dans Utilisateurs, « Les portes » (à créer) | Doit être vu, avec son `circle` |
| **Un personnage précis** | Par l'ORM : `UserPayload`, `MemberProfileService`, `DisplayNames`, `DiscordAccounts`, `PasswordResets`, `EventMembers`. En SQL : `AppearanceService`, `RewardRules`, `SeniorityRanks`, `SeasonService`, `EventPeople`, `HomeDashboardQueries` (« moi ») | Le sien seulement, et en acceptant un rang et une date vides |

Trois pièges que le filtre seul ne couvre pas :

- **Le journal.** `GuildEventListener` écrit un événement au renommage ou au changement de classe. Les requêtes de la Gazette font un `LEFT JOIN characters` : la ligne resterait, sans nom, et compterait. Le journal doit ignorer les extérieurs, sauf au recrutement.
- **Les valeurs vides.** 46 appels supposent un rang ou une date (`getRank()->…`, `getRecruitedAt()->…`), dont `UserPayload`, donc la connexion elle-même.
- **Les gestionnaires et les comptes.** Le compteur « Utilisateurs » et la Veille partent de `user`, pas de `characters`. Les votants de la Veille sont filtrés par rôle : pas de fuite.

## 3. Colonne filtrée ou vue : je recommande la vue

La table devient `all_characters`. `characters` devient une vue limitée à `circle = 'GUILDE'`.

**Essai réel** : base jetable, table renommée, vue créée, puis toute la suite PHPUnit avec le code actuel, sans une ligne modifiée. L'entité Doctrine pointait vers la vue.

- 833 tests, 10 en échec. **9 viennent d'une seule requête**, `GhostBoard::registry()` : `GROUP BY c.id, r.id` s'appuie sur la clé primaire, qu'une vue n'a pas. Il suffit d'ajouter les colonnes au `GROUP BY`.
- Le 10e, `RewardTest::testOmegaAndRankTitles`, échoue aussi sur le schéma normal de `main` : il n'est pas lié à ce lot.
- La vue accepte les `INSERT` et les `UPDATE`.

| | Colonne filtrée | Vue limitée à la guilde |
|---|---|---|
| Lecture oubliée | **Fuite** | Fermée |
| SQL à toucher | 109 lignes et n8n | 1 requête, plus celles à ouvrir exprès |
| n8n | À recoller à la main dans n8n | Rien à faire |
| Pendant le déploiement | L'ancien code lit tout | L'ancien code continue sur la vue (sauf la page de la Veille, en erreur quelques minutes) |
| Doctrine | Simple | L'entité vise `all_characters`, avec un filtre Doctrine actif par défaut |
| Migrations | Simples | La vue fige ses colonnes : la recréer quand la table change |

**Avec la vue, l'ORM reste à fermer.** Un filtre Doctrine `circle = 'GUILDE'` est actif par défaut. Un seul service, `App\Member\AllCharacters`, le lève pour les lectures « tous » et « un précis ». Point non essayé : une relation vers un personnage filtré lève une erreur au chargement. Ce sera le premier test de l'étape 1.

`make test-db` crée le schéma depuis les entités : il faudra y ajouter la vue, depuis le même fichier SQL que la migration.

## 4. Les pseudos en double

La base de dev contient **10 pseudos portés par deux personnages, dont 9 par deux membres actifs**, et 3 pseudos portés à la fois par un personnage et une mule. La production n'est pas vérifiée. Un index unique sur toute la table échouerait, et « Ce n'est pas lui » (§ 6) crée volontairement un doublon provisoire.

Proposition : le contrôle reste dans `PseudoRegistry`, pour tous. L'index unique en base ne porte que sur les extérieurs de Tylezia. La migration écrit le nombre de doublons sans rien corriger.

## 5. Les comptes sans personnage actif

Je n'ai pas accès à la production. En dev : 11 comptes, 9 actifs, 2 sans personnage (sans Discord), aucun orphelin, aucun archivé. À lancer en production, par exemple dans n8n :

```sql
SELECT count(*) AS comptes,
       count(*) FILTER (WHERE u.character_id IS NULL) AS sans_personnage,
       count(*) FILTER (WHERE u.character_id IS NOT NULL AND c.id IS NULL) AS orphelins,
       count(*) FILTER (WHERE c.is_archived) AS archives,
       count(*) FILTER (WHERE u.roles::text ~ 'ADMIN|OWNERS|DAMS|ANIMATEUR' AND (c.id IS NULL OR c.is_archived)) AS gestion_sans_personnage
FROM "user" u LEFT JOIN characters c ON c.id = u.character_id;
```

## 6. Les routes

264 routes de l'application, **aucune sans règle d'`access_control`**. Trois points à fermer :

- il n'y a pas de règle finale : une route ajoutée sans règle serait publique (seul `^/api` a un défaut) ;
- `^/register` et `^/login` sont hors du pare-feu et sans fin de motif : toute adresse qui commence ainsi est publique ;
- la CI ne lance pas PHPUnit : le témoin et la matrice ne protègent que si on lance `make test`.

## 7. Le plan

### Étape 1 : le modèle et les droits

**1a. Les tests d'abord, en échec.** `GuildWitnessTest` : « Témoin » en base, puis chaque route `GET`, chaque commande planifiée, chaque notifieur et les deux SQL n8n. `AccessMatrixTest` : toutes les routes du routeur, quatre statuts et les rôles de gestion ; une route absente de la matrice échoue.

**1b. Migration** (rejouable, sans perte) :

- `characters` → `all_characters`, plus `circle`, `server`, `seeks_guild` ;
- **un ajout à la spec** : `joined_guild_at`, l'instant du recrutement d'un voyageur. Sans lui, impossible d'exclure la Renommée d'avant, car `recruited_at` est une date saisie ;
- `rank_id`, `recruited_at`, `ankama_pseudo` facultatifs, contrainte `CHECK` du § 2, index du § 4, puis la vue ;
- `user` : `discord_is_member`, `discord_is_friend`, `discord_roles_checked_at`, `forced_status` ;
- `membership_request` : compte, personnage visé, type, état, auteur de la décision, dates ;
- compteurs avant et après (membres, archivés, mules, rangs) dans le journal, et **annulation si l'un change**.

**1c. Les lectures** : `GhostBoard`, le filtre Doctrine, `AllCharacters`, le journal, les valeurs vides, jusqu'à ce que le témoin passe.

**1d. Statut et droits** : `MemberStatus`, `MemberAccess`, rôles, deux réglages coupés, règle finale `^/` refusée. `getRoles()` renvoie `ROLE_VOYAGEUR` tant que le statut n'est pas calculé (fermé par défaut). Le statut est recalculé à chaque requête, donc l'archivage agit tout de suite. Coût : une petite requête par appel. Environ 90 des 130 comptes créés dans les tests n'ont pas de personnage : `makeUser` devra leur en donner un.

→ Arrêt, avec les compteurs de dev.

### Étape 2 : entrer

- **2a.** `KnpuDiscordGateway` lit `roles` et ne garde que deux booléens. Ticket à 30 minutes. Réglages `DISCORD_ROLE_MEMBER_ID` et `DISCORD_ROLE_FRIEND_ID` dans `deploy.yml`, `values.prod.yaml` et `docs/discord-oauth.md`.
- **2b.** `POST /entree/recherche`, `/entree/relier`, `/entree/personnage` : avec un ticket Discord **ou** un compte déjà connecté sans personnage. Limite de 10 par minute et par adresse, blacklist.
- **2c.** Écrans V1 et V8 : `EntryChoice`, `EntrySearch`, `CharacterForm`, `CharacterPreview`, `EntryPending`. `ClassPicker` et `SegmentedChoice` sont réutilisés.
- **2d.** Suppression de `GET /register/characters` et de ses deux usages (`RegisterPage`, `DiscordLoginView`). `CharacterChoice.vue` disparaît avec eux.

### Étape 3 : la fiche, le menu, les portes

- **3a.** `StatusPlate.vue`, `memberStatus.js`, les trois fiches et leurs droits de lecture.
- **3b.** `navFor()` par statut, l'accueil court, « Construis ton équipe » sans « Dans la guilde ».
- **3c.** `/portes` : trois onglets, compteur dans `/registre/outils`, valider, refuser, délier.
- **3d.** Recruter sur la même ligne, et la proposition dans « Ajouter un membre ».
- **3e.** Statut et forçage dans Utilisateurs, avec les deux réglages.
- **3f.** Tests, roadmap, docs, résumé de PR, captures à 1440 et 375 px. → Arrêt, puis PR.

## 8. Questions

1. **Le correctif** : il passe d'abord, dans sa propre PR (recommandé, car la faille du § 1 est ouverte aujourd'hui), ou je l'intègre à l'étape 1 ?
2. **Les identifiants Discord** des rôles « membre » et des anciens (« Invité »).
3. **La vue** du § 3 : d'accord ?
4. **La recherche de pseudo** : la spec veut la même réponse pour « sans résultat » et « refusée », mais aussi un refus propre à « déjà relié », et la maquette montre « Pas de trace de toi ». Je propose un seul message pour introuvable, déjà relié et blacklist : « Aucune fiche libre à ce nom. Si c'est la tienne, écris à la table ronde. » Pour un ancien, le bouton « Créer mon personnage » reste dessous.
5. **Réglages coupés** : l'entrée reste-t-elle ouverte ? Je propose que oui : on peut choisir, demander et créer son personnage, puis on arrive sur la page V8. « Les portes » se remplissent donc avant l'ouverture.

### Réponses de Damien (24 décembre 2026)

1. Le correctif passe d'abord : fait, PR 87, fusionnée.
2. Rôle « membre » : `821442521334939678`. Rôle « Invité » (anciens) : `821457248969556029`.
3. La vue : d'accord.
4. Un seul message neutre pour la recherche de pseudo : d'accord.
5. L'entrée reste ouverte quand les réglages sont coupés : d'accord.

## 9. Choix que je prends, sauf avis contraire

- Une personne en attente de vérification n'a pas de personnage. Refusée, elle peut en créer un.
- Un voyageur reconnu ensuite comme membre ou ancien est relié à sa fiche `GUILDE`. Son personnage extérieur est gardé, sans compte, et son pseudo ne bloque plus personne.
- « Délier » et le statut forcé sont écrits au journal. Délier est ouvert à la table ronde (`ROLE_SUPER_ADMIN`), forcer aux Meneurs.
- La création d'un voyageur n'envoie aucun message Discord, même « Nouveau compte ».
- Les menus « La guilde ▾ » et « Ajouter un membre » de la maquette V4 n'existent pas dans le menu actuel : je n'ajoute que « Les portes ».
