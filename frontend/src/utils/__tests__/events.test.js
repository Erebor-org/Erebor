import { describe, expect, it } from 'vitest';
import {
  FAITHFUL_MIN, actionLine, atText, cardCountLine, cardDateLine, cardStateLine, countdown, countdownText, dayText, drawLine,
  hasLaurel, homeCountdown, hourText, kamas, lotoNumbers, mediaUrl, momentPill, mySeason, placeText, potItemsCount, potItemsTotal, potProgress,
  rankingCell, registeredText, seasonLine, seasonTabs, typeLabel, whenText, winnersText,
} from '../events';

const NOW = new Date('2026-12-16T11:00:00Z'); // mercredi 16 décembre, 12 h à Paris

const event = (over = {}) => ({
  id: 1, slug: 'loto', type: 'LOTO', moment: 'OPEN', registered: 11, capacity: 20, myRegistration: null,
  startsAt: '2026-12-20T21:00:00+01:00', endsAt: '2026-12-20T22:00:00+01:00', registrationClosesAt: '2026-12-19T18:30:00+01:00',
  pollClosesAt: null, skinVoteStartsAt: null, skinVoteEndsAt: null, winners: [], cancelReason: null, ...over,
});

describe('les dates de Paris', () => {
  it('écrit l’heure, le jour et la date complète', () => {
    expect(hourText('2026-12-20T21:00:00+01:00')).toBe('21 h');
    expect(hourText('2026-12-19T18:30:00+01:00')).toBe('18 h 30');
    expect(dayText('2026-12-20T21:00:00+01:00', NOW)).toBe('dimanche 20 décembre');
    expect(dayText('2027-01-01T20:00:00+01:00', NOW)).toBe('vendredi 1ᵉʳ janvier 2027');
    expect(whenText('2026-12-20T21:00:00+01:00', NOW)).toBe('Dimanche 20 décembre · 21 h');
    expect(whenText(null)).toBe('Date à choisir');
    expect(atText('2026-12-19T18:30:00+01:00', NOW)).toBe('samedi 19 décembre à 18 h 30');
  });

  it('passe minuit à l’heure de Paris, pas à celle de la machine', () => {
    // 23 h 30 UTC le 31 décembre : déjà le 1ᵉʳ janvier à Paris.
    expect(dayText('2026-12-31T23:30:00Z', NOW)).toBe('vendredi 1ᵉʳ janvier 2027');
  });

  it('compte à rebours, jamais négatif', () => {
    expect(countdown('2026-12-19T18:30:00+01:00', NOW)).toEqual({ days: 3, hours: 6, minutes: 30, total: expect.any(Number) });
    expect(countdownText('2026-12-19T18:30:00+01:00', NOW)).toBe('3 j 06 h');
    expect(countdownText('2026-12-16T13:15:00+01:00', NOW)).toBe('1 h 15 min');
    expect(countdownText('2026-12-16T12:05:00+01:00', NOW)).toBe('5 min');
    expect(countdown('2026-12-01T00:00:00Z', NOW).total).toBe(0);
    expect(countdown(null, NOW)).toBeNull();
  });
});

describe('les nombres', () => {
  it('écrit les kamas avec une espace fine', () => {
    expect(kamas(6500000)).toBe('6 500 000');
    expect(kamas(null)).toBe('—');
  });

  it('écrit les places, les inscrits et la cagnotte', () => {
    expect(placeText(1)).toBe('1ᵉʳ');
    expect(placeText(2)).toBe('2ᵉ');
    expect(registeredText(1)).toBe('1 inscrit');
    expect(registeredText(11, 20)).toBe('11 inscrits sur 20 places');
    expect(potItemsCount('Dofus Ocre\nPanoplie du Bouftou')).toBe(2);
    expect(potItemsCount(null)).toBe(0);
    expect(potItemsTotal({ itemList: [{ name: 'Coiffe', quantity: 3 }, { name: 'Un tour en donjon', quantity: 1 }] })).toBe(4);
    expect(potItemsTotal({ items: 'Dofus Ocre, Wabbit' })).toBe(2);
    expect(potProgress({ kamas: 500, goal: 1000 })).toBe(50);
    expect(potProgress({ kamas: 5000, goal: 1000 })).toBe(100);
    expect(potProgress({ kamas: 5000, goal: null })).toBeNull();
  });
});

