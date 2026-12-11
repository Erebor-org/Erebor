# Instantané dofusdb (11 décembre 2026)

Ces fichiers servent aux **tests** de la commande `app:dofusdb:sync` et à **vérifier** son résultat. Ils ne servent **pas** à remplir la base : la base se remplit uniquement en lançant la commande.

| Fichier | Contenu |
|---|---|
| `dofusdb-jobs.raw.json` | La réponse brute de `GET /jobs?$limit=50&lang=fr` (23 entrées). |
| `dofusdb-dungeons.raw.json` | Toutes les pages de `GET /dungeons?lang=fr`, mises bout à bout (207 entrées). |
| `metiers-dofus3.json` | Les 20 métiers retenus, avec leur catégorie et le métier d'artisanat lié à chaque métier de forgemagie. C'est la table de correspondance que la commande doit appliquer. |
| `donjons-classiques-dofus3.json` | Les 132 donjons classiques, avec leur niveau, leur zone, leur Expédition éventuelle, leur boss (nom et `gfxId` de l'image) et **tous** leurs succès (729), y compris la simple Victoire et les doublons de la Tempête de l'Eliocalypse, que la synchronisation doit écarter. Chaque succès a son nom court et la description de son challenge, **brute**, donc avec ses `{0}` et `{1}`. |

**Les résultats attendus de la synchronisation, à cette date :**
- 20 métiers actifs ;
- 132 donjons classiques, dont 40 avec une Expédition ;
- 131 donjons classiques avec un boss (le Temple maudit d'Araknas n'en a pas) ;
- 580 succès gardés pour les donjons classiques : on part de 729, on retire les 133 « Victoire », puis les 16 doublons que dofusdb rattache à la Tempête de l'Eliocalypse ;
- 4 donjons classiques sans aucun succès gardé ;
- la Tanière Givrefoux, seul donjon à deux boss : ses succès s'affichent « Tengu Givrefoux · Duo », « Fuji Givrefoux Nourricière · Duo », etc.

**Les adresses des images :**
- `https://api.dofusdb.fr/img/jobs/{iconId}.png` pour les métiers ;
- `https://api.dofusdb.fr/img/monsters/{gfxId}.png` pour les boss.

Ce sont des visuels © Ankama Games.
