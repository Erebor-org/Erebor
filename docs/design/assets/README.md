# Visuels de la refonte (lots 02 à 04)

| Dossier | Contenu | Où le mettre dans le dépôt |
|---|---|---|
| `rangs/` | Les 8 logos des rangs d'ancienneté et les 5 logos des rangs de fonction (Enrôleur, Troubadour, Conseiller, Main du roi, Vieux roi, avec un détail bordeaux), en SVG (source) et PNG 128 px. Atlas : `rangs-atlas.png` (8 cases, Néophyte → Légende, pour les jalons 3D et les étendards), `rangs-fonction-atlas.png` (5 cases), `rangs-tous-atlas.png` (13 cases) | `frontend/src/assets/rangs/` |
| `logo/` | Le logo d'Erebor, en 88 px et 512 px | `frontend/src/assets/` (menu, emblème de la porte et du sol de la salle) |
| `personnages/perso-{classe}.webp` | Les 20 classes en pied (femme à gauche, homme à droite), fond transparent : la figure animée de la fiche parchemin. Bellaphone est composé à partir de ses poses du jeu (`210_0`, `211_0`) | `frontend/src/assets/personnages/` |
| `personnages/armee-atlas.webp` | L'atlas des personnages de la salle 3D : 2048×1024, cases de 128×256, case `2·i` (femme) et `2·i + 1` (homme) de la classe `i`, ordre de `CLASS_KEYS` (`utils/classes.js`). Bellaphone : cases 38 et 39, composées à partir de ses poses du jeu | `frontend/src/assets/personnages/` |
| `textures/pierre.webp`, `pierre-sombre.webp` | Textures de pierre en mosaïque : les cartes en dalle et le fond de page | `frontend/src/assets/textures/` |
| `textures/montagnes.webp` | L'illustration des montagnes au bas de la page | `frontend/src/assets/textures/` |

Portraits ronds de classe : ceux du jeu (pack, ci-dessous), homme ou femme selon le personnage. Ceux du dépôt (`frontend/src/assets/icon_classe/*.avif`, `bellaphone.webp`) servent de secours sans le pack.

## Visuels du jeu (lot 10, depuis le 14 décembre 2026)

**Tous les visuels liés à Dofus** (portraits et symboles de classe, personnages en pied, monstres et boss, métiers, succès, ornements, Kolizéum ; plus tard sorts et objets) viennent du **client Dofus 3**, extraits par `tools/dofus-assets/` (voir son `README.md` : dossiers, clé de chaque image, montage des ornements, publication d'un nouveau pack).

| Ce que l'on affiche | Dossier du pack | Clé |
|---|---|---|
| Portrait de classe (homme ou femme) | `images/classes/heads/{small,big}` | `Head_<breedId×10+sexe>` |
| Personnage en pied (skins, Bellaphone) | `images/cosmetics/idles` | `<breedId×10+sexe>_<n>` |
| Monstre, boss de donjon | `images/monsters` | `gfxId` |
| Métier | `images/jobs` | `iconId` du métier (pas son id) |
| Succès | `images/achievements` | `iconId` du succès |
| Ornement | `ornaments/<assetId>/` + `ornaments/ornaments.json` | `assetId` |

- Le pack n'est **pas dans le dépôt** : Release GitHub, liste blanche dans `frontend/src/data/dofus-assets.json`, `make dofus-assets` en local.
- Les adresses passent par **`frontend/src/utils/dofusAssets.js`**, avec une image de secours (les anciens fichiers du dépôt) si le pack manque.
- Le site **n'appelle jamais dofusdb** pendant la navigation et **n'expose jamais** d'adresse d'image dofusdb ; la synchro mensuelle ne télécharge plus que les images absentes du pack.
- Mention « © Ankama Games » dans le pied de page. **Retrait sur demande d'Ankama** : supprimer la Release et vider la liste blanche ; les images de secours prennent le relais.

## Droits

- **Les personnages de classe** (atlas et `perso-*`) sont faits à partir des rendus officiels des pages classes de l'encyclopédie dofus.com, et pour Bellaphone à partir de ses poses du client. Comme tous les visuels du jeu, ils restent la propriété d'Ankama. Usage de site de fans, non commercial, avec la mention « Dofus et ses visuels © Ankama Games. Site de fans non officiel. » dans le pied de page.
- **Les logos de rang, les textures et le logo d'Erebor** sont propres à la guilde.

## Sexe du personnage

Chaque personnage et chaque mule a un champ `sex` (0 homme, 1 femme), choisi dans Mon profil (la table ronde peut le changer depuis la fiche). Sans choix, le site tire un portrait **stable** à partir de l'id (id impair : homme, id pair : femme), sans rien écrire en base. L'API renvoie partout le sexe affiché ; seul le profil renvoie le choix brut (`null` = non choisi). Portraits, figure de la fiche et salle 3D suivent la même règle.

Rien d'autre à toucher : toutes les pages passent par `utils/classes.js`.

## Correspondance avec les maquettes

Les maquettes (`docs/design/maquettes/*.maquette.html`) référencent les images par `/_blob/<id>` (format de l'outil de maquettage) :

| id dans la maquette | fichier |
|---|---|
| `6e7c3eeb…` | `rangs/rangs-atlas.png` |
| `bba64d47…` `568742b8…` `4a9f0438…` `9c03de95…` `927a11a4…` `21c8ce9d…` `8ba5e6f4…` `00397093…` | `rangs/rang-{neophyte, explorateur, sentinelle, gardien, veteran, seigneur, hero, legende}.png` |
| `ad756951…` | `logo/logo-erebor.png` |
| `5ff1803c…` | `logo/logo-erebor-512.png` |
| `0c2eb64d…` | `personnages/armee-atlas.webp` |
| `82e56e54…`, `bdf0e61d…`, etc. (méthode `figs()`) | `personnages/perso-{classe}.webp` |
| `a2ae2dd7…`, `8493b253…`, etc. (méthode `imgs()` hors ranks, logo et atlas) | `icon_classe/{classe}.avif` du dépôt |
| `1a747e07…` | `textures/pierre.webp` |
| `5e5e97fa…` | `textures/pierre-sombre.webp` |
| `ef6d9f3a…` | `textures/montagnes.webp` |
| `972050bd…` | `members_bg.webp` du dépôt |
