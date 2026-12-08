import { describe, expect, it } from 'vitest';
import {
  buildMarkers, buildMotes, buildProps, buildRibbon, buildTerrain, gridRows, hTop, MARKER_COUNT, markerT, pathXZ, PEAK, SCALE,
} from '../mountainData';
import { DESKTOP_GRID, MOBILE_GRID, pickGridSize } from '@/composables/useMountain';

describe('relief du massif', () => {
  it('est déterministe : même montagne à chaque chargement', () => {
    const a = buildTerrain(48), b = buildTerrain(48);
    expect(a.position).toEqual(b.position);
    expect(a.color).toEqual(b.color);
    expect(a.index).toEqual(b.index);
  });

  it('suit la grille rectangulaire de la référence : 240 × 130 sur desktop, 120 × 65 sur mobile', () => {
    expect(gridRows(240)).toBe(130);
    expect(gridRows(120)).toBe(65);
  });

  it('a (colonnes + 1) × (lignes + 1) sommets, sans dessous, et des indices valides', () => {
    const nx = 48, nz = gridRows(nx), t = buildTerrain(nx), verts = (nx + 1) * (nz + 1);
    expect(t.position.length).toBe(verts * 3);
    expect(t.normal.length).toBe(verts * 3);
    expect(t.index.length).toBe(nx * nz * 6);
    expect(Math.max(...t.index)).toBeLessThan(verts);
  });

  it('dresse le grand pic au centre-arrière, plus haut que les contreforts et le lac', () => {
    const summit = hTop(PEAK[0], PEAK[1]);
    expect(summit).toBeGreaterThan(4);
    expect(hTop(2.2, 0.2)).toBeLessThan(summit - 1.5); // contrefort
    expect(hTop(0, 1.1)).toBeLessThan(0.2); // creux du lac, devant
  });

  it('a des normales unitaires', () => {
    const { normal } = buildTerrain(24);
    for (let i = 0; i < normal.length; i += 3) {
      expect(Math.hypot(normal[i], normal[i + 1], normal[i + 2])).toBeCloseTo(1, 5);
    }
  });
});

describe('sentier et jalons', () => {
  it('place 8 jalons de la porte au sommet', () => {
    expect(MARKER_COUNT).toBe(8);
    expect(markerT(0)).toBeCloseTo(0.04);
    expect(markerT(7)).toBeCloseTo(0.96);
    const { points } = buildMarkers(3);
    expect(points).toHaveLength(8);
    for (let k = 1; k < 8; k++) expect(points[k][1]).toBeGreaterThan(points[k - 1][1]); // chaque jalon plus haut
  });

  it('part du pied de la face avant et finit au pic', () => {
    const [x0, z0] = pathXZ(0), [x1, z1] = pathXZ(1);
    expect(z0).toBeCloseTo(0.36);
    expect(x0).toBeCloseTo(0, 1);
    expect(x1).toBeCloseTo(PEAK[0], 1);
    expect(z1).toBeCloseTo(PEAK[1]);
  });

  it('fait des lacets : le sentier change plusieurs fois de côté', () => {
    let turns = 0, prev = Math.sign(pathXZ(0.01)[0]);
    for (let t = 0.02; t < 1; t += 0.01) {
      const s = Math.sign(pathXZ(t)[0]);
      if (s && s !== prev) { turns++; prev = s; }
    }
    expect(turns).toBeGreaterThanOrEqual(5);
  });

  it('colore les jalons : franchis dorés, actuel or vif, à venir clairs', () => {
    const { color } = buildMarkers(3);
    const c = (k) => Array.from(color.slice(k * 3, k * 3 + 3)).map((v) => +v.toFixed(2));
    expect(c(0)).toEqual([0.9, 0.68, 0.28]);
    expect(c(3)).toEqual([1, 0.84, 0.44]);
    expect(c(7)).toEqual([0.82, 0.76, 0.7]);
  });

  it('tous les jalons sont « à venir » sans personnage lié', () => {
    const { color } = buildMarkers(-1);
    expect(Array.from(color.slice(0, 3)).map((v) => +v.toFixed(2))).toEqual([0.82, 0.76, 0.7]);
  });

  it('convertit la bande du ruban en triangles indexés', () => {
    const r = buildRibbon(0.1), n = r.u.length;
    expect(n).toBe(522); // (260 + 1) × 2
    expect(r.index.length).toBe((n - 2) * 3);
    expect(Array.from(r.index.slice(0, 6))).toEqual([0, 1, 2, 1, 2, 3]);
  });

  it('prépare 60 braises', () => {
    const m = buildMotes();
    expect(m.speed).toHaveLength(60);
    expect(m.position).toHaveLength(180);
  });
});

describe('porte et autel', () => {
  const props = buildProps();

  it('fournit des triangles complets pour la porte, l’autel et le lac', () => {
    const { position, normal, color, emissive } = props.objects;
    expect(position.length % 9).toBe(0);
    expect(normal.length).toBe(position.length);
    expect(color.length).toBe(position.length);
    expect(emissive.length).toBe(position.length / 3);
    expect(Array.from(emissive).some((e) => e === 1)).toBe(true); // porte et flammes lumineuses
  });

  it('pose la porte au pied du sentier et l’autel au sommet', () => {
    const [door, altar] = props.pois;
    const start = pathXZ(0), end = pathXZ(1);
    expect(Math.abs(door[0] - start[0] * SCALE)).toBeLessThan(0.3);
    expect(Math.abs(door[2] - start[1] * SCALE)).toBeLessThan(0.3);
    expect(Math.abs(altar[0] - end[0] * SCALE)).toBeLessThan(0.1);
    expect(Math.abs(altar[2] - end[1] * SCALE)).toBeLessThan(0.1);
    expect(altar[1]).toBeGreaterThan(door[1] + 2);
  });

  it('a 7 lueurs, 4 plans de rai de lumière et 2 lumières ponctuelles', () => {
    expect(props.glows.size).toHaveLength(7);
    expect(props.glows.position).toHaveLength(21);
    expect(props.beams.position).toHaveLength(4 * 6 * 3);
    expect(props.beams.uv).toHaveLength(4 * 6 * 2);
    expect(props.lights.position).toHaveLength(6);
    expect(props.lights.color).toHaveLength(6);
  });
});

describe('taille de la grille', () => {
  it('120 colonnes sur mobile ou écran étroit, 240 sinon', () => {
    expect(pickGridSize(375, true)).toBe(MOBILE_GRID);
    expect(pickGridSize(767, false)).toBe(MOBILE_GRID);
    expect(pickGridSize(1024, true)).toBe(MOBILE_GRID);
    expect(pickGridSize(1440, false)).toBe(DESKTOP_GRID);
    expect(MOBILE_GRID).toBe(120);
    expect(DESKTOP_GRID).toBe(240);
  });
});
