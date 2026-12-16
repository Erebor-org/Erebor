import { describe, expect, it } from 'vitest';
import {
  addDays, addMonths, fieldText, monthGrid, outOfRange, parseWall, todayParis, wallValue, dayLabel,
} from '../calendar';

// Le calendrier des champs de date : des heures « murales » de Paris, sans fuseau.
describe('le calendrier', () => {
  it('lit les valeurs des anciens champs natifs et refuse les dates impossibles', () => {
    expect(parseWall('2026-12-20T21:30')).toEqual({ y: 2026, m: 12, d: 20, h: 21, mi: 30 });
    expect(parseWall('2026-12-20')).toEqual({ y: 2026, m: 12, d: 20, h: null, mi: null });
    expect(parseWall('2026-02-30')).toBeNull();
    expect(parseWall('')).toBeNull();
    expect(parseWall(null)).toBeNull();
  });

  it('écrit la valeur renvoyée au même format', () => {
    expect(wallValue({ y: 2027, m: 2, d: 2 }, { h: 9, mi: 5 })).toBe('2027-02-02T09:05');
    expect(wallValue({ y: 2027, m: 2, d: 2 })).toBe('2027-02-02');
  });

  it('compte les jours et les mois, y compris au changement d’heure et en fin de mois', () => {
    expect(addDays({ y: 2026, m: 3, d: 28 }, 2)).toEqual({ y: 2026, m: 3, d: 30 });
    expect(addDays({ y: 2026, m: 12, d: 31 }, 1)).toEqual({ y: 2027, m: 1, d: 1 });
    expect(addMonths({ y: 2026, m: 1, d: 31 }, 1)).toEqual({ y: 2026, m: 2, d: 28 });
    expect(addMonths({ y: 2026, m: 1, d: 15 }, -1)).toEqual({ y: 2025, m: 12, d: 15 });
  });

  it('affiche six semaines, du lundi au dimanche', () => {
    const grid = monthGrid(2026, 12);
    expect(grid).toHaveLength(42);
    expect(grid[0]).toMatchObject({ y: 2026, m: 11, d: 30, inMonth: false }); // le 1er décembre 2026 est un mardi
    expect(grid[1]).toMatchObject({ d: 1, inMonth: true });
  });

  it('respecte les bornes min et max, l’heure ignorée', () => {
    expect(outOfRange({ y: 2026, m: 12, d: 19 }, '2026-12-20T21:00', '')).toBe(true);
    expect(outOfRange({ y: 2026, m: 12, d: 20 }, '2026-12-20T21:00', '2026-12-20')).toBe(false);
    expect(outOfRange({ y: 2026, m: 12, d: 21 }, '', '2026-12-20')).toBe(true);
  });

  it('parle français', () => {
    expect(fieldText('2026-12-20T21:00')).toBe('dim. 20 déc. 2026 · 21 h');
    expect(fieldText('2026-12-20T21:30')).toBe('dim. 20 déc. 2026 · 21 h 30');
    expect(fieldText('2026-12-19')).toBe('sam. 19 déc. 2026');
    expect(dayLabel({ y: 2026, m: 12, d: 20 })).toBe('dimanche 20 décembre 2026');
  });

  it('prend le jour de Paris, pas celui du navigateur', () => {
    // 23 h 30 à Londres le 31 décembre : déjà le 1er janvier à Paris.
    expect(todayParis(new Date('2026-12-31T23:30:00Z'))).toEqual({ y: 2027, m: 1, d: 1 });
  });
});
