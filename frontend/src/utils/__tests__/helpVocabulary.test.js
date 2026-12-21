import { describe, it, expect } from 'vitest';
import {
  journeySteps,
  missingRequired,
  matchesDungeonFilters,
  mergeSlots,
  AVAILABILITY_PRESETS,
  parseLevel,
  isDofusbookUrl,
  dungeonStatusMap,
  DUNGEON_STATES,
  labelOf,
  TAGS,
} from '../helpVocabulary';

const ONBOARDING = {
  steps: { characters: '2026-12-11T10:00:00+00:00', jobs: null, contact: null, dungeons: null, interests: null, help: null },
  required: ['characters', 'jobs', 'contact'],
};

describe('journeySteps', () => {
  it('suit l\'ordre du parcours et marque les étapes obligatoires et faites', () => {
    const steps = journeySteps(ONBOARDING);
    expect(steps.map((s) => s.key)).toEqual(['characters', 'jobs', 'contact', 'dungeons', 'interests', 'help']);
    expect(steps[0]).toMatchObject({ required: true, done: true });
    expect(steps[3]).toMatchObject({ required: false, done: false });
  });

  it('n\'affiche que les étapes données par le serveur (compte sans personnage)', () => {
    const steps = journeySteps({ steps: { contact: null, interests: null, help: null }, required: ['contact'] });
    expect(steps.map((s) => s.key)).toEqual(['contact', 'interests', 'help']);
  });

  it('liste les étapes obligatoires restantes', () => {
    expect(missingRequired(ONBOARDING).map((s) => s.key)).toEqual(['jobs', 'contact']);
  });
});

describe('matchesDungeonFilters', () => {
  const dungeon = { name: 'Laboratoire de Nileza', level: 200, area: { id: 7, name: 'Île de Frigost' }, boss: { name: 'Nileza' } };

  it('filtre par tranche de niveau', () => {
    expect(matchesDungeonFilters(dungeon, { band: '191-200' })).toBe(true);
    expect(matchesDungeonFilters(dungeon, { band: '151-190' })).toBe(false);
    expect(matchesDungeonFilters(dungeon, { band: 'all' })).toBe(true);
  });

  it('filtre par zone', () => {
    expect(matchesDungeonFilters(dungeon, { areaId: '7' })).toBe(true);
    expect(matchesDungeonFilters(dungeon, { areaId: 8 })).toBe(false);
  });

  it('cherche dans le nom, la zone et le boss, sans tenir compte des accents', () => {
    expect(matchesDungeonFilters(dungeon, { query: 'nileza' })).toBe(true);
    expect(matchesDungeonFilters(dungeon, { query: 'ile de frigost' })).toBe(true);
    expect(matchesDungeonFilters(dungeon, { query: 'Merkator' })).toBe(false);
  });
});

describe('mergeSlots', () => {
  it('ajoute un préréglage sans doublon, dans l\'ordre jour puis moment', () => {
    const merged = mergeSlots([{ day: 1, slot: 'SOIR' }, { day: 6, slot: 'NUIT' }], AVAILABILITY_PRESETS.weekdayEvenings);
    expect(merged).toHaveLength(6);
    expect(merged[0]).toEqual({ day: 0, slot: 'SOIR' });
    expect(merged.at(-1)).toEqual({ day: 6, slot: 'NUIT' });
  });
});

describe('saisies', () => {
  it('accepte un niveau entier de 1 à 200', () => {
    expect(parseLevel('200')).toBe(200);
    expect(parseLevel(' 87 ')).toBe(87);
    expect(parseLevel('0')).toBeNull();
    expect(parseLevel('201')).toBeNull();
    expect(parseLevel('12.5')).toBeNull();
    expect(parseLevel('')).toBeNull();
  });

  it('accepte un lien Dofusbook ou rien', () => {
    expect(isDofusbookUrl('')).toBe(true);
    expect(isDofusbookUrl('https://www.dofusbook.net/fr/equipement/123')).toBe(true);
    expect(isDofusbookUrl('https://exemple.fr')).toBe(false);
    expect(isDofusbookUrl('https://d-bk.net/fr/d/1AsiT')).toBe(true);
    expect(isDofusbookUrl('http://www.dofusbook.net/fr/equipement/123')).toBe(false);
  });
});

describe('dungeonStatusMap', () => {
  it('aplatit les donjons par état', () => {
    const map = dungeonStatusMap({ PARTANT: [{ id: 1, withExpedition: true }], CARRY: [], CHERCHE: [{ id: 2 }] });
    expect(map.get(1)).toEqual({ status: 'PARTANT', withExpedition: true });
    expect(map.get(2)).toEqual({ status: 'CHERCHE', withExpedition: false });
    expect(map.has(3)).toBe(false);
  });

  it('garde les trois états, avec une icône différente pour chacun', () => {
    expect(DUNGEON_STATES.map((s) => s.code)).toEqual(['PARTANT', 'CARRY', 'CHERCHE']);
    expect(new Set(DUNGEON_STATES.map((s) => s.icon)).size).toBe(3);
  });
});

describe('labelOf', () => {
  it('donne le libellé, ou le code inconnu tel quel', () => {
    expect(labelOf(TAGS.GROUP_ROLE, 'RETRAIT')).toBe('Retrait et entrave');
    expect(labelOf(TAGS.GROUP_ROLE, 'X')).toBe('X');
  });
});
