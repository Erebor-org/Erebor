// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { SAVE_KEY, OLD_SAVE_KEY } from '@/utils/teamState';

// « Construis ton équipe » (spec 11, § 5 et § 9) : le bouton inactif sous 2 parts, rien ne bouge
// pendant un tirage, « Enchaîner » s'arrête à l'équipe complète, le mode de l'étape 3, « ou je la
// choisis », les tailles inactives, le but en B6 et plus, la sauvegarde et l'ancienne sauvegarde.
const spins = [];
// Lot 16 : un membre (les amis et les voyageurs n'ont ni « Dans la guilde » ni la roue des membres).
const auth = vi.hoisted(() => ({ isMember: true }));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => auth }));
vi.mock('@/components/roues/WheelStage3D.vue', () => ({
  __esModule: true,
  default: defineComponent({
    name: 'WheelStage3D',
    props: ['segments', 'highlight', 'spinRequest', 'size'],
    emits: ['done'],
    watch: { spinRequest(v) { if (v) spins.push(v); } },
    render() {
      return h('div', {
        class: 'stub-wheel',
        'data-n': this.segments.length,
        'data-hl': this.highlight,
        'data-keys': this.segments.map((s) => s.key).join(','),
      });
    },
  }),
}));

const { default: WheelClassesView } = await import('../WheelClassesView.vue');

async function setup() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/roue/membres', name: 'Wheel', component: { render: () => null } },
      { path: '/roue/classes', name: 'WheelClasses', component: { render: () => null } },
      { path: '/roue/nombres', name: 'NumberWheel', component: { render: () => null } },
    ],
  });
  await router.push('/roue/classes');
  const wrapper = mount(WheelClassesView, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  await flushPromises();
  return wrapper;
}

const wheel = (w) => w.find('.stub-wheel');
const wheelKeys = (w) => wheel(w).attributes('data-keys').split(',').filter(Boolean);
const button = (w, text) => w.findAll('button').find((b) => b.text().startsWith(text));
const launch = (w) => button(w, 'Tirer');
const status = (w) => w.find('.wt-status').text();
const cards = (w) => w.findAll('article.tsc');
const save = (state) => localStorage.setItem(SAVE_KEY, JSON.stringify({ v: 1, ...state }));

/** Fait tourner la roue jusqu'au bout : l'arrêt, puis le temps de poser le personnage. */
async function land(w) {
  const req = spins[spins.length - 1];
  w.findComponent({ name: 'WheelStage3D' }).vm.$emit('done', req.index);
  await flushPromises();
  vi.advanceTimersByTime(1000);
  await flushPromises();
}

beforeEach(() => {
  localStorage.clear();
  spins.length = 0;
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
});
afterEach(() => {
  vi.useRealTimers();
  document.body.innerHTML = '';
});

