// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';

// Le classement des événements (spec 12, § 9.5) : une case par membre et par événement (médaille,
// points, absent, à venir), les ex æquo tels que le serveur les donne, ma ligne surlignée, et
// la période dans l'adresse (?saison=).
const ranking = vi.hoisted(() => vi.fn());
vi.mock('@/services/eventsApi', () => ({ events: { ranking }, eventsError: () => 'Erreur' }));
vi.mock('@/components/taverne/LadderPodium.vue', () => ({ default: { props: ['rows'], template: '<ol class="stub-podium"><li v-for="r in rows" :key="r.pseudo">{{ r.pseudo }}</li></ol>' } }));

const { default: EventsRankingView } = await import('../evenements/EventsRankingView.vue');

const person = (userId, pseudo) => ({ userId, characterId: userId, pseudo, class: 'iop', sex: 0 });
const data = {
  season: 2026,
  seasons: [2026],
  scale: { 1: 25, 2: 18, 3: 15 },
  participation: 5,
  laurels: [],
  events: [
    { id: 10, slug: 'loto', type: 'LOTO', title: 'Loto', startsAt: '2026-11-08T21:00:00+01:00', done: true },
    { id: 11, slug: 'quiz', type: 'QUIZ', title: 'Quiz', startsAt: '2026-12-12T21:00:00+01:00', done: true },
    { id: 12, slug: 'skin', type: 'SKIN', title: 'Skin', startsAt: '2026-12-23T21:00:00+01:00', done: false },
  ],
  rows: [
    { rank: 1, person: person(1, 'Kaelith'), points: 48, wins: 1, podiums: 2, participations: 2, kamas: 3000000, me: false, cells: { 10: { place: 1, points: 30 }, 11: { place: 2, points: 23 } } },
    { rank: 2, person: person(2, 'Vorgan'), points: 20, wins: 0, podiums: 1, participations: 1, kamas: 0, me: true, cells: { 11: { place: 3, points: 20 } } },
    { rank: 2, person: person(3, 'Ondine'), points: 20, wins: 0, podiums: 1, participations: 1, kamas: 0, me: false, cells: { 10: { place: 3, points: 20 } } },
  ],
};
data.me = data.rows[1];

async function setup(path = '/evenements/classement') {
  ranking.mockResolvedValue(data);
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] });
  await router.push(path);
  const wrapper = mount(EventsRankingView, { global: { plugins: [router], stubs: { PersonName: { props: ['person'], template: '<span class="stub-name">{{ person.pseudo }}</span>' } } } });
  await flushPromises();
  return { wrapper, router };
}

const cellsOf = (tr) => tr.findAll('.er-cell').map((c) => [c.classes().find((k) => k.startsWith('er-cell--')).slice(9), c.text()]);

describe('le classement des événements', () => {
  it('remplit le tableau case par case, ex æquo compris', async () => {
    const { wrapper } = await setup();
    const rows = wrapper.findAll('tbody tr');
    expect(rows).toHaveLength(3);
    expect(cellsOf(rows[0])).toEqual([['gold', '30'], ['silver', '23'], ['upcoming', '']]);
    expect(cellsOf(rows[1])).toEqual([['absent', '·'], ['bronze', '20'], ['upcoming', '']]);
    expect(rows.map((r) => r.find('.er-rank').text())).toEqual(['1', '2', '2']);
    expect(rows[1].classes()).toContain('is-me');
    expect(wrapper.find('.stub-podium').text()).toContain('Kaelith');
  });

  it('résume ma saison et le barème', async () => {
    const { wrapper } = await setup();
    expect(wrapper.text()).toContain('28 de moins que le 1ᵉʳ');
    expect(wrapper.text()).toContain('1 sur 2 clôturés');
    expect(wrapper.text()).toContain('Encore 1 événement à venir');
    expect(wrapper.findAll('.er-scale li').map((li) => li.find('b').text())).toEqual(['25', '18', '15', '+5']);
  });

  it('garde la période dans l’adresse', async () => {
    const { wrapper, router } = await setup('/evenements/classement?saison=all');
    expect(ranking).toHaveBeenLastCalledWith('all');
    expect(wrapper.find('h1').text()).toBe('Tous les temps');
    expect(wrapper.text()).not.toContain('Ma saison');
    await wrapper.findAll('.er-tabs button').find((b) => b.text() === 'Saison 2026').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.query.saison).toBe('2026');
    expect(ranking).toHaveBeenLastCalledWith('2026');
  });
});
