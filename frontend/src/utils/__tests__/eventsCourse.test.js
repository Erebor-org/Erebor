import { describe, expect, it } from 'vitest';
import {
  aidState, aids, cellAids, cellText, cellTone, chrono, feedNote, feedText, liveRows, move, myState, parseCoords,
  peopleText, serverOffset, stationRows, stepDraft, stepMissing, stepsPayload, suggestPassword, trail, watchList,
} from '../eventsCourse';
import { manageTabs } from '../eventsManage';

// La course d'orientation (lot 12.2, spec 12.2 § 8) : décomptes des aides, états de « Ma course »,
// tri du classement en direct, liste de « Ma station », couleurs du tableau de la régie.
const T0 = Date.parse('2026-12-20T20:00:00Z');
const at = (min, sec = 0) => new Date(T0 + min * 60000 + sec * 1000).toISOString();
const now = (min, sec = 0) => T0 + min * 60000 + sec * 1000;

describe('le temps', () => {
  it('écrit un chrono en minutes, puis en heures', () => {
    expect(chrono(0)).toBe('00:00');
    expect(chrono(372000)).toBe('06:12');
    expect(chrono(4388000)).toBe('1:13:08');
    expect(chrono(-5000)).toBe('00:00');
  });

  it('mesure le décalage avec l’horloge du serveur', () => {
    expect(serverOffset(at(0), T0 - 3000)).toBe(3000);
    expect(serverOffset(null, T0)).toBe(0);
  });
});

describe('les aides de l’étape en cours', () => {
  const current = { hasBackup: true, backupAt: at(10), backupSeenAt: null, backup: null, hasZone: true, zoneAt: null, zoneSeenAt: null, zone: null };

  it('décompte le secours jusqu’à son heure, puis le rend disponible', () => {
    expect(aids(current, now(6, 12)).backup).toEqual({ state: 'WAIT', remaining: 228000 });
    expect(aids(current, now(10)).backup.state).toBe('READY');
  });

  it('garde la zone fermée tant que le secours n’est pas vu', () => {
    expect(aids(current, now(30)).zone.state).toBe('LOCKED');
  });

  it('décompte la zone après le secours vu, puis montre son texte', () => {
    const seen = { ...current, backupSeenAt: at(11), backup: 'Du carton et de la pâte', zoneAt: at(16) };
    expect(aids(seen, now(12)).backup).toEqual({ state: 'SEEN', remaining: 0, text: 'Du carton et de la pâte' });
    expect(aids(seen, now(12)).zone).toEqual({ state: 'WAIT', remaining: 240000 });
    expect(aids({ ...seen, zoneSeenAt: at(17), zone: 'Île de Kartonpath' }, now(18)).zone.text).toBe('Île de Kartonpath');
  });

  it('dit quand une étape n’a pas d’aide', () => {
    expect(aidState({ has: false }, now(0)).state).toBe('NONE');
    expect(aids({ ...current, hasBackup: false, hasZone: true, zoneAt: at(5) }, now(6)).zone.state).toBe('READY');
    expect(aids(null, now(0)).backup.state).toBe('NONE');
  });
});

describe('les états de « Ma course »', () => {
  const mine = (runner, current = null) => ({ runner, current, passed: [], stepCount: 3, startedAt: at(0) });

  it('court, arrive, abandonne ou finit sans arriver', () => {
    expect(myState(mine({ state: 'RUNNING' }, { index: 2 }))).toBe('RUNNING');
    expect(myState(mine({ state: 'FINISHED' }))).toBe('FINISHED');
    expect(myState(mine({ state: 'ABANDONED' }, { index: 2 }))).toBe('ABANDONED');
    expect(myState(mine({ state: 'RUNNING' }))).toBe('OVER');
    expect(myState(null)).toBeNull();
  });

  it('dessine la frise : passées avec leur heure, en cours, à venir sans nom si l’ordre est secret', () => {
    const m = {
      ...mine({ state: 'RUNNING' }, { index: 2, characterName: 'Fasciolose' }),
      passed: [{ index: 1, characterName: 'Lord-Julietta', validatedAt: at(8, 51), backup: true, zone: false }],
    };
    expect(trail(m)).toEqual([
      { index: 1, name: 'Lord-Julietta', state: 'PASSED', last: false, time: '08:51', aid: 'secours' },
      { index: 2, name: 'Fasciolose', state: 'CURRENT', last: false, time: '', aid: '' },
      { index: 3, name: '', state: 'NEXT', last: true, time: '', aid: '' },
    ]);
    expect(trail(m, ['A', 'B', 'Graveyard'], true)[2].name).toBe('Graveyard');
  });
});

