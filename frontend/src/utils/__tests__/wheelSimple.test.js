import { describe, expect, it } from 'vitest';
import { CLASS_KEYS } from '@/utils/classes';
import { WHEEL_CLASSES, classStatus, classTitle, sanitizeClassSave } from '@/utils/wheelClasses';
import { MAX_COUNT, clampBound, numberStatus, numbersIn, rangeError, rangeHelp } from '@/utils/wheelNumbers';

describe('wheelClasses', () => {
  it('a les 20 classes dans l’ordre du jeu, chacune avec son rôle', () => {
    expect(WHEEL_CLASSES).toHaveLength(CLASS_KEYS.length);
    expect(WHEEL_CLASSES[0].key).toBe('feca');
    expect(WHEEL_CLASSES.at(-1).key).toBe('bellaphone');
    const ids = WHEEL_CLASSES.map((c) => c.breedId);
    expect([...ids].sort((a, b) => a - b)).toEqual(ids);
    expect(WHEEL_CLASSES.every((c) => c.role)).toBe(true);
    expect(classTitle(WHEEL_CLASSES.find((c) => c.key === 'cra'))).toBe('Crâ · Distance');
  });

  it('nettoie la sauvegarde : classes connues, sans doublon', () => {
    expect(sanitizeClassSave({ off: ['iop', 'inconnue', 'iop', 3, 'sram'] })).toEqual({ off: ['iop', 'sram'] });
    expect(sanitizeClassSave({ off: 'iop' })).toEqual({ off: [] });
    expect(sanitizeClassSave(null)).toEqual({ off: [] });
  });

  it('annonce l’état et le résultat', () => {
    expect(classStatus({ count: 1, spinning: false, result: null })).toBe('Garde au moins 2 classes.');
    expect(classStatus({ count: 18, spinning: false, result: null })).toBe('18 classes sur la roue');
    expect(classStatus({ count: 18, spinning: true, result: null })).toBe('La roue tourne…');
    expect(classStatus({ count: 18, spinning: false, result: { label: 'Iop' } })).toBe('Classe tirée : Iop');
  });
});

describe('wheelNumbers', () => {
  it('borne la saisie aux entiers de 0 à 9999', () => {
    expect(clampBound('12', 6)).toBe(12);
    expect(clampBound('-4', 6)).toBe(0);
    expect(clampBound('12000', 6)).toBe(9999);
    expect(clampBound('7.6', 6)).toBe(8);
    expect(clampBound('', 6)).toBe(6);
    expect(clampBound('abc', 6)).toBe(6);
  });

  it('valide la plage : « À » plus grand que « De », 200 nombres au plus', () => {
    expect(rangeError(6, 30)).toBe('');
    expect(rangeError(5, 5)).toBe('La borne « À » doit être plus grande que « De ».');
    expect(rangeError(9, 2)).toBe('La borne « À » doit être plus grande que « De ».');
    expect(rangeError(1, MAX_COUNT)).toBe('');
    expect(rangeError(0, MAX_COUNT)).toBe('La roue prend 200 nombres au plus (ici 201).');
    expect(numbersIn(6, 9)).toEqual([6, 7, 8, 9]);
    expect(numbersIn(9, 6)).toEqual([]);
    expect(numbersIn(0, 300)).toEqual([]);
  });

  it('explique ce qui change au-delà de 48 nombres', () => {
    expect(rangeHelp(48)).toMatch(/même chance/);
    expect(rangeHelp(49)).toMatch(/Sous le pointeur/);
  });

  it('annonce l’état et le résultat', () => {
    expect(numberStatus({ min: 6, max: 30, error: '', spinning: false, result: null })).toBe('De 6 à 30, bornes comprises');
    expect(numberStatus({ min: 6, max: 3, error: 'x', spinning: false, result: null })).toBe('Corrige la plage pour lancer la roue.');
    expect(numberStatus({ min: 6, max: 30, error: '', spinning: false, result: { item: { key: 17 } } })).toBe('Nombre tiré : 17');
  });
});
