import { afterEach, describe, expect, it } from 'vitest';
import { loadOrnaments, ornamentLayout, PLATE_TEXT, resetOrnaments, stripVars } from '../ornaments';
import { setDofusAssetsAvailable } from '../dofusAssets';

// Deux notices réelles du pack (ornaments/ornaments.json) : Remarquable (48, fixe) et
// Vertigineux (158, animé).
const ORN = {"48": {"id": 48, "animated": false, "animationDelay": {"x": 0.0, "y": 0.0, "z": 0.0, "w": 0.0}, "animationDuration": {"x": 0.0, "y": 0.0, "z": 0.0, "w": 0.0}, "padding": [15.0, 25.0, 15.0, 15.0], "parts": {"bg": {"file": "ornaments/48/bg.webp", "w": 381, "h": 169, "frames": 1, "border": [53.0, 51.0, 53.0, 65.0]}, "top": {"file": "ornaments/48/top.webp", "w": 310, "h": 173, "frames": 1, "dx": 0.0, "dy": 33.0}, "bottom": {"file": "ornaments/48/bottom.webp", "w": 370, "h": 116, "frames": 1, "dx": 0.0, "dy": -14.0}, "left": {"file": "ornaments/48/left.webp", "w": 60, "h": 79, "frames": 1, "dx": 11.0, "dy": 0.0, "anchor": 1}, "right": {"file": "ornaments/48/right.webp", "w": 60, "h": 78, "frames": 1, "dx": -11.0, "dy": 0.0, "anchor": 1}}}, "158": {"id": 158, "animated": true, "animationDelay": {"x": 0.6000000238418579, "y": 0.0, "z": 0.6000000238418579, "w": 0.0}, "animationDuration": {"x": 1.100000023841858, "y": 1.2999999523162842, "z": 1.100000023841858, "w": 1.5}, "padding": [4.0, 4.0, 4.0, 4.0], "parts": {"bg": {"file": "ornaments/158/bg.webp", "w": 339, "h": 99, "frames": 1, "border": [20.0, 20.0, 20.0, 20.0]}, "top": {"file": "ornaments/158/top.webp", "w": 403, "h": 129, "frames": 34, "dx": 0.0, "dy": 8.0}, "bottom": {"file": "ornaments/158/bottom.webp", "w": 406, "h": 144, "frames": 38, "dx": 0.0, "dy": -15.0}, "left": {"file": "ornaments/158/left.webp", "w": 313, "h": 363, "frames": 27, "dx": 58.0, "dy": -10.0, "anchor": 1}, "right": {"file": "ornaments/158/right.webp", "w": 313, "h": 363, "frames": 27, "dx": -58.0, "dy": -10.0, "anchor": 1}}}};

afterEach(() => { setDofusAssetsAvailable(true); resetOrnaments(); });