describe('les cartes', () => {
  it('donne la pastille du moment, avec les mots propres au concours de skin', () => {
    expect(momentPill(event())).toEqual({ label: 'Inscriptions ouvertes', tone: 'green' });
    expect(momentPill(event({ moment: 'POLL' })).label).toBe('Sondage de date');
    expect(momentPill(event({ type: 'SKIN', moment: 'OPEN' })).label).toBe('Dépôt ouvert');
    expect(momentPill(event({ type: 'SKIN', moment: 'LIVE' })).label).toBe('En cours · vote');
    expect(momentPill(event({ moment: 'CANCELLED' })).tone).toBe('red');
    expect(typeLabel('LOTO')).toBe('Loto Skeunk');
  });

  it('écrit la date et l’état selon le moment', () => {
    expect(cardDateLine(event(), NOW)).toBe('Dimanche 20 décembre · 21 h');
    expect(cardDateLine(event({ moment: 'POLL', startsAt: null }), NOW)).toBe('Date à choisir');
    expect(cardDateLine(event({ moment: 'DONE' }), NOW)).toBe('Terminé le dimanche 20 décembre');
    expect(cardStateLine(event(), NOW)).toBe('Clôture samedi 19 décembre à 18 h 30');
    expect(cardStateLine(event({ myRegistration: 'REGISTERED' }), NOW)).toBe('Tu es inscrit');
    expect(cardStateLine(event({ myRegistration: 'WAITLIST' }), NOW)).toBe('Tu es sur la liste d’attente');
    expect(cardStateLine(event({ moment: 'CANCELLED', cancelReason: 'Maintenance' }), NOW)).toBe('Annulé : Maintenance');
    expect(cardCountLine(event())).toBe('11 inscrits');
    expect(cardCountLine(event({ type: 'SKIN', registered: 1 }))).toBe('1 participant');
  });

  it('nomme les gagnants et repère le laurier', () => {
    expect(winnersText([{ pseudo: 'Kaelith' }])).toBe('Kaelith');
    expect(winnersText([{ pseudo: 'Kaelith' }, { pseudo: 'Vorgan' }, { pseudo: 'Azkar' }])).toBe('Kaelith, Vorgan et Azkar');
    expect(hasLaurel([3, 7], 7)).toBe(true);
    expect(hasLaurel([3, 7], 8)).toBe(false);
    expect(hasLaurel(undefined, 7)).toBe(false);
  });
});

