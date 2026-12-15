// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';

// Les roues des classes et des nombres (spec 11, § 5, § 6 et § 9) : le bouton inactif sous
// 2 parts, rien ne bouge pendant un tirage, la sauvegarde des classes, la validation de la plage.
const spins = [];
vi.mock('@/components/roues/WheelStage3D.vue', () => ({
  __esModule: true,
  default: defineComponent({
    name: 'WheelStage3D',
    props: ['segments', 'highlight', 'spinRequest', 'size'],
    emits: ['done'],
    watch: { spinRequest(v) { if (v) spins.push(v); } },
    render() { return h('div', { class: 'stub-wheel', 'data-n': this.segments.length, 'data-hl': this.highlight }); },
  }),
}));

const { default: WheelClassesView } = await import('../WheelClassesView.vue');
const { default: NumberWheelView } = await import('../NumberWheelView.vue');

async function setup(view, path) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/roue/membres', name: 'Wheel', component: { render: () => null } },
      { path: '/roue/classes', name: 'WheelClasses', component: { render: () => null } },
      { path: '/roue/nombres', name: 'NumberWheel', component: { render: () => null } },
    ],
  });
  await router.push(path);
  const wrapper = mount(view, { global: { plugins: [router] }, attachTo: document.body });
  await flushPromises();
  await flushPromises();
  return wrapper;
}

const wheel = (w) => w.find('.stub-wheel');
const launch = (w) => w.findAll('button').find((b) => b.text().startsWith('Lancer la roue'));

beforeEach(() => {
  localStorage.clear();
  spins.length = 0;
});

describe('WheelClassesView', () => {
  it('met les 20 classes sur la roue, et n’en lance pas moins de 2', async () => {
    const w = await setup(WheelClassesView, '/roue/classes');
    expect(w.findAll('.wc-tile')).toHaveLength(20);
    expect(wheel(w).attributes('data-n')).toBe('20');
    expect(w.text()).toContain('20 sur 20');

    await w.findAll('button').find((b) => b.text() === 'Aucune').trigger('click');
    expect(wheel(w).attributes('data-n')).toBe('0');
    expect(launch(w).attributes('disabled')).toBeDefined();
    expect(w.find('.wc-status').text()).toBe('Garde au moins 2 classes.');
    w.unmount();
  });

  it('garde les classes retirées sur l’appareil', async () => {
    const w = await setup(WheelClassesView, '/roue/classes');
    const iop = w.findAll('.wc-tile').find((t) => t.text() === 'Iop');
    await iop.trigger('click');
    expect(iop.attributes('aria-pressed')).toBe('false');
    expect(iop.attributes('title')).toBe('Iop · Dommages au corps à corps');
    expect(JSON.parse(localStorage.getItem('erebor.roues.classes.v1'))).toEqual({ off: ['iop'], v: 1 });
    w.unmount();

    const again = await setup(WheelClassesView, '/roue/classes');
    expect(again.text()).toContain('19 sur 20');
    expect(again.findAll('.wc-tile').find((t) => t.text() === 'Iop').attributes('aria-pressed')).toBe('false');
    again.unmount();
  });

  it('ne bouge rien pendant un tirage, puis montre la classe tirée', async () => {
    const w = await setup(WheelClassesView, '/roue/classes');
    await launch(w).trigger('click');
    expect(spins).toHaveLength(1);
    expect(wheel(w).attributes('data-hl')).toBe('-1');
    expect(w.find('.wc-status').text()).toBe('La roue tourne…');
    // Les tuiles sont inactives : un clic ne retire rien.
    await w.findAll('.wc-tile')[0].trigger('click');
    expect(wheel(w).attributes('data-n')).toBe('20');
    expect(launch(w).attributes('disabled')).toBeDefined();

    w.findComponent({ name: 'WheelStage3D' }).vm.$emit('done', spins[0].index);
    await flushPromises();
    expect(wheel(w).attributes('data-hl')).toBe(String(spins[0].index));
    expect(w.find('.cr-plate').exists()).toBe(true);
    expect(w.find('.wc-status').text()).toMatch(/^Classe tirée : /);
    expect(w.findAll('.wc-chip')).toHaveLength(1);
    w.unmount();
  });

  it('change d’apparence sans toucher au tirage', async () => {
    const w = await setup(WheelClassesView, '/roue/classes');
    await launch(w).trigger('click');
    w.findComponent({ name: 'WheelStage3D' }).vm.$emit('done', spins[0].index);
    await flushPromises();
    const swap = () => w.findAll('button').find((b) => b.text() === 'Changer d’apparence');
    const src = () => w.find('.cr-img').attributes('src');
    const before = src();
    expect(swap().attributes('aria-pressed')).toBe('false');
    await swap().trigger('click');
    expect(swap().attributes('aria-pressed')).toBe('true');
    expect(src()).not.toBe(before);
    expect(spins).toHaveLength(1);
    expect(w.findAll('.wc-chip')).toHaveLength(1);
    w.unmount();
  });
});

describe('NumberWheelView', () => {
  it('part de 6 à 30', async () => {
    const w = await setup(NumberWheelView, '/roue/nombres');
    expect(w.find('#wn-min').element.value).toBe('6');
    expect(w.find('#wn-max').element.value).toBe('30');
    expect(wheel(w).attributes('data-n')).toBe('25');
    expect(w.find('.wn-status').text()).toBe('De 6 à 30, bornes comprises');
    w.unmount();
  });

  it('valide la plage et bloque le bouton tant qu’elle est fausse', async () => {
    const w = await setup(NumberWheelView, '/roue/nombres');
    const max = w.find('#wn-max');
    await max.setValue('6');
    await max.trigger('change');
    expect(w.find('[role="alert"]').text()).toBe('La borne « À » doit être plus grande que « De ».');
    expect(launch(w).attributes('disabled')).toBeDefined();

    await max.setValue('500');
    await max.trigger('change');
    expect(w.find('[role="alert"]').text()).toBe('La roue prend 200 nombres au plus (ici 495).');
    expect(launch(w).attributes('disabled')).toBeDefined();

    await max.setValue('20000');
    await max.trigger('change');
    expect(max.element.value).toBe('9999');

    await w.findAll('.wn-chip').find((b) => b.text() === '1 à 100').trigger('click');
    expect(w.find('[role="alert"]').exists()).toBe(false);
    expect(w.findAll('.wn-chip').find((b) => b.text() === '1 à 100').attributes('aria-pressed')).toBe('true');
    expect(wheel(w).attributes('data-n')).toBe('100');
    expect(w.text()).toContain('Sous le pointeur');
    expect(launch(w).attributes('disabled')).toBeUndefined();
    w.unmount();
  });

  it('ne bouge rien pendant un tirage, puis grave le nombre tiré', async () => {
    const w = await setup(NumberWheelView, '/roue/nombres');
    await launch(w).trigger('click');
    expect(w.find('#wn-min').attributes('disabled')).toBeDefined();
    await w.findAll('.wn-chip').find((b) => b.text() === '1 à 6').trigger('click');
    expect(wheel(w).attributes('data-n')).toBe('25');

    w.findComponent({ name: 'WheelStage3D' }).vm.$emit('done', spins[0].index);
    await flushPromises();
    const n = 6 + spins[0].index;
    expect(w.find('.wn-num').text()).toBe(String(n));
    expect(w.find('.wn-line').text()).toBe('tiré entre 6 et 30');
    expect(w.find('.wn-status').text()).toBe(`Nombre tiré : ${n}`);
    expect(w.findAll('.wn-hchip').map((c) => c.text())).toEqual([String(n)]);
    w.unmount();
  });
});
