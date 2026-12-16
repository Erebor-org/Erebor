// @vitest-environment jsdom
import { afterEach, describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import { nextTick } from 'vue';
import ErSelect from '../ErSelect.vue';
import ErDateField from '../ErDateField.vue';
import ErDuration from '../ErDuration.vue';

// Les champs du site à la place des <select> et des calendriers du système : mêmes valeurs,
// mêmes usages au clavier, dans la DA Royaume.
let wrappers = [];
function mountIn(component, props) {
  const w = mount(component, { props, attachTo: document.body });
  wrappers.push(w);
  return w;
}
afterEach(() => {
  wrappers.forEach((w) => w.unmount());
  wrappers = [];
  document.body.innerHTML = '';
});
const pop = (sel) => document.body.querySelector(sel);
const key = (el, k) => el.dispatchEvent(new KeyboardEvent('keydown', { key: k, bubbles: true, cancelable: true }));

const RANKS = [
  { value: '', label: 'Tous les rangs' },
  { value: 1, label: 'Écuyer', group: 'Ancienneté' },
  { value: 2, label: 'Chevalier', group: 'Ancienneté' },
  { value: 3, label: 'Enrôleur', group: 'Fonction', hint: '3 membres' },
];

describe('ErSelect', () => {
  it('montre le choix courant ; null et « » valent l’option « Tous… »', () => {
    const w = mountIn(ErSelect, { modelValue: null, options: RANKS, ariaLabel: 'Rang' });
    const trigger = w.find('[role="combobox"]');
    expect(trigger.text()).toContain('Tous les rangs');
    expect(trigger.attributes('aria-expanded')).toBe('false');
  });

  it('s’ouvre, se parcourt au clavier et choisit avec Entrée', async () => {
    const w = mountIn(ErSelect, { modelValue: '', options: RANKS, ariaLabel: 'Rang' });
    const trigger = w.find('[role="combobox"]');
    await trigger.trigger('keydown', { key: 'ArrowDown' });
    await nextTick();
    expect(trigger.attributes('aria-expanded')).toBe('true');
    expect(pop('[role="listbox"]')).not.toBeNull();
    expect([...document.body.querySelectorAll('.ers-group')].map((g) => g.textContent)).toEqual(['Ancienneté', 'Fonction']);
    const list = pop('.ers-pop');
    key(list, 'ArrowDown');
    key(list, 'ArrowDown');
    await nextTick();
    expect(pop('.ers-option.is-active').textContent).toContain('Chevalier');
    key(list, 'Enter');
    await nextTick();
    expect(w.emitted('update:modelValue')).toEqual([[2]]);
    expect(w.emitted('change')).toEqual([[2]]);
    expect(trigger.attributes('aria-expanded')).toBe('false');
  });

  it('Échap ferme sans remonter : la fiche d’un membre ne change pas de membre', async () => {
    const w = mountIn(ErSelect, { modelValue: 1, options: RANKS, ariaLabel: 'Rang' });
    let bubbled = 0;
    document.body.addEventListener('keydown', () => { bubbled += 1; });
    await w.find('[role="combobox"]').trigger('click');
    await nextTick();
    key(pop('.ers-pop'), 'ArrowRight');
    key(pop('.ers-pop'), 'Escape');
    await nextTick();
    expect(bubbled).toBe(0);
    expect(w.find('[role="combobox"]').attributes('aria-expanded')).toBe('false');
    expect(w.emitted('update:modelValue')).toBeUndefined();
  });

  it('une lettre sur le champ fermé choisit l’option suivante qui commence ainsi', async () => {
    const w = mountIn(ErSelect, { modelValue: '', options: RANKS, ariaLabel: 'Rang' });
    await w.find('[role="combobox"]').trigger('keydown', { key: 'e' });
    expect(w.emitted('update:modelValue')).toEqual([[1]]); // « Écuyer » : les accents ne comptent pas
  });

  it('cherche sans accents au-delà de douze options', async () => {
    const options = Array.from({ length: 14 }, (_, i) => ({ value: i, label: `Membre ${i}` }));
    options.push({ value: 99, label: 'Éliatrope' });
    const w = mountIn(ErSelect, { modelValue: null, options, ariaLabel: 'Membre' });
    await w.find('[role="combobox"]').trigger('click');
    await nextTick();
    const input = pop('.ers-search-input');
    expect(document.activeElement).toBe(input);
    input.value = 'elia';
    input.dispatchEvent(new Event('input'));
    await nextTick();
    expect([...document.body.querySelectorAll('[role="option"]')].map((o) => o.textContent.trim())).toEqual(['Éliatrope']);
  });

  it('garde la validation des formulaires quand il est requis', () => {
    const w = mountIn(ErSelect, { modelValue: null, options: RANKS.slice(1), required: true, ariaLabel: 'Recruteur' });
    expect(w.find('.ers-native').element.required).toBe(true);
    expect(w.find('.ers-native').element.validity.valid).toBe(false);
    expect(w.find('[role="combobox"]').text()).toContain('Choisir…');
  });

  it('une option désactivée ne se choisit pas', async () => {
    const w = mountIn(ErSelect, { modelValue: 'ROLE_DAMS', options: [{ value: 'ROLE_DAMS', label: 'Dams', disabled: true }, { value: 'ROLE_USER', label: 'Membre' }], ariaLabel: 'Rôle' });
    await w.find('[role="combobox"]').trigger('click');
    await nextTick();
    pop('[role="option"][aria-disabled="true"]').click();
    expect(w.emitted('update:modelValue')).toBeUndefined();
  });
});

describe('ErDateField', () => {
  it('choisit un jour, garde l’heure par défaut, puis l’heure et les minutes', async () => {
    const w = mountIn(ErDateField, { modelValue: '2026-12-20T21:00', ariaLabel: 'Début' });
    expect(w.find('.erd-trigger').text()).toContain('dim. 20 déc. 2026 · 21 h');
    await w.find('.erd-trigger').trigger('click');
    await nextTick();
    expect(pop('.erd-month').textContent).toContain('décembre 2026');
    expect(pop('.erd-day.is-selected').getAttribute('aria-label')).toBe('dimanche 20 décembre 2026');
    pop('[aria-label="vendredi 25 décembre 2026"]').click();
    await nextTick();
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['2026-12-25T21:00']);
    await w.setProps({ modelValue: '2026-12-25T21:00' });
    pop('[aria-label="19 heures"]').click();
    await w.setProps({ modelValue: w.emitted('update:modelValue').at(-1)[0] });
    pop('[aria-label="30 minutes"]').click();
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['2026-12-25T19:30']);
  });

  it('se parcourt au clavier : flèches, pages pour les mois', async () => {
    const w = mountIn(ErDateField, { modelValue: '2026-12-25T19:30', ariaLabel: 'Début' });
    await w.find('.erd-trigger').trigger('click');
    await nextTick();
    const grid = pop('.erd-grid');
    key(grid, 'ArrowRight');
    await nextTick();
    key(grid, 'ArrowDown');
    await nextTick();
    key(grid, 'PageDown');
    await nextTick();
    expect(pop('.erd-month').textContent).toContain('février 2027');
    expect(document.activeElement.getAttribute('aria-label')).toBe('mardi 2 février 2027');
    document.activeElement.click();
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['2027-02-02T19:30']);
  });

  it('en mode date, un jour suffit, et les bornes désactivent les autres', async () => {
    const w = mountIn(ErDateField, { modelValue: '', mode: 'date', min: '2026-12-10', max: '2026-12-20', ariaLabel: 'Du' });
    expect(w.find('.erd-trigger').text()).toContain('Choisir une date');
    await w.find('.erd-trigger').trigger('click');
    await nextTick();
    expect(pop('.erd-time')).toBeNull();
    expect(pop('[aria-label="mercredi 9 décembre 2026"]')?.disabled ?? true).toBe(true);
    pop('[aria-label="samedi 12 décembre 2026"]').click();
    await nextTick();
    expect(w.emitted('update:modelValue')).toEqual([['2026-12-12']]);
    expect(w.find('.erd-trigger').attributes('aria-expanded')).toBe('false');
  });

  it('s’efface quand il n’est pas requis', async () => {
    const w = mountIn(ErDateField, { modelValue: '2026-12-20T21:00', ariaLabel: 'Fin des inscriptions' });
    await w.find('.erd-trigger').trigger('click');
    await nextTick();
    pop('.erd-link').click();
    expect(w.emitted('update:modelValue').at(-1)).toEqual(['']);
  });
});

describe('ErDuration', () => {
  it('propose les durées courantes et règle au quart d’heure', async () => {
    const w = mountIn(ErDuration, { modelValue: 60, startsAt: '2026-12-25T19:30' });
    expect(w.find('.erdu-end').text()).toBe('fin à 20 h 30');
    expect(w.find('[aria-pressed="true"]').text()).toBe('1 h');
    await w.findAll('.erdu-chip').find((c) => c.text() === '2 h').trigger('click');
    expect(w.emitted('update:modelValue')).toEqual([[120]]);
    await w.find('[aria-label="Quinze minutes de plus"]').trigger('click');
    expect(w.emitted('update:modelValue').at(-1)).toEqual([75]);
  });

  it('dit quand l’événement finit le lendemain et ne descend pas sous le minimum', async () => {
    const w = mountIn(ErDuration, { modelValue: 15, startsAt: '2026-12-25T23:30' });
    expect(w.find('.erdu-end').text()).toBe('fin à 23 h 45');
    expect(w.find('[aria-label="Quinze minutes de moins"]').element.disabled).toBe(true);
    await w.setProps({ modelValue: 60 });
    expect(w.find('.erdu-end').text()).toBe('fin à 0 h 30 le lendemain');
  });
});
