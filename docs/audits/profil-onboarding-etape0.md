# Lot 08 : profil, parcours et Discord, étape 0 (audit et plan)

> Branche `feature/profil-onboarding`, créée depuis `main` le 11 décembre 2026. Spec : `docs/specs/08-profil-onboarding.md`.
> Aucun code n'est écrit à cette étape.

## 1. L'audit

### Ce qui existe

| Élément | Constat | Conséquence pour le lot |
|---|---|---|
| `User` | `password` en `string` non nul ; `characterId` entier libre, **sans FK ni unicité** ; `forceDisconnectAt`. | `password` → `?string` (permis par `PasswordAuthenticatedUserInterface`). Colonnes `discord_*`. |
| `Characters.userId` | Une **deuxième** colonne `characters.user_id`, nullable, recopiée lors de l'échange principal ↔ mule. Le lien qui fait foi est `user.character_id`. | Je ne la touche pas. Je mesure seulement son écart avec `user.character_id` (requête du § 2). |
| `AuthController::login` | Ne gère que identifiant + mot de passe ; efface `forceDisconnectAt` ; renvoie `{token, user}`. Le bloc `user` est copié trois fois (login, register, `/user/profile`). | Le retour Discord émettra exactement le même `{token, user}`. Je factorise ce bloc dans un petit service (`UserPayload`) pour ne pas le copier une quatrième fois. |
| `AuthController::register` | Vérifie déjà : personnage existant, non archivé, non relié. Rang et rôles forcés côté serveur. | `discordTicket` remplace `password`, le reste ne change pas. |
| Connexion avec un compte sans mot de passe | `isPasswordValid` renverrait `false` sur un hachage nul, mais après une erreur de type aujourd'hui. | Refus explicite (401, message « Ce compte se connecte avec Discord »). |
| `UserController::getProfile` | Personnage, mules non archivées, rang. Sert à `syncRoles` du routeur à chaque page protégée. | Ajout du champ `onboarding` (une seule requête sur `member_profile`). |
| `/admin/users` (page Utilisateurs) | Liste les comptes avec le personnage. | Ajout de `discord: {username, inGuild, linkedAt}` et de `DELETE /admin/users/{id}/discord` (sous `^/admin/users`, donc déjà `ROLE_OWNERS`). |
| `CharactersController::switchWithMule` | `ROLE_ADMIN`. **Crée un nouveau personnage et une nouvelle mule (nouveaux id)**, déplace les liens par SQL (`recruiter_id`, `warnings`, `ghost_*`, `guild_event`, `user`), puis supprime l'ancien principal et l'ancienne mule. | Avec des FK `ON DELETE CASCADE`, le profil joué et les métiers **seraient perdus**. Il faut deux `UPDATE` de plus, après la création de la nouvelle mule et avant les suppressions (§ 3, étape 2). Test existant à étendre : `tests/Controller/SwitchMainTest.php`. |
| `MuleController` | `canEditMule` = `ROLE_ADMIN` ou propriétaire du principal. Toute route sous `/mules` exige `ROLE_ADMIN`, sauf `update-pseudo` et `update-class`. | Aucune nouvelle route sous `/mules` : les écritures passent par `/me/played/mule/{id}`. |
| `security.yaml` | Règles « première qui correspond », méthode ignorée. Pas de règle par défaut hors `^/api` : **une route sans règle est publique** (pare-feu JWT `lazy`). | Ajouter les 4 règles du lot. Attention : `^/me` attraperait `/members` ; j'écris `^/me(/|$)`. |
| `GuildEvent` | Type sur 32 caractères, `character_id` nullable. Le journal alimente le fil de l'accueil et la chronique. | Les 3 nouveaux types tiennent (≤ 28 caractères). Je vérifierai que le fil et la chronique les ignorent ou les nomment proprement. |
| Cache Symfony | `cache.app` en système de fichiers, donc **propre à chaque pod**. | Voir la question 1. |
| Limite de débit | `symfony/rate-limiter` n'est pas installé. | Ajout du paquet (stockage `cache.app`). |
| Déploiement | Deux images : nginx (front compilé en CI) et Symfony. Aucun volume partagé. `kubectl` indisponible : les migrations passent par l'initContainer `db-migrate`. | La commande, lancée en production, **ne peut pas écrire dans le front**. Voir les questions 2 et 3. |
| `ProfileView.vue` | Personnage : portrait et classe (`ClassDropdown`), rang (`RankBadge`), renommage en place, pseudo Ankama masqué, tuiles classe et rang, bandeau « Nouveau rang débloqué », compte à rebours vers le prochain rang (jours, barre, jours dans la guilde, jours requis). Mules : classe, renommage, pseudo Ankama **en clair**. Message « Aucun personnage ». | Tout est repris dans L2 (inventaire à cocher dans la PR). |
| Écran de connexion | `RegisterPage.vue` sur `/inscription`, avec deux onglets (Connexion, Inscription) et la recherche de personnage. | Bouton Discord au-dessus, séparateur, phrase sur les données lues. Nouvelles routes `/connexion/discord…`. |
| `MemberSheet.vue` | Dialogue parchemin de `RegistreView` : en-tête (renommage, classe, rang), compte Ankama, ascension, `SheetMules`, `SheetChronicle`, `SheetManagement`. | L'en-tête reste ; tout le corps actuel passe dans l'onglet Registre. |
| `HomeView.vue` | Héros, « Cette semaine » (3 `WeekCard`), escalier, le mois, cartes « Bientôt », gestion, outils. | Modale à la connexion, carte « Complète ton profil » en tête des blocs (juste après le héros). |
| Pied de page | « Dofus et les illustrations de classes © Ankama Games ». | Devient « … illustrations de classes, de métiers et de boss © Ankama Games ». |

