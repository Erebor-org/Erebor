import { describe, expect, it } from 'vitest';
import { buildHall, cameraFor, CAMERA, hallRole, layoutHall, sideLayout, spriteBuffers, TIER_COUNT, toHallMembers } from '../hallData';

const member = (tier, over = {}) => ({ classIndex: 3, tier, role: null, rankKey: '', days: 10, ...over });
// effectifs réels de la guilde au 8 décembre 2026 : 88 Seigneurs dans un seul bataillon
const REAL = [1, 3, 13, 35, 10, 88, 4, 10];
const army = (counts) => counts.flatMap((n, k) => Array.from({ length: n }, (_, i) => member(k, { days: k * 100 + i, classIndex: (i + k) % 19 })));

describe('hallRole', () => {
  it('place la table ronde et les enrôleurs, accents ou non', () => {
    expect(hallRole('Vieux roi')).toBe('table');
    expect(hallRole('Main du roi')).toBe('table');
    expect(hallRole('Conseiller')).toBe('table');
    expect(hallRole('Enrôleur')).toBe('enrol');
    expect(hallRole('Enroleur')).toBe('enrol');
  });
  it('laisse le Troubadour et les paliers dans leur bataillon', () => {
    expect(hallRole('Troubadour')).toBeNull();
    expect(hallRole('Gardien')).toBeNull();
    expect(hallRole(undefined)).toBeNull();
  });
});

describe('toHallMembers', () => {
  it('donne la case de classe, le palier et le rôle', () => {
    const out = toHallMembers([
      { classKey: 'cra', tierIndex: 2, rank: { name: 'Main du roi' }, days: 40 },
      { classKey: 'bellaphone', tierIndex: -1, rank: null, days: null },
    ], ['iop', 'cra']);
    expect(out[0]).toMatchObject({ classIndex: 1, tier: 2, role: 'table', rankKey: 'main du roi', days: 40 });
    expect(out[1]).toMatchObject({ classIndex: -1, tier: 0, role: null, days: 0 });
  });
});

describe('sideLayout', () => {
  it('garde les espacements de la référence quand tout tient', () => {
    const side = sideLayout([3, 11, 24, 21], 2.6);
    side.forEach((g) => expect(g.sz).toBeCloseTo(0.74));
    expect(side[1].zf).toBeLessThan(side[0].zf);
  });
  it('resserre les bataillons trop nombreux sans dépasser les marches de la porte', () => {
    const side = sideLayout([3, 35, 88, 10], 2.6);
    const last = side[side.length - 1];
    expect(last.zf - last.d).toBeGreaterThanOrEqual(-11.6 - 1e-6);
    expect(side[2].cols).toBeLessThanOrEqual(8);
  });
  it('garde une estrade pour un palier vide', () => {
    expect(sideLayout([0], 3.4)[0]).toMatchObject({ n: 0, rows: 1, d: 0 });
  });
});

describe('layoutHall', () => {
  it('place chaque membre une fois, dans le bataillon de son palier', () => {
    const members = army(REAL);
    const { anchors, slots, battalions } = layoutHall(members);
    expect(slots).toHaveLength(members.length);
    expect(anchors.every(Boolean)).toBe(true);
    expect(battalions.map((b) => b.count)).toEqual(REAL);
    battalions.forEach((b) => expect(Math.sign(b.cx)).toBe(b.tier % 2 ? 1 : -1));
  });
  it('sort la table ronde et les enrôleurs des bataillons', () => {
    const members = [member(3, { role: 'table', rankKey: 'conseiller' }), member(3, { role: 'table', rankKey: 'vieux roi' }), member(2, { role: 'enrol' }), member(3)];
    const { battalions, table, enrol } = layoutHall(members);
    expect(battalions[3].count).toBe(1);
    expect(battalions[2].count).toBe(0);
    expect(table).toEqual([1, 0]); // Vieux roi d'abord
    expect(enrol).toEqual([2]);
  });
  it('donne une case négative (silhouette) à une classe sans visuel', () => {
    const { slots } = layoutHall([member(0, { classIndex: -1 })]);
    expect(slots[0].cell).toBe(-1);
  });
  it('est déterministe', () => {
    const members = army(REAL);
    expect(layoutHall(members).anchors).toEqual(layoutHall(members).anchors);
  });
});

describe('spriteBuffers', () => {
  it('trie de l’arrière vers l’avant, avec un départage stable', () => {
    const slots = [{ index: 0, x: 0, y: 0, z: 1, cell: 0, phase: 0 }, { index: 1, x: 0, y: 0, z: -2, cell: 2, phase: 0 }, { index: 2, x: 1, y: 0, z: 1, cell: 4, phase: 0 }];
    const sp = spriteBuffers(slots, (s) => -s.z); // plus z est petit, plus c'est loin
    const order = [0, 1, 2].map((q) => sp.member[q * 6]);
    expect(order).toEqual([1, 0, 2]);
    expect(sp.count).toBe(18);
  });
});

describe('buildHall', () => {
  it('produit le décor, 8 étendards et les étiquettes', () => {
    const members = army(REAL);
    const hall = buildHall(members);
    const verts = hall.room.position.length / 3;
    expect(verts).toBe(hall.room.id.length);
    expect(verts % 3).toBe(0);
    expect(verts / 3).toBeGreaterThan(8000); // environ 10 000 triangles à facettes
    expect(hall.banners).toHaveLength(TIER_COUNT);
    expect(hall.bannerLabels).toHaveLength(TIER_COUNT);
    expect(hall.lights).toHaveLength(27); // 9 lumières : 8 braseros et la porte
    expect(hall.emblems.k.length).toBe(12 + TIER_COUNT * 6);
    const ids = new Set(Array.from(hall.room.id).filter((id) => id >= 0));
    expect([...ids].sort((a, b) => a - b)).toEqual(Array.from({ length: TIER_COUNT }, (_, k) => members.length + k));
  });
});

describe('cameraFor', () => {
  it('garde le cadrage de la référence sur un écran large', () => {
    expect(cameraFor(1260 / 720)).toEqual(CAMERA);
  });
  it('recule et monte la caméra sur un écran étroit', () => {
    const c = cameraFor(341 / 478);
    expect(c.dist).toBeGreaterThan(CAMERA.dist);
    expect(c.pitch).toBeGreaterThan(CAMERA.pitch);
  });
});