describe('Construis ton équipe', () => {
  it('part d’une B4 vide, avec les 20 classes sur la roue', async () => {
    const w = await setup();
    expect(w.find('h1').text()).toBe('Construis ton équipe');
    expect(cards(w)).toHaveLength(4);
    expect(wheel(w).attributes('data-n')).toBe('20');
    expect(launch(w).text()).toContain('Tirer le personnage 1 / 4');
    expect(status(w)).toBe('Personnage 1 sur 4 : 20 classes sur la roue');
    w.unmount();
  });

  it('le bouton est inactif sous 2 parts', async () => {
    save({ size: 4, pool: { mode: 'only', keys: ['iop'] } });
    const w = await setup();
    expect(wheel(w).attributes('data-n')).toBe('1');
    expect(launch(w).attributes('disabled')).toBeDefined();
    w.unmount();
  });

  it('ne bouge rien pendant un tirage, puis pose la classe tirée sur la place suivante', async () => {
    const w = await setup();
    await launch(w).trigger('click');
    expect(spins).toHaveLength(1);
    expect(wheel(w).attributes('data-hl')).toBe('-1');
    expect(status(w)).toBe('La roue tourne…');
    expect(launch(w).attributes('disabled')).toBeDefined();
    // Les réglages sont inactifs : la taille ne change pas.
    await button(w, 'B8').trigger('click');
    expect(cards(w)).toHaveLength(4);

    const key = wheelKeys(w)[spins[0].index];
    expect(key).toBeTruthy();
    w.findComponent({ name: 'WheelStage3D' }).vm.$emit('done', spins[0].index);
    await flushPromises();
    expect(wheel(w).attributes('data-hl')).toBe(String(spins[0].index));
    vi.advanceTimersByTime(1000);
    await flushPromises();
    expect(cards(w)[0].attributes('aria-label')).toMatch(/^Place 1 : /);
    expect(cards(w)[0].text()).toContain('Tirée');
    // Sans doublons, la classe tirée n'est plus sur la roue.
    expect(wheelKeys(w)).not.toContain(key);
    expect(wheel(w).attributes('data-n')).toBe('19');
    expect(w.findAll('.wt-chip')).toHaveLength(1);
    w.unmount();
  });

  it('« Enchaîner » s’arrête à l’équipe complète, et le bilan apparaît', async () => {
    save({ size: 3 });
    const w = await setup();
    expect(w.find('.tr').exists()).toBe(false);
    await button(w, 'Enchaîner les 3 tirages restants').trigger('click');
    for (let i = 0; i < 3; i += 1) {
      await land(w);
      vi.advanceTimersByTime(700);
      await flushPromises();
    }
    expect(spins).toHaveLength(3);
    expect(launch(w)).toBeUndefined();
    expect(button(w, 'L’équipe est complète').attributes('disabled')).toBeDefined();
    expect(w.find('.tr').exists()).toBe(true);
    vi.advanceTimersByTime(5000);
    expect(spins).toHaveLength(3);
    // La roue du dernier tirage reste, sa part en or, même quand on change de palier.
    const hl = wheel(w).attributes('data-hl');
    expect(hl).not.toBe('-1');
    await button(w, 'Niveau 200').trigger('click');
    expect(wheel(w).attributes('data-hl')).toBe(hl);
    w.unmount();
  });

  it('une classe choisie n’est jamais sur la roue, et reste devant les classes tirées', async () => {
    const w = await setup();
    await button(w, '+ Choisir une classe').trigger('click');
    const tile = w.findAll('#tcp-grid .ct-btn').find((b) => b.find('.ct-name').text() === 'Sacrieur');
    await tile.trigger('click');
    expect(wheelKeys(w)).not.toContain('sacrieur');
    expect(cards(w)[0].attributes('aria-label')).toBe('Place 1 : Sacrieur');
    expect(cards(w)[0].text()).toContain('Choisie');
    expect(launch(w).text()).toContain('Tirer le personnage 2 / 4');
    w.unmount();
  });

  it('la roue respecte le mode de l’étape 3', async () => {
    const w = await setup();
    const mode = (label) => w.findAll('.twp .seg-btn').find((b) => b.text().startsWith(label));
    await mode('Toutes, sauf').trigger('click');
    const pick = (name) => w.findAll('.twp-grid .ct-btn').find((b) => b.find('.ct-name').text() === name).trigger('click');
    await pick('Iop');
    expect(wheel(w).attributes('data-n')).toBe('19');
    expect(wheelKeys(w)).not.toContain('iop');

    // « Seulement… » garde la sélection : Iop, puis Xélor et Ouginak.
    await mode('Seulement').trigger('click');
    await pick('Iop');
    await pick('Xélor');
    await pick('Ouginak');
    expect(wheelKeys(w).sort()).toEqual(['ouginak', 'xelor']);
    expect(w.find('.twp-sum').text()).toContain('Xélor et Ouginak');
    w.unmount();
  });

  it('« ou je la choisis » ouvre le sélecteur de l’étape 2', async () => {
    const w = await setup();
    expect(w.find('#tcp-grid').exists()).toBe(false);
    await button(w, 'ou je la choisis').trigger('click');
    await flushPromises();
    expect(w.find('#tcp-grid').exists()).toBe(true);
    w.unmount();
  });

  it('les tailles plus petites que les classes choisies sont inactives', async () => {
    save({ size: 4, slots: [{ cls: 'iop', chosen: true, sex: 0 }, { cls: 'cra', chosen: true, sex: 1 }, { cls: 'feca', chosen: true, sex: 0 }] });
    const w = await setup();
    expect(button(w, 'Solo').attributes('disabled')).toBeDefined();
    expect(button(w, 'Duo').attributes('disabled')).toBeDefined();
    expect(button(w, 'Trio').attributes('disabled')).toBeUndefined();
    // Passer en Trio coupe l'équipe sans perdre de classe choisie.
    await button(w, 'Trio').trigger('click');
    expect(cards(w)).toHaveLength(3);
    expect(w.find('.wt-count').text()).toBe('3 / 3');
    w.unmount();
  });

  it('le but de l’équipe n’apparaît qu’en B6 et plus', async () => {
    const w = await setup();
    expect(w.text()).not.toContain('But de l’équipe');
    await button(w, 'B6').trigger('click');
    expect(w.text()).toContain('But de l’équipe');
    w.unmount();
  });

  it('reprend l’ancienne sauvegarde de la roue des classes', async () => {
    localStorage.setItem(OLD_SAVE_KEY, JSON.stringify({ v: 1, off: ['iop', 'cra'] }));
    const w = await setup();
    expect(wheel(w).attributes('data-n')).toBe('18');
    expect(wheelKeys(w)).not.toContain('iop');
    expect(localStorage.getItem(OLD_SAVE_KEY)).toBeNull();
    w.unmount();
  });

  it('garde l’équipe sur l’appareil', async () => {
    const w = await setup();
    await button(w, 'B5').trigger('click');
    w.unmount();
    const again = await setup();
    expect(cards(again)).toHaveLength(5);
    again.unmount();
  });
});
