# Visuels du client Dofus 3 pour erebor-dofus.fr

Extraits le 14 décembre 2026 d'une **copie** du client Dofus 3 (Unity 6000.3.16f1), jeu et launcher fermés, sans modifier les fichiers du jeu. © Ankama Games : usage de site de fans, avec la mention « © Ankama Games » sur le site. Damien les retirera si Ankama le demande.

- `images/` : 27 960 images en WebP, rangées par catégorie et nommées par l'identifiant du jeu.
- `ornaments/` : les 179 ornements en pièces détachées (`<assetId>/bg.webp`, `top.webp`…) et leur notice de montage `ornaments.json`.
- `data/` : 33 tables du jeu (aplaties en JSON) qui relient les images aux identifiants. Les noms ne sont pas dedans (ce sont des `nameId` de traduction) : les noms viennent de dofusdb.
- `manifest.json` : la liste de toutes les images, avec leur taille en pixels.
- `tools/` : le script d'extraction (à relancer à chaque mise à jour du jeu) et le script de vérification des ornements.

## Les catégories et leur clé

| Dossier | Contenu | Nom du fichier = |
|---|---|---|
| `classes/heads/big` (101 × 108) et `small` (54 × 56) | portraits de classe, homme et femme | `Head_<classe×10 + sexe>` (sexe 0 homme, 1 femme ; classe = id dofusdb du breed : 1 Féca … 18 Ouginak, 20 Forgelance, 21 Bellaphone) |
| `classes/gods/levelup` (1980 × 1024) | les grandes illustrations des dieux | `LevelUp<classe>` |
| `classes/gods/characterselection` | bandeaux de sélection | `bgLine_<classe>` |
| `classes/symbols/small`, `large`, `transparent` | symboles et logos de classe | `symbol_<classe>`, `logo_<classe>` |
| `classes/lineages/icons` | icônes des lignées (rôles) | `lineageGfx_<id>` |
| `cosmetics/idles` (≈ 118 × 256) | **personnage en pied**, pose d'attente, tête par défaut | `<classe×10+sexe>_<n>` (table `idles` : `iconIdMale`, `iconIdFemale`) |
| `cosmetics/body` (≈ 123 × 256) | corps sans tête (création de personnage) | `<classe×10+sexe>_<n>` (table `bodies`, `assetId`) |
| `cosmetics` (≈ 117 × 126) | têtes et coiffures | `<classe×10+sexe>_<n>` (table `heads`, `assetId`) |
| `monsters` (≤ 128 px) | 2 443 monstres | `gfxId` du monstre (dofusdb) |
| `items` (≤ 128 px) | 12 445 objets | `iconId` de l'objet (dofusdb) |
| `spells` (96 × 96) | 3 374 sorts | `sort_<iconId>` (dofusdb : `spell.iconId`) |
| `spell-states` | états de combat | nom de l'état |
| `jobs` | 21 métiers | **`iconId` du métier, pas son id** (table `jobs` : Bûcheron id 2 → 1.webp) |
| `achievements`, `achievement-categories` | succès et catégories | `iconId` du succès ; `cat_<id>` |
| `guild-ranks` | 114 icônes de rang de guilde | `gfxId` |
| `emblems/{big,small}/{backcontent,up,outlineguild,outlinealliance}` | pièces des emblèmes de guilde et d'alliance | `id` du fond (`emblembackgrounds`) ou `iconId` du symbole (`emblemsymbols`) |
| `kolizeum` | rangs, illustrations et modes du Kolizéum | `icon_kolizeum02` … `07` (table `arenaleagues` : bornes de cote et ornement de chaque ligue) |
| `alignments` | ordres, camps, ailes (animées par images) | `order_<id>`, `illus_<camp>`, `wings-*_frame<n>` |
| `calendar/almanax`, `zodiac`, `protectors`, `celebrations`, `events` | Almanax et calendrier | id de la table correspondante |
| `mounts/{big,small}`, `companions`, `houses`, `emotes`, `smilies`, `presets`, `challenges`, `marks` | montures, compagnons, maisons, émotes, smileys, icônes de préréglages, défis, marques | id du jeu |
| `ornament-icons`, `ornaments/icon` | icônes d'ornements (couronnes) et pictos de Kolizéum | numéro d'ornement |
| `illustrations` | 204 illustrations (annonces, événements, Kolizéum…) | nom ou numéro du jeu |
| `suggestions`, `guidebook` | images du guide et des suggestions d'activités | numéro |
| `ui/…` et `prefabs/…` | toute l'interface : icônes (`ui/figma/icons`), caractéristiques (`ui/figma/characteristics`), icônes de texte PA, PM, PO… (`ui/spriteassets_2x`), cadres, boutons, écran titre (`ui/titlescreen_all`, `prefabs/titlescreen`), chargement (`ui/uielements_all`), thème « darkStone » | nom du jeu |

## Monter un ornement

`ornaments/ornaments.json`, pour chaque ornement : `padding` [gauche, haut, droite, bas], et `parts` :
- `bg` : la plaque, en 9 parties (`border` = [gauche, bas, droite, haut] en px). Elle entoure le texte, agrandie du `padding`.
- `top`, `bottom`, `left`, `right` : `w`, `h`, `dx`, `dy`, et `anchor` pour les côtés (0 aligné en haut, 1 centré, 2 aligné en bas).

Avec la plaque de largeur `pw` et de hauteur `ph`, centrée en (0, 0) :
- haut : `x = −w/2 + dx`, `y = −ph/2 − h + dy` ;
- bas : `x = −w/2 + dx`, `y = ph/2 + dy` ;
- gauche : `x = −pw/2 − w + dx` ; droite : `x = pw/2 + dx` ; `y` = selon `anchor` (`−ph/2`, `−h/2` ou `ph/2 − h`) `+ dy`.

`frames > 1` : la pièce est une bande horizontale de `frames` images de largeur `w` (5 ornements animés : `animationDuration`, `animationDelay`), à animer en CSS avec `steps()`.

Pièces `*-color<n>-back|front` (32, sur les ornements de guilde comme Recrue, Vétéran, Héros) : des masques blancs que le jeu teint aux couleurs de l'emblème de la guilde (`colorSource`). Leur repère de placement n'est pas encore confirmé : ne pas les afficher tant qu'il n'est pas calé (voir `tools/orn_compose.py`).

`kolizeumPicto` : position du picto de rang sur les ornements de ligue (Bronze à Légende).

## Relancer l'extraction après une mise à jour du jeu

```
pip install UnityPy Pillow
python tools/extract_dofus_assets.py --game "C:/Users/<toi>/Desktop/Dofus_Data" --out ./dofus-assets
```
Toujours sur une copie du dossier du jeu, jeu et launcher fermés. Si Unity change de version, ajouter `--unity-version`.

Ce qui n'est pas extrait : la carte du monde (`worldmap_assets_`, 580 Mo), les livres (`document_assets_all`, 200 Mo), les animations des personnages et des monstres (`Characters/Bones`, `Skins` : format propre au jeu, lecteur à écrire), et les grandes tables `monsters`, `items`, `spells` (le site les prend chez dofusdb).

Polices : l'interface de Dofus 3 utilise **Lexend** (et ses variantes Deca et Giga), **Rowdies**, **Roboto** et **Noto Sans**, toutes libres sur Google Fonts : inutile de les extraire.
