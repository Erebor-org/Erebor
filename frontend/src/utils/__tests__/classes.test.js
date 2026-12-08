import { describe, expect, it } from 'vitest';
import { CLASS_KEYS, classFigure, classIcon, classKey, classLabel, FALLBACK_FIGURE, hasClassVisuals } from '../classes';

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

  it('a un portrait et une figure pour chacune des 19 classes', () => {
    expect(CLASS_KEYS).toHaveLength(19);
    CLASS_KEYS.forEach((k) => {
      expect(classIcon(k)).not.toMatch(/inconnue/);
      expect(classFigure(k)).toBeTruthy();
      expect(hasClassVisuals(k)).toBe(true);
    });
  });

  it('retombe sur les visuels génériques pour une classe sans visuel', () => {
    expect(classIcon('bellaphone')).toMatch(/inconnue/);
    expect(classFigure('bellaphone')).toBeNull();
    expect(hasClassVisuals('bellaphone')).toBe(false);
    expect(FALLBACK_FIGURE).toMatch(/svg/i);
  });
});
