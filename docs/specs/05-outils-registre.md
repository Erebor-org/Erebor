# Spec 05 : les outils du registre (pages admin au style outil)

> Lot 2.5 de la roadmap. Il fait suite au registre (specs 03 et 04, déjà en production).
>
> **Maquette** : `docs/design/maquettes/outils-registre.maquette.html` (artboard **I** du canevas). Elle contient un sélecteur « Voir la page comme : Enrôleur / Main du roi · Conseiller / Meneur », **réservé à la maquette**.
>
> **Captures** : `docs/design/maquettes/outils-*.jpg`, une par outil, plus les formulaires ouverts.
>
> **Règle d'or : aucune fonction actuelle de ces pages ne disparaît.** On garde les URL, les endpoints et les droits. On change la présentation et on regroupe les pages sous un même menu.

## 1. Le principe

Les 7 pages d'administration liées au registre sont aujourd'hui dans l'ancien style. Elles deviennent **un ensemble cohérent, « les outils du registre »** :

- **Un gabarit commun** (`RegistreToolsLayout`). À gauche, une colonne « Outils du registre » liste chaque outil avec une icône, son nom, une ligne d'aide et un compteur. Au-dessus, le bouton « ← Le registre ».
- **L'en-tête de chaque outil** : le kicker « OUTILS DU REGISTRE », le titre gravé or (`.carved`) et une phrase qui explique l'outil.
- **Le style outil** (voir `CLAUDE.md`) : dense et lisible, sans 3D ni animation gênante, mais avec le fond pierre du thème Royaume.
  - Les panneaux sont des dalles `FramePanel variant="pierre"`, **sans** l'effet de survol des cartes du registre.
  - Les tableaux ont un en-tête en Cinzel doré et des lignes séparées par un filet or discret.
  - Les champs sont en pierre creusée (`.stone-in`).
  - Les boutons :
    - or plein pour l'action principale (« + Inscrire », « + Ajouter ») ;
    - bordeaux pour une action qui engage (Archiver, Clôturer, Supprimer confirmé) ;
    - contour or pour les actions secondaires.
- **Les logos de rang** (ancienneté et fonction) apparaissent partout où un membre est cité, avec le portrait de classe.
- **Les confirmations** sont des boîtes de dialogue en dalle, et les retours d'action passent par les toasts du registre (`RegistreToasts`).
- **Les droits** :
  - chaque outil n'apparaît dans la colonne qu'aux rôles qui y ont accès, comme aujourd'hui dans `RegistreTools.vue` ;
  - une page ouverte par son URL sans le droit redirige comme aujourd'hui ;
  - le serveur reste seul juge.

### URL : on les garde
`/blacklist`, `/fantomes`, `/archivage-log`, `/warnings-management`, `/warnings/:id/:pseudo`, `/rangs-fonction` et `/admin/users` gardent leur adresse : il n'y a pas de lien cassé, et les favoris restent valables. Elles passent simplement toutes par le gabarit commun.

- `/warnings/:id/:pseudo` ouvre l'outil Avertissements **filtré sur ce membre** (voir § 5).
- **À proposer à l'étape 0** : regrouper ces pages sous `/membres/outils/…` avec des redirections depuis les anciennes adresses. Ne pas le faire sans accord.

### Compteurs de la colonne

Les compteurs sont les suivants :
- nombre d'entrées de la liste noire ;
- membres signalés dans la manche en cours ;
- nombre d'avertissements ;
- membres ayant un rang de fonction ;
- nombre de comptes.

Chaque compteur n'est affiché qu'à qui voit l'outil.

**Proposition** : un petit endpoint `GET /registre/outils/resume` qui renvoie ces nombres selon les droits de l'appelant, plutôt que de charger toutes les listes. C'est à valider à l'étape 0. Le compteur peut aussi être masqué si c'est trop coûteux.

## 2. Liste noire (`/blacklist`, `CreateBlacklist.vue`)

Droits : `ROLE_ADMIN` et plus.

