# Spec 16 : les statuts et un personnage pour tous

> Lot 16, après le correctif des accès et avant le lot 15. Maquettes : rangée **V** du canevas, planches **V1, V2, V4** et V8 « Téléphone », https://claude.ai/artifact/KAHDHNKipUMwXkHvmjM67d. Captures : `docs/design/maquettes/acces-*.jpg`.
>
> **Le principe** : toute personne qui a un compte a un personnage. Une plaque dit d'où il vient : Membre, Ami de la Montagne ou Voyageur. Les lignes du registre (enrôleur, date d'arrivée, rang) n'existent que pour la guilde.
>
> Ce lot pose le socle. L'ouverture des jeux et de l'entraide vient aux lots 17 (les amis) et 18 (le public).

## 0. Les décisions (Damien, 24 décembre 2026)

| Sujet | Décision |
|---|---|
| Modèle | Un seul site, quatre statuts : Visiteur (sans compte), Voyageur, Ami de la Montagne, Membre. |
| Ancien « Invité » | Devient **Ami de la Montagne** (« Ami » en format court). Le libellé vit à un seul endroit du code. |
| Qui est Ami | Le rôle Discord des anciens fait foi (aujourd'hui « Invité »). |
| Personnage | Un voyageur ou un ami crée son personnage, montré comme ceux des membres, sans enrôleur ni date de recrutement. |
| Relier un membre | Rôle Discord « membre » : relié sans vérification. Sans ce rôle : un enrôleur vérifie (§ 4). |
| Recrutement | La case « Je cherche une guilde » (§ 5) et la page « Les portes » (§ 6) sont gardées. |
| Serveur de jeu | Erebor joue sur **Tylezia**. |
| Serveur Discord | `821401499653374012` (`DISCORD_GUILD_ID`). |

## 1. Ce qui existe (audit du 24 décembre 2026, `main` efe3e2e)

- `characters` exige un pseudo Ankama, un rang et une date de recrutement (`NOT NULL`). L'enrôleur est déjà facultatif.
- Une douzaine d'entités pointent vers `characters` : demandes d'entraide, profil d'entraide, métiers, inscriptions et résultats d'événements, avertissements, journal.
- Environ 115 requêtes SQL lisent `characters`, plus les requêtes n8n de `backend/n8n/`. Presque toutes supposent « personnage = membre ».
- `GET /register/characters` montre publiquement les membres sans compte, et n'importe qui peut choisir l'un d'eux.
- `KnpuDiscordGateway::inGuild()` appelle déjà la fiche du joueur sur le serveur Discord, mais n'en garde que le code de réponse.

## 2. Le modèle

**Même table pour tous.** Une seconde table obligerait à doubler toutes les relations, et à recopier le personnage le jour du recrutement.

| Colonne de `characters` | Changement |
|---|---|
| `circle` | Nouvelle, `NOT NULL`, défaut `GUILDE`. Valeurs : `GUILDE`, `EXTERIEUR`. |
| `rank_id`, `recruited_at`, `ankama_pseudo` | Deviennent facultatives. |
| `server` | Nouvelle, facultative : `TYLEZIA` ou `AUTRE`. `TYLEZIA` pour toutes les lignes existantes. |
| `seeks_guild` | Nouvelle, `NOT NULL`, défaut `false`. |

- **Contrainte en base** : `circle = 'GUILDE'` impose un rang, une date et un pseudo Ankama. Une ligne `EXTERIEUR` n'a ni rang, ni enrôleur, ni date de recrutement.
- **Un personnage ne redevient jamais `EXTERIEUR`.** Un ancien membre garde sa fiche `GUILDE` archivée, avec son passé.
- **Pseudo unique sur Tylezia**, membres et extérieurs confondus. Un personnage d'un autre serveur n'est pas concerné.

**Le risque principal** : un personnage extérieur qui apparaît dans le registre, les statistiques, la roue des membres, Erebordle, la Gazette, un classement ou un message Discord.

- Toute lecture de la guilde filtre `circle = 'GUILDE'`. Passe par une méthode ou un fragment commun, pas par 115 copies.
- À l'étape 0, compare avec l'autre solution : la table renommée, et une vue `characters` limitée à la guilde, pour que chaque requête existante reste fermée sans être touchée. Dis laquelle tu recommandes, avec ses effets sur Doctrine et les migrations.
- **Le test témoin** (§ 8) est obligatoire dans les deux cas.

## 3. Le statut d'un compte

Calculé par `App\Security\MemberAccess` (créé par le correctif), dans cet ordre :

1. **Membre** : son personnage est `GUILDE` et non archivé.
2. **Ami de la Montagne** : sinon, son Discord porte le rôle des anciens.
3. **Voyageur** : sinon.

- **Les rôles Discord** : lire `roles` dans la réponse de `GET /users/@me/guilds/{id}/member`. Ne garder que deux booléens sur `user` : `discord_is_member` et `discord_is_friend`, avec la date de lecture. Mis à jour à chaque connexion ou liaison Discord. Si Discord ne répond pas, les anciennes valeurs restent.
- **Configuration** : `DISCORD_ROLE_MEMBER_ID` et `DISCORD_ROLE_FRIEND_ID`. On compare des identifiants : renommer un rôle sur Discord ne casse rien.
- **Page Utilisateurs** : le statut est affiché, et un Meneur peut le forcer (Ami, Voyageur ou automatique).

**Les rôles Symfony**

- `ROLE_USER` garde son sens : membre. On ajoute `ROLE_VOYAGEUR` et `ROLE_AMI`, avec `ROLE_USER: [ROLE_AMI]` et `ROLE_AMI: [ROLE_VOYAGEUR]`.
- `User::getRoles()` n'ajoute plus `ROLE_USER` d'office : il dépend du statut. Un rôle de gestion le donne toujours, selon la règle du correctif.
- Une règle finale d'`access_control` refuse toute route non listée.

**Ce que ce lot ouvre à un Ami et à un Voyageur** : son compte, sa fiche, son personnage, Construis ton équipe sans le bloc « Dans la guilde », et la roue des nombres. Rien d'autre.

**Deux réglages** (`AppSetting`, page Utilisateurs, Meneurs) : « Ouvrir aux amis » et « Ouvrir aux voyageurs », **désactivés**. Tant qu'un réglage est coupé, ce statut voit la page du correctif (V8). Un Meneur les allume aux lots 17 et 18.

## 4. Entrer sur le site (V1)

Après « Se connecter avec Discord », sans compte relié : **« Qui frappe à la porte ? »**, trois choix. Le ticket Discord de 10 minutes existe déjà ; passe-le à 30 minutes pour laisser le temps de remplir la fiche.

**« Je suis dans la guilde »**
- On tape son pseudo exact. Le site ne montre plus la liste des membres sans compte : `GET /register/characters` est supprimé.
- Rôle Discord « membre » : le compte est relié tout de suite, et le salon recrutement en est prévenu.
- Sans ce rôle : une demande part chez les enrôleurs (§ 6). En attendant, la personne est Voyageur.
- Personnage déjà relié à un autre compte : refus, avec « Écris à la table ronde ».

**« J'ai quitté la guilde »**
- On tape son ancien pseudo. Fiche archivée trouvée et rôle des anciens : relié tout de suite. Sans le rôle : demande aux enrôleurs.
- Aucune fiche à ce nom : on crée un personnage, comme un voyageur. Le rôle Discord en fait un Ami.

**« Je découvre le site »** : la création de personnage (§ 5).

**L'inscription par identifiant et mot de passe** reste, pour « Je suis dans la guilde » seulement, et passe toujours par la demande à un enrôleur. Les comptes existants ne changent pas.

**Limite de débit** sur la recherche de pseudo (elle ne doit pas servir à parcourir le registre) : 10 par minute et par adresse. Une recherche sans résultat et une recherche refusée donnent la même réponse.

## 5. Créer son personnage (V1, écran 2)

| Champ | Règle |
|---|---|
| Pseudo en jeu | Obligatoire. Mêmes contrôles qu'à l'enrôlement. |
| Serveur | Tylezia (par défaut) ou « Un autre ». |
| Classe, apparence, niveau | Classe obligatoire. Apparence et niveau comme sur le profil. |
| Je cherche une guilde | Tylezia seulement, décochée au départ. |
| Pseudo Ankama | Demandé seulement si la case est cochée. Vu des enrôleurs et de la table ronde. |

- La fiche se dessine en direct à droite.
- **Pseudo déjà pris sur Tylezia** : « Ce pseudo est dans le registre », avec « C'est moi » (retour au § 4) ou « Changer de pseudo ».
- **Blacklist** : pseudo et pseudo Ankama comparés. Refus neutre, sans raison, et la table ronde est prévenue.
- Un compte a un personnage principal. Les autres personnages viendront au lot 17, avec la table des mules.
- Il le modifie ensuite depuis « Mon profil ».

## 6. Les portes de la Montagne (V4)

Nouvelle page `/portes` dans Outils, `ROLE_ADMIN` et plus, avec un compteur. Trois onglets :

1. **Demandes à vérifier** : personnage, ancienneté, enrôleur, pseudo Discord, rôle vu. « Valider » ou « Refuser ». Un message dans le salon recrutement par demande.
2. **Voyageurs qui cherchent une guilde** : ceux de Tylezia qui ont coché la case. « Recruter » ou « Voir la fiche ».
3. **Amis de la Montagne** : la liste, avec leur passé dans la guilde.

Toute validation est journalisée. La table ronde peut délier un compte relié par erreur.

**Recruter un voyageur** (V4, écran 3)
- Le formulaire d'enrôlement s'ouvre prérempli. L'enrôleur ajoute la date et confirme que la personne est bien celle du Discord.
- **La même ligne** passe à `GUILDE`, avec rang de départ, enrôleur et date. Le compte reste relié : titres, séries, métiers et stuffs suivent.
- La Renommée gagnée avant l'arrivée ne compte pas dans les classements de la guilde.
- « Ajouter un membre » fait la même proposition quand le pseudo saisi est celui d'un voyageur. Si ce n'est pas la même personne, l'enrôleur coche « Ce n'est pas lui » : le voyageur est invité à changer de pseudo, et le membre est créé.
- Les messages « nouveau membre » partent à ce moment, jamais à la création d'un voyageur.

**Quitter la guilde** : l'archivage ne change pas. Le statut est recalculé tout de suite, et le compte perd l'accès aux données de la guilde.

## 7. L'affichage (V2)

- **La plaque** (`StatusPlate.vue`) : une icône et un nom. Membre en or, avec son rang comme aujourd'hui ; Ami en argent (`--er-medal-silver`) ; Voyageur en bronze (`--er-medal-bronze`). Jamais la couleur seule. Le liseré du portrait suit.
- **Les libellés** dans un seul fichier de chaque côté (`MemberStatus.php`, `memberStatus.js`), en format long et court (« Ami »).
- **La fiche** :
  - Membre : aucun changement.
  - Ami : « En guilde de… à… », serveur, sans rang. Le reste du registre n'est vu que des enrôleurs.
  - Voyageur : « Sur le site depuis », serveur, « cherche une guilde ».
- **Qui voit la fiche d'un voyageur** : lui, les enrôleurs et la table ronde. Celle d'un ami : aussi les membres.
- **Le menu** : `navFor()` reçoit le statut. L'accueil des amis et des voyageurs (V3) arrive avec les lots 17 et 18 ; ici, une version courte avec leur fiche et les deux outils ouverts.

## 8. Les tests

- **Le témoin** : un personnage `EXTERIEUR` nommé « Témoin » en base. Chaque route de la guilde, chaque commande planifiée et chaque message Discord ou requête n8n est appelé ; « Témoin » n'y apparaît jamais, et aucun compte n'augmente.
- **La matrice** : chaque route de l'API, avec les quatre statuts et les rôles de gestion. Une route sans règle fait échouer le test.
- Le statut : les trois cas, l'ordre, le forçage, Discord en panne, l'archivage, la réintégration.
- L'entrée : chaque chemin du § 4, pseudo déjà relié, blacklist, ticket expiré, limite de débit.
- Le recrutement : même identifiant de personnage avant et après, compte toujours relié, un seul message Discord.
- La migration : le nombre de membres, de rangs et de mules est identique avant et après.
- Vitest : la plaque, le menu par statut, le formulaire, l'aperçu.

## 9. Hors de ce lot

- Jeux, entraide et événements pour les amis : lot 17 (V3 « Ami », V5, V6).
- Page publique, comptes voyageurs ouverts, partage d'équipe, suppression de son compte, confidentialité : lot 18 (V3, V6, V7).
- Entraide avec les voyageurs de Tylezia : lot 19, facultatif.
