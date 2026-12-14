#!/usr/bin/env python3
"""Extraction des visuels du client Dofus 3 pour erebor-dofus.fr.

Lit une COPIE du dossier du jeu (jamais le dossier installé, jeu et launcher fermés)
et produit un dossier prêt à verser dans le site :

  <out>/images/<catégorie>/...webp   toutes les images, rangées par identifiant du jeu
  <out>/ornaments/<assetId>/*.webp     les pièces de chaque ornement
  <out>/ornaments/ornaments.json       la notice de montage de chaque ornement
  <out>/data/<table>.json              les tables du jeu qui relient images et identifiants
  <out>/manifest.json                  la liste des catégories, des fichiers et de leurs tailles

Usage :
  pip install UnityPy Pillow
  python extract_dofus_assets.py --game "C:/Users/<toi>/Desktop/Dofus_Data" --out ./dofus-assets

Testé avec Dofus 3 sur Unity 6000.3.16f1 et UnityPy 1.25. Si une mise à jour du jeu change
la version de Unity, passer --unity-version.
"""
import argparse, json, os, re, sys, warnings, time
from multiprocessing import Pool

warnings.filterwarnings('ignore')

# --- Paquets d'images à lire et dossier de sortie pour ceux dont les chemins internes sont des empreintes
HASH_ROOTS = {
    'spellstate_assets_all': 'spell-states',
    'achievement_assets_all': 'achievements',
    'achievementcategory_assets_all': 'achievement-categories',
    'arena_assets_all': 'kolizeum',
    'flag_assets_all': 'flags',
    'guidebook_assets_all': 'guidebook',
    'guildrank_assets_all': 'guild-ranks',
    'house_assets_all': 'houses',
    'icon_assets_all': 'conquest-icons',
    'illus_assets_all': 'illustrations',
    'ornament_assets_all': 'ornament-icons',
    'suggestion_assets_all': 'suggestions',
}
IMAGE_BUNDLES = [
    # Content/Picto
    'item_assets_2x', 'monster_assets_2x', 'spell_assets_2x', 'spellstate_assets_all',
    'achievement_assets_all', 'achievementcategory_assets_all', 'alignment_assets_', 'alignment_assets_2x',
    'arena_assets_all', 'calendar_assets_', 'challenge_assets_2x', 'class_assets_', 'class_assets_2x',
    'companion_assets_', 'companion_assets_2x', 'cosmetic_assets_', 'cosmetic_assets_2x',
    'emblem_assets_', 'emblem_assets_2x', 'emote_assets_2x', 'flag_assets_all', 'guidebook_assets_all',
    'guildrank_assets_all', 'house_assets_all', 'icon_assets_all', 'illus_assets_all',
    'infinitedreamtrial_assets_all', 'job_assets_2x', 'mark_assets_all', 'mount_assets_',
    'npcdialogskin_assets_all', 'ornament_assets_all', 'preset_assets_2x', 'raid_assets_all',
    'smiley_assets_2x', 'suggestion_assets_all',
    # aa/StandaloneWindows64 (interface)
    'figs_assets_', 'figs_assets_2x', 'gameassets_assets_all', 'icons_assets_', 'icons_assets_2x',
    'spriteassets_assets_2x', 'titlescreen_assets_all', 'tss_assets_all', 'uiassets_assets_',
    'uiassets_assets_2x', 'uidarkstone_assets_all', 'uielements_assets_all', 'worldassets_assets_all',
]
# Tables de données utiles pour relier les images à leurs identifiants
DATA_TABLES = [
    'achievements', 'achievementcategories', 'alignmentranks', 'alignmentorders', 'almanaxcalendars',
    'almanaxzodiacs', 'arenaleagues', 'breeds', 'breedlineages', 'calendarevents', 'challenges',
    'companions', 'emblembackgrounds', 'emblemsymbolcategories', 'emblemsymbols', 'emoticons',
    'guildranks', 'guildranknamesuggestions', 'heads', 'houses', 'idles', 'jobs', 'marks',
    'monsterraces', 'mounts', 'ornaments', 'preseticons', 'smileys', 'titles', 'dungeons',
    'featuredescriptions', 'cardbackgrounds', 'bodies',
]
# monsters, items et spells existent aussi mais pèsent 150 Mo : le site prend ces données chez dofusdb.
SKIP_NAME = re.compile(r'(Font Texture|SDF|^Square$|LiberationSans)', re.I)
SKIP_CONTAINER = re.compile(r'(/Debug/|InteractiveCellManager|tacticalCell)', re.I)
DROP_SEG = {'2x', 'x2', '1x', 'textures'}


