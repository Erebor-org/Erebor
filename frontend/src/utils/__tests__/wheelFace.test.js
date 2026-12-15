import { describe, expect, it } from 'vitest';
import { drawWheelFace, faceKey, faceLayout, fitLabel, FACE_COLORS, sliceColor } from '../wheelFace';

// Un faux contexte 2D qui compte ce qu'on lui demande de dessiner.
function fakeCtx() {
  const calls = { lineTo: 0, drawImage: 0, fillText: [], strokeText: 0, fills: [] };
  const ctx = {
    calls,
    font: '',
    fillStyle: '',
    measureText: (t) => ({ width: String(t).length * 20 }),
    createRadialGradient: () => ({ addColorStop() {} }),
    lineTo() { calls.lineTo++; },
    drawImage() { calls.drawImage++; },
    fillText(t) { calls.fillText.push(t); },
    strokeText() { calls.strokeText++; },
    fill() { calls.fills.push(this.fillStyle); },
  };
  for (const m of ['clearRect', 'beginPath', 'moveTo', 'arc', 'closePath', 'save', 'restore', 'clip', 'stroke', 'translate', 'rotate']) ctx[m] = () => {};
  return ctx;
}

const parts = (n, withImages = true) => Array.from({ length: n }, (_, i) => ({ key: i, label: `Membre ${i}`, image: withImages ? `/img/${i}.webp` : null }));
const loaded = () => ({});

describe('faceLayout : les seuils 48, 80 et 120 (spec 11, § 3.3)', () => {
  it('portrait et libellé jusqu’à 48, portrait seul jusqu’à 80, puis parts seules', () => {
    expect(faceLayout(2, true)).toMatchObject({ showImages: true, showLabels: true, showSeparators: true, pegs: 2 });
    expect(faceLayout(48, true)).toMatchObject({ showImages: true, showLabels: true });
    expect(faceLayout(49, true)).toMatchObject({ showImages: true, showLabels: false });
    expect(faceLayout(80, true)).toMatchObject({ showImages: true, showLabels: false });
    expect(faceLayout(81, true)).toMatchObject({ showImages: false, showLabels: false, showSeparators: true });
    expect(faceLayout(120, true).showSeparators).toBe(true);
    expect(faceLayout(121, true).showSeparators).toBe(false);
  });

  it('60 clous au plus', () => {
    expect(faceLayout(60).pegs).toBe(60);
    expect(faceLayout(61).pegs).toBe(0);
  });

  it('sans image, le libellé suit les mêmes seuils', () => {
    expect(faceLayout(48, false)).toMatchObject({ showImages: false, showLabels: true });
    expect(faceLayout(49, false)).toMatchObject({ showImages: false, showLabels: false });
  });
});

describe('drawWheelFace', () => {
  it('à 12 parts : 12 séparations, 12 portraits et 12 libellés', () => {
    const ctx = fakeCtx();
    const layout = drawWheelFace(ctx, parts(12), { image: loaded });
    expect(layout.showImages).toBe(true);
    expect(ctx.calls.lineTo).toBe(12);
    expect(ctx.calls.drawImage).toBe(12);
    expect(ctx.calls.strokeText).toBe(12);
  });

  it('à 48 parts : encore des libellés ; à 49, plus aucun', () => {
    const a = fakeCtx();
    drawWheelFace(a, parts(48), { image: loaded });
    expect(a.calls.strokeText).toBe(48);
    const b = fakeCtx();
    drawWheelFace(b, parts(49), { image: loaded });
    expect(b.calls.strokeText).toBe(0);
    expect(b.calls.drawImage).toBe(49);
  });

  it('à 81 parts : ni portrait ni libellé, mais des séparations ; à 121, plus de séparations', () => {
    const a = fakeCtx();
    drawWheelFace(a, parts(81), { image: loaded });
    expect(a.calls.drawImage).toBe(0);
    expect(a.calls.strokeText).toBe(0);
    expect(a.calls.lineTo).toBe(81);
    const b = fakeCtx();
    drawWheelFace(b, parts(121), { image: loaded });
    expect(b.calls.lineTo).toBe(0);
  });

  it('une image pas encore chargée laisse l’initiale', () => {
    const ctx = fakeCtx();
    drawWheelFace(ctx, [{ label: 'kaelith', image: '/a.webp' }, { label: 'Vorgan', image: '/b.webp' }], { image: () => null });
    expect(ctx.calls.drawImage).toBe(0);
    expect(ctx.calls.fillText).toEqual(expect.arrayContaining(['K', 'V']));
  });

  it('la part en valeur passe en or (dégradé), avec le texte foncé', () => {
    const ctx = fakeCtx();
    drawWheelFace(ctx, parts(4, false), { highlight: 2 });
    const sliceFills = ctx.calls.fills.slice(0, 4);
    expect(sliceFills[0]).toBe(FACE_COLORS.wine);
    expect(typeof sliceFills[2]).toBe('object');
  });

  it('sans part, dessine au moins le moyeu', () => {
    const ctx = fakeCtx();
    expect(() => drawWheelFace(ctx, [])).not.toThrow();
    expect(ctx.calls.fills).toContain(FACE_COLORS.hub);
    expect(ctx.calls.fills).toContain(FACE_COLORS.stone, 'une face de pierre, pas un trou noir');
  });
});

describe('sliceColor : deux voisines n’ont jamais la même couleur', () => {
  it('pour n de 2 à 200, y compris la dernière et la première', () => {
    for (let n = 2; n <= 200; n++) {
      for (let i = 0; i < n; i++) {
        expect(sliceColor(i, n)).not.toBe(sliceColor((i + 1) % n, n));
      }
    }
  });

  it('la dernière est bronze si n est impair', () => {
    expect(sliceColor(4, 5)).toBe(FACE_COLORS.bronze);
    expect(sliceColor(5, 6)).toBe(FACE_COLORS.stone);
  });
});

describe('fitLabel et faceKey', () => {
  it('tronque avec « … »', () => {
    const ctx = fakeCtx();
    expect(fitLabel(ctx, 'Court', 200)).toBe('Court');
    const t = fitLabel(ctx, 'Un pseudo beaucoup trop long', 200);
    expect(t.endsWith('…')).toBe(true);
    expect(t.length * 20).toBeLessThanOrEqual(200);
  });

  it('change avec les libellés, les images et la part en valeur', () => {
    const a = faceKey(parts(3), -1);
    expect(faceKey(parts(3), -1)).toBe(a);
    expect(faceKey(parts(3), 1)).not.toBe(a);
    expect(faceKey(parts(3, false), -1)).not.toBe(a);
    expect(faceKey(parts(3), -1, '2')).not.toBe(a);
  });
});
