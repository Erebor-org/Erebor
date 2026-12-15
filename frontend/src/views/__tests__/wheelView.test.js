// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';

// La vue de la roue des membres (spec 11, § 4 et § 9) : les données de GET /roues/membres, le
// bouton inactif sous 2 parts, rien ne bouge pendant un tirage, la sauvegarde, le verrou.
vi.mock('@/router', () => ({ default: { push: vi.fn(), replace: vi.fn() } }));
vi.mock('@/config/axios', () => ({ default: { get: vi.fn() } }));
const fetchWheelMembers = vi.fn();
vi.mock('@/services/wheelApi', () => ({ fetchWheelMembers: (...a) => fetchWheelMembers(...a) }));
// La roue en 3D est remplacée par un témoin : on veut la vue, pas WebGL.
const spins = [];
vi.mock('@/components/roues/WheelStage3D.vue', () => ({
  __esModule: true,
  default: defineComponent({
    name: 'WheelStage3D',
    props: ['segments', 'highlight', 'spinRequest', 'size'],
    emits: ['done'],
    watch: { spinRequest(v) { if (v) spins.push(v); } },
    render() { return h('div', { class: 'stub-wheel', 'data-n': this.segments.length }); },
  }),
}));

const { default: WheelView } = await import('../WheelView.vue');

const member = (id, pseudo, rankId) => ({
  characterId: id, pseudo, class: 'iop', breedId: 8, sex: 0, rank: { id: rankId, name: rankId === 1 ? 'Néophyte' : 'Gardien' },
  appearance: null, rankLook: { title: 'Néophyte', ornament: 1 }, crown: null,
});
const DATA = {
  members: [member(1, 'Kaelith', 1), member(2, 'Bardrum', 1), member(3, 'Ysolde', 2)],
  ranks: [{ id: 1, name: 'Néophyte', description: '' }, { id: 2, name: 'Gardien', description: '' }],
};

async function setup() {
  setActivePinia(createPinia());
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/roue/membres', name: 'Wheel', component: { render: () => null } },
      { path: '/roue/classes', name: 'WheelClasses', component: { render: () => null } },
      { path: '/roue/nombres', name: 'NumberWheel', component: { render: () => null } },
    ],
  });
  await router.push('/roue/membres');
  const wrapper = mount(WheelView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  await flushPromises();
  return wrapper;
}

const launchButton = (w) => w.find('.wv-launch button');
const checks = (w) => w.findAll('.wv-check');

describe('WheelView', () => {
  beforeEach(() => {
    localStorage.clear();
    spins.length = 0;
    fetchWheelMembers.mockReset();
    fetchWheelMembers.mockResolvedValue(DATA);
  });
  afterEach(() => { document.body.innerHTML = ''; });

  it('liste les membres et garde le bouton inactif sous 2 parts', async () => {
    const w = await setup();
    expect(w.findAll('.wv-member')).toHaveLength(3);
    expect(w.text()).toContain('0 cochés sur 3');
    expect(launchButton(w).attributes('disabled')).toBeDefined();
    expect(w.find('.wv-status').text()).toBe('Coche au moins 2 membres pour lancer la roue.');
    await checks(w)[0].setValue(true);
    await checks(w)[1].setValue(true);
    expect(launchButton(w).attributes('disabled')).toBeUndefined();
    expect(w.find('.stub-wheel').attributes('data-n')).toBe('2');
    w.unmount();
  });

  it('une puce de rang coche ses membres ; rien ne bouge pendant un tirage', async () => {
    const w = await setup();
    const chip = w.findAll('.wv-chip').find((c) => c.text().startsWith('Néophyte'));
    await chip.trigger('click');
    expect(chip.attributes('aria-pressed')).toBe('true');
    await launchButton(w).trigger('click');
    expect(spins).toHaveLength(1);
    expect(w.find('.wv-status').text()).toBe('La roue tourne…');
    expect(checks(w).every((c) => c.attributes('disabled') !== undefined)).toBe(true);
    expect(chip.attributes('disabled')).toBeDefined();
    w.unmount();
  });

  it('retrouve la sélection gardée sur l’appareil, sans les ids disparus', async () => {
    localStorage.setItem('erebor.roues.membres.v1', JSON.stringify({ v: 1, selected: [1, 3, 42], eliminated: [3], mode: 'direct' }));
    const w = await setup();
    expect(w.text()).toContain('1 cochés sur 3');
    expect(w.find('.wv-out').text()).toBe('sorti 1ᵉʳ');
    expect(w.find('[aria-label="Mode de tirage"] [aria-checked="true"]').text()).toBe('Tirage direct');
    w.unmount();
  });

  it('une erreur montre un message et « Réessayer » ; le verrou ne montre rien de plus', async () => {
    fetchWheelMembers.mockRejectedValueOnce(new Error('réseau'));
    const w = await setup();
    expect(w.find('[role="alert"]').text()).toContain('Impossible de charger les membres');
    fetchWheelMembers.mockResolvedValueOnce(DATA);
    await w.find('[role="alert"] button').trigger('click');
    await flushPromises();
    expect(w.findAll('.wv-member')).toHaveLength(3);
    w.unmount();

    fetchWheelMembers.mockRejectedValueOnce({ response: { status: 423, data: { error: 'sealed' } } });
    const sealed = await setup();
    expect(sealed.find('[role="alert"]').exists()).toBe(false);
    sealed.unmount();
  });
});
