"""Compose un ornement depuis le pack extrait (ornaments.json), pour vérifier la notice. Usage: ids out.png [tint]"""
import json, sys
from PIL import Image, ImageOps
import os
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__))) + '/'
O = json.load(open(ROOT + 'ornaments/ornaments.json'))
def load(p, frame=0):
    im = Image.open(ROOT + p['file']).convert('RGBA')
    if p['frames'] > 1:
        im = im.crop((frame * p['w'], 0, (frame + 1) * p['w'], p['h']))
    return im
def nine(im, b, w, h):
    L, B, R, T = [int(x) for x in b]; W, H = im.size; out = Image.new('RGBA', (w, h))
    xs = [(0, L, 0, L), (L, W - R, L, w - R), (W - R, W, w - R, w)]; ys = [(0, T, 0, T), (T, H - B, T, h - B), (H - B, H, h - B, h)]
    for a in xs:
        for c in ys:
            if a[1] > a[0] and c[1] > c[0] and a[3] > a[2] and c[3] > c[2]:
                out.paste(im.crop((a[0], c[0], a[1], c[1])).resize((a[3] - a[2], c[3] - c[2])), (a[2], c[2]))
    return out
def tint(im, rgb):
    g = ImageOps.grayscale(im); col = Image.new('RGBA', im.size, rgb + (255,))
    out = Image.composite(col, Image.new('RGBA', im.size), g); r = Image.blend(Image.merge('RGBA', (*im.split()[:3], im.split()[3])), Image.new('RGBA', im.size, rgb + (255,)), 0.0)
    a = im.split()[3]
    base = ImageOps.colorize(g, (0, 0, 0), rgb).convert('RGBA'); base.putalpha(a); return base
def compose(oid, PW=300, PH=70, color=(122, 20, 34)):
    e = O[str(oid)]; P = e['parts']; pad = e['padding']
    pw = PW + pad[0] + pad[2]; ph = PH + pad[1] + pad[3]
    boxes = {}; items = []
    for part in ('top', 'bottom', 'left', 'right'):
        if part not in P: continue
        p = P[part]; w, h = p['w'], p['h']; dx, dy = p.get('dx', 0), p.get('dy', 0); a = p.get('anchor', 1)
        if part == 'top': x, y = -w / 2 + dx, -ph / 2 - h + dy
        elif part == 'bottom': x, y = -w / 2 + dx, ph / 2 + dy
        else:
            x = (-pw / 2 - w + dx) if part == 'left' else (pw / 2 + dx)
            y = (-ph / 2 if a == 0 else ph / 2 - h if a == 2 else -h / 2) + dy
        boxes[part] = (x, y, w, h)
    for name, p in P.items():
        if '-color' not in name: continue
        par = p['relativeTo']; bx, by, bw, bh = boxes[par]; layer = name.rsplit('-', 1)[1]
        if par == 'top': ox, oy = bx, by + bh
        elif par == 'bottom': ox, oy = bx, by
        elif par == 'left': ox, oy = bx + bw, by + (bh / 2 if p.get('anchor', 1) == 1 else 0)
        else: ox, oy = bx, by + (bh / 2 if p.get('anchor', 1) == 1 else 0)
        items.append((0 if layer == 'back' else 2, name, ox + p['dx'], oy + p['dy'], p))
    for part, (x, y, w, h) in boxes.items():
        items.append((1, part, x, y, P[part]))
    allx = [b[0] for b in boxes.values()] + [it[2] for it in items] + [-pw / 2]
    ally = [b[1] for b in boxes.values()] + [it[3] for it in items] + [-ph / 2]
    maxx = max([pw / 2] + [it[2] + it[4]['w'] for it in items]); maxy = max([ph / 2] + [it[3] + it[4]['h'] for it in items])
    minx, miny = min(allx), min(ally)
    can = Image.new('RGBA', (int(maxx - minx) + 2, int(maxy - miny) + 2), (42, 29, 24, 255))
    items.sort(key=lambda t: t[0])
    for z, name, x, y, p in [i for i in items if i[0] == 0]:
        im = load(p); can.alpha_composite(tint(im, color), (int(x - minx), int(y - miny)))
    if 'bg' in P:
        can.alpha_composite(nine(load(P['bg']), P['bg']['border'], int(pw), int(ph)), (int(-pw / 2 - minx), int(-ph / 2 - miny)))
    for z, name, x, y, p in [i for i in items if i[0] >= 1]:
        im = load(p)
        if z == 2: im = tint(im, color)
        can.alpha_composite(im, (int(x - minx), int(y - miny)))
    return can
if __name__ == '__main__':
    ids = json.loads(sys.argv[1]); ims = [compose(i) for i in ids]
    sc = [min(1, 330 / im.width, 300 / im.height) for im in ims]
    ims = [im.resize((int(im.width * s), int(im.height * s))) for im, s in zip(ims, sc)]
    sheet = Image.new('RGBA', (340 * len(ims), 310), (20, 14, 12, 255))
    for k, im in enumerate(ims): sheet.alpha_composite(im, (340 * k + (340 - im.width) // 2, (310 - im.height) // 2))
    sheet.convert('RGB').save(sys.argv[2])