| Aujourd'hui | Dans la maquette |
|---|---|
| Recherche (pseudo, Ankama ID) | Champ « Pseudo, mule ou compte Ankama… » : la recherche porte aussi sur les personnages associés, et le compteur « {n} sur {total} » est affiché à côté |
| Ajouter une entrée (pseudo, pseudo Ankama, raison, personnages associés optionnels) | « + Inscrire sur la liste noire » ouvre un panneau en haut de la liste, avec les mêmes champs et les personnages associés en puces. Une note rappelle que tout ce qui est saisi bloquera l'inscription au registre |
| Tableau, ligne « Détails » dépliable | Tableau à 5 colonnes : pseudo, compte Ankama, raison (tronquée), nombre d'associés, actions. « Détails » déplie la raison complète et les personnages associés |
| Ajouter ou retirer un personnage associé à une entrée | Dans la ligne dépliée : puces avec × et champ « Pseudo du personnage » + « Ajouter » |
| Modifier une entrée | « Modifier », dans la ligne dépliée : le même panneau, prérempli |
| Supprimer, avec confirmation | « Retirer » ouvre une confirmation : « Ses personnages associés seront retirés aussi. Il pourra de nouveau être inscrit au registre. » |

Endpoints inchangés : `GET`, `POST`, `PUT` et `DELETE /blacklist`, plus `POST` et `DELETE /blacklist/{id}/characters…`.

## 3. Membres fantômes (`/fantomes`, `GhostMembers.vue`)

Droits : `ROLE_ADMIN` et plus. Le seuil et la clôture sont réservés à `ROLE_OWNERS`.

| Aujourd'hui | Dans la maquette |
|---|---|
| Titre, sous-titre, badge Bêta | En-tête de l'outil. Le badge Bêta reste, à côté du titre, tant que l'outil est en bêta |
| Seuil (un tiers, la moitié ou deux tiers des leads) et « Clôturer maintenant » (Meneur) | Dalle « Manche en cours » : mois et date de clôture, phrase « retenu quand il atteint la moitié des leads, soit 4 signalements sur 8 », puis le sélecteur de seuil et le bouton bordeaux « Clôturer maintenant ». Les autres rôles voient « réglés par les Meneurs » |
| « Signaler un membre » (recherche) | Champ de recherche dans la même dalle |
| Note sur les recrues du dernier mois | Gardée, sous la recherche |
| Cartes des membres signalés : recruteur, mules, signalements, mon signalement (modifier, retirer), « Retenu comme inactif ce mois-ci », « ⚠️ à exclure ? », « Archiver ce personnage », discussion | Une dalle par membre : portrait, pseudo, rang avec son logo, ancienneté, recruteur, mules, puis une **barre de signalements « n / seuil »** (rouge quand le seuil est atteint) avec le nom des leads qui ont signalé. En dessous : badges, mon signalement avec son motif, Modifier, Retirer, « Signaler, avec un motif » (ouvre `VoteReasonModal`), Discussion (n), et « Archiver ce personnage » quand il est retenu |
| Fil de discussion (`GhostThread`) : messages, « 👋 Je l'ai vu actif », répondre, supprimer son message | Fil déplié sous la carte : auteur, type (signalement ou « l'a vu actif »), texte, date, puis le champ de réponse, « 👋 Je l'ai vu actif » et « Répondre » |
| Registre des membres signalés (depuis toujours / ce mois-ci, « déjà parti », « à exclure », « à surveiller », archiver) | Colonne de droite « Registre des signalés », avec les onglets « Ce mois-ci » et « Depuis toujours ». Chaque ligne : portrait, pseudo, nombre, étiquette de statut et « Archiver » |
| Manches précédentes | Colonne de droite, sous le registre : chaque mois et les membres retenus |

Services inchangés (`ghostApi.js`) : `current`, `vote`, `unvote`, `comments`, `threshold`, `close`, `history`, `totals`, `registry`, `rounds`. **Aucune règle de vote ne change.**

## 4. Archivage depuis le log (`/archivage-log`, `ArchiveFromLog.vue`)

Droits : `ROLE_ADMIN` et plus.

Le parcours actuel devient **3 étapes numérotées** (« 1. Coller le log · 2. Vérifier · 3. Terminé »). On peut revenir à l'étape 1 tant que rien n'est archivé.

