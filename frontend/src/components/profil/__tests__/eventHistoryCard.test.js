// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import EventHistoryCard from '../EventHistoryCard.vue';

const history = vi.fn();
// Les montants s'écrivent avec une espace fine insécable.
const flat = (w) => w.text().replace(/\s/g, ' ');

// Le profil (lot 12) : le classement des événements, ce qui vient et ce qui a été joué.
async function setup(props = {}) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] });
  const w = mount(EventHistoryCard, {
    props: { fetcher: history, ...props },
    global: { plugins: [router], stubs: { EventIllustration: true, FramePanel: { template: '<section><slot /></section>' } } },
  });
  await flushPromises();
  return w;
}

const ev = (id, extra) => ({ id, slug: `e-${id}`, type: 'QUIZ', typeLabel: 'Quiz', title: `Événement ${id}`, illustration: null, startsAt: '2026-11-23T20:00:00+00:00', ...extra });
const standing = { rank: 3, of: 12, points: 35, wins: 1, podiums: 2, participations: 4, kamas: 500000 };

beforeEach(() => history.mockReset());

describe('les événements du profil', () => {
  it('montre le classement de la saison, ce qui vient et les participations', async () => {
    history.mockResolvedValue({
      season: 2026,
      standing,
      allTime: { ...standing, rank: 5, of: 20, points: 60, participations: 7 },
      upcoming: [ev(1, { title: 'Loto de Kwismas', status: 'REGISTERED' }), ev(2, { status: 'WAITLIST' })],
      history: [
        ev(3, { title: 'Quiz de novembre', present: true, place: 1, points: 30, participants: 8, kamasWon: 500000, itemsWon: 'Dofus Ocre', countsForSeason: true }),
        ev(4, { present: true, place: null, points: 5, participants: 8, kamasWon: null, itemsWon: null, countsForSeason: false }),
        ev(5, { present: false, place: null, points: null, participants: 6, kamasWon: null, itemsWon: null, countsForSeason: true }),
      ],
    });
    const w = await setup();
    expect(history).toHaveBeenCalledWith({});
    expect(w.find('h2').text()).toBe('Mes événements');
    const [season, all] = w.findAll('.ehc-standing');
    expect(season.text()).toContain('Saison 2026');
    expect(season.text()).toContain('3ᵉ sur 12');
    expect(flat(season)).toContain('35 pts · 4 événements · 1 victoire · 2 podiums · 500 000 kamas gagnés');
    expect(all.text()).toContain('5ᵉ sur 20');
    expect(w.findAll('.ehc-state').map((s) => s.text())).toEqual(['Inscrit', 'Liste d’attente']);
    const rows = w.findAll('.ehc-block:last-child .ehc-row');
    expect(rows[0].text()).toContain('1ᵉʳ / 8');
    expect(rows[0].text()).toContain('30 pts');
    expect(flat(rows[0])).toContain('500 000');
    expect(rows[0].text()).toContain('Dofus Ocre');
    expect(rows[0].find('a').attributes('href')).toBe('/evenements/e-3');
    expect(rows[1].text()).toContain('Présent');
    expect(rows[1].text()).toContain('hors saison');
    expect(rows[2].text()).toContain('Absent');
    expect(rows[2].classes()).toContain('is-absent');
  });

  it('lit le profil d’un membre par son personnage, sans répéter « depuis toujours »', async () => {
    history.mockResolvedValue({ season: 2026, standing, allTime: { ...standing }, upcoming: [], history: [] });
    const w = await setup({ characterId: 25 });
    expect(history).toHaveBeenCalledWith({ character: 25 });
    expect(w.find('h2').text()).toBe('Ses événements');
    expect(w.findAll('.ehc-standing')).toHaveLength(1);
    expect(w.text()).toContain('Aucune participation pour l’instant.');
  });

  it('replie une longue liste', async () => {
    history.mockResolvedValue({ season: 2026, standing: null, allTime: null, upcoming: [], history: Array.from({ length: 9 }, (_, i) => ev(i, { present: true, place: i + 1, points: 5, participants: 10, countsForSeason: true })) });
    const w = await setup();
    expect(w.text()).toContain('Pas encore classé cette saison');
    expect(w.findAll('.ehc-row')).toHaveLength(6);
    await w.find('.ehc-toggle').trigger('click');
    expect(w.findAll('.ehc-row')).toHaveLength(9);
  });

  it('dit quand le chargement échoue', async () => {
    const w = await setup({ fetcher: async () => { throw new Error('500'); } });
    expect(w.find('[role="alert"]').text()).toContain('n’ont pas pu être chargés');
  });
});