describe('ornamentLayout', () => {
  it('monte la plaque en 9 parties autour du texte, agrandie du padding', () => {
    const l = ornamentLayout(ORN['48']);
    const [pl, pt, pr, pb] = ORN['48'].padding;
    expect(l.plate.w).toBe(PLATE_TEXT.w + pl + pr);
    expect(l.plate.h).toBe(PLATE_TEXT.h + pt + pb);
    // border = [gauche, bas, droite, haut] ; CSS : haut droite bas gauche
    expect(l.plate.slice).toBe('65 53 51 53');
    // bords dessinés réduits : haut + bas = 60 % de la hauteur de la plaque (110 px)
    expect(l.plate.borderWidth).toBe('37px 30px 29px 30px');
    expect(ornamentLayout(ORN['158']).plate.borderWidth).toBe('20px 20px 20px 20px');
    expect(l.plate.src).toMatch(/^\/dofus\/ornaments\/48\/bg\.webp\?v=/);
    // le texte occupe la plaque moins son padding
    expect(l.text).toEqual({ x: l.plate.x + pl, y: l.plate.y + pt, w: PLATE_TEXT.w, h: PLATE_TEXT.h });
  });

  it('place les pièces selon la notice (haut, bas, côtés et leur ancrage)', () => {
    const l = ornamentLayout(ORN['48']);
    const p = Object.fromEntries(l.pieces.map((x) => [x.part, x]));
    const top = ORN['48'].parts.top;
    // le haut est centré sur la plaque et la chevauche de dy
    expect(Math.abs(p.top.x + top.w / 2 - (l.plate.x + l.plate.w / 2))).toBeLessThanOrEqual(1);
    expect(p.top.y + top.h - top.dy).toBe(l.plate.y);
    expect(p.bottom.y).toBe(l.plate.y + l.plate.h + ORN['48'].parts.bottom.dy);
    // côtés centrés (anchor 1), collés à la plaque à dx près
    expect(p.left.x + p.left.w - ORN['48'].parts.left.dx).toBe(l.plate.x);
    expect(p.right.x - ORN['48'].parts.right.dx).toBe(l.plate.x + l.plate.w);
    expect(Math.abs(p.left.y + p.left.h / 2 - (l.plate.y + l.plate.h / 2))).toBeLessThanOrEqual(1);
    // tout tient dans le bloc
    l.pieces.forEach((x) => {
      expect(x.x).toBeGreaterThanOrEqual(0);
      expect(x.y).toBeGreaterThanOrEqual(0);
      expect(x.x + x.w).toBeLessThanOrEqual(l.natW);
      expect(x.y + x.h).toBeLessThanOrEqual(l.natH);
    });
    expect(l.pieces.every((x) => x.frames === 1 && x.duration === 0)).toBe(true);
  });

  it('anime les bandes des ornements animés (durée et délai par côté)', () => {
    const l = ornamentLayout(ORN['158']);
    const p = Object.fromEntries(l.pieces.map((x) => [x.part, x]));
    expect(p.top.frames).toBe(34);
    expect(p.left.duration).toBeCloseTo(ORN['158'].animationDuration.x);
    expect(p.top.duration).toBeCloseTo(ORN['158'].animationDuration.y);
    expect(p.right.delay).toBeCloseTo(ORN['158'].animationDelay.z);
    expect(p.bottom.duration).toBeCloseTo(ORN['158'].animationDuration.w);
  });

  it('laisse de côté les pièces teintées et les fichiers hors du pack', () => {
    const entry = {
      padding: [0, 0, 0, 0],
      parts: {
        top: { file: '../secret.webp', w: 10, h: 10 },
        'left-color1-back': { file: 'ornaments/9/left-color1-back.webp', w: 5, h: 5 },
      },
    };
    const l = ornamentLayout(entry);
    expect(l.pieces).toEqual([]);
    expect(l.plate.src).toBeNull();
  });
});

describe('loadOrnaments', () => {
  it('charge la notice une fois, et rien sans pack', async () => {
    let calls = 0;
    const fetchImpl = async () => { calls += 1; return { ok: true, json: async () => ORN }; };
    expect(await loadOrnaments(fetchImpl)).toEqual(ORN);
    expect(await loadOrnaments(fetchImpl)).toEqual(ORN);
    expect(calls).toBe(1);

    resetOrnaments();
    setDofusAssetsAvailable(false);
    expect(await loadOrnaments(fetchImpl)).toBeNull();
    expect(calls).toBe(1);
  });

  it('réessaie après une erreur', async () => {
    const failing = async () => { throw new Error('réseau'); };
    expect(await loadOrnaments(failing)).toBeNull();
    const ok = async () => ({ ok: true, json: async () => ORN });
    expect(await loadOrnaments(ok)).toEqual(ORN);
  });
});

// Spec 10.1, § 6 : un ornement animé se joue une fois et reste sur sa dernière image.
describe('stripVars', () => {
  const top = { w: 403, frames: 34, duration: 1.3, delay: 0 };

  it('once : de la première à la dernière image, jamais au-delà (sinon on finit sur du vide)', () => {
    const v = stripVars(top, 'once');
    expect(v['--orn-steps']).toBe(33);
    expect(v['--orn-end']).toBe(`${-403 * 33}px`);
    expect(v['--orn-last']).toBe(v['--orn-end']);
  });

  it('none et le mouvement réduit : la dernière image', () => {
    expect(stripVars(top, 'none')['--orn-last']).toBe(`${-403 * 33}px`);
  });

  it('loop : toutes les images puis on recommence', () => {
    const v = stripVars(top, 'loop');
    expect([v['--orn-steps'], v['--orn-end']]).toEqual([34, `${-403 * 34}px`]);
    expect(v['--orn-last']).toBe(`${-403 * 33}px`);
  });

  it('once par défaut', () => {
    expect(stripVars(top)).toEqual(stripVars(top, 'once'));
  });
});