def setup(unity_version):
    import UnityPy
    UnityPy.config.FALLBACK_UNITY_VERSION = unity_version
    return UnityPy


def slug(s):
    s = s.replace('\\', '/').strip('/')
    return re.sub(r'[^A-Za-z0-9_./@-]+', '-', s)


def rel_path(bundle, name, container):
    """Chemin de sortie (sans extension) d'une image."""
    c = container or ''
    if '/' in c and c.lower().endswith(('.png', '.jpg', '.jpeg', '.tga', '.psd')):
        p = c[7:] if c.startswith('Assets/') else c
        for pre, rep in (('BuiltAssets/', ''), ('Content/', ''), ('UI/Themes/', 'ui/'), ('UI/', 'ui/')):
            if p.startswith(pre):
                p = rep + p[len(pre):]
                break
        segs = [s.lower() for s in p.split('/')[:-1] if s.lower() not in DROP_SEG]
        return '/'.join(segs + [name])
    root = HASH_ROOTS.get(bundle)
    if root:
        return root + '/' + name
    if '/' in c:  # prefab, uxml, tss, asset : on range par fichier d'origine
        stem = os.path.splitext(os.path.basename(c))[0]
        return 'ui/' + bundle.replace('_assets', '').rstrip('_') + '/' + stem.lower() + '/' + name
    return 'ui/' + bundle.replace('_assets', '').rstrip('_') + '/' + name


def save_webp(im, path, lossless=False):
    os.makedirs(os.path.dirname(path), exist_ok=True)
    if im.mode not in ('RGBA', 'RGB'):
        im = im.convert('RGBA')
    if lossless:
        im.save(path, 'WEBP', lossless=True, method=4)
    else:
        im.save(path, 'WEBP', quality=90, alpha_quality=100, method=4)


def extract_bundle(args):
    path, out, unity_version = args
    UnityPy = setup(unity_version)
    bundle = os.path.basename(path).replace('.bundle', '')
    env = UnityPy.load(path)
    cont = {}
    for cpath, o in env.container.items():
        cont.setdefault(o.path_id, cpath)
    used_tex = set()
    entries, seen = [], set()

    def emit(im, name, container, kind):
        if im is None or im.width < 2 or im.height < 2:
            return
        rp = slug(rel_path(bundle, name, container))
        base, k = rp, 2
        while rp in seen:
            rp = '%s~%d' % (base, k); k += 1
        seen.add(rp)
        f = os.path.join(out, 'images', rp + '.webp')
        save_webp(im, f, lossless=(im.width * im.height <= 48 * 48))
        entries.append({'path': 'images/' + rp + '.webp', 'w': im.width, 'h': im.height, 'name': name, 'bundle': bundle, 'kind': kind})

    for obj in env.objects:
        if obj.type.name != 'Sprite':
            continue
        try:
            d = obj.read()
            name = d.m_Name
            c = cont.get(obj.path_id, '')
            try:
                used_tex.add(d.m_RD.texture.path_id)
            except Exception:
                pass
            if SKIP_NAME.search(name) or SKIP_CONTAINER.search(c):
                continue
            emit(d.image, name, c, 'sprite')
        except Exception as e:
            print('  ! sprite', bundle, e, file=sys.stderr)
    for obj in env.objects:
        if obj.type.name != 'Texture2D' or obj.path_id in used_tex:
            continue
        try:
            d = obj.read()
            name = d.m_Name
            c = cont.get(obj.path_id, '')
            if SKIP_NAME.search(name) or SKIP_CONTAINER.search(c):
                continue
            emit(d.image, name, c, 'texture')
        except Exception as e:
            print('  ! texture', bundle, e, file=sys.stderr)
    return bundle, entries


