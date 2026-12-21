# Lot 08.1 : les stuffs et la collection sur le profil (PR `feature/profil-stuffs`)

Spec : `docs/specs/08-1-liens-stuffs.md`. Maquette : `docs/design/maquettes/profil-stuffs.jpg` (artboard P5). Captures : `docs/design/captures/profil-stuffs/`.

Le lot 08 donnait un lien Dofusbook par personnage. Chaque personnage a maintenant jusqu'à 5 stuffs nommés, dont un mis en avant. Chaque compte a aussi une bibliothèque de 6 liens, et la fiche publique gagne un onglet « Stuffs ». Le parcours ne change presque pas.

## Ce qui change

### Les données (étape 1a)

- **Deux tables, une seule migration** (`Version20261221100000`) :
  - `played_character_stuff` : rattachée au profil du personnage joué, au plus un stuff mis en avant par personnage (index unique partiel) ;
  - `member_link` : rattachée au compte (`user`), avec un contrôle en base sur la liste des sites.
- **La reprise** : chaque ancien lien non vide devient un stuff « Mon stuff », mis en avant, en position 0.
  - La migration écrit ses comptes dans le journal du déploiement : « *n* lien(s) en base, *n* stuff(s) « Mon stuff » mis en avant, 0 lien(s) sans stuff ».
  - Si un seul lien n'a pas trouvé son stuff, elle s'annule entièrement.
  - On peut la rejouer sans rien doubler.
  - En base de dev : 0 lien, donc 0 stuff repris.
- **L'ancienne colonne `played_character_profile.dofusbook_url` reste**, en lecture seule (plus aucune écriture). Une seconde migration la supprimera, **dans une PR à part**, une fois les comptes vérifiés en production.
- **L'échange principal ↔ mule** déplace déjà la ligne de profil : les stuffs la suivent sans code de plus (test étendu).

### Les règles des liens (étape 1b)

- **Un stuff** : un lien `https://` vers `dofusbook.net` ou `d-bk.net`, avec ou sans `www.`. Avant, seul `https://www.dofusbook.net/` était accepté.
- **La bibliothèque** : tout lien `https://` dont le nom de site est valable. Le site est reconnu sur le nom ou un sous-domaine : Dofusbook, DofusCollection, Barbofus, DofusDB, sinon « Autre site » avec son domaine.
- **Refusés** :
  - `http://`, `javascript:`, `data:` ;
  - une adresse IP, un nom de site sans point ;
  - des identifiants dans le lien (`site@autre`), un port, une espace ;
  - plus de 255 caractères ;
  - un nom vide ou de plus de 60 caractères.
- **Côté serveur et côté client**, la même règle : `App\Member\LinkSites` et `frontend/src/utils/linkSites.js`, testés sur le même tableau de cas. `DOFUSBOOK_PREFIX` a disparu des deux côtés.

### L'API et les droits (étape 1c)

| Route | Rôle |
|---|---|
| `GET /me/help-profile` | Chaque personnage porte `stuffs`, et la réponse porte `links`. `dofusbookUrl` reste : il vaut le lien du stuff mis en avant. |
| `PUT /me/played/{type}/{id}/stuffs` | La liste complète des stuffs d'un personnage, `[{label, url, featured}]` |
| `PUT /me/links` | La liste complète de la bibliothèque, `[{label, url}]` ; le site est déduit du lien. |
| `PUT /members/{id}/profile/played/{type}/{id}/stuffs` et `PUT /members/{id}/profile/links` | Les mêmes, pour la table ronde (`ProfileEditVoter`), notées dans la chronique avec les rubriques « stuffs » et « bibliothèque » |
| `GET /members/{id}/stuffs` | L'onglet Stuffs : le principal non archivé et ses mules actives qui ont un stuff (le mis en avant d'abord), puis la bibliothèque. Ni pseudo Ankama, ni archivés. |

- **`PUT /me/played/{type}/{id}` accepte toujours `dofusbookUrl`** (le parcours) :
  - un lien remplace celui du stuff mis en avant, ou crée « Mon stuff » ;
  - un champ vide retire le stuff mis en avant, et le suivant prend sa place.
- **`access_control`** : ajout de `^/members/\d+/stuffs$` et de `^/members/\d+/profile(/|$)` (`ROLE_USER`). Ces routes du profil d'un autre membre n'avaient aucune ligne : seule la vérification dans `MeController` les protégeait, et elle reste en place. Aucune route sous `/mules`.
- **Un membre archivé** : l'onglet Stuffs ne montre aucun personnage, mais garde sa bibliothèque (décision du 21 décembre).

### « Construis ton équipe » (étape 1d)

