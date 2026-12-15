// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';

// La page Apparence (spec 10, § 6 ; décision du 15 décembre 2026) : sans ornement ni titre
// équipé, on porte ceux de son rang d'ancienneté ; la liste s'ouvre sur ce qui est obtenu.
const update = vi.fn();
const get = vi.fn();
const catalog = vi.fn();
vi.mock('@/services/taverneApi', () => ({
  appearance: { get: (...a) => get(...a), update: (...a) => update(...a), favorites: vi.fn() },
  rewards: { catalog: (...a) => catalog(...a) },
  taverneError: () => 'erreur',
}));
// La scène et les tuiles sont remplacées par des témoins : on veut la vue.
vi.mock('@/components/taverne/PedestalStage.vue', () => ({
  __esModule: true,
  default: defineComponent({
    name: 'PedestalStage',
    props: ['pseudo', 'title', 'ornament', 'skin', 'breedId', 'sex', 'ornamentWidth', 'replay'],
    render() { return h('div', { class: 'stub-stage', 'data-ornament': this.ornament, 'data-title': this.title }); },
  }),
}));
vi.mock('@/components/taverne/RewardTile.vue', () => ({
  __esModule: true,
  default: defineComponent({
    name: 'RewardTile',
    props: ['item', 'kind', 'pseudo', 'gender', 'trying', 'equipped', 'favorite'],
    emits: ['try', 'equip', 'favorite'],
    render() {
      return h('button', {
        class: ['stub-tile', { 'is-equipped': this.equipped }],
        'data-code': this.item.code,
        onClick: () => this.$emit('try', this.item),
        onDblclick: () => this.$emit('equip', this.item),
      });
    },
  }),
}));

const { default: AppearanceView } = await import('../taverne/AppearanceView.vue');

const item = (code, category, ornament, owned, titleM = code) => ({
  code, category, ornament, owned, titleM, titleF: titleM, hasTitle: true, rarity: 'COMMUN', tier: 1, secret: false,
});
const CATALOG = [
  item('RANG_NEOPHYTE', 'Assiduité', 1, true, 'Néophyte'),
  item('RANG_GARDIEN', 'Assiduité', 23, true, 'Gardien'),
  item('RANG_LEGENDE', 'Assiduité', 80, false, 'Légende'),
  item('ENTRAIDE_1', 'Entraide', 177, true, 'Recrue de guilde'),
  item('SCORE_1', 'Jeux', 4, false, 'Score honorable'),
];
const ME = {
  skin: '80_0', titleCode: null, ornamentCode: null, titleGender: 'M', favorites: [], ladderHidden: false, rankCode: 'RANG_GARDIEN',
  card: { pseudo: 'Kaelith', class: 'iop', breedId: 8, sex: 0 }, skins: [{ code: '80_0', sex: 0, n: 0 }],
};

async function setup(me = ME) {
  get.mockResolvedValue(structuredClone(me));
  catalog.mockResolvedValue({ items: CATALOG });
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] });
  const wrapper = mount(AppearanceView, { global: { plugins: [router] } });
  await flushPromises();
  return wrapper;
}

const tiles = (w) => w.findAll('.stub-tile').map((t) => t.attributes('data-code'));
const stage = (w) => w.find('.stub-stage');
const ornamentRow = (w) => w.findAll('.av-row')[2];

describe('AppearanceView', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    window.matchMedia = () => ({ matches: false, addEventListener() {}, removeEventListener() {} });
  });

  it('porte le titre et l’ornement du rang quand rien n’est équipé', async () => {
    const w = await setup();
    expect(stage(w).attributes('data-ornament')).toBe('23');
    expect(stage(w).attributes('data-title')).toBe('Gardien');
    expect(ornamentRow(w).text()).toContain('Gardien');
    expect(ornamentRow(w).text()).toContain('celui de ton rang');
    expect(w.find('.stub-tile.is-equipped').attributes('data-code')).toBe('RANG_GARDIEN');
  });

  it('s’ouvre sur les ornements obtenus, et « Tout » montre le reste', async () => {
    const w = await setup();
    const owned = w.findAll('.av-filters button').find((b) => b.text() === 'Obtenus');
    expect(owned.attributes('aria-pressed')).toBe('true');
    expect(tiles(w)).toEqual(['RANG_NEOPHYTE', 'RANG_GARDIEN', 'ENTRAIDE_1']);
    await w.findAll('.av-filters button').find((b) => b.text() === 'Tout').trigger('click');
    expect(tiles(w)).toEqual(expect.arrayContaining(['RANG_LEGENDE', 'SCORE_1']));
  });

  it('un ornement choisi remplace celui du rang, et l’on peut revenir au rang', async () => {
    const w = await setup({ ...ME, ornamentCode: 'ENTRAIDE_1' });
    expect(stage(w).attributes('data-ornament')).toBe('177');
    expect(stage(w).attributes('data-title')).toBe('Gardien');
    expect(ornamentRow(w).text()).not.toContain('celui de ton rang');

    update.mockResolvedValue(structuredClone(ME));
    const back = ornamentRow(w).findAll('button').find((b) => b.text() === 'Remettre celui du rang');
    await back.trigger('click');
    expect(stage(w).attributes('data-ornament')).toBe('23');
    await w.findAll('.av-actions button').find((b) => b.text() === 'Équiper').trigger('click');
    expect(update).toHaveBeenCalledWith({ ornamentCode: null });
  });
});
