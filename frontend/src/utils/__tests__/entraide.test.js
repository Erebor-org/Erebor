import { describe, expect, it } from 'vitest';
import {
  TAGS, TYPES, dayOf, directoryMoments, hourLabel, isPastToday, namesSentence, newRequestLink, nextDays, parisDayHour, prefillFromQuery, slotLabel, slotOfHour,
} from '../entraide';

describe('vocabulaire de l’entraide', () => {
  it('reprend les quatre types et les étiquettes du serveur', () => {
    expect(TYPES.map((t) => t.code)).toEqual(['DONJON', 'METIER', 'QUETE', 'AUTRE']);
    expect(TAGS.DONJON.map((t) => t.code)).toEqual(['PASSAGE', 'MEME_NIVEAU', 'SUCCES', 'DECOUVERTE', 'STRATEGIE', 'FARM', 'TRANQUILLE']);
    expect(TAGS.METIER.map((t) => t.code)).toEqual(['CRAFT', 'FORGEMAGIE', 'RESSOURCES', 'CONSEILS']);
  });

  it('range les heures de Paris dans les créneaux du serveur', () => {
    expect([0, 5, 6, 11, 12, 17, 18, 23].map(slotOfHour)).toEqual(['NUIT', 'NUIT', 'MATIN', 'MATIN', 'APRES_MIDI', 'APRES_MIDI', 'SOIR', 'SOIR']);
    expect(slotLabel(3, 'SOIR')).toBe('jeudi soir');
  });

  it('écrit les heures à la française', () => {
    expect(hourLabel('21:00')).toBe('21 h');
    expect(hourLabel('20:30')).toBe('20 h 30');
    expect(hourLabel('09:05')).toBe('9 h 05');
  });

  it('nomme trois membres au plus', () => {
    expect(namesSentence(['Mirelune'], 1)).toBe('Mirelune');
    expect(namesSentence(['Mirelune', 'Tisonne'], 2)).toBe('Mirelune et Tisonne');
    expect(namesSentence(['Mirelune', 'Tisonne', 'Kaelith'], 5)).toBe('Mirelune, Tisonne, Kaelith et 2 autres');
    expect(namesSentence(['Mirelune', 'Tisonne', 'Kaelith'], 4)).toBe('Mirelune, Tisonne, Kaelith et 1 autre');
  });
});

describe('dates de l’assistant (heure de Paris)', () => {
  // Jeudi 17 décembre 2026, 22 h 30 à Paris (21 h 30 UTC).
  const now = new Date('2026-12-17T21:30:00Z');

  it('propose sept jours à partir d’aujourd’hui', () => {
    const days = nextDays(now);
    expect(days).toHaveLength(7);
    expect(days[0]).toMatchObject({ iso: '2026-12-17', weekday: 3, short: 'Jeu.', number: 17, label: 'Jeudi 17 déc.', today: true });
    expect(days[6]).toMatchObject({ iso: '2026-12-23', weekday: 2 });
  });

  it('passe au lendemain après minuit à Paris, même si UTC est encore la veille', () => {
    expect(nextDays(new Date('2026-12-17T23:30:00Z'))[0].iso).toBe('2026-12-18');
  });

  it('refuse les heures passées du jour', () => {
    expect(isPastToday('22:00', now)).toBe(true);
    expect(isPastToday('22:30', now)).toBe(true);
    expect(isPastToday('23:00', now)).toBe(false);
  });

  it('relit la date et l’heure d’une demande à Paris', () => {
    expect(parisDayHour('2026-12-18T20:00:00+00:00')).toEqual({ day: '2026-12-18', hour: '21:00' });
    expect(dayOf('2026-12-25', now)).toMatchObject({ weekday: 4, label: 'Vendredi 25 déc.', today: false });
  });
});

describe('préremplissage depuis l’annuaire', () => {
  it('lit un donjon, une étiquette et des invités', () => {
    expect(prefillFromQuery({ dungeon: '12', tag: 'PASSAGE', invite: '12,34' })).toEqual({
      type: 'DONJON', dungeonId: 12, achievementIds: [], jobId: null, jobMinLevel: 0, tags: ['PASSAGE'], invite: [12, 34],
    });
  });

  it('lit un métier et son niveau, et ignore ce qui ne va pas au type', () => {
    expect(prefillFromQuery({ type: 'METIER', job: '27', jobLevel: '150', tag: 'PASSAGE,FORGEMAGIE' })).toMatchObject({
      type: 'METIER', jobId: 27, jobMinLevel: 150, tags: ['FORGEMAGIE'], dungeonId: null,
    });
  });

  it('ne garde que des identifiants valides, sept invités au plus', () => {
    const p = prefillFromQuery({ dungeon: 'x', invite: '1,2,a,-3,4,5,6,7,8,9' });
    expect(p.type).toBeNull();
    expect(p.invite).toEqual([1, 2, 4, 5, 6, 7, 8]);
  });
});

describe('annuaire', () => {
  it('dit ce que veulent dire « Maintenant » et « Ce soir » à Paris', () => {
    // dimanche 13 décembre 2026, 15 h 30 à Paris (14 h 30 UTC)
    expect(directoryMoments(new Date('2026-12-13T14:30:00Z'))).toEqual({ now: 'dimanche après-midi', tonight: 'dimanche soir' });
    // lundi 14, 0 h 30 à Paris : la nuit du lundi
    expect(directoryMoments(new Date('2026-12-13T23:30:00Z')).now).toBe('lundi nuit');
  });

  it('préremplit l’assistant pour inviter un membre, et l’assistant relit ce lien', () => {
    const dungeon = newRequestLink({ userId: 39, dungeonId: 110, achievementId: 1697 });
    expect(dungeon).toEqual({ path: '/entraide/poster', query: { dungeon: '110', achievements: '1697', invite: '39' } });
    expect(prefillFromQuery(dungeon.query)).toMatchObject({ type: 'DONJON', dungeonId: 110, achievementIds: [1697], invite: [39] });

    const job = newRequestLink({ userId: 41, jobId: 64, jobLevel: 150 });
    expect(job.query).toEqual({ job: '64', jobLevel: '150', invite: '41' });
    expect(prefillFromQuery(job.query)).toMatchObject({ type: 'METIER', jobId: 64, jobMinLevel: 150, invite: [41] });

    expect(newRequestLink({ userId: 7 }).query).toEqual({ invite: '7' });
  });
});