- `WheelClassStuffs` lit le stuff mis en avant de chaque personnage de la classe.
- Son nom devient le libellé de la carte, sauf « Mon stuff » : on garde alors « Terre et Feu · niveau 200 ».
- Le tri et la limite ne changent pas (principaux d'abord, 6 au plus).

### Les écrans (étape 2)

- **Mon profil**, deux nouvelles sections. Elles marchent aussi quand la table ronde modifie le profil d'un membre (`?membre=`).
  - **« Mes personnages et leurs stuffs »** :
    - un bloc par personnage : portrait, classe, niveau, principal ou mule, et le compteur « n / 5 » ;
    - une ligne par stuff : nom modifiable, lien raccourci (complet au survol), « Principal » ou « Mettre en avant », et ✕ ;
    - « + Ajouter un stuff Dofusbook », avec la reconnaissance en direct, masqué à 5 ;
    - enregistrement à la modification (600 ms pour un nom, aussitôt pour un clic) et « enregistré ✓ ». Une ligne sans nom reste affichée et rien ne part.
  - **« Ma bibliothèque »** :
    - une ligne par lien : icône et nom du site, ce que c'est (modifiable), le lien, et ✕ ;
    - « Ajouter un lien » avec la reconnaissance en direct (« Barbofus reconnu », « Autre site : monsite.fr », « Lien invalide : … ») ;
    - « Ajouter » reste inactif tant que le lien n'est pas valable, ou à 6 liens.
  - **Le champ Dofusbook quitte le panneau « Modifier »** de « Mes personnages et leurs métiers » : il est remplacé par la nouvelle section.
- **La fiche publique** :
  - l'onglet « Stuffs », juste après Entraide, chargé à l'ouverture de l'onglet ; le stuff mis en avant y est souligné d'or ;
  - sans aucun lien : « {pseudo} n'a pas encore partagé de stuff. », et « Ajouter mes stuffs → » sur sa propre fiche ;
  - l'onglet Entraide montre le **nom** du stuff mis en avant, à la place de « Dofusbook ».
- **Le parcours**, étape « Personnages joués » :
  - le champ s'appelle « Lien Dofusbook de ce personnage » ;
  - la reconnaissance en direct s'affiche dessous (« Dofusbook reconnu », ou l'erreur) ;
  - la phrase « Les autres stuffs et la bibliothèque s'ajoutent ensuite depuis Mon profil. » est ajoutée.
- **La fiche de classe de la roue** : le nom du stuff, et des liens `nofollow`.
- **Rien n'est chargé depuis ces sites** : un nom, une icône locale (des lettres dans un carré, aux couleurs des tokens or et éléments) et un lien `target="_blank" rel="noopener noreferrer nofollow"`.

## Les choix faits (validés le 21 décembre)

- **Le nom des liens repris et des liens saisis dans le parcours** : « Mon stuff ».
- **Le nom par défaut d'un lien de bibliothèque**, modifiable ensuite :

  | Site | Nom par défaut |
  |---|---|
  | Dofusbook | « Tous mes stuffs » |
  | DofusCollection | « Ma collection » |
  | Barbofus | « Mes skins » |
  | DofusDB | « Ma page DofusDB » |
  | Autre site | « Mon lien » |

  Ceux de Barbofus et de DofusDB sont des propositions, que tu n'as pas tranchées.
- **Le stuff mis en avant qu'on retire** est remplacé par le premier qui reste, dans l'ordre. C'est la même règle côté serveur et côté client.
- **Un lien déjà présent garde sa ligne** quand la liste est renvoyée, et donc sa date de création.

## Les tests

- **PHPUnit** (833 tests, tous verts) :
  - `LinkSitesTest` : 32 cas ;
  - `StuffsMigrationTest` : la reprise, le fait de la rejouer, l'index unique ;
  - `StuffsApiTest` : les validations, les droits et la chronique, le champ du parcours, l'onglet Stuffs ;
  - `SwitchMainTest` et `WheelApiTest`, étendus.
- **Vitest** (533 tests, tous verts) :
  - `linkSites` : le même tableau de cas que côté serveur ;
  - `stuffList` ;
  - `profileStuffs` : la reconnaissance en direct, « Mettre en avant » un seul à la fois, le retrait du stuff mis en avant, « Ajouter » inactif ;
  - `classSheet`, mis à jour.

## Ce qui reste ouvert

- **La seconde migration**, qui supprime `played_character_profile.dofusbook_url`. Elle viendra dans une PR à part, après lecture des comptes de reprise dans le journal du déploiement, et sur ton accord.
- **L'annuaire d'entraide** (lot 09) pourra montrer le stuff mis en avant plus tard : c'est hors de ce lot (spec § 5).
- **Hors lot** : `doctrine:schema:update --dump-sql` montre trois écarts anciens, sur les index de `season_champion`, `blacklist` et `messenger_messages`.

## À configurer

Rien. La migration passe toute seule au déploiement. Il suffit de lire sa ligne « Reprise des liens Dofusbook du lot 08 : … » dans le journal du conteneur `db-migrate`.
