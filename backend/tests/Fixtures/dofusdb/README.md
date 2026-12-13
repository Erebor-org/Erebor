# Réponses dofusdb rejouées par les tests de `app:dofusdb:sync`

Le faux client HTTP (`tests/Support/DofusdbReplay.php`) rejoue ces fichiers à la place de
`https://api.dofusdb.fr`. Ils viennent de l'instantané du 11 décembre 2026.

| Fichier | Origine |
|---|---|
| `jobs.raw.json`, `dungeons.raw.json` | Copies exactes de `docs/design/donnees/dofusdb-*.raw.json` (le conteneur de test ne voit que `backend/`). `DofusdbSyncTest` vérifie qu'elles restent identiques quand `docs/` est visible. |
| `subareas.json`, `areas.json`, `monsters.json`, `achievements.json`, `challenges.json` | Capturés par `capture.py` le 11 décembre 2026 : seulement les entrées utiles aux donjons, et seulement les champs lus par la synchronisation (en français). |

Pour les recapturer après une mise à jour de Dofus (puis ajuster les chiffres attendus des tests) :

```bash
python3 -I backend/tests/Fixtures/dofusdb/capture.py docs/design/donnees backend/tests/Fixtures/dofusdb
```

Les chiffres attendus, à cette date, sont ceux de `docs/design/donnees/README.md` : 20 métiers actifs,
132 donjons classiques dont 40 avec une Expédition et 131 avec un boss, 580 succès gardés,
4 donjons classiques sans succès.