### L'instantané dofusdb (vérifié)
- Les règles de classement de la spec, appliquées aux 207 donjons bruts, donnent **132 classiques, 60 Expéditions, 11 Aventure et 4 événements** ; 40 classiques ont une Expédition ; la liste des 132 est identique à `donjons-classiques-dofus3.json`. La spec annonce 62 Expéditions : c'est 60 dans l'instantané, sans effet sur les 40.
- « Pinacle du Temple (Aventure) » existe deux fois : les deux pointent vers le même donjon de base.
- **L'instantané ne suffit pas pour rejouer la synchronisation** : il manque les réponses brutes de `/achievements` (le nom complet, nécessaire pour écarter la Victoire et nommer les succès de la Tanière Givrefoux), `/challenges`, `/monsters`, `/subareas` et `/areas`. Je propose de les capturer une fois dans `backend/tests/Fixtures/dofusdb/`, au même format brut, et de vérifier qu'elles redonnent exactement les chiffres du README (20, 132, 40, 131, 580, 4).

### Les paramètres `{0}` et `{1}` (question 5) : oui, dofusdb permet de les remplir
200 des 729 succès en contiennent, avec seulement **7 textes différents** (Duo, Trio, Chrono, Premier, Dernier, Spécial). Le challenge lié fournit ce qu'il faut :
- `{0}` est toujours un monstre : `targetMonsterId` du challenge, dont le nom vient de `/monsters` (déjà appelé pour les boss) ;
- `{1}` est toujours un nombre de tours : `completionCriterion` du challenge, par exemple `ST<20`.

Exemple : « Vaincre tous les monstres avec 2 personnages maximum et en moins de **20** tours. », « **Kardorim** doit être achevé en premier. ». Repli sur « … » si l'un des deux manque.

## 2. Le contrôle de `user.character_id`

**Non exécuté** : la base de développement (`192.168.10.201:5433`) ne répond pas depuis ce poste (délai dépassé). Rien n'a été modifié. Les requêtes, en lecture seule, sont prêtes :

```sql
-- Totaux
SELECT count(*) AS comptes, count(character_id) AS avec_perso FROM "user";

-- Doublons : un personnage relié à plusieurs comptes
SELECT character_id, count(*) AS n, string_agg(id::text, ',') AS comptes
FROM "user" WHERE character_id IS NOT NULL
GROUP BY character_id HAVING count(*) > 1;

-- Orphelins : un compte relié à un personnage qui n'existe plus
SELECT u.id, u.username, u.character_id,
       EXISTS (SELECT 1 FROM mules m WHERE m.id = u.character_id) AS id_de_mule
FROM "user" u LEFT JOIN characters c ON c.id = u.character_id
WHERE u.character_id IS NOT NULL AND c.id IS NULL;

-- Comptes reliés à un personnage archivé (permis, mais à connaître)
SELECT u.id, u.username, c.id, c.pseudo, c.archived_at
FROM "user" u JOIN characters c ON c.id = u.character_id
WHERE c.is_archived ORDER BY c.archived_at;

-- Écart avec la seconde colonne characters.user_id
SELECT count(*) FILTER (WHERE user_id IS NOT NULL) AS avec_user_id,
       count(*) FILTER (WHERE user_id IS NOT NULL AND NOT EXISTS (
         SELECT 1 FROM "user" u WHERE u.id = characters.user_id AND u.character_id = characters.id)) AS incoherents
FROM characters;
```

