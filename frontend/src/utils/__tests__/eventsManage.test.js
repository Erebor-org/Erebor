import { describe, expect, it } from 'vitest';
import {
  addMinutes, durationOf, infoActions, infoForm, infoPayload, listLine, moveRow, pendingBadge, placesProblem,
  pointsFor, prizeShares, rangeChanged, resultRows, resultsPayload, slotShare, sortManageList, sortRows,
} from '../eventsManage';

// La gestion des événements (spec 12, § 9.7) : les dates à l'heure de Paris, le formulaire, la
// liste et le classement. Le serveur revérifie tout ; on teste ce que la page envoie et montre.

describe('les dates à l’heure de Paris', () => {
  it('donne la valeur d’un champ datetime-local en hiver et en été', () => {
    expect(infoForm({ startsAt: '2027-01-16T20:00:00+00:00' }).startsAt).toBe('2027-01-16T21:00');
    expect(infoForm({ startsAt: '2027-07-16T19:00:00+00:00' }).startsAt).toBe('2027-07-16T21:00');
    expect(infoForm({ startsAt: null }).startsAt).toBe('');
  });

  it('ajoute des minutes en heure murale, en changeant de jour', () => {
    expect(addMinutes('2027-01-16T23:30', 60)).toBe('2027-01-17T00:30');
    expect(addMinutes('2027-03-01T20:00', -24 * 60)).toBe('2027-02-28T20:00');
    expect(addMinutes('', 60)).toBe('');
  });

  it('déduit la durée prévue, 60 minutes par défaut', () => {
    expect(durationOf('2027-01-16T20:00:00Z', '2027-01-16T21:30:00Z')).toBe(90);
    expect(durationOf('2027-01-16T20:00:00Z', null)).toBe(60);
  });
});

describe('le formulaire Infos', () => {
  const detail = {
    id: 4, title: 'Loto', type: 'LOTO', theme: null, description: 'Texte', location: 'Zaap',
    startsAt: '2027-01-16T20:00:00+00:00', endsAt: '2027-01-16T22:00:00+00:00', registrationClosesAt: '2027-01-15T19:00:00+00:00',
    countsForSeason: true, illustration: { kind: 'pack', value: 'images/illustrations/1.webp', url: '/dofus/1.webp' },
    raw: { capacity: 20, hostUserId: 36, potGoalKamas: null, lotoRangeMin: 300, lotoRangeMax: null, announceDiscord: false, reminders: true },
  };

  it('envoie la fin d’après la durée et la valeur de l’illustration', () => {
    const body = infoPayload(infoForm(detail));
    expect(body).toMatchObject({
      title: 'Loto', type: 'LOTO', startsAt: '2027-01-16T21:00', endsAt: '2027-01-16T23:00',
      registrationClosesAt: '2027-01-15T20:00', capacity: 20, hostUserId: 36, illustration: 'images/illustrations/1.webp',
      announceDiscord: false, reminders: true, theme: null,
    });
    expect(body).not.toHaveProperty('skinVoteStartsAt');
  });

  it('un concours de skin a ses dates de vote, sans fin ni places', () => {
    const form = infoForm({ ...detail, type: 'SKIN', skinVoteStartsAt: '2027-01-18T23:00:00Z', skinVoteEndsAt: '2027-01-25T22:59:00Z' });
    const body = infoPayload(form);
    expect(body).toMatchObject({ skinVoteStartsAt: '2027-01-19T00:00', skinVoteEndsAt: '2027-01-25T23:59', capacity: null, skinVotesPerMember: 3 });
    expect(body).not.toHaveProperty('endsAt');
  });

  it('repère une plage du loto changée', () => {
    const form = infoForm(detail);
    expect(rangeChanged(form, detail)).toBe(false);
    form.lotoRangeMax = '360';
    expect(rangeChanged(form, detail)).toBe(true);
  });

  it('propose les actions permises par le statut', () => {
    expect(infoActions(null)).toMatchObject({ save: true, delete: false, publish: false });
    expect(infoActions({ status: 'DRAFT', type: 'QUIZ' })).toMatchObject({ delete: true, openPoll: true, publish: true, cancel: false });
    expect(infoActions({ status: 'DRAFT', type: 'SKIN' }).openPoll).toBe(false);
    expect(infoActions({ status: 'PUBLISHED' })).toMatchObject({ save: true, publish: false, cancel: true });
    expect(infoActions({ status: 'CLOSED' })).toMatchObject({ save: false, cancel: false });
  });
});

