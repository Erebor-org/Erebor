// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';

// La fiche de classe (spec 11, § 5.8) : 4 voies (le Bellaphone « à venir »), « Leveling » et
// « À 200 » d'après classRoles, « Dans la guilde » (cache de 5 minutes, 423 pendant Erebordle),
// fermeture par Échap avec retour du focus.
const fetchClassStuffs = vi.fn();
// Lot 16 : un membre (les amis et les voyageurs n'ont ni « Dans la guilde » ni la roue des membres).
const auth = vi.hoisted(() => ({ isMember: true }));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => auth }));
vi.mock('@/services/wheelApi', () => ({ fetchClassStuffs: (...a) => fetchClassStuffs(...a) }));

const { default: ClassSheet, clearClassSheetCache } = await import('../ClassSheet.vue');

const Host = defineComponent({
  props: { initial: { type: String, default: null } },
  setup(props) {
    const key = ref(props.initial);
    return { key };
  },
  render() {
    return h('div', [
      h('button', { id: 'opener', onClick: () => { this.key = 'sacrieur'; } }, 'Fiche'),
      h(ClassSheet, { classKey: this.key, onClose: () => { this.key = null; } }),
    ]);
  },
});

const sheet = () => document.querySelector('.csh');
const rows = () => [...document.querySelectorAll('.csh-table tbody tr')].map((tr) => [...tr.querySelectorAll('th, td')].map((c) => c.textContent.trim()));

beforeEach(() => {
  clearClassSheetCache();
  fetchClassStuffs.mockReset();
  fetchClassStuffs.mockResolvedValue({
    count: 3,
    stuffs: [
      { characterId: 1, pseudo: 'Kaelith', mule: false, level: 200, element: 'terre', label: 'PvM Terre 200', url: 'https://d-bk.net/fr/d/1' },
      { characterId: 2, pseudo: 'Mulette', mule: true, level: 150, element: 'eau', label: 'Eau · niveau 150', url: 'https://www.dofusbook.net/fr/equipement/2' },
    ],
  });
});
afterEach(() => {
  document.body.innerHTML = '';
});

describe('ClassSheet', () => {
  it('montre les 4 voies, « Leveling » et « À 200 », et la note multi-élément', async () => {
    const w = mount(Host, { attachTo: document.body });
    await w.find('#opener').trigger('click');
    await flushPromises();
    expect(sheet().getAttribute('role')).toBe('dialog');
    expect(document.querySelector('#csh-title').textContent).toBe('Sacrieur');
    expect(rows()).toEqual([
      ['Terre', 'zone en mêlée, vol de vie de masse', 'oui', 'oui'],
      ['Feu', 'zone courte, poussée, limite les soins', '–', '–'],
      ['Eau', 'courte portée, attire pour les zones', 'oui', 'oui'],
      ['Air', 'mêlée, un peu de placement', '–', '–'],
    ]);
    expect(sheet().textContent).toContain('Multi-élément : 1 / 4');
    w.unmount();
  });

  it('le Bellaphone : leveling Eau ou Feu, le reste « à venir »', async () => {
    const w = mount(Host, { props: { initial: 'bellaphone' }, attachTo: document.body });
    await flushPromises();
    expect(rows()).toEqual([
      ['Terre', 'à venir', '–', 'à venir'],
      ['Feu', 'à venir', 'oui', 'à venir'],
      ['Eau', 'à venir', 'oui', 'à venir'],
      ['Air', 'à venir', '–', 'à venir'],
    ]);
    expect(sheet().textContent).toContain('Multi-élément : à venir');
    w.unmount();
  });

  it('« Dans la guilde » : le compte, les stuffs mis en avant avec leur nom (mules comprises), et un cache de 5 minutes', async () => {
    const w = mount(Host, { attachTo: document.body });
    await w.find('#opener').trigger('click');
    await flushPromises();
    expect(fetchClassStuffs).toHaveBeenCalledWith(11);
    expect(sheet().textContent).toContain('3 membres jouent Sacrieur');
    const links = [...document.querySelectorAll('.csh-stuff a')];
    expect(links.map((a) => a.getAttribute('href'))).toEqual(['https://d-bk.net/fr/d/1', 'https://www.dofusbook.net/fr/equipement/2']);
    expect(links.every((a) => a.target === '_blank' && a.rel === 'noopener noreferrer nofollow')).toBe(true);
    expect([...document.querySelectorAll('.csh-stuff-what')].map((e) => e.textContent)).toEqual(['PvM Terre 200', 'Eau · niveau 150']);
    expect(document.querySelectorAll('.csh-mule')).toHaveLength(1);

    document.querySelector('.csh-close').click();
    await flushPromises();
    await w.find('#opener').trigger('click');
    await flushPromises();
    expect(fetchClassStuffs).toHaveBeenCalledTimes(1);
    w.unmount();
  });

  it('pendant une partie d’Erebordle, un message remplace la liste', async () => {
    fetchClassStuffs.mockRejectedValue({ response: { status: 423, data: { error: 'sealed' } } });
    const w = mount(Host, { attachTo: document.body });
    await w.find('#opener').trigger('click');
    await flushPromises();
    expect(sheet().textContent).toContain('Les registres sont scellés');
    expect(document.querySelector('.csh-stuffs')).toBeNull();
    w.unmount();
  });

  it('le focus va au titre ; Échap ferme et rend le focus au bouton d’origine', async () => {
    const w = mount(Host, { attachTo: document.body });
    const opener = document.querySelector('#opener');
    opener.focus();
    await w.find('#opener').trigger('click');
    await flushPromises();
    expect(document.activeElement.id).toBe('csh-title');
    sheet().dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    expect(sheet()).toBeNull();
    expect(document.activeElement).toBe(opener);
    w.unmount();
  });

  it('un ami ou un voyageur n’a pas « Dans la guilde », et rien n’est demandé au serveur', async () => {
    auth.isMember = false;
    const w = mount(Host, { props: { initial: 'sacrieur' }, attachTo: document.body });
    await flushPromises();
    expect(sheet().textContent).not.toContain('Dans la guilde');
    expect(fetchClassStuffs).not.toHaveBeenCalled();
    w.unmount();
    auth.isMember = true;
  });
});
