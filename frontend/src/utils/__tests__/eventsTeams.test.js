import { describe, expect, it } from 'vitest';
import {
  drawPreview, groupByTeam, joinableTeams, memberShare, skinsByTeam, teamCardState, teamLabel, teamResultRows,
  teamResults, teamResultsPayload, teamState, unplacedResults, withText,
} from '../eventsTeams';
import { manageTabs, pendingBadge, infoForm, infoPayload } from '../eventsManage';
import { cardCountLine } from '../events';

// Les équipes (lot 12.1, spec 12.1 § 12) : libellés, états, tirage, résultats par équipe.
const free = { participation: 'TEAM', teamFormation: 'FREE', teamMin: 2, teamMax: 4 };
const draw = { participation: 'TEAM', teamFormation: 'DRAW', teamMin: 3, teamMax: 3 };

describe('les libellés', () => {
  it('dit « Par équipes · de 2 à 4 », rien pour un événement individuel', () => {
    expect(teamLabel(free)).toBe('Par équipes · de 2 à 4');
    expect(teamLabel(draw)).toBe('Par équipes · de 3');
    expect(teamLabel({ participation: 'INDIVIDUAL' })).toBeNull();
  });

  it('compte les équipes sur les cartes en équipes libres', () => {
    expect(cardCountLine({ ...free, moment: 'OPEN', type: 'QUIZ', registered: 7, teamCount: 3 })).toBe('3 équipes · 7 inscrits');
    expect(cardCountLine({ ...draw, moment: 'OPEN', type: 'QUIZ', registered: 7, teamCount: 0 })).toBe('7 inscrits');
  });

  it('l’historique du profil : « avec … »', () => {
    expect(withText({ name: 'Les Bouftous', teammates: ['Kaelith', 'Mirelune'] })).toBe('Les Bouftous, avec Kaelith et Mirelune');
    expect(withText({ name: 'Équipe 2', teammates: ['A', 'B', 'C'] })).toBe('Équipe 2, avec A, B et C');
    expect(withText({ name: 'Solo', teammates: [] })).toBe('Solo');
    expect(withText(null)).toBeNull();
  });
});

describe('l’état d’une équipe', () => {
  it('dit ce qui manque avant le reste', () => {
    expect(teamState({ missing: 1, state: 'invite' })).toEqual({ label: 'Il manque 1 membre', tone: 'red' });
    expect(teamState({ missing: 0, state: 'complete' }).label).toBe('Complète');
    expect(teamState({ missing: 0, state: 'open' }).label).toBe('Ouverte à tous');
    expect(teamState({ missing: 0, state: 'invite' }).label).toBe('Sur invitation');
    expect(teamState({ toSettle: true, missing: 2 }).label).toBe('À régler');
  });

  it('ne propose de rejoindre que les équipes ouvertes et pas pleines', () => {
    const teams = [{ id: 1, open: true, state: 'open' }, { id: 2, open: false, state: 'invite' }, { id: 3, open: true, state: 'complete' }];
    expect(joinableTeams({ teams }).map((t) => t.id)).toEqual([1]);
  });

  it('choisit l’état de la carte « Je participe »', () => {
    expect(teamCardState({ participation: 'INDIVIDUAL' })).toBe('closed');
    expect(teamCardState(draw)).toBe('draw');
    expect(teamCardState({ ...free, myTeam: null })).toBe('none');
    expect(teamCardState({ ...free, myTeam: { isCaptain: false } })).toBe('member');
    expect(teamCardState({ ...free, myTeam: { isCaptain: true } })).toBe('captain');
  });
});

describe('le tirage', () => {
  it('fait des équipes aussi égales que possible, jamais plus que le maximum', () => {
    expect(drawPreview(16, 4)).toMatchObject({ count: 4, sizes: [4, 4, 4, 4] });
    expect(drawPreview(14, 3)).toMatchObject({ count: 5, sizes: [3, 3, 3, 3, 2] });
    expect(drawPreview(14, 3).text).toBe('14 présents → 5 équipes (4 de 3, 1 de 2)');
    expect(drawPreview(10, 4).sizes).toEqual([4, 3, 3]);
    expect(drawPreview(0, 4).count).toBe(0);
  });
});