La contrainte (étape 2) ne sera posée que si les doublons et les orphelins sont à zéro. Les comptes reliés à un personnage archivé ne bloquent pas : la FK et l'unicité les acceptent.

## 3. Le plan

### Étape 1 : les référentiels dofusdb
- **Migration** `Version20261211…` (idempotente, `IF NOT EXISTS`) : `dofus_job`, `dofus_area`, `dofus_dungeon`, `dofus_achievement`, avec les index de la spec. Les id sont ceux de dofusdb (pas de séquence).
- **Entités et repositories** : `DofusJob`, `DofusArea`, `DofusDungeon`, `DofusAchievement` dans `src/Entity/Referential/`.
- **Client** `src/Dofusdb/DofusdbClient.php` : `HttpClientInterface` à portée `https://api.dofusdb.fr` (`framework.http_client.scoped_clients`), `lang=fr` toujours, pagination `$limit=50&$skip=`, lots `id[$in][]=`, 250 ms entre deux appels, `User-Agent: EreborSite/1.0 (+https://erebor-dofus.fr)`, nouvel essai sur 429 ou 5xx.
- **Règles métier**, pures et testables sans base : `JobCatalog` (exclusions et table de correspondance de la spec), `DungeonClassifier` (kind, base, `has_expedition`), `AchievementFilter` (Victoire, doublons entre donjons, noms « Boss · Nom court », majuscule, challenge, `{0}`/`{1}`, listes à puces en ligne).
- **Commande** `app:dofusdb:sync [--only=jobs|dungeons|achievements|images] [--dry-run]` : upsert par id, ce qui disparaît passe `is_active = false`, résumé créés / mis à jour / désactivés par table, avertissement pour un métier inconnu.
- **Routes** `ReferentialController` : `GET /referentials/jobs`, `/dungeons` (filtres `kind`, `minLevel`, `maxLevel`, `area`, `q`), `/dungeons/{id}/achievements`, `/areas`. ETag calculé sur le plus récent `synced_at`, `Cache-Control: private, max-age=3600`, 304 si inchangé.
- **`security.yaml`** : `^/referentials` → `ROLE_USER`.
- **Tests** : faux client (`MockHttpClient`) qui rejoue `docs/design/donnees/` et les captures de `tests/Fixtures/dofusdb/` ; les chiffres attendus, l'idempotence (2e passage : 0 créé, 0 modifié), une entrée retirée devient inactive.
- **Lancement en local** et résumé montré.

### Étape 2 : le modèle du membre et l'API
- **Migrations, dans l'ordre** :
  1. `user` : colonnes `discord_*` (index unique partiel sur `discord_id`), `password DROP NOT NULL` ;
  2. `member_profile`, `member_availability`, `member_tag`, `member_dungeon`, `member_achievement_target` (FK `user_id ON DELETE CASCADE`, FK vers les référentiels) ;
  3. `played_character_profile` et `character_job` : FK `character_id → characters` et `mule_id → mules` en `ON DELETE CASCADE`, `CHECK (num_nonnulls(character_id, mule_id) = 1)`, uniques et index de la spec ;
  4. **seulement si le contrôle est propre** : `UNIQUE (character_id)` et FK `user.character_id → characters ON DELETE SET NULL`, dans une migration à part qu'on peut retenir.
- **Entités** : `MemberProfile`, `PlayedCharacterProfile`, `CharacterJob`, `MemberDungeon`, `MemberAchievementTarget`, `MemberAvailability`, `MemberTag`, et leurs repositories. Vocabulaires (éléments, états, créneaux, tags et libellés) dans `src/Member/HelpVocabulary.php`, avec une copie de lecture côté front (`utils/helpVocabulary.js`), les codes faisant foi côté serveur.
- **`MeController`** (`^/me(/|$)` → `ROLE_USER`) : toutes les routes `/me/*` de la spec. Le personnage ou la mule visé doit appartenir à `user.character_id` (sinon 403), et `MemberProfileService` porte les validations et la règle `onboarding_completed_at`.
- **`GET /members/{characterId}/help-profile`** (`^/members/\d+/help-profile` → `ROLE_USER`) : `discordId` et `discordInGuild` seulement pour `ROLE_SUPER_ADMIN` et plus ; métiers des personnages archivés masqués.
- **`GET /user/profile`** : champ `onboarding {steps, percent, completed, prompted, cardDismissed}`.
- **Échange principal ↔ mule** (`performSwitch`) : après la création de la nouvelle mule et avant les suppressions,
  `UPDATE … SET character_id = NULL, mule_id = :newMuleId WHERE character_id = :oldId`, puis
  `UPDATE … SET mule_id = NULL, character_id = :newId WHERE mule_id = :oldMuleId`, pour `played_character_profile` et `character_job`. Une seule instruction par ligne, donc le `CHECK` reste vrai.
