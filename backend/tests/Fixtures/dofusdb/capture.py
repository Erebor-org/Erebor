#!/usr/bin/env python3
"""
Capture, depuis api.dofusdb.fr, les réponses brutes que l'instantané docs/design/donnees/ ne
contient pas : zones, sous-zones, monstres, succès et challenges des donjons. Elles servent au
faux client HTTP des tests de `app:dofusdb:sync` (DofusdbSyncTest).

Seuls les champs lus par la synchronisation sont gardés, et seulement le français.
Usage : python3 -I capture.py <dossier docs/design/donnees> <dossier de sortie>
"""
import json, sys, time, urllib.parse, urllib.request

API = 'https://api.dofusdb.fr'
UA = 'EreborSite/1.0 (+https://erebor-dofus.fr)'
CLASSIC_EXCLUDE_PREFIXES = ("Expédition - ", "Expédition de l'Audace - ", "Expédition de la Bravoure - ")
EVENTS = {"Donjon de Nowel", "Caverne de Nowel", "Maison du Papa Nowel", "Potager d'Halouine"}


def fetch_ids(resource, ids, fields):
    out = []
    ids = sorted(set(ids))
    for i in range(0, len(ids), 50):
        params = [('$limit', '50'), ('lang', 'fr')] + [('id[$in][]', str(x)) for x in ids[i:i + 50]]
        params += [('$select[]', f) for f in ['id'] + fields]
        url = f"{API}/{resource}?{urllib.parse.urlencode(params)}"
        req = urllib.request.Request(url, headers={'User-Agent': UA, 'Accept': 'application/json'})
        with urllib.request.urlopen(req, timeout=30) as r:
            out += json.load(r)['data']
        time.sleep(0.25)
    return [trim(o, fields) for o in sorted(out, key=lambda o: o['id'])]


def trim(o, fields):
    t = {'id': o['id']}
    for f in fields:
        v = o.get(f)
        t[f] = {'fr': v.get('fr')} if isinstance(v, dict) and 'fr' in v else v
    return t


def main(src, dst):
    dungeons = json.load(open(f"{src}/dofusdb-dungeons.raw.json"))['data']
    classic = [d for d in dungeons
               if not d['name']['fr'].startswith(CLASSIC_EXCLUDE_PREFIXES)
               and not d['name']['fr'].endswith('(Aventure)')
               and d['name']['fr'] not in EVENTS]

    subareas = fetch_ids('subareas', [d['subarea'] for d in dungeons if d.get('subarea') is not None], ['areaId'])
    areas = fetch_ids('areas', [s['areaId'] for s in subareas], ['name'])
    achievements = fetch_ids('achievements', [a for d in classic for a in d['achievements']],
                             ['name', 'description', 'points', 'order'])
    challenge_ids = []
    for a in achievements:
        desc = (a['description'] or {}).get('fr') or ''
        if '[challenge,' in desc:
            challenge_ids.append(int(desc.split('[challenge,')[1].split(']')[0]))
    challenges = fetch_ids('challenges', challenge_ids,
                           ['name', 'description', 'targetMonsterId', 'completionCriterion'])
    monster_ids = [d['bosses'][0] for d in dungeons if d.get('bosses')]
    monster_ids += [c['targetMonsterId'] for c in challenges if c.get('targetMonsterId')]
    monsters = fetch_ids('monsters', monster_ids, ['name', 'gfxId'])

    for name, data in [('subareas', subareas), ('areas', areas), ('achievements', achievements),
                       ('challenges', challenges), ('monsters', monsters)]:
        with open(f"{dst}/{name}.json", 'w') as f:
            json.dump(data, f, ensure_ascii=False, indent=0)
        print(name, len(data))


if __name__ == '__main__':
    main(sys.argv[1], sys.argv[2])