describe('le regroupement par équipe', () => {
  it('groupe les inscrits, les sans-équipe à la fin', () => {
    const groups = groupByTeam([{ userId: 1, teamId: 7 }, { userId: 2, teamId: null }, { userId: 3, teamId: 7 }], [{ id: 7, name: 'A' }, { id: 8, name: 'B' }]);
    expect(groups.map((g) => [g.team?.id ?? null, g.people.map((p) => p.userId)])).toEqual([[7, [1, 3]], [8, []], [null, [2]]]);
  });

  it('met mon équipe en tête de la galerie', () => {
    const items = [{ id: 1, team: { id: 5 } }, { id: 2, team: { id: 6 }, teammate: true }, { id: 3, team: null }];
    expect(skinsByTeam(items).map((g) => g.team?.id ?? null)).toEqual([6, 5, null]);
  });
});

describe('les résultats par équipe', () => {
  const draft = [
    { teamId: 4, name: 'Équipe 1', classable: true, place: 1, kamasWon: null, proposedKamas: 3_000_000, people: [{ userId: 1 }, { userId: 2 }] },
    { teamId: 5, name: 'Équipe 2', classable: false, place: null, kamasWon: null, proposedKamas: null, people: [{ userId: 3 }] },
    { teamId: null, people: [{ userId: 9, pseudo: 'Seul' }] },
  ];

  it('une ligne par équipe, les présents sans équipe à part', () => {
    const rows = teamResultRows(draft);
    expect(rows.map((r) => r.teamId)).toEqual([4, 5]);
    expect(rows[0]).toMatchObject({ kamasWon: 3_000_000, saved: false, auto: true });
    expect(unplacedResults(draft).map((p) => p.userId)).toEqual([9]);
  });

  it('partage à parts égales, arrondi au millier inférieur (comme le serveur)', () => {
    expect(memberShare(1_000_000, 3)).toBe(333_000);
    expect(memberShare(null, 3)).toBeNull();
  });

  it('n’envoie que les équipes classables', () => {
    const rows = teamResultRows(draft);
    rows[0].itemsWon = '  Dofus  ';
    expect(teamResultsPayload(rows)).toEqual([{ teamId: 4, place: 1, kamasWon: 3_000_000, itemsWon: 'Dofus', note: null }]);
  });

  it('groupe les résultats publiés par équipe, dans l’ordre des places', () => {
    const results = [
      { team: { id: 2, name: 'B', kamasWon: 0 }, place: 2, points: 10, person: { userId: 3 } },
      { team: { id: 1, name: 'A', kamasWon: 900_000 }, place: 1, points: 20, person: { userId: 1 } },
      { team: { id: 1, name: 'A', kamasWon: 900_000 }, place: 1, points: 20, person: { userId: 2 } },
      { team: null, place: null, points: 5, person: { userId: 9 } },
    ];
    const { rows, loose } = teamResults(results);
    expect(rows.map((r) => [r.team.name, r.people.length])).toEqual([['A', 2], ['B', 1]]);
    expect(loose).toHaveLength(1);
  });
});

describe('la gestion', () => {
  it('n’a l’onglet Équipes que par équipes', () => {
    expect(manageTabs({ participation: 'TEAM' }).map((t) => t.key)).toContain('equipes');
    expect(manageTabs({ participation: 'INDIVIDUAL' }).map((t) => t.key)).not.toContain('equipes');
  });

  it('montre « Équipes à régler » dans la liste', () => {
    expect(pendingBadge({ moment: 'REGISTRATION_CLOSED', pending: { teams: true } })).toEqual({ label: 'Équipes à régler', tone: 'red' });
    expect(pendingBadge({ moment: 'RESULTS_PENDING', pending: { results: true, teams: true } }).label).toBe('Résultats');
  });

  it('envoie la participation avec le formulaire Infos', () => {
    const form = infoForm({ type: 'QUIZ', title: 'Quiz', raw: { participation: 'TEAM', teamFormation: 'DRAW', teamMin: 3, teamMax: 5 } });
    expect(form).toMatchObject({ participation: 'TEAM', teamFormation: 'DRAW', teamMin: 3, teamMax: 5 });
    expect(infoPayload(form)).toMatchObject({ participation: 'TEAM', teamFormation: 'DRAW', teamMin: 3, teamMax: 5 });
    const solo = infoPayload({ ...form, participation: 'INDIVIDUAL' });
    expect(solo.participation).toBe('INDIVIDUAL');
    expect(solo).not.toHaveProperty('teamFormation');
  });
});
