import { describe, expect, it } from 'vitest';
import { buildMember, DEFAULT_FILTERS, filterChips, filterMembers, isFunctionRank, matchesQuery, normalize, pseudoOwner, pseudoTakenText, rankHierarchy, sortMembers } from '../registre';

const TIERS = [
  { id: 1, name: 'Néophyte', requiredDays: 0 },
  { id: 2, name: 'Explorateur', requiredDays: 14 },
  { id: 3, name: 'Gardien', requiredDays: 120 },
];
const TODAY = new Date(2026, 11, 8);
const char = (over = {}) => ({
  id: 1, pseudo: 'Alpha', class: 'Crâ', createdAt: '2026-01-01', isArchived: false,
  rank: { name: 'Gardien', requiredDays: 120, lead: false }, recruiter: { pseudo: 'Rex' }, mules: [], ...over,
});
const build = (over, counts) => buildMember(char(over), TIERS, counts, TODAY);
const f = (over = {}) => ({ ...DEFAULT_FILTERS, ...over });

describe('normalize et isFunctionRank', () => {
  it('compare sans accents ni casse', () => {
    expect(normalize('  ÉLÉONORE ')).toBe('eleonore');
    expect(normalize(null)).toBe('');
  });
  it('reconnaît les rangs de fonction', () => {
    expect(isFunctionRank({ lead: true, requiredDays: 10 })).toBe(true);
    expect(isFunctionRank({ lead: false, requiredDays: null })).toBe(true);
    expect(isFunctionRank({ lead: false, requiredDays: 14 })).toBe(false);
    expect(isFunctionRank(null)).toBe(false);
  });
});

describe('buildMember', () => {
  it('calcule le palier, la classe et les mules actives', () => {
    const m = build({ mules: [{ id: 9, pseudo: 'Mulet', class: 'Iop', isArchived: false }, { id: 10, pseudo: 'Vieux', class: 'Iop', isArchived: true }] });
    expect(m.tierName).toBe('Gardien');
    expect(m.classKey).toBe('cra');
    expect(m.classLabel).toBe('Crâ');
    expect(m.title).toBeNull();
    expect(m.mules).toHaveLength(2);
    expect(m.activeMules.map((x) => x.pseudo)).toEqual(['Mulet']);
  });
  it('garde un titre pour un rang de fonction', () => {
    expect(build({ rank: { name: 'Enrôleur', requiredDays: null } }).title).toBe('Enrôleur');
  });
  it('laisse les compteurs à null sans droit, à 0 sans entrée', () => {
    expect(build().warnings).toBeNull();
    expect(build({}, { warnings: {}, ghosts: { 1: 3 } })).toMatchObject({ warnings: 0, ghosts: 3 });
  });
});

describe('filtres', () => {
  const a = build({ id: 1, pseudo: 'Alpha', mules: [{ id: 5, pseudo: 'Zéphyr', class: 'iop' }] }, { warnings: { 1: 2 }, ghosts: {} });
  const b = build({ id: 2, pseudo: 'Bêta', class: 'Iop', createdAt: '2026-11-30', recruiter: { pseudo: 'Léa' } }, { warnings: {}, ghosts: { 2: 1 } });
  const all = [a, b];

  it('cherche dans le pseudo, les mules, le recruteur et le rang', () => {
    expect(matchesQuery(a, 'zephyr')).toBe(true);
    expect(matchesQuery(a, 'zephyr', { withMules: false })).toBe(false);
    expect(matchesQuery(b, 'lea')).toBe(true);
    expect(matchesQuery(b, 'gardien')).toBe(true);
  });
  it('filtre par classe, palier, recruteur et dates', () => {
    expect(filterMembers(all, f({ cls: 'iop' }))).toEqual([b]);
    expect(filterMembers(all, f({ tier: 'Explorateur' }))).toEqual([]);
    expect(filterMembers(all, f({ recruiter: 'Léa' }))).toEqual([b]);
    expect(filterMembers(all, f({ from: '2026-11-30' }))).toEqual([b]);
    expect(filterMembers(all, f({ to: '2026-01-01' }))).toEqual([a]);
  });
  it('filtre par mules, avertissements et signalements', () => {
    expect(filterMembers(all, f({ withMules: true }))).toEqual([a]);
    expect(filterMembers(all, f({ mulesMin: 1 }))).toEqual([a]);
    expect(filterMembers(all, f({ warned: true }))).toEqual([a]);
    expect(filterMembers(all, f({ warnMin: 1, warnMax: 1 }))).toEqual([]);
    expect(filterMembers(all, f({ ghosted: true }))).toEqual([b]);
  });
  it('ignore les filtres de compteurs quand le compteur est masqué', () => {
    const hidden = build({ id: 3 });
    expect(filterMembers([hidden], f({ warned: true, ghosted: true }))).toEqual([hidden]);
  });
});

