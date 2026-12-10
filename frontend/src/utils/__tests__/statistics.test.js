import { describe, expect, it } from 'vitest';
import {
  classExtremes, classRows, decimal, flowMonths, flowTotals, formatLongDate, medianLabel, niceTicks,
  periodChipLabel, periodRange, rankBreakdown, recruiterRows, signedNet, teamRows,
} from '../statistics';

const RANKS = [
  { id: 3, name: 'Gardien', requiredDays: 122, lead: false },
  { id: 1, name: 'Néophyte', requiredDays: 1, lead: false },
  { id: 2, name: 'Sentinelle', requiredDays: 61, lead: false },
  { id: 9, name: 'Enrôleur', requiredDays: null, lead: false },
  { id: 10, name: 'Conseiller', requiredDays: null, lead: true },
];

describe('periodRange', () => {
  const today = new Date(2026, 11, 10);

  it('ne borne rien depuis toujours', () => {
    expect(periodRange('all', {}, today)).toEqual({ startDate: null, endDate: null });
  });

  it('remonte de N mois pour 12, 6 ou 3 mois', () => {
    expect(periodRange(12, {}, today)).toEqual({ startDate: '2025-12-10', endDate: null });
    expect(periodRange(3, {}, today)).toEqual({ startDate: '2026-09-10', endDate: null });
  });

  it('reprend les dates libres', () => {
    expect(periodRange('custom', { start: '2026-03-01', end: '' }, today)).toEqual({ startDate: '2026-03-01', endDate: null });
  });
});

describe('periodChipLabel', () => {
  it('décrit la période', () => {
    expect(periodChipLabel(6)).toBe('Arrivés : ces 6 derniers mois');
    expect(periodChipLabel('custom', { start: '2026-03-01', end: '2026-09-30' })).toBe('Arrivés : du 1 mars 2026 au 30 sept. 2026');
    expect(periodChipLabel('custom', { start: '2026-03-01' })).toBe('Arrivés : depuis le 1 mars 2026');
    expect(periodChipLabel('all')).toBe('');
  });
});

describe('rankBreakdown', () => {
  it('garde les 8 paliers dans l’ordre des seuils, même à 0, et sépare les rangs de fonction', () => {
    const { tiers, functions } = rankBreakdown(RANKS, { Néophyte: 2, Gardien: 6, Enrôleur: 2 }, 10);

    expect(tiers.map((t) => [t.name, t.count, t.pct])).toEqual([['Néophyte', 2, 20], ['Sentinelle', 0, 0], ['Gardien', 6, 60]]);
    expect(tiers[0].condition).toBe('dès l’arrivée');
    expect(tiers[1].condition).toBe('à partir de 2 mois');
    expect(functions.map((f) => [f.name, f.count])).toEqual([['Enrôleur', 2], ['Conseiller', 0]]);
  });
});

describe('classRows', () => {
  it('liste les 20 classes, regroupe les variantes d’écriture et trie par effectif', () => {
    const rows = classRows({ Iop: 3, iop: 1, Cra: 2, Inconnue: 1 }, 7);

    expect(rows).toHaveLength(21);
    expect(rows[0]).toEqual({ key: 'iop', label: 'Iop', count: 4, pct: 57 });
    expect(rows[1]).toMatchObject({ key: 'cra', label: 'Crâ', count: 2 });
    expect(rows.find((r) => r.key === 'bellaphone')).toMatchObject({ count: 0, pct: 0 });
  });

  it('trouve la classe la plus jouée et la plus rare parmi celles qui ont des membres', () => {
    const { top, rare } = classExtremes(classRows({ Iop: 4, Sram: 1, Cra: 2 }, 7));
    expect(top.key).toBe('iop');
    expect(rare.key).toBe('sram');
    expect(classExtremes(classRows({}, 0))).toEqual({ top: null, rare: null });
  });
});

describe('teamRows', () => {
  it('va de B1 à B8 avec un libellé humain, au-delà si besoin', () => {
    const rows = teamRows({ B1: 5, B3: 2 }, 7);
    expect(rows).toHaveLength(8);
    expect(rows.slice(0, 4).map((r) => r.label)).toEqual(['Seul', 'Duo', 'Trio', 'Team de 4']);
    expect(rows[2]).toMatchObject({ key: 'B3', count: 2, pct: 29 });
    expect(teamRows({ B10: 1 }, 1)).toHaveLength(10);
  });
});

describe('recruiterRows', () => {
  it('garde l’ordre du serveur, partage la position en cas d’égalité et calcule la part', () => {
    const rows = recruiterRows({ Alice: { count: 4, class: 'Cra', id: 1 }, Bob: { count: 4, class: 'Iop', id: 2 }, Zoé: { count: 2, class: 'Sram', id: 3 } });
    expect(rows.map((r) => [r.pseudo, r.position, r.pct])).toEqual([['Alice', 1, 40], ['Bob', 1, 40], ['Zoé', 3, 20]]);
  });
});

describe('flows', () => {
  const flows = {
    months: [
      { month: '2026-10', arrivals: 5, departures: null },
      { month: '2026-11', arrivals: 4, departures: 6 },
      { month: '2026-12', arrivals: 2, departures: 1 },
    ],
    departuresTrackedSince: '2026-11-26',
  };

  it('prépare les mois, avec le solde des seuls mois suivis', () => {
    const months = flowMonths(flows);
    expect(months[0]).toMatchObject({ key: '2026-10', label: 'oct.', title: 'octobre 2026', departures: null, net: null });
    expect(months[1].net).toBe(-2);
    expect(flowTotals(months)).toEqual({ arrivals: 11, departures: 7, tracked: true });
  });

  it('écrit le solde avec un vrai signe moins', () => {
    expect(signedNet(3)).toBe('+3');
    expect(signedNet(-2)).toBe('−2');
    expect(signedNet(0)).toBe('0');
  });
});

describe('niceTicks', () => {
  it('donne des graduations entières et rondes', () => {
    expect(niceTicks(12)).toEqual([0, 5, 10, 15]);
    expect(niceTicks(8)).toEqual([0, 2, 4, 6, 8]);
    expect(niceTicks(1)).toEqual([0, 1]);
    expect(niceTicks(0)).toEqual([0, 1]);
    expect(niceTicks(37)).toEqual([0, 10, 20, 30, 40]);
  });
});

describe('formats', () => {
  it('formate dates, décimales et médiane', () => {
    expect(formatLongDate('2026-11-26')).toBe('26 novembre 2026');
    expect(formatLongDate('2026-03-01')).toBe('1er mars 2026');
    expect(decimal(1.4366)).toBe('1,4');
    expect(medianLabel(null)).toBe('—');
    expect(medianLabel(213)).toBe('7 mois');
  });
});