1. **Coller le log** : grande zone de texte (police à chasse fixe) avec l'exemple actuel en indication, puis une aide : où trouver le message dans le jeu, et le fait que les doublons sont ignorés. Bouton « Analyser les départs ».
2. **Vérifier** :
   - puces de synthèse : pseudos détectés, uniques, à archiver, déjà archivés, introuvables ;
   - dalle « À archiver » : une carte par personnage (portrait, rang, nombre de mules), avec × pour le retirer (`ArchiveLogMemberCard`), plus « Ajouter un personnage manuellement » ;
   - dalle « Déjà archivés » ;
   - dalle « Introuvables », avec son explication et « Copier les pseudos introuvables » ;
   - en bas, une barre : « {n} personnages seront archivés, avec leurs {m} mules. Ils restent consultables dans les archivés et peuvent être réintégrés. », puis Annuler et « Archiver les personnages ». Ce dernier ouvre la confirmation actuelle (`ArchiveLogConfirmModal`, restylée).
3. **Terminé** : sceau, chiffres (détectés, uniques, archivés et mules), « Nouvel archivage ».

Logique et endpoints inchangés (`/archive-log/analyze`, `/archive-log/execute`).

## 5. Avertissements (`/warnings-management` et `/warnings/:id/:pseudo`, `ManageWarnings.vue` et `ViewWarnings.vue`)

Droits : lecture pour `ROLE_SUPER_ADMIN` et plus ; ajout, modification et suppression pour `ROLE_OWNERS`, **comme aujourd'hui**.

- **Une seule vue pour les deux pages.**
  - `/warnings-management` montre tous les avertissements.
  - `/warnings/:id/:pseudo` montre la même vue **filtrée sur ce membre**, avec :
    - le titre « Les avertissements de {pseudo} » ;
    - une puce « Membre : {pseudo} × » ;
    - les boutons « ← Tous les avertissements » et « Ouvrir sa fiche », qui ouvre la fiche du registre.
  - `ViewWarnings.vue` peut disparaître **en tant que fichier**, à condition que l'URL et tout ce qu'elle permet (ajouter pour ce membre, modifier, supprimer, état vide « aucun avertissement ») restent. À confirmer à l'étape 0.
- **Le bandeau « Lecture seule »** remplace le badge actuel pour qui n'est pas Meneur : « seuls les Meneurs ajoutent, modifient ou suppriment un avertissement ».
- **La barre d'outils** : recherche (pseudo ou motif), filtre **par auteur** (nouveau, côté client) et « + Ajouter un avertissement » (Meneur).
- **Une ligne de synthèse** (nouveau, côté client) : nombre d'avertissements, membres concernés, avertissements du mois.
- **Le tableau** :
  - colonnes : date, membre (portrait, pseudo, rang avec logo, et « n au total » quand le membre en a plusieurs), motif, auteur, actions ;
  - « Détails » déplie la description complète, avec « Voir tous ses avertissements » (filtre sur le membre) et « Supprimer » (Meneur, avec la confirmation actuelle) ;
  - « Modifier » ouvre le panneau, prérempli.
- **Le panneau d'ajout ou de modification** : membre (recherche), auteur (un lead, le compte connecté par défaut), **motifs fréquents en puces** (nouveau, côté client : un clic remplit la description), description.
  - Une note rappelle combien d'avertissements le membre a déjà, et qu'il n'est pas prévenu automatiquement.
  - Le changement de personnage et d'auteur, qui existe aujourd'hui, reste possible en modification.

Endpoints inchangés : `GET`, `POST`, `PUT` et `DELETE /warnings`, `GET /warnings/character/{id}` et `GET /characters/lead`.

## 6. Rangs de fonction (`/rangs-fonction`, `ManageSpecialRanks.vue`)

Droits : `ROLE_OWNERS`.