- **Journal** : `profile.onboarding_completed`.
- **Tests** : droits (403 sur le personnage d'un autre, `discordId` selon le rôle), validations, parcours (`completed_at` exactement aux 3 étapes, `noJobs`), échange.

### Étape 3 : Discord
- **Paquets** : `knpuniversity/oauth2-client-bundle`, `wohali/oauth2-discord-new`, `symfony/rate-limiter`.
- **Configuration** : client `discord` (`identify`, `guilds.members.read`, jamais `email`), variables `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, `DISCORD_GUILD_ID`, `DISCORD_REDIRECT_URI`.
- **Routes publiques** (`^/auth/discord` → `PUBLIC_ACCESS`, limite de débit par IP) :
  - `GET /auth/discord/start?mode=login` : crée le `state`, pose un cookie `HttpOnly` court sur le domaine de l'API, redirige vers Discord ;
  - `GET /auth/discord/callback` : vérifie le `state` (signature, durée, usage unique, cookie), échange le code, lit `/users/@me` et l'appartenance au serveur, **jette le jeton Discord**, puis redirige vers le front avec un code d'échange (compte relié), un ticket (compte inconnu) ou une erreur (`conflict`, `state`) ;
  - `POST /auth/discord/exchange` : code (60 s, usage unique) → `{token, user}`, `forceDisconnectAt` effacé comme à la connexion ;
  - `POST /auth/discord/ticket/link` : identifiant + mot de passe + ticket → liaison puis `{token, user}`.
- **Routes du compte** : `POST /me/discord/link/start` (URL Discord avec un `state` lié au compte), `DELETE /me/discord` (409 sans mot de passe), `POST /me/password` (définir un mot de passe quand le compte n'en a pas).
- **`POST /register`** accepte `discordTicket` à la place de `password` (le pseudo du compte reste choisi, prérempli avec le pseudo Discord).
- **Conflit** : un Discord déjà relié à un autre compte → 409, « Ce Discord est déjà pris ».
- **Page Utilisateurs** : badge « Discord relié » (et « hors du serveur » si c'est le cas), action « Délier » avec confirmation.
- **Journal** : `discord.linked`, `discord.unlinked`.
- **Doc** `docs/discord-oauth.md` et valeurs Helm (`values.prod.yaml`, secret `symfony`). Je vérifierai que les en-têtes CORS de nginx couvrent `/auth/discord/exchange`.
- **Tests** : les 7 cas de la spec, avec un faux fournisseur Discord.

### Étape 4 : le parcours et Mon profil
- **Services front** : `services/helpProfileApi.js` (référentiels, `/me/*`), `composables/useAutosave.js` (600 ms pour les champs texte, « enregistré ✓ », la valeur saisie gardée en cas d'erreur).
- **Composants** `components/profil/` : `PlayedCharacterForm`, `JobTiles`, `JobLevelList`, `DungeonStateGroup` (les trois états : bleu ✓, or ★, rose loupe, contrastés aussi en clarté), `DungeonRow` et `DungeonCard` (mobile), `AchievementPanel`, `AvailabilityGrid`, `TagChips`, `HelpNotes`, `ProgressRing`, `OnboardingSteps`, `DiscordAccountCard`. Images avec repli sur un pictogramme neutre.
- **Vue `/profil/parcours`** (`OnboardingView.vue`, chargée à la demande) : les 8 écrans, l'enregistrement de chaque étape côté serveur, la reprise à la première étape non validée, le panneau des succès sous la ligne, la liste des 132 donjons dans un cadre qui défile (rendu progressif ; liste virtualisée seulement si nécessaire).
- **`ProfileView.vue` réécrit** (L2) : les deux colonnes de la maquette, et **toutes** les fonctions actuelles listées au § 1.
- **Connexion (L5)** : bouton Discord dans `RegisterPage.vue`, vue `DiscordLoginView.vue` sur `/connexion/discord` (écrans « Ce Discord n'est relié à aucun compte », « Relier à mon compte », « Je suis nouveau », « Ce Discord est déjà pris »), `authStore.loginWithDiscordCode()`.
- **Mobile (L6)** : une colonne, barre d'action collée en bas du parcours, tuiles de métiers par 4, une carte par donjon avec trois boutons de même largeur, 40 px au moins.
- **Captures** à 1440 et 375 px.

### Étape 5 : la fiche publique et l'accueil
- **`MemberSheet.vue`** : onglets Entraide (par défaut) et Registre (`role="tablist"`, flèches au clavier) ; pastille Discord (pseudo, « Copier le pseudo », vocal, langues ; ID et « membre du serveur ✓ » pour la table ronde, **uniquement si le serveur les renvoie**) ; `components/registre/SheetHelp.vue` pour l'onglet Entraide ; profil vide ; « Modifier mon profil » sur sa propre fiche. Mobile : plein écran sans la figure, donjons dépliables.
- **`HomeView.vue`** : modale de première connexion (`Commencer` / `Plus tard` → `POST /me/onboarding/prompted`), puis carte `ProfileReminderCard` juste après le héros, masquable (`dismiss-card`), disparue à 100 %. Les `ComingSoonCard` restent.
- **Pied de page** : mention étendue aux métiers et aux boss.
- **Roadmap** : 2.3, partie entraide du 0.4, base du 3.3, datés.
- **Captures** : membre, table ronde, profil vide, accueil dans ses quatre états, mobile.

## 4. Les risques

1. **L'échange principal ↔ mule** supprime et recrée les personnages : sans les deux `UPDATE`, les FK en cascade effaceraient le profil et les métiers. Couvert par un test.
2. **La contrainte sur `user.character_id`** dépend d'un contrôle que je n'ai pas pu lancer.
3. **`^/me`** attraperait `/members` : règle écrite `^/me(/|$)`.
4. **Production sans `kubectl`** : la commande ne peut être lancée qu'à travers le chart (CronJob, Job ou initContainer) ; sans cela, les référentiels resteraient vides en production.
5. **Images** : une image commitée manquante (nouveau donjon) doit afficher le pictogramme neutre, pas une image cassée.
6. **Liaison Discord par lien piégé** : quelqu'un pourrait envoyer à un membre son propre lien « Lier mon Discord ». Le `state` de liaison est à usage unique et valable 10 minutes, et l'écran de retour affiche le compte relié. Le risque restant est faible ; je le note dans `docs/discord-oauth.md`.
7. **`GET /user/profile`** est appelé à chaque navigation protégée : le champ `onboarding` doit rester une seule requête.
8. **La branche part de `main`**, où les statistiques (lot 07) ne sont pas encore fusionnées : conflits légers probables sur `roadmap.md`, `HomeView.vue` et `security.yaml` au moment de fusionner.
9. **dofusdb peut changer** (succès ajoutés, donjons renommés) : les tests tournent sur des captures figées ; la commande en direct affiche un résumé à relire.
10. **Les nouveaux types de `guild_event`** ne doivent pas apparaître sans libellé dans le fil de l'accueil ni dans la chronique.

## 5. Les décisions (Damien, 11 décembre 2026)

1. **Tickets Discord, codes d'échange et `state`** : dans une table `discord_auth_ticket`, pas dans le cache. Codes valables 60 s, tickets et `state` 10 minutes, à usage unique. Les lignes expirées sont purgées à chaque écriture.
2. **Images de métiers et de boss** : commitées dans `frontend/public/img/metiers/` et `frontend/public/img/donjons/`. La commande les télécharge en local. Une image absente affiche un pictogramme neutre.
3. **Synchronisation** : un CronJob mensuel dans le chart Helm, sans les images, qui remplit aussi la base au premier déploiement ; et un lancement à la main en local, après chaque mise à jour de Dofus, pour les images.
4. **Comptes sans personnage** : on leur propose le parcours réduit (Contact, Envies, Entraide). Il est terminé dès que l'étape Contact est validée.
5. **`{0}` et `{1}`** : remplis depuis le challenge (`targetMonsterId` et `completionCriterion`), avec « … » en repli.

Le contrôle de `user.character_id` (§ 2) reste à lancer avant l'étape 2.