describe('le classement', () => {
  const row = { cells: { 10: { place: 1, points: 30 }, 11: { place: null, points: 5 } }, wins: 1, podiums: 1, participations: 2 };

  it('donne une case par événement : médaille, points, absent ou à venir', () => {
    expect(rankingCell(row, { id: 10, done: true })).toMatchObject({ kind: 'gold', text: '30' });
    expect(rankingCell(row, { id: 11, done: true })).toMatchObject({ kind: 'points', text: '5' });
    expect(rankingCell(row, { id: 12, done: true })).toEqual({ kind: 'absent', text: '·' });
    expect(rankingCell(row, { id: 13, done: false })).toEqual({ kind: 'upcoming', text: '' });
  });

  it('propose une saison par année, puis tous les temps', () => {
    expect(seasonTabs([2026, 2027]).map((t) => t.key)).toEqual(['2026', '2027', 'all']);
    expect(seasonTabs([]).at(-1).label).toBe('Tous les temps');
  });

  describe('ma saison', () => {
    const events = [{ id: 10, title: 'Loto', done: true }, { id: 11, title: 'Quiz', done: true }, { id: 12, title: 'Skin', done: false }];
    const line = (rank, points, over = {}) => ({ rank, points, participations: 2, kamas: 0, cells: {}, ...over });

    it('donne l’écart avec le rang juste au-dessus, ex æquo compris', () => {
      const me = line(4, 37, { me: true, cells: { 10: { place: 4, points: 17 }, 11: { place: null, points: 5 } }, kamas: 1500000 });
      const rows = [line(1, 88), line(3, 63), line(3, 63), me];
      const s = mySeason({ rows, events, me });
      expect(s.gap).toBe('26 de moins que le 3ᵉ');
      expect([s.played, s.closed]).toEqual([2, 2]);
      expect(s.best).toBe('4ᵉ à « Loto »');
      expect(s.kamas).toBe(`${kamas(1500000)} kamas`);
      expect(s.toFaithful).toBe(FAITHFUL_MIN - 2);
    });

    it('dit « en tête » au premier, et rien sans place', () => {
      const me = line(1, 30, { me: true, cells: { 11: { place: null, points: 5 } } });
      expect(mySeason({ rows: [me], events, me })).toMatchObject({ gap: 'en tête', best: null, kamas: 'aucun pour l’instant' });
      const tied = line(2, 30, { me: true });
      expect(mySeason({ rows: [line(1, 30), tied], events, me: tied }).gap).toBe('à égalité de points avec le 1ᵉʳ');
      expect(mySeason({ rows: [], events, me: null })).toBeNull();
    });
  });

  it('résume la saison d’un membre', () => {
    expect(seasonLine(row)).toBe('1 victoire · 2 participations');
    expect(seasonLine({ wins: 0, podiums: 2, participations: 4 })).toBe('2 podiums · 4 participations');
    expect(seasonLine({ wins: 0, podiums: 0, participations: 1 })).toBe('1 participation');
  });
});

describe('l’accueil et le loto', () => {
  it('écrit les lignes d’action', () => {
    expect(actionLine({ kind: 'vote', remaining: 1 })).toEqual({ text: 'Vote ouvert : il te reste 1 vote', cta: 'Voter' });
    expect(actionLine({ kind: 'poll' }).cta).toBe('Répondre');
    expect(actionLine({ kind: 'register', deadline: '2026-12-17T18:30:00+01:00' }, NOW)).toEqual({ text: 'Les inscriptions ferment jeudi 17 décembre à 18 h 30', cta: 'M’inscrire' });
  });

  it('écrit le petit compte à rebours de la carte', () => {
    expect(homeCountdown(event(), NOW)).toBe('clôture dans 3 j 06 h');
    expect(homeCountdown(event({ moment: 'POLL', pollClosesAt: '2026-12-16T14:00:00+01:00' }), NOW)).toBe('sondage clos dans 2 h 00 min');
    expect(homeCountdown(event({ type: 'SKIN', moment: 'LIVE', skinVoteEndsAt: '2026-12-16T12:20:00+01:00' }), NOW)).toBe('vote clos dans 20 min');
    expect(homeCountdown(event({ moment: 'LIVE' }), NOW)).toBe('c’est maintenant');
    expect(homeCountdown(event({ moment: 'REGISTRATION_CLOSED' }), NOW)).toBe('dans 4 j 09 h');
    expect(homeCountdown(null)).toBe('');
  });

  it('retire de la roue les nombres déjà sortis', () => {
    expect(lotoNumbers({ min: 3, max: 7 }, [{ number: 5 }])).toEqual([3, 4, 6, 7]);
    expect(lotoNumbers(null)).toEqual([]);
    expect(drawLine({ number: 318, winners: [] })).toBe('Tiré : 318. Personne n’a cette prospection.');
    expect(drawLine({ number: 412, winners: [{ pseudo: 'Mirelune' }] })).toBe('Tiré : 412. Mirelune gagne !');
  });

  it('préfixe les images envoyées par l’adresse de l’API', () => {
    expect(mediaUrl('/media/abc.webp', 'http://api')).toBe('http://api/media/abc.webp');
    expect(mediaUrl('https://api.erebor-dofus.fr/media/abc.webp', 'http://api')).toBe('https://api.erebor-dofus.fr/media/abc.webp');
    expect(mediaUrl(null)).toBeNull();
  });
});
