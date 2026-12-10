import { describe, expect, it } from 'vitest';
import {
  dayMonth, departureHeadline, departureSplit, heat, isEarly, monthYear, ordinal, podium, rateParts,
  rateTip, shortBucketLabel, weekCompare, weekTitle, weekday,
} from '../recruitment';

const BUCKETS = [
  { label: "Moins d'1 semaine", from: 0, to: 7, count: 3 },
  { label: '1 à 2 semaines', from: 8, to: 14, count: 4 },
  { label: '2 semaines à 1 mois', from: 15, to: 30, count: 5 },
  { label: '1 à 2 mois', from: 31, to: 60, count: 6 },
  { label: '2 à 4 mois', from: 61, to: 121, count: 4 },
  { label: '4 mois à 1 an', from: 122, to: 364, count: 3 },
  { label: "Plus d'1 an", from: 365, to: null, count: 1 },
];

describe('dates', () => {
  it('écrit la semaine, le jour et le mois', () => {
    expect(weekTitle({ week: '2026-W50', start: '2026-12-07', end: '2026-12-13' })).toBe('Semaine 50 · du 7 au 13 déc.');
    expect(weekTitle({ week: '2026-W53', start: '2026-12-28', end: '2027-01-03' })).toBe('Semaine 53 · du 28 déc. au 3 janv.');
    expect(weekday('2026-12-08')).toBe('mar. 8 déc.');
    expect(dayMonth('2026-12-07')).toBe('7 déc.');
    expect(monthYear('2026-11')).toBe('Nov. 2026');
  });
});

describe('weekCompare', () => {
  const week = { deltaPrevious: 2, average8: 2.6, deltaAverage8Percent: 54 };
  it('compare à la semaine d’avant et à la moyenne des 8 dernières', () => {
    expect(weekCompare(week)).toEqual(['+2 par rapport à la semaine d’avant', '+54 % par rapport à la moyenne des 8 dernières semaines']);
    expect(weekCompare({ ...week, deltaPrevious: -1, deltaAverage8Percent: null })[1]).toBe('aucune recrue les 8 semaines d’avant');
  });
  it('donne sa propre moyenne en périmètre restreint', () => {
    expect(weekCompare({ deltaPrevious: -1, average8: 0.75 }, true)).toEqual(['−1 par rapport à la semaine d’avant', 'ta moyenne : 0,8 par semaine']);
  });
});

describe('podium', () => {
  it('range 2e, 1er, 3e et garde le reste pour la liste', () => {
    const e = (pseudo, position) => ({ pseudo, position });
    const { steps, rest } = podium([e('A', 1), e('B', 2), e('C', 3), e('D', 4)]);
    expect(steps.map((s) => [s.pseudo, s.medal, s.height])).toEqual([['B', 'silver', 'mid'], ['A', 'gold', 'tall'], ['C', 'bronze', 'low']]);
    expect(rest.map((r) => r.pseudo)).toEqual(['D']);
    expect(podium([e('A', 1)]).steps).toHaveLength(1);
    expect(ordinal(1)).toBe('1er');
    expect(ordinal(4)).toBe('4e');
  });
});

describe('taux', () => {
  it('donne le pourcentage et le ratio, ou rien si c’est trop tôt', () => {
    expect(rateParts({ rate: 94, retained: 29, n: 31 })).toEqual({ rate: 94, pct: '94 %', ratio: '29 / 31' });
    expect(rateParts({ rate: null, retained: 0, n: 0 })).toBeNull();
    expect(rateTip({ rate: 86, retained: 18, n: 21 }, 61).lines[0]).toBe('18 sont restées sur 21');
    expect(rateTip({ n: 0 }, 122).lines[0]).toMatch(/^Trop tôt/);
  });
  it('dose la carte de chaleur et passe à l’encre sombre sur les cases claires', () => {
    expect(heat(0)).toEqual({ mix: 12, ink: false });
    expect(heat(49)).toEqual({ mix: 46, ink: false });
    expect(heat(50)).toEqual({ mix: 81, ink: true });
    expect(heat(100)).toEqual({ mix: 100, ink: true });
  });
});

describe('départs', () => {
  it('sépare les départs avant et après 2 mois', () => {
    expect(departureSplit(BUCKETS)).toEqual({ early: 18, late: 8 });
    expect(BUCKETS.map(isEarly)).toEqual([true, true, true, true, false, false, false]);
    expect(shortBucketLabel('2 semaines à 1 mois')).toBe('2 sem. à 1 mois');
    expect(departureHeadline(26, 12)).toBe('26 départs sur 12 mois');
    expect(departureHeadline(1, 0)).toBe('1 départ depuis le début du suivi');
  });
});