describe('le classement en direct', () => {
  const rows = [
    { id: 3, name: 'Équipe 3', members: [], place: 2, validated: 2, chrono: null, abandoned: false },
    { id: 5, name: 'Équipe 5', members: [], place: 1, validated: 3, chrono: 2164, abandoned: false },
    { id: 7, name: 'Équipe 7', members: [], place: 3, validated: 1, chrono: null, abandoned: true },
  ];

  it('trie par place, repère ma ligne et dessine la barre d’étapes', () => {
    const out = liveRows(rows, 3, 3);
    expect(out.map((r) => r.id)).toEqual([5, 3, 7]);
    expect(out[0]).toMatchObject({ time: '36:04', label: 'arrivée', bar: ['done', 'done', 'done'], mine: false });
    expect(out[1]).toMatchObject({ label: 'étape 2 passée', bar: ['done', 'done', 'todo'], mine: true });
    expect(out[2].label).toBe('abandon');
    expect(liveRows([{ ...rows[0], validated: 0 }], 3)[0].label).toBe('au départ');
  });

  it('écrit les membres d’une équipe', () => {
    expect(peopleText([{ pseudo: 'RaifQa' }, { pseudo: 'Cheaker-Mautin' }])).toBe('RaifQa et Cheaker-Mautin');
    expect(peopleText([{ pseudo: 'A' }, { pseudo: 'B' }, { pseudo: 'C' }])).toBe('A, B et C');
  });
});

describe('« Ma station »', () => {
  const step = {
    runners: [
      { runnerId: 1, name: 'Équipe 1', state: 'NOT_YET' },
      { runnerId: 2, name: 'Équipe 2', state: 'PASSED', validatedAt: at(37, 20), method: 'CODE' },
      { runnerId: 3, name: 'Équipe 3', state: 'HERE', since: at(32, 28) },
      { runnerId: 5, name: 'Équipe 5', state: 'PASSED', validatedAt: at(25, 2), method: 'HOLDER' },
      { runnerId: 6, name: 'Équipe 6', state: 'ABANDONED' },
      { runnerId: 7, name: 'Équipe 7', state: 'HERE', since: at(31, 2) },
    ],
  };

  it('met d’abord ceux qui me cherchent (le plus ancien en tête), puis les autres, puis les passés', () => {
    const out = stationRows(step, at(0), now(38, 40));
    expect(out.map((r) => r.runnerId)).toEqual([7, 3, 1, 2, 5, 6]);
    expect(out[0]).toMatchObject({ canValidate: true, text: 'te cherche depuis 07:38' });
    expect(out[2]).toMatchObject({ canValidate: false, text: 'pas encore à ton étape' });
    expect(out[3].text).toBe('validée à 37:20 · mot de passe');
    expect(out[4].text).toBe('validée à 25:02 · par le donneur');
    expect(out[5].text).toBe('abandon');
  });
});

