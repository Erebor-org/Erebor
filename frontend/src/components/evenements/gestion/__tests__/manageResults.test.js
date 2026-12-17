// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

// L'onglet Résultats de la gestion (spec 12, § 9.7) : les gains suivent les places, « Publier »
// enregistre puis clôture, « remis » ne touche pas à la saisie en cours.
const api = vi.hoisted(() => ({ results: vi.fn(), close: vi.fn(), reopen: vi.fn(), delivered: vi.fn() }));
const confirm = vi.hoisted(() => ({ confirmAction: vi.fn() }));
vi.mock('@/composables/useConfirm', () => confirm);
vi.mock('@/services/eventsApi', () => ({
  adminEvents: api,
  eventsError: (e) => e?.message ?? 'Erreur',
}));

const { default: ManageResults } = await import('../ManageResults.vue');

const person = (userId, pseudo) => ({ userId, pseudo });
const detail = (over = {}) => ({
  id: 9, title: 'Course d’orientation', type: 'ORIENTATION', status: 'PUBLISHED', startsAt: '2026-12-12T14:00:00Z',
  scoring: { participation: 5, scale: { 1: 25, 2: 18, 3: 15 } },
  pot: { kamas: 1800000, prizes: [{ place: 1, percent: 50 }, { place: 2, percent: 30 }, { place: 3, percent: 20 }] },
  raw: { announceDiscord: false },
  absents: [person(5, 'Absent')],
  resultsDraft: [
    { userId: 1, place: null, kamasWon: null, proposedKamas: null, itemsWon: null, note: null, person: person(1, 'Vuvu'), deliveredAt: null },
    { userId: 2, place: null, kamasWon: null, proposedKamas: null, itemsWon: null, note: null, person: person(2, 'Siisko'), deliveredAt: null },
  ],
  ...over,
});

const mountIt = (d = detail()) => mount(ManageResults, { props: { detail: d }, global: { stubs: { RouterLink: true, PersonName: { props: ['person'], template: '<span>{{ person.pseudo }}</span>' } } } });

beforeEach(() => {
  Object.values(api).forEach((f) => f.mockReset());
  confirm.confirmAction.mockReset().mockResolvedValue(true);
});
afterEach(() => vi.restoreAllMocks());

describe('le classement', () => {
  it('calcule les points et les gains quand on donne les places', async () => {
    const w = mountIt();
    const places = w.findAll('input[aria-label^="Place de"]');
    await places[0].setValue(1);
    await places[0].trigger('change');
    await places[1].setValue(2);
    await places[1].trigger('change');
    const kamas = w.findAll('input[aria-label^="Kamas gagnés"]').map((i) => i.element.value);
    expect(kamas).toEqual(['900000', '540000']);
    expect(w.findAll('td.eg-num').map((td) => td.text())).toEqual(['30', '23']);
    expect(w.text()).toContain('Absent : ni place ni points.');
  });

  it('refuse une place hors de 1 à 10 avant d’envoyer', async () => {
    const w = mountIt();
    await w.find('input[aria-label^="Place de"]').setValue(12);
    expect(w.text()).toContain('Une place va de 1 à 10.');
    expect(w.findAll('button').find((b) => b.text() === 'Enregistrer').attributes('disabled')).toBeDefined();
  });

  it('« Publier » enregistre puis clôture', async () => {
    const closed = detail({ status: 'CLOSED' });
    api.results.mockResolvedValue(detail());
    api.close.mockResolvedValue(closed);
    const w = mountIt();
    const place = w.find('input[aria-label^="Place de"]');
    await place.setValue(1);
    await place.trigger('change');
    await w.findAll('button').find((b) => b.text() === 'Publier les résultats').trigger('click');
    await flushPromises();
    expect(api.results).toHaveBeenCalledWith(9, [
      { userId: 1, place: 1, kamasWon: 900000, itemsWon: null, note: null },
      { userId: 2, place: null, kamasWon: null, itemsWon: null, note: null },
    ]);
    expect(api.close).toHaveBeenCalledWith(9);
    expect(w.emitted('update')[0][0]).toBe(closed);
  });
});

it('« remis » garde la saisie en cours', async () => {
  const saved = detail({
    resultsDraft: [
      { userId: 1, place: 1, kamasWon: 900000, proposedKamas: 900000, person: person(1, 'Vuvu'), deliveredAt: null },
      { userId: 2, place: 2, kamasWon: 540000, proposedKamas: 540000, person: person(2, 'Siisko'), deliveredAt: null },
    ],
  });
  api.delivered.mockResolvedValue({ ...saved, resultsDraft: saved.resultsDraft.map((r) => (r.userId === 1 ? { ...r, deliveredAt: '2026-12-16T20:00:00Z' } : r)) });
  const w = mountIt(saved);
  await w.findAll('input[aria-label^="Note pour"]')[1].setValue('2e au temps');
  await w.find('button[aria-pressed="false"]').trigger('click');
  await flushPromises();
  expect(api.delivered).toHaveBeenCalledWith(9, 1, true);
  expect(w.findAll('input[aria-label^="Note pour"]')[1].element.value).toBe('2e au temps');
  expect(w.findAll('.eg-switch')[0].attributes('aria-pressed')).toBe('true');
});
