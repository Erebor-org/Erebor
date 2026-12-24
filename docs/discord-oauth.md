# Connexion et liaison Discord

Le lot 08 ajoute « Se connecter avec Discord » et « Lier mon Discord » (spec : `docs/specs/08-profil-onboarding.md`, § 5). La connexion par identifiant et mot de passe ne change pas.

Tant que l'application Discord n'est pas configurée, le site fonctionne normalement. Les boutons Discord affichent alors « pas encore configuré ».

## Ce que le site demande à Discord

- Deux autorisations : **`identify`** (identifiant, pseudo, nom affiché, avatar) et **`guilds.members.read`** (pour savoir si le compte est sur le serveur de la guilde, et s'il porte le rôle « membre » ou celui des anciens).
- **Jamais l'e-mail.**
- Le jeton d'accès Discord sert uniquement au retour de Discord. Il n'est ni gardé ni journalisé.
- La présence sur le serveur est **affichée seulement**, sur la fiche pour la table ronde et dans la page Utilisateurs. **Elle ne bloque rien.**
- Des rôles, le site ne garde que deux réponses par oui ou non : « membre » et « ancien » (rôle « Invité »). Elles sont relues à chaque connexion par Discord. Si Discord ne répond pas, les anciennes valeurs restent ; délier Discord les efface.

## 1. Créer l'application Discord (Damien)

1. Ouvrir <https://discord.com/developers/applications> avec le compte qui administrera l'application, puis **New Application**. Nom : « Erebor », par exemple, car c'est ce nom que les membres verront sur l'écran d'autorisation. On peut ajouter l'icône de la guilde.
2. Onglet **OAuth2** :
   - noter le **Client ID** ;
   - **Reset Secret**, puis noter le **Client Secret**. Il ne s'affiche qu'une fois ; c'est un secret ;
   - dans **Redirects**, ajouter les deux adresses de retour, à l'identique :
     - `https://api.erebor-dofus.fr/auth/discord/callback`
     - `http://localhost:8000/auth/discord/callback` (pour tester en local)
   - laisser **Public Client** désactivé.
3. **Aucun bot n'est nécessaire** : `guilds.members.read` se lit avec le jeton du membre.
4. L'identifiant du serveur (**Guild ID**) : dans Discord, Paramètres → Avancés → activer le **mode développeur**. Ensuite, clic droit sur le serveur de la guilde → **Copier l'identifiant du serveur**.

## 2. Configurer la production

Dans le dépôt GitHub, **Settings → Secrets and variables → Actions** :

| Nom | Type | Valeur |
|---|---|---|
| `DISCORD_CLIENT_ID` | variable | le Client ID |
| `DISCORD_GUILD_ID` | variable | l'identifiant du serveur |
| `DISCORD_CLIENT_SECRET` | **secret** | le Client Secret |

- `DISCORD_CLIENT_ID` et `DISCORD_GUILD_ID` sont aussi acceptés en **secret** (la variable l'emporte si les deux existent). Ils doivent être définis au niveau du **dépôt** : le déploiement ne lit ni les *Environments* ni les réglages d'organisation non partagés avec le dépôt.
- Chaque déploiement vérifie les trois réglages : s'il en manque un, le run affiche l'avertissement « Discord non configuré » (sans bloquer). Après les avoir ajoutés, relancer le dernier run « CD » (*Re-run all jobs*) : les réglages ne sont lus qu'au déploiement.
- Le déploiement (`.github/workflows/deploy.yml`) les passe à Helm avec `--set-string`. Avec `--set`, Helm transformerait les identifiants de 18 chiffres en nombres à virgule.
- Les deux rôles (lot 16) sont déjà dans `ops/helm/values.prod.yaml` : `DISCORD_ROLE_MEMBER_ID` et `DISCORD_ROLE_FRIEND_ID`. Si un rôle est recréé sur Discord, son identifiant change : le corriger là. Vides, le site ne reconnaît personne : un enrôleur vérifie chaque demande.
- L'adresse de retour est déjà fixée dans `ops/helm/values.prod.yaml` (`DISCORD_REDIRECT_URI`).
- Le site renvoie ensuite vers `SITE_URL` (par défaut `https://erebor-dofus.fr`).
- Rien d'autre à faire : la table `discord_auth_ticket` est créée par la migration `Version20261211140000`, au déploiement.

## 3. Tester en local

Dans `backend/.env.local` (ce fichier n'est pas commité) :

```
DISCORD_CLIENT_ID=…
DISCORD_CLIENT_SECRET=…
DISCORD_GUILD_ID=…
DISCORD_ROLE_MEMBER_ID=821442521334939678
DISCORD_ROLE_FRIEND_ID=821457248969556029
DISCORD_REDIRECT_URI=http://localhost:8000/auth/discord/callback
SITE_URL=http://localhost:5173
```

En dev (`APP_ENV=dev`), `SITE_URL` vaut `http://localhost:5173` par défaut (`config/services.yaml`, bloc `when@dev`) : le retour de Discord, et le message « Discord n'est pas disponible » tant que les identifiants manquent, restent sur le front local. La ligne `SITE_URL` ne sert que si le front tourne ailleurs.

## Comment ça marche

### Se connecter avec Discord

1. Le bouton ouvre `GET /auth/discord/start?mode=login` sur l'API.
   - Le serveur crée un `state` à usage unique (10 minutes), enregistré en base (empreinte SHA-256 seulement).
   - Il le pose aussi dans un cookie `HttpOnly` (`SameSite=Lax`, chemin `/auth/discord`), qui le lie à ce navigateur.
   - Puis il renvoie vers Discord.
2. Discord revient sur `GET /auth/discord/callback`. Le `state` doit être à la fois celui du cookie et celui de la base, sinon : `/connexion/discord?erreur=etat`.
3. Ensuite, deux cas :
   - **le Discord est déjà relié à un compte** : le pseudo, la présence sur le serveur et les deux rôles sont mis à jour. Le front reçoit `/connexion/discord?code=…`, un code valable 60 secondes, à usage unique. Il l'échange contre le JWT avec `POST /auth/discord/exchange` (même réponse que `/login`). **Le JWT ne passe jamais dans l'URL** ;
   - **le Discord n'est relié à aucun compte** : le front reçoit `/connexion/discord?ticket=…` (30 minutes). `POST /auth/discord/ticket` dit qui est ce Discord. Puis la personne choisit (lot 16, « Qui frappe à la porte ? ») :
     - « **J'ai déjà un compte** » : il se connecte par identifiant, puis le front envoie `POST /auth/discord/ticket/link` ;
     - « **Je suis dans la guilde** » ou « **J'ai quitté la guilde** » : elle tape son pseudo exact (`POST /entree/recherche`), puis `POST /entree/relier`. Avec le bon rôle Discord, la fiche est reliée tout de suite ; sinon, une demande part dans le salon recrutement ;
     - « **Je découvre le site** » : `POST /entree/personnage` crée son personnage, hors de la guilde.
     - Dans ces trois cas, le compte est créé sans mot de passe, et son identifiant est tiré du pseudo. Les trois routes `/entree/*` partagent avec `POST /register` une limite de 10 essais par minute et par adresse IP.
4. Les autres retours d'erreur :
   - `?erreur=annule` : refus sur Discord ;
   - `?erreur=discord` : Discord a refusé le code ;
   - `?erreur=indisponible` : pas configuré.

### Lier mon Discord (profil, parcours)

1. `POST /me/discord/link/start` renvoie une adresse `…/auth/discord/start?mode=link&intent=…`, valable 60 secondes et à usage unique. Le front l'ouvre.
2. Au retour, le serveur renvoie vers `/profil?discord=…` :
   - `relie` : le Discord est relié ;
   - `pris` : ce Discord est relié à un autre compte ;
   - `autre` : ce compte est déjà relié à un autre Discord ;
   - `annule`, `expire` ou `discord` : la liaison n'a pas abouti.

### Délier et mot de passe

- `DELETE /me/discord` délie le Discord. C'est **refusé (409)** si le compte n'a pas de mot de passe : sans Discord, il ne pourrait plus se connecter.
- Le front propose alors `POST /me/password`, pour **définir** un mot de passe. Pour le **changer**, le mot de passe actuel est exigé, **sauf dans les 15 minutes qui suivent une connexion par Discord** (voir « Mot de passe oublié »).
- Un compte sans mot de passe qui tente `/login` reçoit un 401 avec `code: discord_only`.
- Page Utilisateurs (`ROLE_OWNERS`) : badge « Discord relié », présence sur le serveur au survol, et « Délier » (`DELETE /admin/users/{id}/discord`). Le même refus s'applique aux comptes sans mot de passe.

### Mot de passe oublié (étape 6)

Le site ne connaît aucune adresse e-mail. Deux voies, expliquées sur `/mot-de-passe-oublie` (lien « Mot de passe oublié ? » de la page de connexion) :
- **Le compte est relié à Discord** : on se connecte avec Discord. Le jeton émis par `/auth/discord/exchange` porte `amr: discord` ; pendant 15 minutes, `POST /me/password` n'exige pas l'ancien mot de passe. Depuis `/mot-de-passe-oublie`, Discord ramène sur `/profil` et ouvre directement la fenêtre du mot de passe.
- **Sinon** : un Owner ouvre la page Utilisateurs, bouton « Mot de passe », « Générer le lien », et l'envoie au membre en message privé Discord. Le lien `/mot-de-passe/{jeton}` vaut 24 heures et sert une seule fois ; en générer un nouveau annule l'ancien. À l'usage, les sessions ouvertes du compte sont coupées. Un compte `ROLE_DAMS` ne reçoit un lien que d'un `ROLE_DAMS`.

### Salon recrutement

Un compte de membre créé avec Discord est annoncé dans le salon recrutement : « vient de créer un compte avec Discord », avec le pseudo Discord (jamais l'ID). Voir la spec, § 10. Une demande à vérifier y envoie un seul message ; un voyageur n'en envoie aucun.

### Journal

`discord.linked` et `discord.unlinked` s'inscrivent dans la chronique du membre, quand le compte a un personnage. La génération et l'usage d'un lien de mot de passe (`account.password_reset_link`, `account.password_reset`) y figurent aussi, **visibles de la table ronde seulement**.

## Sécurité, en bref

- Limite de débit sur toutes les routes `/auth/discord/*` : 30 requêtes par minute et par adresse IP. Elle est comptée **par pod**, car le cache est un dossier par pod.
- L'adresse IP est la vraie adresse du visiteur : Symfony lit `X-Forwarded-For` quand la requête arrive d'un proxy des réseaux privés (la passerelle du cluster, puis nginx), et seulement dans ce cas (`trusted_proxies: private_ranges` dans `framework.yaml`). Sans cela, toute la guilde partagerait la limite de la passerelle.
- `state`, intentions, codes et tickets :
  - en table, jamais en clair (empreinte SHA-256) ;
  - à usage unique ;
  - les jetons expirés sont purgés à chaque nouvelle écriture.
- Un Discord ne peut être relié qu'à un seul compte (index unique sur `user.discord_id`).
- Liens de mot de passe : en table (`password_reset_ticket`), empreinte SHA-256 seulement, 24 h, usage unique ; pages publiques limitées à 10 requêtes par minute et par adresse IP (par pod, comme Discord).
- Le pseudo et l'avatar Discord sont visibles de tous les membres connectés (décision du 13 décembre 2026 ; l'adresse de l'avatar contient l'ID). L'ID et la présence sur le serveur ne sont renvoyés qu'à la table ronde (`ROLE_SUPER_ADMIN` et plus) et au membre lui-même.
- Limite connue : quelqu'un qui obtiendrait l'adresse « Lier mon Discord » d'un autre membre, dans les 60 secondes où elle est valable, pourrait y relier son propre Discord. Discord montre l'écran d'autorisation, et le membre peut délier depuis son profil.

## À vérifier au premier essai réel

- Le site demande `prompt=none` : Discord ne doit pas redemander l'autorisation à chaque connexion. Si Discord renvoie une erreur au tout premier passage, retirer ce paramètre dans `App\Discord\KnpuDiscordGateway::authorizationUrl()`.
- Les écrans du front (`/connexion/discord`, et les retours sur `/profil`) arrivent à l'étape 4 du lot. D'ici là, le retour de Discord tombe sur une page inconnue du front.