describe('le tableau de la régie', () => {
  it('colore une étape en cours : or, jaune après 10 minutes, rouge après 20', () => {
    expect(cellTone(null, now(5))).toBe('empty');
    expect(cellTone({ state: 'PASSED' }, now(50))).toBe('passed');
    expect(cellTone({ state: 'HERE', startedAt: at(0) }, now(9, 59))).toBe('here');
    expect(cellTone({ state: 'HERE', startedAt: at(0) }, now(10))).toBe('warn');
    expect(cellTone({ state: 'HERE', startedAt: at(0) }, now(20))).toBe('late');
  });

  it('écrit l’heure de passage, la durée en cours et les aides vues', () => {
    expect(cellText({ state: 'PASSED', validatedAt: at(12, 30) }, at(0), now(40))).toBe('12:30');
    expect(cellText({ state: 'HERE', startedAt: at(25) }, at(0), now(38, 40))).toBe('depuis 13:40');
    expect(cellText(null, at(0), now(1))).toBe('–');
    expect(cellAids({ backupSeenAt: at(1) })).toBe('secours vu');
    expect(cellAids({ backupSeenAt: at(1), zoneSeenAt: at(2) })).toBe('secours et zone');
  });

  it('signale les bloqués (les plus longs d’abord), puis les arrivées', () => {
    const admin = {
      steps: [{ id: 11, characterName: 'Paranoia' }],
      runners: [
        { id: 1, name: 'Équipe 1', cells: { 11: { state: 'HERE', startedAt: at(25), backupSeenAt: at(35) } } },
        { id: 6, name: 'Équipe 6', cells: { 11: { state: 'HERE', startedAt: at(16) } } },
        { id: 4, name: 'Équipe 4', cells: { 11: { state: 'HERE', startedAt: at(35) } } },
        { id: 5, name: 'Équipe 5', finishedAt: at(36, 4), chrono: 2164, cells: {} },
      ],
    };
    const out = watchList(admin, now(38, 40));
    expect(out.map((w) => [w.kind, w.runner.id, w.tone])).toEqual([['BLOCKED', 6, 'late'], ['BLOCKED', 1, 'warn'], ['FINISH', 5, undefined]]);
    expect(out[1].title).toBe('Équipe 1 bloquée sur Paranoia depuis 13:40');
    expect(out[1].text).toBe('Indice de secours vu.');
    expect(out[2].title).toBe('Équipe 5 arrivée en 36:04');
  });

  it('raconte le fil, avec la méthode et qui a validé', () => {
    expect(feedText({ kind: 'VALIDATED', runner: 'Équipe 2', step: 'Lord-Julith' })).toBe('Équipe 2 a trouvé Lord-Julith');
    expect(feedNote({ kind: 'VALIDATED', method: 'CODE' })).toBe('mot de passe');
    expect(feedNote({ kind: 'FINISH', method: 'HOLDER', byName: 'Pierrick' })).toBe('par le donneur (Pierrick)');
    expect(feedText({ kind: 'MESSAGE', text: 'Cherchez partout' })).toBe('Message : « Cherchez partout »');
  });
});

describe('le parcours', () => {
  it('lit une position, avec ou sans crochets', () => {
    expect(parseCoords('[21,6]')).toEqual({ x: 21, y: 6 });
    expect(parseCoords(' -25, 36 ')).toEqual({ x: -25, y: 36 });
    expect(parseCoords('Astrub')).toBeNull();
  });

  it('propose un mot de passe libre', () => {
    const word = suggestPassword(['Lanterne'], () => 0);
    expect(word).toBe('Boussole');
  });

  it('déplace une étape sans toucher la liste reçue', () => {
    const list = ['a', 'b', 'c'];
    expect(move(list, 2, 0)).toEqual(['c', 'a', 'b']);
    expect(list).toEqual(['a', 'b', 'c']);
    expect(move(list, 0, 5)).toBe(list);
  });

  it('prépare l’envoi des étapes et dit ce qui manque pour le départ', () => {
    const draft = stepDraft({ id: 4, characterName: 'Lord-Julith', holder: { userId: 9 }, mapX: 21, mapY: 6, clue: 'Ankarton', password: 'Rouleau' });
    expect(stepsPayload([{ ...draft, place: '  ', coords: '[21,6]' }])).toEqual([{
      id: 4, characterName: 'Lord-Julith', holderId: 9, mapX: 21, mapY: 6, place: null, clue: 'Ankarton', backupClue: null, zone: null, answer: null, password: 'Rouleau',
    }]);
    expect(stepMissing(draft)).toEqual([]);
    expect(stepMissing(stepDraft())).toEqual(['un donneur', 'un indice', 'un mot de passe']);
  });

  it('n’ajoute Parcours et En direct qu’à une course d’orientation', () => {
    expect(manageTabs({ type: 'ORIENTATION', participation: 'TEAM' }).map((t) => t.key))
      .toEqual(['infos', 'sondage', 'inscrits', 'parcours', 'equipes', 'direct', 'cagnotte', 'resultats']);
    expect(manageTabs({ type: 'QUIZ' }).map((t) => t.key)).not.toContain('direct');
  });
});
