import { describe, expect, it } from 'vitest';
import { ATLAS_CLASS_KEYS, CLASS_KEYS, classFigure, classIcon, classKey, classLabel, FALLBACK_FIGURE, hasClassVisuals } from '../classes';

describe('classes', () => {
  it('normalise les noms de classe', () => {
    expect(classKey('Crâ')).toBe('cra');
    expect(classKey(' Xélor ')).toBe('xelor');
    expect(classKey(null)).toBe('');
  });

  it('donne le libellé accentué, ou un repli', () => {
    expect(classLabel('cra')).toBe('Crâ');
    expect(classLabel('FECA')).toBe('Féca');
    expect(classLabel('bellaphone')).toBe('Bellaphone');
    expect(classLabel('')).toBe('Classe inconnue');
  });

  it('a un portrait et une figure officiels pour chacune des 19 premières classes', () => {
    expect(CLASS_KEYS).toHaveLength(20);
    CLASS_KEYS.filter((k) => k !== 'bellaphone').forEach((k) => {
      expect(classIcon(k)).toMatch(/\.avif/);
      expect(classFigure(k)).toMatch(/\.webp/);
      expect(hasClassVisuals(k)).toBe(true);
    });
  });

  it('donne à Bellaphone ses dessins provisoires en contour grisé', () => {
    expect(CLASS_KEYS).toContain('bellaphone');
    expect(classIcon('Bellaphone')).toMatch(/bellaphone\.svg|Bellaphone/);
    expect(classFigure('bellaphone')).toMatch(/perso-bellaphone\.svg|Bellaphone/);
    expect(hasClassVisuals('bellaphone')).toBe(false);
    expect(ATLAS_CLASS_KEYS).not.toContain('bellaphone');
    expect(ATLAS_CLASS_KEYS).toEqual(CLASS_KEYS.slice(0, 19));
  });

  it('retombe sur les visuels génériques pour une classe inconnue', () => {
    expect(classIcon('dragoeuf')).toMatch(/inconnue/);
    expect(classIcon('')).toMatch(/inconnue/);
    expect(classFigure('dragoeuf')).toBeNull();
    expect(hasClassVisuals('dragoeuf')).toBe(false);
    expect(FALLBACK_FIGURE).toMatch(/svg/i);
  });
});
