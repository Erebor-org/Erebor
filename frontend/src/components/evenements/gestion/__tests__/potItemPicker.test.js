// @vitest-environment jsdom
import { describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import PotItemPicker from '../PotItemPicker.vue';

const COIFFE = { id: 2, name: 'Coiffe du Bouftou', type: 'Chapeau', image: '/dofus/images/items/102.webp?v=1' };

async function typed(wrapper, text) {
  const input = wrapper.get('input[role="combobox"]');
  await input.setValue(text);
  vi.advanceTimersByTime(200);
  await flushPromises();
  return input;
}

describe('PotItemPicker', () => {
  it('propose les objets du jeu et un lot libre, et ajoute l’objet choisi', async () => {
    vi.useFakeTimers();
    const search = vi.fn().mockResolvedValue({ items: [COIFFE] });
    const wrapper = mount(PotItemPicker, { props: { modelValue: [], search } });

    await typed(wrapper, 'coiffe bou');
    expect(search).toHaveBeenCalledWith('coiffe bou');
    const options = wrapper.findAll('[role="option"]');
    expect(options).toHaveLength(2);
    expect(options[0].text()).toBe('Coiffe du Bouftou Chapeau');
    expect(options[1].text()).toContain('Ajouter « coiffe bou » comme lot libre');

    await options[0].trigger('mousedown');
    expect(wrapper.emitted('update:modelValue')[0][0]).toEqual([{ ...COIFFE, quantity: 1 }]);
    vi.useRealTimers();
  });

  it('additionne un objet déjà présent, change la quantité et retire', async () => {
    vi.useFakeTimers();
    const search = vi.fn().mockResolvedValue({ items: [COIFFE] });
    const wrapper = mount(PotItemPicker, { props: { modelValue: [{ ...COIFFE, quantity: 2 }, { id: null, name: 'Un tour en donjon', type: null, image: null, quantity: 1 }], search } });

    const input = await typed(wrapper, 'coiffe');
    await input.trigger('keydown', { key: 'Enter' });
    expect(wrapper.emitted('update:modelValue')[0][0][0].quantity).toBe(3);

    await wrapper.findAll('input[type="number"]')[1].setValue('5');
    expect(wrapper.emitted('update:modelValue')[1][0][1].quantity).toBe(5);

    await wrapper.get('button[aria-label="Retirer Un tour en donjon"]').trigger('click');
    expect(wrapper.emitted('update:modelValue')[2][0].map((i) => i.name)).toEqual(['Coiffe du Bouftou']);
    expect(wrapper.text()).toContain('Lot libre');
    vi.useRealTimers();
  });
});
