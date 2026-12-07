import { describe, it, expect } from 'vitest';
import {
  classicRanks,
  seniorityDays,
  seniorityRankIndex,
  tierState,
  formatRequiredDays,
  formatDuration,
  tierStatus,
  pluralRank,
} from '../seniority';

const RANKS = [
  { name: 'Légende', requiredDays: 912, lead: false },
  { name: 'Néophyte', requiredDays: 1, lead: false },
  { name: 'Vieux roi', requiredDays: null, lead: true },
  { name: 'Explorateur', requiredDays: 14, lead: false },
  { name: 'Troubadour', requiredDays: null, lead: false },
  { name: 'Gardien', requiredDays: 122, lead: false },
  { name: 'Vétéran', requiredDays: 365, lead: false },
];

describe('classicRanks', () => {
  it('garde les rangs à seuil, sans les rangs de fonction, triés', () => {
    expect(classicRanks(RANKS).map(r => r.name)).toEqual(['Néophyte', 'Explorateur', 'Gardien', 'Vétéran', 'Légende']);
  });
});

describe('seniorityDays', () => {
  it('compte au moins 1 jour le jour de l’arrivée', () => {
    expect(seniorityDays('2026-12-07', new Date(2026, 11, 7))).toBe(1);
  });
  it('compte les jours calendaires', () => {
    expect(seniorityDays('2026-08-07', new Date(2026, 11, 7))).toBe(122);
  });
  it('renvoie null sans date', () => {
    expect(seniorityDays(null)).toBeNull();
  });
});

describe('seniorityRankIndex', () => {
  const sorted = classicRanks(RANKS);
  it('atteint un palier le jour exact du seuil', () => {
    expect(sorted[seniorityRankIndex(122, sorted)].name).toBe('Gardien');
    expect(sorted[seniorityRankIndex(121, sorted)].name).toBe('Explorateur');
  });
  it('donne le dernier palier au-delà de tous les seuils', () => {
    expect(seniorityRankIndex(5000, sorted)).toBe(sorted.length - 1);
  });
  it('renvoie -1 sans ancienneté', () => {
    expect(seniorityRankIndex(null, sorted)).toBe(-1);
  });
});

describe('tierState', () => {
  it('distingue franchi, actuel et à venir', () => {
    expect([0, 1, 2].map(i => tierState(i, 1))).toEqual(['done', 'current', 'upcoming']);
  });
  it('tout est à venir sans personnage', () => {
    expect(tierState(0, -1)).toBe('upcoming');
  });
});

describe('formatRequiredDays', () => {
  it.each([
    [1, '1 jour'],
    [14, '14 jours'],
    [61, '2 mois'],
    [122, '4 mois'],
    [365, '1 an'],
    [547, '18 mois'],
    [730, '2 ans'],
    [912, '2 ans ½'],
  ])('%i jours → %s', (days, text) => {
    expect(formatRequiredDays(days)).toBe(text);
  });
});

describe('formatDuration', () => {
  it.each([
    [1, '1 jour'],
    [43, '43 jours'],
    [183, '6 mois'],
    [228, '7 mois et demi'],
    [365, '1 an'],
    [396, '1 an et 1 mois'],
    [730, '2 ans'],
  ])('%i jours → %s', (days, text) => {
    expect(formatDuration(days)).toBe(text);
  });
});

describe('tierStatus', () => {
  const sorted = classicRanks(RANKS); // Néophyte, Explorateur, Gardien, Vétéran, Légende
  const days = 305; // Gardien depuis 183 jours, Vétéran dans 60 jours
  const current = seniorityRankIndex(days, sorted);
  it('palier franchi', () => {
    expect(tierStatus(0, current, sorted, days)).toBe('Palier franchi');
  });
  it('palier actuel', () => {
    expect(tierStatus(current, current, sorted, days)).toBe('Tu es ici depuis 6 mois');
  });
  it('palier suivant', () => {
    expect(tierStatus(current + 1, current, sorted, days)).toBe('Tu y seras dans 2 mois');
  });
  it('paliers plus lointains', () => {
    expect(tierStatus(current + 2, current, sorted, days)).toBe('Dans 1 an et 8 mois');
  });
  it('sans personnage : la condition', () => {
    expect(tierStatus(2, -1, sorted, null)).toBe('Après 4 mois dans la guilde.');
  });
});

describe('pluralRank', () => {
  it('ajoute un s sauf si déjà au pluriel', () => {
    expect(pluralRank('Gardien')).toBe('Gardiens');
    expect(pluralRank('Héro')).toBe('Héros');
    expect(pluralRank('Héros')).toBe('Héros');
  });
});
