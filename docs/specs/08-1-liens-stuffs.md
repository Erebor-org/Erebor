# Spec 08.1 : les stuffs et la collection sur le profil

> Complète le lot 08 (profil, entraide et onboarding, en production depuis la PR #71). Maquette : artboard **P5** du canevas (aperçu : `docs/design/maquettes/profil-stuffs.jpg`).
> Décidé avec Damien le 15 décembre 2026. **Recalée sur le code de `main` le 21 décembre 2026** (après les lots 11 v9, 12, 12.1 et 12.2) : § 1, § 2, § 3 et § 5 ont changé.

## 0. Ce qui change

| Aujourd'hui (lot 08) | Avec ce lot |
|---|---|
| Un lien Dofusbook facultatif par personnage joué (`played_character_profile.dofusbook_url`), saisi dans le parcours (étape « Personnages joués ») et dans Mon profil. Il doit commencer par `https://www.dofusbook.net/`. | **Jusqu'à 5 stuffs par personnage**, chacun avec un nom court (« PvM Air 200 », « XP sagesse 168 »). L'un d'eux est **mis en avant**. |
| Rien pour une bibliothèque complète. | **« Ma bibliothèque »** : jusqu'à 6 liens par compte, vers Dofusbook, DofusCollection, Barbofus, DofusDB ou un autre site. Le site est **reconnu à partir du lien**. |
| La fiche publique a les onglets Entraide, Registre et Taverne. | Un onglet **« Stuffs »** juste après Entraide. |
| « Construis ton équipe » lit `dofusbook_url` (`WheelClassStuffs`). | Il lit les **stuffs mis en avant**, avec leur nom. |

Le parcours ne s'alourdit pas : l'étape « Personnages joués » garde **un seul champ Dofusbook par personnage**. Il devient le stuff mis en avant. Les autres stuffs et la bibliothèque s'ajoutent ensuite depuis Mon profil.

## 1. Le modèle de données

**Migrations Doctrine uniquement** (jamais `doctrine:schema:update --force`).

| Table | Colonnes | Index et contraintes |
|---|---|---|
| `played_character_stuff` | `id`, `profile_id` → `played_character_profile` (`ON DELETE CASCADE`), `label` (varchar 60), `url` (varchar 255), `is_featured` (bool), `position` (smallint), `created_at`, `updated_at` | `(profile_id, position)` ; **index unique partiel** `(profile_id) WHERE is_featured` : au plus un stuff mis en avant par personnage (vérifié aussi côté serveur) |
| `member_link` | `id`, `user_id` → `user` (`ON DELETE CASCADE`), `site` (DOFUSBOOK, DOFUSCOLLECTION, BARBOFUS, DOFUSDB, AUTRE), `label` (varchar 60), `url` (varchar 255), `position`, `created_at` | `user_id` |

- **Les stuffs pendent du profil du personnage joué**, pas du personnage : `played_character_profile` suit déjà le personnage lors de l'échange principal ↔ mule (`CharactersController::performSwitch`). Les stuffs le suivent donc sans code de plus. **Le test du lot 08 sur l'échange est étendu aux stuffs.**
- **La reprise** : chaque `dofusbook_url` non vide devient une ligne `played_character_stuff` (`label` « Mon stuff », `is_featured` vrai, `position` 0). La colonne reste un temps, **en lecture seule** (plus aucune écriture), puis une seconde migration la supprime, une fois la reprise vérifiée et sur accord de Damien. **Montre-moi le nombre de liens repris.**
- **Un personnage archivé** : ses stuffs restent en base mais ne s'affichent plus.

## 2. Les règles des liens

- **Stuffs d'un personnage** : `https://` obligatoire, domaine `dofusbook.net` ou `d-bk.net` (avec ou sans `www.`). 5 au plus par personnage. **C'est plus large qu'aujourd'hui** (`https://www.dofusbook.net/` seulement) : mettre à jour `HelpVocabulary::DOFUSBOOK_PREFIX` et `helpVocabulary.js` (remplacer le préfixe par un test d'hôte, partagé entre le serveur et le client, avec ses tests).
- **Bibliothèque** : tout lien `https://` dont l'hôte a un point. 6 au plus par compte.
- **La reconnaissance du site** (côté serveur, recopiée côté client pour l'affichage immédiat) :

  | Hôte | Site | Icône |
  |---|---|---|
  | `dofusbook.net`, `d-bk.net` | Dofusbook | D, or |
  | `dofuscollection.com` | DofusCollection | C, vert |
  | `barbofus.com` | Barbofus | B, rouge |
  | `dofusdb.fr` | DofusDB | DB, bleu |
  | autre | le domaine sans `www.` | ↗, gris, avec la mention « Autre site » |

- **Refusés** : `http://`, `javascript:`, `data:`, une IP à la place du domaine, une URL de plus de 255 caractères, un nom vide ou de plus de 60 caractères.
- **L'affichage** : un nom, une icône locale, un lien `target="_blank" rel="noopener noreferrer nofollow"`. **Le site ne charge jamais le contenu de ces pages** (ni aperçu, ni favicon distante, ni image).

## 3. L'API

Les routes suivent le modèle des métiers du lot 08 : une route `/me/…` pour soi, et sa jumelle `/members/{characterId}/profile/…` pour **la table ronde qui modifie un profil** (`?membre=`, lot 08 étape 6, notée dans la chronique par `profile.edited_by_lead`).

| Méthode et route | Rôle |
|---|---|
| `GET /me/help-profile` | **Complété** : chaque personnage joué porte ses `stuffs` (`[{id, label, url, featured}]`), et la réponse porte `links` (ma bibliothèque). |
| `PUT /me/played/{character\|mule}/{id}/stuffs` | La **liste complète** des stuffs d'un personnage : `[{label, url, featured}]`, dans l'ordre. |
| `PUT /me/links` | La **liste complète** de ma bibliothèque : `[{label, url}]`. Le serveur déduit `site`. |
| `PUT /members/{characterId}/profile/played/{type}/{id}/stuffs` et `PUT /members/{characterId}/profile/links` | Les mêmes, pour la table ronde (mêmes droits que les métiers), avec la ligne de chronique. |
| `GET /members/{characterId}/stuffs` | L'onglet Stuffs de la fiche publique : les stuffs du principal et des mules actives, puis la bibliothèque. |

- **Droits** : `ROLE_USER` pour lire ; pour écrire, le propriétaire du compte, ou la table ronde sur les routes `/members/…/profile/…`, **vérifié côté serveur** (comme les métiers). `^/members/\d+/stuffs$` s'ajoute à `access_control` (`ROLE_USER`). **Aucune nouvelle route sous `/mules`.**
- **`PUT /me/played/{type}/{id}`** du lot 08 continue d'accepter `dofusbookUrl` (le parcours) : il remplace alors le stuff mis en avant (ou le crée, nommé « Mon stuff »). Une valeur vide retire le stuff mis en avant ; le suivant dans l'ordre prend sa place.
- **`GET /members/{id}/help-profile`** (onglet Entraide de la fiche) montre le **stuff mis en avant** à la place de l'ancien lien.
- **Journal** : rien de nouveau, hormis la chronique de la table ronde déjà en place.

## 4. Les écrans (maquette P5)

- **Mon profil**, section « Mes personnages et leurs stuffs » (elle remplace le champ Dofusbook de `PlayedFields.vue`) :
  - un bloc par personnage : portrait, nom, classe, niveau, principal ou mule, compteur « 3 / 5 » ;
  - une ligne par stuff : icône Dofusbook, nom modifiable, lien (tronqué, complet au survol), « Principal » ou « Mettre en avant », ✕ ;
  - « + Ajouter un stuff Dofusbook », masqué à 5 ;
  - enregistrement à la modification (600 ms pour le texte) et « enregistré ✓ », comme le reste de Mon profil.
- **Mon profil**, section « Ma bibliothèque » :
  - une ligne par lien : icône et nom du site, ce que c'est (« Ma collection », « Tous mes stuffs »), lien, ✕ ;
  - « Ajouter un lien » : un champ, la **reconnaissance en direct** à côté (« Barbofus reconnu », « Autre site : monsite.fr », « Lien invalide : il doit commencer par https:// »), et « Ajouter », inactif tant que le lien n'est pas valable ou à 6 liens.
- **La fiche publique**, onglet « Stuffs » :
  - par personnage qui a au moins un stuff : portrait, nom, classe et niveau, puis ses stuffs en cartes (le mis en avant d'abord, souligné d'or) ;
  - « Sa bibliothèque » en cartes ;
  - la phrase « Les liens s'ouvrent dans un nouvel onglet. Le site n'affiche ni n'importe le contenu des stuffs. » ;
  - sans aucun lien : « {pseudo} n'a pas encore partagé de stuff. » (et, sur sa propre fiche, « Ajouter mes stuffs » vers Mon profil).
- **Le parcours**, étape « Personnages joués » (`StepCharacters.vue`) : inchangé, avec la reconnaissance « Dofusbook reconnu » sous le champ et la phrase « Les autres stuffs et la bibliothèque s'ajoutent ensuite depuis Mon profil. »
- **Le mobile (375 px)** : une colonne ; le lien passe sous le nom ; les cartes de la fiche publique sur une colonne.

## 5. Ce que les autres lots en tirent (dans ce lot)

- **Construis ton équipe** (spec 11, § 5.8) : `WheelClassStuffs` lit `played_character_stuff` au lieu de `dofusbook_url`. Il prend le stuff **mis en avant** de chaque personnage de la classe, et son **nom** devient le libellé de la carte quand il n'est pas « Mon stuff » (sinon, le libellé actuel « Terre et Feu · niveau 200 »). Tri et limite inchangés (principaux d'abord, 6 au plus). Les tests de `classSheet` et de `WheelClassStuffs` sont mis à jour.
- **L'annuaire d'entraide** (lot 09, en production) : **hors lot**. Il pourra afficher le stuff mis en avant plus tard.

## 6. Tests

**Côté serveur (PHPUnit)** :
- la reprise des liens du lot 08 (un lien devient un stuff mis en avant ; aucun lien ne se perd) ;
- les validations : domaine refusé pour un stuff, `http://`, `javascript:`, IP, trop long, 6ᵉ stuff, 7ᵉ lien, deux stuffs mis en avant ;
- la reconnaissance du site pour chaque ligne du tableau du § 2, et `d-bk.net` désormais accepté ;
- les droits : modifier les stuffs d'un autre membre est refusé (403), sauf pour la table ronde sur `/members/…/profile/…` (avec la ligne de chronique) ;
- l'échange principal ↔ mule déplace les stuffs ;
- `GET /members/{id}/stuffs` n'inclut ni archivés ni pseudo Ankama ;
- `PUT /me/played/…` avec `dofusbookUrl` remplace le stuff mis en avant ;
- `WheelClassStuffs` lit les stuffs mis en avant.

**Côté front (Vitest)** : la reconnaissance en direct, « Mettre en avant » (un seul à la fois), le retrait du stuff mis en avant (le suivant prend sa place), le bouton « Ajouter » inactif.

**Captures** à 1440 et 375 px de Mon profil, de l'onglet Stuffs et de l'étape du parcours, à comparer à `profil-stuffs.jpg`.