- **Une note en tête** : « Seul le rang du personnage change : les droits du compte sur le site se règlent dans Utilisateurs. » Elle reprend le texte actuel et ajoute un lien vers l'outil Utilisateurs.
- **Une dalle par rang de fonction**, dans l'ordre Vieux roi, Main du roi, Conseiller, Enrôleur, Troubadour, puis les autres rangs de fonction trouvés en base :
  - en tête de dalle : le **logo du rang**, son nom, sa description (champ `description` du rang, déjà renvoyé par l'API) et le nombre de membres ;
  - une ligne par membre : portrait, pseudo, ancienneté, puis « Changer » (choisir un autre rang de fonction) et « Retirer ».
- **« Retirer »** ouvre une confirmation : « {pseudo} n'aura plus le rang {rang}. Choisis son nouveau rang : ». Le sélecteur propose les rangs d'ancienneté, avec par défaut le rang que donne son ancienneté (`seniorityRankId`, déjà fourni). C'est le comportement actuel, restylé.
- **« + Attribuer un rang »** ouvre un panneau : recherche du personnage (pseudo ou pseudo Ankama, parmi les `candidates`), puis choix du rang **en cartes avec logos**, puis « Attribuer ».
- **États d'erreur et de chargement** : « Chargement des rangs… » et « Réessayer » restent.

Endpoints inchangés : `GET /admin/special-ranks`, `PUT /admin/special-ranks/{id}` et `POST /admin/special-ranks/{id}/remove`.

## 7. Utilisateurs (`/admin/users`, `ManageUsers.vue`)

Droits : `ROLE_OWNERS`.

- **La recherche** porte sur le compte **ou le personnage lié** (nouveau, côté client), avec le nombre de comptes affiché à côté.
- **Le filtre par rôle** devient une rangée de puces : Tous, Utilisateur, Enrôleur, Main du roi · Conseiller, Meneur, chacune avec son effectif. Elle remplace la liste déroulante actuelle, avec le même comportement.
- **Le tableau** :
  - colonnes : compte, rôle sur le site, personnage lié, actions ;
  - rôle sur le site : un sélecteur, précédé d'une pastille de couleur par rôle (les couleurs actuelles, accordées au thème) ;
  - personnage lié : portrait de classe et pseudo. Le menu actuel permet de choisir un personnage ou « Aucun personnage ». Un compte sans personnage est signalé en rouge clair (« Aucun personnage lié ») ;
  - actions : « Déconnecter » (déconnexion forcée) et « Supprimer », avec la confirmation actuelle complétée : « Le compte ne pourra plus se connecter. Son personnage reste dans le registre. ».
- **Une légende** sous le tableau explique ce que permet chaque rôle. Les libellés sont ceux de `roleOptions`, avec le rôle `ROLE_DAMS` inchangé et non proposé.

Endpoints inchangés : `GET`, `PUT` et `DELETE /admin/users`, et `POST /admin/users/{id}/disconnect`.

## 8. Ce qui est nouveau (à valider à l'étape 0)

| Nouveauté | Où | Coût |
|---|---|---|
| Gabarit commun avec la colonne des outils | toutes les pages | front |
| Compteurs de la colonne | colonne | petit endpoint de synthèse, ou rien |
| Filtre par auteur et ligne de synthèse | Avertissements | front |
| Motifs fréquents en puces | Avertissements | front (liste en constante) |
| Fusion des vues « tous » et « un membre » | Avertissements | front, URL gardées |
| Recherche sur le personnage lié | Utilisateurs | front |
| Recherche sur les personnages associés | Liste noire | front |
| Étapes numérotées | Archivage | front |

**Aucune migration de schéma.** Si une semble nécessaire, demander d'abord. **Ne jamais lancer `doctrine:schema:update --force`.**

## 9. Critères d'acceptation

- **Fonctions** : chaque fonction listée dans les tableaux ci-dessus marche comme avant. La PR contient le tableau « avant → après » relu ligne par ligne.
- **Accès et droits** :
  - les 7 URL fonctionnent ;
  - un rôle sans droit ne voit pas l'outil dans la colonne, et le serveur refuse l'appel (tests existants verts, plus un test par endpoint nouveau) ;
  - en Main du roi ou Conseiller, Avertissements est en lecture seule sans aucun bouton d'écriture.
- **Navigation** : « ← Le registre » ramène au registre, et le menu « Outils du registre » du registre mène aux mêmes pages.
- **Responsive** : à 375 px, la colonne des outils devient un sélecteur ou un menu en haut, et les tableaux passent en cartes empilées.
- **Accessibilité** : clavier, focus visible et contrastes AA. Les boîtes de dialogue piègent le focus et se ferment avec Échap.
- **Captures Playwright** de chaque outil à 1440 et 375 px, comparées aux captures `outils-*.jpg`.
- **Roadmap** : cocher 2.5 dans `docs/roadmap.md`, avec la date.
