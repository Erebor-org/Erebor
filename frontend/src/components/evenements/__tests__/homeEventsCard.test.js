// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import HomeEventsCard from '../HomeEventsCard.vue';

// La carte « Événements » de l'accueil (spec 12, § 9.6) : le prochain événement, puis au plus
// deux actions, dans l'ordre donné par le serveur (ce qui attend une action en premier).
async function setup(fetcher) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] });
  const wrapper = mount(HomeEventsCard, {
    props: { fetcher },
    global: { plugins: [router], stubs: { EventIllustration: { template: '<div><slot /></div>' } } },
  });
  await flushPromises();
  return wrapper;
}

const card = {
  id: 1, slug: 'loto-kwismas', type: 'LOTO', moment: 'OPEN', title: 'Loto Skeunk de Kwismas',
  startsAt: '2026-12-20T21:00:00+01:00', registrationClosesAt: '2026-12-19T18:30:00+01:00',
  pot: { kamas: 6500000, items: [], goal: null }, registered: 6, capacity: 20, illustration: null,
};
const actions = [
  { kind: 'vote', slug: 'skin-kwismas', type: 'SKIN', title: 'Concours de skin', remaining: 1, deadline: '2026-12-23T23:59:00+01:00' },
  { kind: 'poll', slug: 'quiz', type: 'QUIZ', title: 'Le grand quiz', deadline: '2026-12-22T20:00:00+01:00' },
  { kind: 'register', slug: 'loto-kwismas', type: 'LOTO', title: 'Loto', deadline: '2026-12-19T18:30:00+01:00' },
];

describe('la carte de l’accueil', () => {
  it('montre le prochain événement et deux actions au plus, dans l’ordre du serveur', async () => {
    const w = await setup(async () => ({ event: card, actions, laurels: [] }));
    expect(w.find('.hec-name').text()).toBe('Loto Skeunk de Kwismas');
    expect(w.find('.hec-event').attributes('href')).toBe('/evenements/loto-kwismas');
    const rows = w.findAll('.hec-action');
    expect(rows).toHaveLength(2);
    expect(rows[0].text()).toContain('Concours de skin');
    expect(rows[0].text()).toContain('il te reste 1 vote');
    expect(rows[0].text()).toContain('Voter');
    expect(rows[0].classes()).toContain('is-first');
    expect(rows[1].text()).toContain('Répondre');
  });

  it('dit qu’aucun événement n’est prévu', async () => {
    const w = await setup(async () => ({ event: null, actions: [] }));
    expect(w.text()).toContain('Aucun événement prévu');
    expect(w.find('.hec-actions').exists()).toBe(false);
  });

  it('dit quand la lecture échoue', async () => {
    const w = await setup(async () => { throw new Error('réseau'); });
    expect(w.text()).toContain('n’ont pas pu être lus');
  });
});
