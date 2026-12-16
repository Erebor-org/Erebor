# Spec 08 : le profil du membre, le parcours d'onboarding et Discord

> Ce lot couvre le lot 2.3 (fiche publique du membre), la base des lots 3.2 (annuaire d'entraide) et 3.3 (parcours du nouveau membre), une partie du lot 0.4 (modèle de données de l'entraide) et la connexion par Discord.
>
> **Maquettes** (canevas, artboards **L1 à L6**), dans `docs/design/maquettes/` :
>
> | Fichier | Artboard | Contenu |
> |---|---|---|
> | `profil-fiche-entraide.maquette.html` | L1 | Fiche publique du registre avec l'onglet Entraide |
> | `profil-mon-profil.maquette.html` | L2 | « Mon profil » : ma fiche en édition, compte et Discord |
> | `profil-parcours.maquette.html` | L3 | Le parcours guidé, toutes ses étapes |
> | `profil-accueil-rappel.maquette.html` | L4 | La proposition à la connexion et la carte de l'accueil |
> | `profil-connexion.maquette.html` | L5 | La connexion par identifiant ou par Discord |
> | `profil-mobile.maquette.html` | L6 | Trois écrans de téléphone |
>
> Les maquettes ont des sélecteurs « Maquette · … » (fiche affichée, vue par, état du compte, état du profil, écran). **Ils sont réservés à la maquette** et ne doivent pas être codés.
>
> **Captures** : `docs/design/maquettes/profil-*.jpg`.
>
> **Données de référence** : `docs/design/donnees/` contient un instantané de dofusdb pris le 11 décembre 2026 : les métiers avec leur catégorie, et les donjons classiques avec leur boss et leurs succès. Il sert aux tests et à vérifier la synchronisation, **pas à remplir la base**.
>
> **Règle d'or : aucune fonction actuelle ne disparaît.**
> - Ce qu'on fait aujourd'hui dans « Mon profil » reste possible : renommer son personnage et ses mules, changer leur classe, voir son pseudo Ankama masqué, suivre son ancienneté.
> - La fiche du registre garde tout son contenu et toute sa gestion.
> - La connexion par identifiant et mot de passe reste.

## 0. Les décisions (Damien, 11 décembre 2026)

**Le profil d'entraide**
- Les blocs retenus :
  - les personnages joués : niveau, éléments, lien Dofusbook ;
  - les métiers ;
  - les donjons ;
  - les succès visés ;
  - les disponibilités ;
  - les envies et le rôle en groupe ;
  - l'aide (« je peux aider pour… », « j'ai besoin d'aide pour… ») ;
  - le contact (Discord, vocal, langues).
- **Les métiers se rattachent à chaque personnage** (le principal et chaque mule), pas au joueur.
- **Les donjons** :
  - on montre les **donjons classiques** ;
  - une case « Expédition » apparaît sur ceux qui en ont une ;
  - chaque donjon a **trois états**, que l'on enlève par un second clic :

    | État | Couleur | Icône | Sens |
    |---|---|---|---|
    | « Partant pour y aller » | bleu | ✓ | je le connais et je veux bien venir en groupe |
    | « Je fais passer » | or | ★ | je peux y emmener d'autres membres (carry) |
    | « Je cherche » | rose | loupe | je veux le faire et je cherche un groupe |

  - Les trois états se distinguent **par la couleur, la clarté et l'icône**, jamais par la teinte seule.
- **Les succès visés** : sur chaque donjon, on peut cibler **un ou plusieurs succès** (Duo, challenges…). **La simple Victoire n'est pas proposée.**
- **L'image d'un donjon** est le portrait de **son boss** : dofusdb n'a pas d'illustration propre aux donjons.

**La visibilité**
- Tout membre connecté voit tout le profil d'entraide des autres.
- Le pseudo et l'avatar Discord sont visibles de tous les membres connectés (décision de Damien, 13 décembre 2026 ; l'adresse de l'avatar contient l'ID, c'est accepté).
- **L'ID Discord et la présence sur le serveur ne sont visibles que de la table ronde** (`ROLE_SUPER_ADMIN` et plus).
- Le pseudo Ankama garde son comportement actuel.
- **Tout est vérifié côté serveur.**

**Le parcours**
- Trois étapes obligatoires : Personnages joués, Métiers, Contact et disponibilités.
- Trois étapes facultatives : Donjons, Envies et rôle, Entraide.

**La motivation**
- Une progression visible et la carte « Complète ton profil » sur l'accueil.
- **Pas de rappel Discord ni de titre de guilde dans ce lot.**

**La fiche**
- La **fiche parchemin du registre devient la fiche publique**, avec deux onglets : **Entraide** (nouveau, ouvert par défaut) et **Registre** (le contenu actuel).
- « Mon profil » est ma fiche en mode édition.

**Le public**
- **Tous les membres**, nouveaux comme anciens.
- Le parcours est proposé **une fois**, à la première connexion après la mise en ligne. Ensuite, on y revient par la carte de l'accueil ou par le profil.

**Discord, dans ce lot**
- « **Se connecter avec Discord** », et « **Lier mon Discord** » pour ceux qui se connectent par identifiant.
- Un nouveau peut **créer son compte par Discord, sans mot de passe**.
- L'appartenance au serveur Discord est **affichée**, pas bloquante.

## 1. Les référentiels Dofus 3 (dofusdb)

### Commande de synchronisation
- **La commande** : `app:dofusdb:sync [--only=jobs|dungeons|achievements|images] [--dry-run]`.
  - Elle copie les référentiels dans notre base et les images dans le front.
  - **Le site n'appelle jamais dofusdb pendant la navigation.**
