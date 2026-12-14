import { afterEach, describe, expect, it } from 'vitest';
import {
  ATLAS_CLASS_KEYS, BREED_IDS, breedId, CLASS_KEYS, classFigure, classIcon, classKey, classLabel, displaySex,
  FALLBACK_FIGURE, figurePosition, hasClassVisuals,
} from '../classes';
import { setDofusAssetsAvailable } from '../dofusAssets';

afterEach(() => setDofusAssetsAvailable(true));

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

  it('donne le portrait du jeu, homme ou femme, pour les 20 classes', () => {
    expect(CLASS_KEYS).toHaveLength(20);
    expect(Object.keys(BREED_IDS).sort()).toEqual([...CLASS_KEYS].sort());
    expect(breedId('Forgelance')).toBe(20);
    expect(breedId('dragoeuf')).toBeNull();
    CLASS_KEYS.forEach((k) => {
      const id = BREED_IDS[k];
      expect(classIcon(k)).toMatch(new RegExp(`/dofus/images/classes/heads/big/Head_${id * 10}\\.webp\\?v=`));
      expect(classIcon(k, { sex: 1 })).toMatch(new RegExp(`Head_${id * 10 + 1}\\.webp`));
    });
  });

  it('garde les visuels du dépôt en secours, Bellaphone compris', () => {
    setDofusAssetsAvailable(false);
    CLASS_KEYS.forEach((k) => {
      expect(classIcon(k)).toMatch(/\.(avif|webp)/);
      expect(classFigure(k)).toMatch(/\.webp/);
      expect(hasClassVisuals(k)).toBe(true);
    });
    expect(ATLAS_CLASS_KEYS).toEqual(CLASS_KEYS);
  });

  it('choisit le sexe affiché : le choix du membre, sinon un tirage stable par l’id', () => {
    expect(displaySex({ id: 8, sex: 0 })).toBe(0);
    expect(displaySex({ id: 7, sex: 1 })).toBe(1);
    expect(displaySex({ id: 7, sex: null })).toBe(0);
    expect(displaySex({ id: 8 })).toBe(1);
    expect(displaySex({ id: 8 })).toBe(displaySex({ id: 8 }));
    expect(displaySex(null)).toBe(0);
    expect(figurePosition({ id: 3 })).toBe('100% 0');
    expect(figurePosition({ id: 3, sex: 1 })).toBe('0 0');
  });

  it('retombe sur les visuels génériques pour une classe inconnue', () => {
    expect(classIcon('dragoeuf')).toMatch(/inconnue/);
    expect(classIcon('')).toMatch(/inconnue/);
    expect(classFigure('dragoeuf')).toBeNull();
    expect(hasClassVisuals('dragoeuf')).toBe(false);
    expect(FALLBACK_FIGURE).toMatch(/svg/i);
  });
});
