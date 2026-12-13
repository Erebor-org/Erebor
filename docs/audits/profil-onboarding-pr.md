# PR : Profil, parcours d'accueil et Discord

Branche `feature/profil-onboarding` → `main`. Titre proposé : « Profil, parcours d'accueil et connexion Discord (lot 08) ».

Lot 08 : 0.4 Entraide, 2.3 Fiche publique du membre et 3.3 Parcours du nouveau membre (base). Spec : `docs/specs/08-profil-onboarding.md` (§ 9 et § 10 pour les étapes 6 et 7). Discord : `docs/discord-oauth.md`.

## Ce qui a changé

**Référentiels Dofus 3 (étape 1)**
- Tables des métiers, donjons et succès, remplies par `app:dofusdb:sync` (au premier déploiement, puis par un CronJob mensuel). Le site n'appelle jamais dofusdb pendant la navigation.
- `GET /referentials/*` avec ETag. Icônes des 20 métiers et portraits des 130 boss commités (© Ankama Games en pied de page).

**Profil d'entraide (étape 2)**
- Personnages joués (niveau, éléments, Dofusbook), métiers, donjons (bleu ✓, or ★, rose loupe), succès visés, disponibilités, tags, notes.
- Routes `/me/*` (le propriétaire seulement, vérifié côté serveur) et `GET /members/{id}/help-profile`. Fin du parcours décidée côté serveur. L'échange principal ↔ mule déplace profil et métiers.

**Discord (étape 3)**
- « Se connecter avec Discord », « Lier mon Discord », création de compte par Discord sans mot de passe. Autorisations `identify` et `guilds.members.read`, jamais l'e-mail.
- `state`, codes et tickets en table (`discord_auth_ticket`), empreinte seulement, usage unique. Limite de débit.
- Page Utilisateurs : badge « Discord relié » et « Délier ».
- Pseudo et avatar Discord visibles des membres ; ID et présence sur le serveur réservés à la table ronde.

**Écrans (étapes 4 et 5)**
- Parcours guidé `/profil/parcours`, Mon profil au style Royaume, connexion restylée et `/connexion/discord`.
- Fiche du registre en deux onglets, Entraide (par défaut) et Registre.
- Proposition du parcours à la connexion et carte « Complète ton profil » sur l'accueil.

**La table ronde modifie un profil (étape 6a, 6b)**
- `ROLE_SUPER_ADMIN` et plus : « Modifier son profil » sur la fiche, `/profil?membre=` et `/profil/parcours?membre=`. Routes `/members/{characterId}/profile/*`, `ProfileEditVoter`.
- Trace dans la chronique (`profile.edited_by_lead`), visible de la table ronde seulement.

**Mot de passe oublié (étape 6c, 6d)**
- Par Discord : après une connexion Discord, 15 minutes pour choisir un nouveau mot de passe sans l'ancien.
- Par lien : un Owner génère dans Utilisateurs un lien `/mot-de-passe/{jeton}` (24 h, usage unique, montré une fois) à envoyer en message privé. À l'usage, les sessions du compte sont coupées. Un compte Dams ne reçoit un lien que d'un Dams.
- « Mot de passe oublié ? » sur la page de connexion.

**Notifications du salon recrutement (étape 7)**
- « Nouveau compte » est **déplacé** du salon site-web vers le salon recrutement, avec « avec Discord » et le pseudo Discord (jamais l'ID).
- « Profil complété », avec un résumé du profil, pour les comptes créés après la mise en ligne (`user.created_at`).

**Limites de débit par vraie adresse**
- `trusted_proxies: private_ranges` (X-Forwarded-For seulement) : derrière la passerelle du cluster, chaque visiteur a sa limite.

## Migrations

Toutes idempotentes, lancées par `bin/deploy-migrate.sh` au déploiement : `Version20261211120000`, `…130000`, `…131000`, `…140000`, `Version20261213120000` (`password_reset_ticket`), `Version20261213130000` (`user.created_at`).

## Captures

`docs/design/captures/profil-etape4/`, `profil-etape5/` et `profil-etape6/`, à 1440 et 375 px.

## À configurer

- **GitHub, Settings → Secrets and variables → Actions** (déjà branchées dans `deploy.yml`, rien à faire dans Helm) :
  - variables `DISCORD_CLIENT_ID` et `DISCORD_GUILD_ID` ;
  - secret `DISCORD_CLIENT_SECRET`.
  Sans elles, le site marche et les boutons Discord affichent « pas encore configuré ».
- **n8n** : créer le flux du webhook `recrutement`, qui transmet les `embeds` au salon recrutement (copie du flux `mule_import`). Sans lui, « Nouveau compte » et « Profil complété » ne partent pas ; et « Nouveau compte » n'arrive plus dans site-web.
- **Discord Developer Portal** : l'adresse `https://api.erebor-dofus.fr/auth/discord/callback` est déjà déclarée.

## Ce qui reste ouvert

- Premier essai réel de la connexion Discord en production, juste après le déploiement.
- Vérifier en production que la passerelle envoie bien `X-Forwarded-For` (sinon, la limite de débit reste commune, comme avant).
- Contrainte d'unicité ou clé étrangère sur `user.character_id` : le contrôle des doublons reste à faire avant de la poser.
- Le lien « Mot de passe oublié ? » de la page de connexion n'a été vu qu'en code (session connectée pendant les essais).
- ESLint signale 9 erreurs déjà présentes sur `main`, dans des fichiers que ce lot ne touche pas (roues, anciennes notifications, `Kicker`, `Pagination`).

## Tests

Sur la branche fusionnée avec `main` :
- PHPUnit : 412 tests, tous verts (1 ignoré, comme avant).
- Vitest : 144 tests, tous verts.
- `vite build` : OK.

🤖 Generated with [Claude Code](https://claude.com/claude-code)