- **Ses règles** :
  - idempotente : un upsert par id dofusdb ;
  - ce qui disparaît de dofusdb est **désactivé** (`is_active = false`), jamais supprimé ;
  - elle affiche un résumé : créés, mis à jour, désactivés.
- **L'API** : `https://api.dofusdb.fr`, toujours avec `lang=fr`.
  - Pagination : `$limit=50&$skip=…`, et des lots par id avec `id[$in][]=…`.
  - Un délai court entre les appels, et un `User-Agent` qui nomme le site.
- **Le lancement** : à la main après chaque mise à jour de Dofus, ou par un CronJob mensuel dans le chart Helm. Propose les deux dans le plan.

### Les métiers (`/jobs`)
- On **exclut** trois entrées :
  - `1` « Base » (entrée technique) ;
  - `75` Parchomage et `78` Bestiologue (Temporis uniquement).
- Il reste **20 métiers, du niveau 1 au niveau 200**.
- dofusdb ne donne **ni la catégorie ni le lien entre forgemagie et artisanat**. On les tient dans une table de correspondance, dans le code :

  | Catégorie | Métiers (id dofusdb) |
  |---|---|
  | Récolte | Alchimiste 26, Bûcheron 2, Chasseur 41, Mineur 24, Paysan 28, Pêcheur 36 |
  | Artisanat | Bijoutier 16, Bricoleur 65, Cordonnier 15, Façonneur 60, Forgeron 11, Sculpteur 13, Tailleur 27 |
  | Forgemagie (avec le métier d'artisanat lié) | Joaillomage 63 → 16, Cordomage 62 → 15, Façomage 74 → 60, Forgemage 44 → 11, Sculptemage 48 → 13, Costumage 64 → 27 |
  | Élevage | Éleveur 79 (ajouté en 3.5) |

- Un métier inconnu qui apparaîtrait dans dofusdb est enregistré **inactif**, avec un avertissement dans la sortie de la commande.
- **Les icônes** : `https://api.dofusdb.fr/img/jobs/{iconId}.png`.
  - **Attention** : le champ `img` de l'API annonce un `.jpg`, mais seul le `.png` existe.
  - On les copie dans `frontend/public/img/metiers/{jobId}.png`.

### Les donjons (`/dungeons`, 207 entrées le 11 décembre 2026)
- **Les champs utiles** : `id`, `name.fr`, `slug.fr`, `optimalPlayerLevel`, `minLevel`, `subarea`, `bosses`, `achievements`, `availableInLobby`, `availableOnKeyring`.
- **La zone** : on remonte la sous-zone avec `GET /subareas/{subarea}` (`areaId`), puis la zone avec `GET /areas/{id}` (`name.fr`), par exemple Astrub ou Île de Frigost.
- **Le classement** (`kind`) se fait par le nom :

  | `kind` | Règle | Exemples |
  |---|---|---|
  | `EXPEDITION` | le nom commence par « Expédition - », « Expédition de l'Audace - » ou « Expédition de la Bravoure - ». `base_dungeon_id` pointe vers le donjon classique du même nom, après le tiret | 62 entrées |
  | `AVENTURE` | le nom se termine par « (Aventure) ». `base_dungeon_id` pointe vers le donjon du même nom sans le suffixe | les donjons de La Source |
  | `EVENEMENT` | une liste tenue dans le code | Donjon de Nowel, Caverne de Nowel, Maison du Papa Nowel, Potager d'Halouine |
  | `CLASSIQUE` | tout le reste | **132 donjons** |

- `has_expedition` vaut vrai si au moins une Expédition pointe vers ce donjon (40 donjons).
- **Le boss et son image** :
  - le boss est `bosses[0]` ;
  - son image se lit avec `GET /monsters/{id}`, champ `gfxId`, à l'adresse `https://api.dofusdb.fr/img/monsters/{gfxId}.png` (128 × 128) ;
  - on la copie dans `frontend/public/img/donjons/{gfxId}.png` ;
  - on enregistre `boss_monster_id`, `boss_name` et `boss_gfx_id` ;
  - un donjon sans boss (aujourd'hui, le Temple maudit d'Araknas) affiche un pictogramme neutre.
- Les images de métiers et de donjons sont des visuels Ankama. La mention « © Ankama Games » du pied de page les couvre.

### Les succès des donjons (`/achievements`, `/challenges`)
- **La liste** : chaque donjon liste ses succès dans `achievements`.
- **On ne garde pas le succès de victoire simple** : c'est celui dont le nom n'a pas de parenthèses (« Cour du Bouftou Royal »).
- **Un succès rattaché à plusieurs donjons** n'est gardé que sur le donjon dont la liste de succès est la plus courte (sa liste propre), et il est retiré des autres.
  - Cas connu : dofusdb rattache à la **Tempête de l'Eliocalypse** les 20 succès des quatre donjons des Cavaliers (Trône de Sang, Fers de la Tyrannie, Sentence de la Balance, Arbre de Mort). Elle n'en garde donc aucun.
- **Un donjon à plusieurs boss** (aujourd'hui, la Tanière Givrefoux : Tengu Givrefoux et Fuji Givrefoux Nourricière) a deux succès de même nom court (deux « Duo », deux « Spécial »…). Dans ce cas, le nom affiché est « Boss · Nom court », tiré du nom complet, par exemple « Tengu Givrefoux · Duo ».
- Le nom court prend une **majuscule initiale** (« 5 améliorations » pour le Pinacle du Temple).
- **Les chiffres attendus** : **580 succès** pour les donjons classiques. **Quatre donjons** n'en ont aucun (Temple maudit d'Araknas, Caverne de Cire Momore, Temple de Gargandyas, Tempête de l'Eliocalypse) : leur bouton « Succès » est masqué.
- **Pour chaque succès** :
  - `name.fr`, par exemple « Bouftou Royal (Duo) ». Le **nom court** est le texte entre parenthèses (« Duo ») ;
  - `description.fr` et `points`.
- **Le challenge** : la description contient souvent `[challenge,121]`. On lit alors `GET /challenges/121` et on garde son `name.fr` et sa `description.fr`.
- **Les paramètres** : certaines descriptions contiennent des paramètres non remplis (`{0}`, `{1}`). Il faut les remplacer à partir des objectifs du succès si dofusdb les fournit ; sinon, les remplacer par « … ».
- **Les listes à puces** (compagnons éligibles) deviennent une liste en ligne, séparée par des virgules.

## 2. Le modèle de données

**Toutes les tables passent par des migrations Doctrine.** Ne jamais lancer `doctrine:schema:update --force` : le schéma passe par les migrations Doctrine (les anciennes tables non mappées des événements ont été supprimées au lot 12).

### Les référentiels

| Table | Colonnes | Index |
|---|---|---|
| `dofus_job` | `id` (id dofusdb), `name`, `category` (RECOLTE, ARTISANAT, FORGEMAGIE, ELEVAGE), `craft_job_id` (nullable, FK vers lui-même), `icon_id`, `position`, `is_active`, `synced_at` | `category` |
| `dofus_area` | `id`, `name`, `synced_at` | |
| `dofus_dungeon` | `id`, `name`, `slug`, `optimal_level`, `min_level`, `area_id` → `dofus_area`, `kind` (CLASSIQUE, EXPEDITION, AVENTURE, EVENEMENT), `base_dungeon_id` (nullable), `has_expedition`, `boss_monster_id`, `boss_name`, `boss_gfx_id`, `is_active`, `synced_at` | `(kind, optimal_level)`, `area_id` |
| `dofus_achievement` | `id`, `dungeon_id` → `dofus_dungeon`, `name`, `short_name`, `description`, `challenge_id` (nullable), `points`, `position`, `is_active`, `synced_at` | `dungeon_id` |

### Le compte : nouvelles colonnes de `user`

| Colonne | Détail |
|---|---|
| `discord_id` | varchar(20), nullable, **unique**. L'identifiant Discord (17 à 20 chiffres). |
| `discord_username`, `discord_global_name`, `discord_avatar` | Mis à jour à chaque connexion ou liaison. |
| `discord_linked_at` | La date de la liaison. |
| `discord_in_guild`, `discord_checked_at` | Le résultat du dernier contrôle d'appartenance au serveur. |
| `password` | Devient **nullable**, pour les comptes créés par Discord. La connexion par identifiant refuse un compte sans mot de passe. |

### Le lien entre compte et personnage
- `user.character_id` n'a aujourd'hui ni FK ni unicité en base.
- **D'abord**, une requête de contrôle des doublons et des orphelins. Montre-m'en le résultat.
- **Ensuite seulement**, une contrainte d'unicité et une FK `ON DELETE SET NULL`.
- **Aucune donnée n'est supprimée.**

### Les données du membre

| Table | Colonnes | Clés et index |
|---|---|---|
| `member_profile` (1 par compte) | `user_id` (PK, FK), `voice` (OUI, NON, PARFOIS, nullable), `can_help_note`, `need_help_note` (texte, 500 caractères au plus), `onboarding_steps` (jsonb : étape → date ISO), `onboarding_prompted_at`, `onboarding_completed_at`, `home_card_dismissed_at`, `updated_at` | |
| `played_character_profile` | `id`, `character_id` ou `mule_id` (**exactement un des deux**, contrainte CHECK), `level` (1 à 200), `elements` (jsonb, valeurs TERRE, FEU, EAU, AIR, NEUTRE), `dofusbook_url`, `updated_at` | unique `character_id`, unique `mule_id` |
| `character_job` | `id`, `character_id` ou `mule_id` (CHECK), `job_id` → `dofus_job`, `level` (1 à 200), `updated_at` | unique `(character_id, job_id)`, unique `(mule_id, job_id)`, **`(job_id, level DESC)`** |
| `member_dungeon` | `user_id`, `dungeon_id` → `dofus_dungeon`, `status` (PARTANT, CARRY, CHERCHE), `with_expedition` (bool), `updated_at` | PK `(user_id, dungeon_id)`, **`(dungeon_id, status)`** |
| `member_achievement_target` | `user_id`, `achievement_id` → `dofus_achievement`, `created_at` | PK `(user_id, achievement_id)`, **`achievement_id`** |
| `member_availability` | `user_id`, `day` (0 à 6, lundi = 0), `slot` (MATIN, APRES_MIDI, SOIR, NUIT) | PK `(user_id, day, slot)`, `(day, slot)` |
| `member_tag` | `user_id`, `kind` (INTEREST, GROUP_ROLE, LANGUAGE, HELP_OFFER, HELP_NEED), `code` | PK `(user_id, kind, code)`, **`(kind, code)`** |

**Les règles**
- `with_expedition` n'est possible que si le donjon a `has_expedition`, et seulement avec PARTANT ou CARRY.
- Un succès visé n'exige aucun état sur son donjon.
- **Les vocabulaires de `member_tag`** sont tenus dans le code, avec leurs libellés français. Le serveur refuse un code inconnu.

  | Groupe | Codes et libellés |
  |---|---|
  | Envies (INTEREST) | PVM « PvM et donjons », QUETES « Quêtes », SUCCES « Succès », KOLIZEUM « Kolizéum », PVP « PvP et percepteurs », ELEVAGE « Élevage », FORGEMAGIE « Forgemagie », COMMERCE « Commerce », ARCHI « Archimonstres », SONGES « Songes » |
  | Rôle en groupe (GROUP_ROLE) | TANK, SOIN, PROTECTION, PLACEMENT, RETRAIT « Retrait et entrave », DEGATS « Dégâts » |
  | Langues (LANGUAGE) | FR, EN, ES, DE, PT, IT |
  | Aide (HELP_OFFER et HELP_NEED) | DONJON « Passage de donjon », CRAFT « Craft d'objets », FORGEMAGIE, QUETES, SUCCES, ARCHI, ELEVAGE, KOLIZEUM, CONSEILS « Conseils de stuff », KAMAS « Bons plans kamas » |

**Points d'attention**
- **L'échange entre le personnage principal et une mule** (`POST /characters/{id}/switch-with-mule/{muleId}`) doit **déplacer** les lignes `played_character_profile` et `character_job` avec les personnages. Un test est à prévoir.
- **Un personnage ou une mule archivé** : ses métiers restent en base, mais ils sont masqués sur la fiche et dans les futures recherches.
- **Un compte supprimé** : ses lignes `member_*` partent avec lui (FK `ON DELETE CASCADE`).

## 3. Les droits

| Action | Qui |
|---|---|
| Lire les référentiels | `ROLE_USER` |
| Lire le profil d'entraide d'un membre | `ROLE_USER`. `discordId` et `discordInGuild` ne sont renvoyés qu'à `ROLE_SUPER_ADMIN` et plus |
| Modifier son propre profil, ses métiers, ses donjons et ses succès visés | le propriétaire du compte, **vérifié côté serveur**. Le personnage ou la mule doit être rattaché à son `user.character_id` |
| Modifier le profil d'entraide d'un autre membre (§ 9) | la table ronde : `ROLE_SUPER_ADMIN` et plus (`ProfileEditVoter`) |
| Délier le Discord d'un autre compte | `ROLE_OWNERS`, depuis la page Utilisateurs |
| Générer un lien de réinitialisation du mot de passe (§ 9) | `ROLE_OWNERS` ; pour un compte `ROLE_DAMS`, un `ROLE_DAMS` seulement |
| Lancer la synchronisation dofusdb | la console seulement (commande Symfony) |

**Les règles `access_control`**, à ajouter à `security.yaml` :
- `^/auth/discord` : public ;
- `^/referentials` : `ROLE_USER` ;
- `^/me` : `ROLE_USER` ;
- `^/members/\d+/help-profile` : `ROLE_USER`.

**Attention aux règles existantes** :
- elles s'appliquent dans l'ordre (la première qui correspond l'emporte) ;
- elles ignorent la méthode HTTP ;
- la règle `^/mules?(/|$)` exige `ROLE_ADMIN` : **n'ajoute aucune nouvelle route sous `/mules`**.

## 4. L'API

| Méthode et route | Rôle |
|---|---|
| `GET /referentials/jobs` | Les 20 métiers actifs : id, nom, catégorie, métier d'artisanat lié, icône. Avec un cache HTTP (ETag). |
| `GET /referentials/dungeons?kind=CLASSIQUE&minLevel=&maxLevel=&area=&q=` | Les donjons : id, nom, niveau, zone, boss, image, `hasExpedition`, et le nombre de succès. |
| `GET /referentials/dungeons/{id}/achievements` | Les succès d'un donjon : id, nom court, description du challenge, points. |
| `GET /referentials/areas` | Les zones qui ont au moins un donjon classique. |
| `GET /me/help-profile` | Tout mon profil : personnages joués et leurs métiers, donjons, succès visés, disponibilités, tags, notes, contact et état du parcours. |
| `PUT /me/help-profile` | Le contact, les disponibilités, les tags et les notes, enregistrés en bloc. |
| `PUT /me/played/{character|mule}/{id}` | Le niveau, les éléments et le lien Dofusbook d'un personnage. |
| `PUT /me/played/{character|mule}/{id}/jobs` | La **liste complète** des métiers d'un personnage : `[{jobId, level}]`. |
| `PUT /me/dungeons` | Un upsert par lot : `[{dungeonId, status|null, withExpedition}]`. `null` supprime l'état. |
| `PUT /me/achievement-targets` | Les succès visés d'**un** donjon : `{dungeonId, achievementIds: []}`. On remplace la liste de ce donjon. |
| `POST /me/onboarding/steps/{step}` | Valider une étape : `characters`, `jobs`, `contact`, `dungeons`, `interests`, `help`. |
| `POST /me/onboarding/prompted` | Marquer la proposition à la connexion comme vue. |
| `POST /me/onboarding/dismiss-card` | Masquer la carte de l'accueil. |
| `GET /members/{characterId}/help-profile` | L'onglet Entraide de la fiche publique. |

**Les règles**
- **Les validations côté serveur** :
  - niveaux de 1 à 200 ;
  - éléments, tags et états dans leur vocabulaire ;
  - un succès doit appartenir au donjon indiqué ;
  - le lien Dofusbook doit commencer par `https://www.dofusbook.net/` ;
  - les notes font 500 caractères au plus.
- **Le parcours** :
  - `onboarding_completed_at` se renseigne **côté serveur** dès que `characters`, `jobs` et `contact` sont validées ;
  - l'étape `jobs` est valable avec au moins un métier sur un des personnages, ou avec le choix explicite « aucun métier » (`{"noJobs": true}`).
- `GET /user/profile` gagne un champ `onboarding` : `{steps, percent, completed, prompted, cardDismissed}`. L'accueil et le routeur s'en servent.
- **Journal** (`guild_event`) : on n'y enregistre que `profile.onboarding_completed`, `discord.linked` et `discord.unlinked`, puis, avec l'étape 6 (§ 9), `profile.edited_by_lead`, `account.password_reset_link` et `account.password_reset`, visibles de la table ronde seulement. **Notifications n8n** : aucune au départ du lot ; l'étape 7 (§ 10) ajoute « Nouveau compte » et « Profil complété » dans le salon recrutement.

## 5. Discord : connexion et liaison

### Le principe
- La connexion par identifiant et mot de passe **ne change pas**.
- On ajoute **« Se connecter avec Discord »** sur l'écran de connexion actuel, et **« Lier mon Discord »** dans le parcours (étape Contact) et dans Mon profil.
- **Côté serveur** :
  - le flux OAuth2 de Discord, en mode « authorization code » ;
  - avec `knpu/oauth2-client-bundle` et un connecteur Discord (par exemple `wohali/oauth2-discord-new`) ;
  - au retour, l'API émet **le même JWT Lexik qu'aujourd'hui**.
- **Les autorisations demandées** : `identify` et `guilds.members.read`. **Jamais l'e-mail.**
- **Le jeton d'accès Discord** sert seulement au retour, puis il est jeté.

### Les parcours (maquette L5)
1. **Le compte Discord est déjà relié**
   - Le serveur met à jour le pseudo et l'appartenance au serveur.
   - Il crée un **code à usage unique**, valable 60 secondes, et renvoie vers le front.
   - Le front l'échange contre le JWT (`POST /auth/discord/exchange`).
   - **Le JWT ne passe jamais dans l'URL.**
   - `forceDisconnectAt` est respecté.
2. **Le compte Discord n'est relié à aucun compte**
   - Le serveur crée un **ticket** valable 10 minutes, qui porte l'identité Discord.
   - L'écran « Ce Discord n'est relié à aucun compte » propose deux choix :
     - « **J'ai déjà un compte** » : connexion par identifiant, puis `POST /auth/discord/ticket/link` ;
     - « **Je suis nouveau** » : l'inscription actuelle, avec le choix du personnage parmi ceux qui ne sont pas encore reliés, **sans mot de passe**. `POST /register` accepte un `discordTicket` à la place du mot de passe.
3. **La liaison depuis le profil**
   - `POST /me/discord/link/start` renvoie l'URL Discord, avec un `state` lié au compte.
   - Au retour, le compte est relié, puis le serveur renvoie vers `/profil`.
4. **Délier** : `DELETE /me/discord`.
   - C'est refusé (409) si le compte n'a pas de mot de passe.
   - Le front propose alors « Définir un mot de passe » (`POST /me/password`).
5. **Le conflit** : un Discord déjà relié à un autre compte est refusé (409), avec le message de la maquette (« Ce Discord est déjà pris »).

### Les routes publiques
- `GET /auth/discord/start?mode=login|link` ;
- `GET /auth/discord/callback`, avec un `state` signé contre la falsification de requête ;
- `POST /auth/discord/exchange`.

**Limite de débit** sur toutes les routes `/auth/discord/*`.

### L'appartenance au serveur
- Elle est contrôlée à chaque connexion ou liaison par Discord, avec `GET /users/@me/guilds/{DISCORD_GUILD_ID}/member`.
- Elle est **affichée seulement** :
  - sur la fiche, pour la table ronde ;
  - dans la page Utilisateurs.
- **Elle ne bloque rien.** Le réglage pour la rendre bloquante viendra plus tard, avec un `AppSetting` désactivé par défaut. Ne pas le coder maintenant.

### La configuration
- **Les secrets Helm** : `DISCORD_CLIENT_ID`, `DISCORD_CLIENT_SECRET`, `DISCORD_GUILD_ID`.
- **Les URI de retour** :
  - `https://api.erebor-dofus.fr/auth/discord/callback` ;
  - et l'équivalent en local.
- **Documente** dans `docs/discord-oauth.md` la création de l'application Discord. Damien la fera.

### Ce qui change pour l'espace recruteur
- Son prompt prévoyait un champ `discordId` à saisir à la main dans Mon profil. **Ce lot le remplace par la liaison.**
- Le payload `recruit.follow_up_due` lit `user.discord_id`, sans aucun changement.

## 6. Les écrans

### L1 : la fiche publique (`components/registre/MemberSheet.vue`)
- **Les onglets**, sous l'en-tête de la fiche : **Entraide** (par défaut) et **Registre** (le contenu actuel : ancienneté, recruteur, compte Ankama, ascension, mules, chronique, gestion).
- **L'en-tête** gagne une pastille Discord : le pseudo, un bouton « Copier le pseudo », le vocal et les langues.
  - Pour la table ronde : l'ID Discord avec « Copier l'ID », puis « membre du serveur ✓ » ou « hors du serveur de la guilde ».
- **L'onglet Entraide**, de haut en bas :
  - **personnages joués** : portrait, pseudo, classe, niveau, éléments (pastille et nom), lien Dofusbook ;
  - **métiers** par personnage, triés par niveau, avec l'icône. Un personnage sans métier affiche « aucun métier » ;
  - **donjons** en trois colonnes :
    - « Peut faire passer » (or), « Partant pour y aller » (bleu), « Cherche à faire » (rose) ;
    - chaque colonne montre 5 donjons, avec l'image du boss, le niveau et le badge « + Expé ». Ensuite, « et n autre(s) » ;
    - un bouton « Tout afficher » ;
  - **succès visés**, groupés par donjon : image du boss, nom, niveau, et les succès en puces, avec la description du challenge au survol et au focus ;
  - **disponibilités** (grille de 7 jours sur 4 créneaux), **envies** et **rôle en groupe** ;
  - **peut aider pour** et **cherche de l'aide pour**, avec leurs puces et leur note.
- **Le profil vide** : « {pseudo} n'a pas encore complété son profil d'entraide. », avec l'explication de la maquette.
- Dans **sa propre fiche**, un lien « Modifier mon profil » mène à `/profil`.

### L2 : Mon profil (`/profil`, `ProfileView.vue`, réécrit au style Royaume)
- **Colonne de gauche**
  - **Mon personnage** : portrait, pseudo, classe, rang ; « Renommer » et « Changer de classe » (les fonctions actuelles) ; compte Ankama masqué ; ancienneté et prochain palier (le compte à rebours actuel).
  - **Profil d'entraide** : le pourcentage, les 6 étapes cochées, et « Compléter » sur celles qui manquent.
  - **Compte et connexion** : les trois cas de la maquette.
    - Discord relié : bouton « Délier », avec une confirmation.
    - Non relié : « Lier mon Discord ».
    - Créé par Discord, sans mot de passe : « Délier » désactivé, avec l'explication, et « Définir un mot de passe ».
- **Colonne de droite**
  - **Mes personnages et leurs métiers** : niveau en saisie directe et éléments.
    - « Modifier » ouvre l'édition : niveau de chaque métier, ×, « + Ajouter un métier… » et Dofusbook.
    - Renommer une mule et changer sa classe restent possibles, comme aujourd'hui.
  - **Contact et disponibilités** et **Envies et rôle**.
  - **Mes donjons** : quatre compteurs (partant, je fais passer, je cherche, succès visés) et « Modifier mes donjons », qui ouvre l'étape Donjons du parcours.
  - **Entraide** : les puces et les deux notes.
- **L'enregistrement** :
  - chaque section s'enregistre **à la modification**, avec un délai de 600 ms pour les champs texte ;
  - la mention « enregistré ✓ » s'affiche dans la section ;
  - une erreur garde la valeur saisie et affiche un message, sans rien effacer.

### L3 : le parcours (`/profil/parcours`, nouvelle vue)
- **La page** : à gauche, la liste des 8 écrans (Bienvenue, puis 6 étapes, puis Terminé), avec les mentions « obligatoire » ou « facultative » ; en haut à droite, l'anneau de progression.
- **Les boutons** : « Enregistrer et continuer → » valide l'étape **côté serveur**, puis passe à la suivante. Il y a aussi « Précédent », « Passer cette étape » (facultatives seulement) et « Plus tard » (retour à l'accueil).
- **Bienvenue** : trois encadrés (à quoi ça sert, qui le voit, combien de temps).
- **Personnages joués** : pour le principal et chaque mule, le niveau, les éléments (5 boutons) et le lien Dofusbook (facultatif).
- **Métiers**
  - Les onglets des personnages, avec le nombre de métiers de chacun.
  - Les tuiles des 20 métiers par catégorie.
  - À droite, la liste des métiers du personnage : niveau en saisie, raccourcis 50, 100, 150 et 200, et ×.
  - Une case « Je n'ai aucun métier pour l'instant ».
  - « Continuer » est bloqué sans métier et sans cette case.
- **Contact et disponibilités** : « Lier mon Discord » (ou l'état relié), le vocal (Oui, Parfois, Non), les langues, et la grille de 7 jours sur 4 créneaux avec les préréglages « Soirs de semaine », « Le week-end » et « Tout effacer ».
- **Donjons**
  - Les filtres : la tranche de niveau (Tous, 1–50, 51–100, 101–150, 151–190, 191–200), la zone et une recherche.
  - « Je suis partant pour tous les donjons jusqu'au niveau N » : ne remplace rien de ce qui est déjà coché.
  - Le bandeau des trois états, avec leur définition et leur compteur, et le nombre de succès visés.
  - **Une ligne par donjon** : niveau, image du boss, nom, zone et nom du boss, case « Expédition » (si le donjon en a une, active seulement avec PARTANT ou CARRY), le groupe des trois états, et un **bouton « Succès »** dans sa propre colonne. Ce bouton affiche « (n) » sans succès visé, ou une pastille « k / n » quand il y en a. Il est masqué si le donjon n'a aucun succès.
  - **Le panneau des succès** : le bouton « Succès » l'ouvre sous la ligne. Il liste chaque succès avec une case, son nom court et la description du challenge.
  - La liste défile dans un cadre. Elle doit rester fluide avec 132 lignes ; si besoin, une liste virtualisée.
- **Envies et rôle**, **Entraide** : des puces, et deux notes de 500 caractères au plus.
- **Terminé** : quatre compteurs, l'avertissement s'il reste une étape obligatoire, et les liens vers la fiche, le profil et l'accueil.

### L4 : l'accueil (`HomeView.vue`)
- **La proposition à la connexion**
  - C'est une fenêtre modale, proposée **une seule fois**, quand `onboarding.prompted` est faux et que le parcours n'est pas terminé.
  - Elle a deux boutons : « Commencer » et « Plus tard ».
  - Dans les deux cas, on appelle `POST /me/onboarding/prompted`.
- **La carte « Complète ton profil »**
  - Elle se place **en tête des blocs** tant que le parcours n'est pas terminé, puis tant que le profil n'est pas à 100 %, avec un texte qui suit l'avancement (maquette).
  - « Plus tard » et × la masquent, via `dismiss-card`. Le choix est **enregistré sur le compte**.
  - Elle disparaît à 100 %.
- **Les cartes « Bientôt »** (`ComingSoonCard`) restent, y compris celle de l'annuaire d'entraide, jusqu'au lot 3.2.

### L5 : la connexion (l'écran actuel de connexion et d'inscription)
- On ajoute le bouton Discord **au-dessus** du formulaire actuel, avec le séparateur « ou avec ton identifiant ».
- On ajoute les écrans « Discord non relié », « Relier à mon compte », « Je suis nouveau » et « Discord déjà pris », avec des routes en français, par exemple `/connexion/discord`.
- La phrase sur les données lues par Discord figure sous le formulaire.

### L6 : le mobile (375 px)
- Une seule colonne, avec une **barre d'action collée en bas** dans le parcours.
- Les tuiles de métiers par 4.
- **Une carte par donjon**, avec trois boutons d'état de même largeur, d'au moins 40 px de haut.
- La fiche publique en plein écran, sans la figure animée. Les donjons y sont des sections dépliables.

## 7. Tests

**Côté serveur (PHPUnit)**
- **Les droits** :
  - modifier les métiers ou le profil du personnage d'un autre membre est refusé (403) ;
  - `discordId` n'apparaît que pour `ROLE_SUPER_ADMIN` et plus.
- **Les validations** : niveau hors bornes ; code de tag inconnu ; succès d'un autre donjon ; Expédition sans `has_expedition` ; Expédition avec CHERCHE.
- **Le parcours** : `completed_at` se renseigne exactement quand les trois étapes obligatoires sont validées ; l'étape `jobs` passe avec `noJobs`.
- **L'échange principal ↔ mule** : il déplace bien le profil et les métiers.
- **La synchronisation dofusdb** (sur un faux client HTTP qui rejoue `docs/design/donnees/`) :
  - les exclusions ;
  - les catégories ;
  - le classement des donjons : 132 classiques, 40 avec Expédition ;
  - les succès : sans la simple Victoire, sans les doublons entre donjons, noms des donjons à deux boss (580 au total) ;
  - une seconde exécution ne change rien ;
  - une entrée disparue devient inactive.
- **Discord** :
  - connexion avec un compte relié ;
  - connexion avec un compte non relié (ticket) ;
  - conflit de liaison ;
  - `state` invalide ;
  - code d'échange réutilisé ;
  - suppression de la liaison refusée sans mot de passe ;
  - connexion par identifiant refusée pour un compte sans mot de passe.

**Côté front**
- Des captures à 1440 et 375 px de chaque écran, à comparer aux maquettes.

## 8. Préparé pour le lot 3.2, mais hors de ce lot
- **Les index rendent ces recherches directes** :
  - « qui a Bricoleur 200 ? » : `character_job (job_id, level DESC)` ;
  - « qui fait passer tel donjon ? » : `member_dungeon (dungeon_id, status)` ;
  - « qui vise le Duo de Tal Kasha ? » : `member_achievement_target (achievement_id)` ;
  - « qui joue le jeudi soir ? » : `member_availability (day, slot)` ;
  - « qui aide en forgemagie ? » : `member_tag (kind, code)`.
- **Ne pas coder** :
  - la page de recherche ;
  - les notifications Discord ;
  - les titres de guilde.

## 9. Étape 6 : la table ronde modifie un profil, et le mot de passe oublié (13 décembre 2026)

**Les décisions de Damien**
- **Édition ciblée**, pas d'usurpation de session : la table ronde (`ROLE_SUPER_ADMIN`, `ROLE_OWNERS`, `ROLE_DAMS`) modifie le **profil d'entraide** d'un membre, rien d'autre (ni mot de passe, ni Discord, ni carte de l'accueil).
- **Trace : le journal seulement.** Une ligne dans la chronique du personnage, visible de la table ronde ; rien n'est montré au membre.
- **Mot de passe oublié : Discord et lien.** Le site ne connaît aucune adresse e-mail. Le lien est généré par les **Owners seulement**, depuis la page Utilisateurs, et envoyé au membre en message privé Discord.

### Modifier le profil d'un membre
- **Serveur** : chaque route `/me/…` du profil a une jumelle `/members/{characterId}/profile[…]` (GET, PUT, `played/{type}/{id}[/jobs]`, `dungeons`, `achievement-targets`, `onboarding/steps/{step}`). Le compte visé est celui dont `character_id` vaut `{characterId}` (404 sinon) ; `ProfileEditVoter` (`PROFILE_EDIT`) autorise le propriétaire et `ROLE_SUPER_ADMIN` et plus (403 sinon). Le bloc `account` n'est pas renvoyé pour un autre compte.
- **Journal** : `profile.edited_by_lead`, avec les sections touchées (profil, personnages, métiers, donjons, succès, parcours), regroupées par heure, par lead et par membre.
- **`GET /members/{characterId}/help-profile`** renvoie `canEdit` : vrai pour la table ronde sur le profil d'un autre membre qui a un compte.
- **Front** : sur la fiche, « Modifier son profil » (et, sur un profil vide, « Remplir son parcours (table ronde) ») ouvre `/profil?membre={characterId}` ou `/profil/parcours?membre=…`. Un bandeau doré rappelle qu'on modifie le profil d'un autre, avec « Voir sa fiche » et « Revenir à mon profil ». « Mon personnage » et « Compte et connexion » sont masqués. Les enregistrements différés gardent le membre visé au moment de la modification, même si l'on change de page aussitôt.

### Mot de passe oublié
- **Par Discord** : `/auth/discord/exchange` émet un JWT marqué `amr: discord`. Pendant 15 minutes, `POST /me/password` accepte un nouveau mot de passe **sans l'ancien**. Le front le sait par une marque en `sessionStorage` (14 minutes) ; si le serveur réclame l'ancien malgré tout, le champ revient.
- **Par lien** :
  - `POST /admin/users/{id}/password-reset` (`ROLE_OWNERS`) renvoie `{url, expiresAt, username}` ; l'adresse est `SITE_URL/mot-de-passe/{jeton}`, montrée une seule fois ;
  - table `password_reset_ticket` (migration `Version20261213120000`) : empreinte SHA-256 du jeton, compte, auteur, échéance (24 h) ; un nouveau lien annule le précédent ;
  - `GET` et `POST /password-reset/{jeton}` sont **publics** (`access_control`), limités à 10 requêtes par minute et par adresse IP (`password_reset`) ;
  - à l'usage : nouveau mot de passe, `forceDisconnectAt` (les sessions ouvertes sont coupées), liens du compte supprimés ;
  - journal : `account.password_reset_link` et `account.password_reset`, table ronde seulement.
- **Écrans** :
  - connexion : « Mot de passe oublié ? » sous le formulaire ;
  - `/mot-de-passe-oublie` : les deux voies ; « Se connecter avec Discord » ramène sur `/profil` et ouvre directement la fenêtre du mot de passe ;
  - `/mot-de-passe/{jeton}` : compte, échéance, nouveau mot de passe et confirmation ; message clair si le lien a servi ou expiré ;
  - Utilisateurs : bouton « Mot de passe » (masqué sur un compte Dams pour qui n'est pas Dams), fenêtre « Générer le lien », puis le lien, « Copier le lien » et son échéance.

### Tests
- `MeApiTest` : la table ronde modifie le profil d'un membre (et le journal), un membre ne le peut pas, `canEdit`.
- `PasswordResetTest` : usage unique, annulation par un nouveau lien, expiration, droits (membre, enrôleur, table ronde refusés ; Dams protégé), limite de débit, connexion Discord récente ou ancienne.
- Front : `profileTarget.test.js` (le membre visé suit les enregistrements différés), `discordLogin.test.js`.
- Captures : `docs/design/captures/profil-etape6/`.

## 10. Étape 7 : les notifications du salon recrutement (13 décembre 2026)

**Les décisions de Damien**
- Les deux messages partent dans le **salon recrutement**, comme le recrutement d'un membre ou l'ajout d'une mule, par un **nouveau webhook n8n** : `https://n8n.neitosden.fr/webhook/recrutement`.
- « Nouveau compte » est **déplacé** du salon site-web vers le salon recrutement. « Rôle modifié » et « Compte supprimé » restent dans site-web.
- « Profil complété » : **comptes récents seulement**, avec un **résumé et un lien** vers la fiche.

### Les messages (`App\Notification\RecruitmentNotifier`)
Même forme que les autres salons (`DiscordPublisher`) : `{event, embeds: [ … ], data: { …, link }}`. n8n n'a qu'à transmettre `embeds` au salon.

- **`account_created`**, « 🆕 Nouveau compte sur le site », à chaque inscription (`POST /register`, avec mot de passe ou avec Discord) :
  - personnage lié et rôle ; alerte « ⚠️ À vérifier » si le rôle dépasse Utilisateur ;
  - « avec Discord » et le pseudo Discord (« Nom (@pseudo) ») quand le compte vient de Discord ; **jamais l'ID** ;
  - le titre mène à la fiche (`/membres?fiche={characterId}`), ou à `/utilisateurs` sans personnage.
- **`profile_completed`**, « ✅ Profil complété » :
  - **quand** : la première fois que les étapes obligatoires sont faites (`onboarding_completed_at` passe de vide à renseigné). Revalider une étape plus tard n'envoie rien ;
  - **qui** : seulement les comptes dont `user.created_at` est renseigné, c'est-à-dire créés après la mise en ligne. Les membres déjà inscrits qui remplissent leur profil n'envoient rien ;
  - **contenu** : personnage principal et autres personnages (classe, niveau, éléments), métiers et niveaux, disponibilités par jour, vocal, langues, envies, rôle en groupe, aide proposée et cherchée, pseudo Discord. Une rubrique vide est omise. Les notes libres ne sont pas reprises ;
  - si la table ronde a validé la dernière étape à la place du membre (§ 9) : « Dernière étape validée par la table ronde (X) ».
- Une notification n'empêche jamais l'action : si n8n ne répond pas, l'erreur est journalisée et l'inscription ou l'étape réussit quand même (`NotificationService`).

### Le modèle
- `user.created_at` (migration `Version20261213130000`), renseigné par `POST /register`, vide pour les comptes antérieurs.

### À configurer
- **n8n** : créer le flux du webhook `recrutement`, qui transmet les `embeds` reçus au salon Discord recrutement (une copie du flux `mule_import` convient). Tant qu'il n'existe pas, le site fonctionne, mais ces deux messages sont perdus.
- **Après la mise en ligne**, plus aucun « Nouveau compte » n'arrive dans site-web.

### Tests
- `RecruitmentNotificationsTest` : inscription par Discord (pseudo, sans ID), profil complété une seule fois avec son résumé, ancien compte silencieux, dernière étape validée par la table ronde, compte sans personnage.
- `DiscordChannelsTest` : « Nouveau compte » part dans recrutement, plus dans site-web.
