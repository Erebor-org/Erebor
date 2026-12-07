import { describe, expect, it } from 'vitest';
import { buildMarkers, buildMotes, buildRibbon, buildTerrain, hTop, MARKER_COUNT, markerT, pathXZ } from '../mountainData';
import { DESKTOP_GRID, MOBILE_GRID, pickGridSize } from '@/composables/useMountain';

describe('relief de la montagne', () => {
  it('est déterministe : même montagne à chaque chargement', () => {
    const a = buildTerrain(30), b = buildTerrain(30);
    expect(a.position).toEqual(b.position);
    expect(a.color).toEqual(b.color);
    expect(a.index).toEqual(b.index);
  });

  it('a (n + 1)² sommets par face (dessus et dessous) et des indices valides', () => {
    const n = 40, t = buildTerrain(n), verts = (n + 1) * (n + 1) * 2;
    expect(t.position.length).toBe(verts * 3);
    expect(t.normal.length).toBe(verts * 3);
    expect(t.index.length % 3).toBe(0);
    expect(Math.max(...t.index)).toBeLessThan(verts);
  });

  it('pointe au centre et redescend vers la côte', () => {
    expect(hTop(0, 0)).toBeGreaterThan(2);
    expect(hTop(0.95, 0)).toBeLessThan(0.5);
  });

  it('a des normales unitaires', () => {
    const { normal } = buildTerrain(20);
    for (let i = 0; i < normal.length; i += 3) {
      expect(Math.hypot(normal[i], normal[i + 1], normal[i + 2])).toBeCloseTo(1, 5);
    }
  });
});

describe('sentier et jalons', () => {
  it('place 8 jalons du pied au sommet', () => {
    expect(MARKER_COUNT).toBe(8);
    expect(markerT(0)).toBeCloseTo(0.04);
    expect(markerT(7)).toBeCloseTo(0.96);
    const { points } = buildMarkers(3);
    expect(points).toHaveLength(8);
    expect(points[7][1]).toBeGreaterThan(points[0][1]); // le dernier est plus haut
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

  it('monte en spirale vers le centre', () => {
    expect(Math.hypot(...pathXZ(0))).toBeGreaterThan(Math.hypot(...pathXZ(1)));
  });

  it('convertit la bande du ruban en triangles indexés', () => {
    const r = buildRibbon(0.075), n = r.u.length;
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

describe('taille de la grille', () => {
  it('90 sur mobile ou écran étroit, 150 sinon', () => {
    expect(pickGridSize(375, true)).toBe(MOBILE_GRID);
    expect(pickGridSize(767, false)).toBe(MOBILE_GRID);
    expect(pickGridSize(1024, true)).toBe(MOBILE_GRID);
    expect(pickGridSize(1440, false)).toBe(DESKTOP_GRID);
    expect(MOBILE_GRID).toBe(90);
    expect(DESKTOP_GRID).toBe(150);
  });
});