describe('la liste de gauche', () => {
  it('met d’abord ce qui attend une action, les terminés à la fin', () => {
    const items = [
      { id: 1, moment: 'DONE', startsAt: '2026-10-01T19:00:00Z' },
      { id: 2, moment: 'OPEN', startsAt: '2027-01-20T19:00:00Z' },
      { id: 3, moment: 'RESULTS_PENDING', startsAt: '2026-12-12T14:00:00Z' },
      { id: 4, moment: 'DRAFT', startsAt: null },
      { id: 5, moment: 'OPEN', startsAt: '2027-01-10T19:00:00Z' },
      { id: 6, moment: 'DONE', startsAt: '2026-11-01T19:00:00Z' },
    ];
    expect(sortManageList(items).map((i) => i.id)).toEqual([3, 5, 2, 4, 6, 1]);
  });

  it('signale les résultats à publier et le sondage', () => {
    expect(pendingBadge({ moment: 'RESULTS_PENDING', pending: { results: true } })).toEqual({ label: 'Résultats', tone: 'red' });
    expect(pendingBadge({ moment: 'POLL', pending: { poll: true } })).toEqual({ label: 'Sondage', tone: 'blue' });
    expect(pendingBadge({ moment: 'OPEN', pending: {} })).toBeNull();
  });

  it('écrit le moment et les inscrits', () => {
    expect(listLine({ moment: 'OPEN', type: 'LOTO', registered: 6, capacity: 20 })).toBe('Inscriptions ouvertes · 6 / 20');
    expect(listLine({ moment: 'OPEN', type: 'SKIN', registered: 1 })).toBe('Dépôt ouvert · 1 skin');
    expect(listLine({ moment: 'RESULTS_PENDING', type: 'QUIZ' })).toBe('À clôturer');
  });
});

describe('les résultats', () => {
  const scoring = { participation: 5, scale: { 1: 25, 2: 18, 3: 15 } };
  const rows = [
    { userId: 1, place: 2 }, { userId: 2, place: null }, { userId: 3, place: 1 }, { userId: 4, place: 2 },
  ];

  it('compte les points de la place et de la participation', () => {
    expect(pointsFor(1, scoring)).toBe(30);
    expect(pointsFor(null, scoring)).toBe(5);
    expect(pointsFor(1, null)).toBe(0);
  });

  it('partage les parts entre ex æquo, arrondi au millier', () => {
    const prizes = [{ place: 1, percent: 50 }, { place: 2, percent: 30 }, { place: 3, percent: 20 }];
    expect(prizeShares(1800000, prizes, rows)).toEqual({ 1: 450000, 2: null, 3: 900000, 4: 450000 });
    expect(prizeShares(1000, [{ place: 1, percent: 100 }], [{ userId: 1, place: 1 }, { userId: 2, place: 1 }, { userId: 3, place: 1 }])).toEqual({ 1: 0, 2: 0, 3: 0 });
  });

  it('classe d’abord, puis les présents sans place', () => {
    expect(sortRows(rows).map((r) => r.userId)).toEqual([3, 1, 4, 2]);
  });

  it('monte et descend un classé en échangeant sa place', () => {
    const moved = sortRows(moveRow(rows, 3, 1));
    expect(moved.map((r) => [r.userId, r.place])).toEqual([[1, 1], [3, 2], [4, 2], [2, null]]);
    expect(moveRow(rows, 3, -1)).toBe(rows);
  });

  it('reprend la proposition et envoie des nombres', () => {
    const loaded = resultRows([{ userId: 7, place: 1, kamasWon: null, proposedKamas: 500000, person: {} }]);
    expect(loaded[0]).toMatchObject({ kamasWon: 500000, saved: false });
    expect(resultsPayload([{ userId: 7, place: '2', kamasWon: '1500.7', itemsWon: '  ', note: ' 12 pts ' }]))
      .toEqual([{ userId: 7, place: 2, kamasWon: 1500, itemsWon: null, note: '12 pts' }]);
  });

  it('refuse une place hors de 1 à 10', () => {
    expect(placesProblem([{ place: 11 }])).toBe('Une place va de 1 à 10.');
    expect(placesProblem([{ place: 1 }, { place: null }])).toBeNull();
  });

  it('saute les places après des ex æquo, comme le serveur', () => {
    expect(placesProblem([{ place: 1 }, { place: 2 }, { place: 2 }, { place: 4 }])).toBeNull();
    expect(placesProblem([{ place: 1 }, { place: 2 }, { place: 2 }, { place: 3 }])).toBe('La 3ᵉ place ne peut pas exister : la place d’avant est partagée.');
    expect(placesProblem([{ place: 2 }])).toBe('Il manque la 1ʳᵉ place.');
  });
});

it('donne la part des oui d’un créneau', () => {
  expect(slotShare({ counts: { YES: 3, MAYBE: 1, NO: 0 } })).toBe(75);
  expect(slotShare({ counts: { YES: 0, MAYBE: 0, NO: 0 } })).toBe(0);
});