def extract_ornaments(path, out, unity_version):
    """Les 179 ornements : pièces + notice de montage.

    Règle de montage (vérifiée visuellement) : chaque pièce a une position (x, y, z, w) qui se lit
    comme des marges gauche, haut, droite, bas. Décalage horizontal dx = x - z, vertical dy = y - w,
    appliqués à la position « collée » de la pièce :
      haut   : centrée, posée sur le bord haut de la plaque ;
      bas    : centrée, sous le bord bas ;
      gauche : à gauche de la plaque ; droite : à droite ;
               verticalement selon anchor (0 = alignée en haut, 1 = centrée, 2 = alignée en bas).
    La plaque est un 9-slice (border = [gauche, bas, droite, haut] en px) agrandi de padding
    (x gauche, y haut, z droite, w bas) autour du texte.
    """
    UnityPy = setup(unity_version)
    env = UnityPy.load(path)
    cont = {}
    for cpath, o in env.container.items():
        cont.setdefault(o.path_id, cpath)
    sprites, defs = {}, {}
    for obj in env.objects:
        t = obj.type.name
        if t == 'Sprite':
            d = obj.read()
            c = cont.get(obj.path_id, '')
            rel = c.split('/Textures/', 1)[-1].rsplit('.', 1)[0]  # Static/57/ornament_57_bg
            key = rel.split('/', 1)[-1]                           # 57/ornament_57_bg
            sprites.setdefault(key, []).append(d)
        elif t == 'MonoBehaviour':
            try:
                tree = obj.read_typetree()
            except Exception:
                continue
            if str(tree.get('m_Name', '')).startswith('ornament_') and 'm_backgroundPath' in tree:
                defs[int(tree['m_Name'].split('_')[1])] = tree

    def frames(key):
        lst = sprites.get(key) or []
        def num(s):
            m = re.search(r'_(\d+)$', s.m_Name)
            return int(m.group(1)) if m else -1
        return sorted(lst, key=num)

    from PIL import Image
    allj = {}
    for oid, d in sorted(defs.items()):
        odir = os.path.join(out, 'ornaments', str(oid))
        entry = {'id': oid, 'animated': bool(d.get('m_isAnimated')),
                 'animationDelay': d.get('m_animationStartDelay'), 'animationDuration': d.get('m_animationDuration'),
                 'padding': [d['m_backgroundPadding'][k] for k in 'xyzw'], 'parts': {}}

        def put(part, key, pos=None, anchor=None):
            fr = frames(key)
            if not fr:
                return None
            ims = [s.image.convert('RGBA') for s in fr]
            w, h = max(i.width for i in ims), max(i.height for i in ims)
            if len(ims) == 1:
                save_webp(ims[0], os.path.join(odir, part + '.webp'))
            else:  # bande horizontale d'images, à animer en CSS avec steps()
                strip = Image.new('RGBA', (w * len(ims), h))
                for k, im in enumerate(ims):
                    strip.alpha_composite(im, (k * w + (w - im.width) // 2, (h - im.height) // 2))
                save_webp(strip, os.path.join(odir, part + '.webp'))
            p = {'file': 'ornaments/%d/%s.webp' % (oid, part), 'w': w, 'h': h, 'frames': len(ims)}
            if pos is not None:
                p['dx'] = pos['x'] - pos['z']
                p['dy'] = pos['y'] - pos['w']
            if anchor is not None:
                p['anchor'] = anchor
            if part == 'bg':
                b = fr[0].m_Border
                p['border'] = [b.x, b.y, b.z, b.w]
            entry['parts'][part] = p
            return p

        put('bg', d.get('m_backgroundPath'))
        for part in ('top', 'bottom', 'left', 'right'):
            put(part, d.get('m_%sElementPath' % part), d.get('m_%sElementPosition' % part), d.get('m_%sElementAnchor' % part))
            for k, col in enumerate(d.get('m_%sColorable' % part, {}).get('colorableElementData', []) or []):
                for layer in ('back', 'front'):
                    key = col.get('%sElementPath' % layer)
                    if key:
                        pp = put('%s-color%d-%s' % (part, k, layer), key, col.get('%sElementPosition' % layer), col.get('elementAnchor'))
                        if pp:
                            pp['colorSource'] = col.get('colorSource')
                            pp['relativeTo'] = part
        if d.get('m_hasKolizeumPicto'):
            entry['kolizeumPicto'] = d.get('m_kolizeumElementPosition')
        if entry['parts']:
            allj[oid] = entry
    os.makedirs(os.path.join(out, 'ornaments'), exist_ok=True)
    json.dump(allj, open(os.path.join(out, 'ornaments', 'ornaments.json'), 'w'), indent=1)
    return len(allj)


def extract_table(args):
    """Une table du jeu, aplatie : une ligne par objet de la classe principale (les sous-objets restent en rid)."""
    path, out, unity_version = args
    UnityPy = setup(unity_version)
    name = os.path.basename(path).replace('data_assets_', '').replace('dataroot.asset.bundle', '')
    env = UnityPy.load(path)
    refs, top = [], []
    for obj in env.objects:
        if obj.type.name != 'MonoBehaviour':
            continue
        try:
            tree = obj.read_typetree()
        except Exception:
            continue
        refs.extend((tree.get('references') or {}).get('RefIds') or [])
        vals = (tree.get('objectsById') or {}).get('m_values') or []
        top.extend(v.get('rid') for v in vals if isinstance(v, dict))
    byrid = {r['rid']: r for r in refs}
    rows = [byrid[r]['data'] for r in top if r in byrid]
    cls = byrid[top[0]]['type']['class'] if top and top[0] in byrid else None
    sub = {r['rid']: r['data'] for r in refs}
    def resolve(v):
        if isinstance(v, dict) and set(v) == {'rid'}:
            return resolve(sub.get(v['rid']))
        if isinstance(v, list):
            return [resolve(x) for x in v]
        if isinstance(v, dict):
            return {k: resolve(x) for k, x in v.items()}
        return v
    rows = [resolve(r) for r in rows]
    os.makedirs(os.path.join(out, 'data'), exist_ok=True)
    json.dump({'class': cls, 'rows': rows}, open(os.path.join(out, 'data', name + '.json'), 'w'), ensure_ascii=False, default=str)
    return name, len(rows)


def find_bundles(game):
    found = {}
    for root, _, files in os.walk(game, followlinks=True):
        for f in files:
            if f.endswith('.bundle'):
                found.setdefault(f[:-7], os.path.join(root, f))
    return found


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('--game', required=True, help='copie du dossier Dofus_Data (ou de StreamingAssets)')
    ap.add_argument('--out', required=True)
    ap.add_argument('--unity-version', default='6000.3.16f1')
    ap.add_argument('--jobs', type=int, default=max(1, (os.cpu_count() or 2)))
    ap.add_argument('--only', nargs='*', help='limiter à certains paquets (noms sans .bundle)')
    a = ap.parse_args()
    t0 = time.time()
    found = find_bundles(a.game)
    names = a.only or IMAGE_BUNDLES
    todo = [(found[n], a.out, a.unity_version) for n in names if n in found]
    missing = [n for n in names if n not in found]
    if missing:
        print('Paquets absents :', ', '.join(missing))
    manifest = {'unityVersion': a.unity_version, 'generatedAt': time.strftime('%Y-%m-%d'), 'credit': '© Ankama Games', 'bundles': {}, 'files': []}
    # les plus gros d'abord pour mieux répartir
    todo.sort(key=lambda t: -os.path.getsize(t[0]))
    with Pool(a.jobs) as pool:
        for bundle, entries in pool.imap_unordered(extract_bundle, todo):
            manifest['bundles'][bundle] = len(entries)
            manifest['files'].extend(entries)
            print('%-40s %6d images  (%ds)' % (bundle, len(entries), time.time() - t0), flush=True)
    if not a.only and 'ornaments_assets_all' in found:
        n = extract_ornaments(found['ornaments_assets_all'], a.out, a.unity_version)
        manifest['ornaments'] = n
        print('ornements', n, flush=True)
    if not a.only:
        tabs = [(found['data_assets_%sdataroot.asset' % t], a.out, a.unity_version) for t in DATA_TABLES if 'data_assets_%sdataroot.asset' % t in found]
        with Pool(a.jobs) as pool:
            for name, n in pool.imap_unordered(extract_table, tabs):
                manifest.setdefault('data', {})[name] = n
        print('tables', len(manifest.get('data', {})), flush=True)
    cats = {}
    for e in manifest['files']:
        top = e['path'].split('/')[1]
        cats[top] = cats.get(top, 0) + 1
    manifest['categories'] = dict(sorted(cats.items()))
    manifest['files'].sort(key=lambda e: e['path'])
    json.dump(manifest, open(os.path.join(a.out, 'manifest.json'), 'w'), ensure_ascii=False, indent=0)
    print('fini en %ds : %d images' % (time.time() - t0, len(manifest['files'])))


if __name__ == '__main__':
    main()