describe('sortMembers', () => {
  const m = (id, pseudo, createdAt, rank, mules = 0) => ({ id, pseudo, createdAt, rank: { name: rank }, activeMules: Array(mules).fill({}), recruiter: null });
  const list = [m(1, 'Carl', '2025-01-01', 'B', 2), m(2, 'alice', '2026-01-01', 'A'), m(3, 'Bob', '2025-01-01', 'A', 1)];
  it('trie par ancienneté avec départage par pseudo', () => {
    expect(sortMembers(list, 'old').map((x) => x.id)).toEqual([3, 1, 2]);
    expect(sortMembers(list, 'new').map((x) => x.id)).toEqual([2, 3, 1]);
  });
  it('trie par pseudo, mules et rang, et inverse', () => {
    expect(sortMembers(list, 'az').map((x) => x.id)).toEqual([2, 3, 1]);
    expect(sortMembers(list, 'mules').map((x) => x.id)).toEqual([1, 3, 2]);
    expect(sortMembers(list, 'rank', false, ['A', 'B']).map((x) => x.id)).toEqual([3, 2, 1], 'dans un rang, les plus anciens d’abord');
    expect(sortMembers(list, 'az', true).map((x) => x.id)).toEqual([1, 3, 2]);
  });
  it('ne modifie pas la liste reçue', () => {
    const copy = list.slice();
    sortMembers(list, 'az');
    expect(list).toEqual(copy);
  });
});

describe('rankHierarchy', () => {
  it('met la direction, Enrôleur et Troubadour en tête, puis l’ancienneté de Légende à Néophyte', () => {
    const ranks = [
      { name: 'Néophyte', requiredDays: 1 }, { name: 'Troubadour', requiredDays: null }, { name: 'Légende', requiredDays: 884 },
      { name: 'Enroleur', requiredDays: null, recruiter: true }, { name: 'Gardien', requiredDays: 122 },
      { name: 'Conseiller', requiredDays: null, lead: true }, { name: 'Vieux roi', requiredDays: null, lead: true },
      { name: 'Héro', requiredDays: 730 }, { name: 'Main du roi', requiredDays: null, lead: true },
    ];
    expect(rankHierarchy(ranks)).toEqual(['Vieux roi', 'Main du roi', 'Conseiller', 'Enroleur', 'Troubadour', 'Légende', 'Héro', 'Gardien', 'Néophyte']);
  });
  it('trie par défaut sur le rang', () => {
    expect(DEFAULT_FILTERS.sort).toBe('rank');
  });
});

describe('filterChips', () => {
  it('décrit chaque filtre actif avec les clés à effacer', () => {
    const chips = filterChips(f({ q: 'al', cls: 'cra', from: '2026-01-02', to: '2026-03-04', mulesMin: 1, reverse: true }));
    expect(chips).toEqual([
      { keys: ['q'], label: '« al »' },
      { keys: ['cls'], label: 'Classe : Crâ' },
      { keys: ['from', 'to'], label: 'Arrivée du 02/01/2026 au 04/03/2026' },
      { keys: ['mulesMin', 'mulesMax'], label: 'Mules ≥ 1' },
      { keys: ['reverse'], label: 'Ordre inversé' },
    ]);
  });
  it('ne renvoie rien sans filtre', () => {
    expect(filterChips(DEFAULT_FILTERS)).toEqual([]);
  });
});

describe('pseudoOwner', () => {
  const members = [
    { id: 1, pseudo: 'Ismi', isArchived: false, mules: [{ id: 10, pseudo: 'Mulette' }] },
    { id: 2, pseudo: 'Ancien', isArchived: true, mules: [] },
  ];
  it('trouve un personnage ou une mule, sans casse ni espaces', () => {
    expect(pseudoOwner('  ismi ', members)).toMatchObject({ kind: 'character', member: { id: 1 } });
    expect(pseudoOwner('MULETTE', members)).toMatchObject({ kind: 'mule', member: { id: 1 }, mule: { id: 10 } });
    expect(pseudoOwner('Personne', members)).toBeNull();
    expect(pseudoOwner('', members)).toBeNull();
  });
  it('ignore la ligne que l’on renomme', () => {
    expect(pseudoOwner('Ismi', members, { character: 1 })).toBeNull();
    expect(pseudoOwner('Mulette', members, { mule: 10 })).toBeNull();
  });
  it('donne une phrase lisible', () => {
    expect(pseudoTakenText(pseudoOwner('ancien', members))).toBe('Ancien a déjà été membre et a été archivé.');
    expect(pseudoTakenText(pseudoOwner('mulette', members))).toContain('mule de Ismi');
    expect(pseudoTakenText(null)).toBe('');
  });
});
