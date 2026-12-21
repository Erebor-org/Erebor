// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h, ref } from 'vue';
import CharacterStuffs from '../CharacterStuffs.vue';
import LibraryLinks from '../LibraryLinks.vue';
import { provideProfileEditor } from '@/composables/useProfileEditor';

const replaceStuffs = vi.fn();
const replaceLinks = vi.fn();
vi.mock('@/services/profileApi', () => ({ me: { replaceStuffs: (...a) => replaceStuffs(...a), replaceLinks: (...a) => replaceLinks(...a) } }));

// Le saver de la page, réduit à l'essentiel : l'envoi part aussitôt.
const saver = { queue: (key, task) => task() };

function host(component, profile, props = {}) {
  const state = ref(profile);
  const Host = defineComponent({
    setup() {
      provideProfileEditor(state, saver);
      return () => h(component, { saver, ...props, ...(component === CharacterStuffs ? { character: state.value.characters[0] } : {}) });
    },
  });
  return { w: mount(Host, { attachTo: document.body }), state };
}

const stuff = (id, label, featured = false) => ({ id, label, url: `https://d-bk.net/fr/d/${id}`, featured });
const character = (stuffs) => ({ type: 'character', id: 7, pseudo: 'Siisko', class: 'Pandawa', level: 200, stuffs, dofusbookUrl: null });

beforeEach(() => {
  replaceStuffs.mockReset().mockImplementation(async (type, id, list) => ({ stuffs: list.map((s, i) => ({ id: 100 + i, ...s })), dofusbookUrl: list.find((s) => s.featured)?.url ?? null }));
  replaceLinks.mockReset().mockImplementation(async (list) => ({ links: list.map((l, i) => ({ id: 200 + i, ...l, site: 'AUTRE', siteName: 'Autre site', domain: 'x' })) }));
  document.body.innerHTML = '';
});

describe('Mes personnages et leurs stuffs', () => {
  it('« Mettre en avant » : un seul « Principal » à la fois, la liste complète part', async () => {
    const { w } = host(CharacterStuffs, { characters: [character([stuff(1, 'PvM Air 200', true), stuff(2, 'PvM Terre tank 200'), stuff(3, 'XP sagesse 168')])] });
    expect(w.findAll('.cs-badge')).toHaveLength(1);
    expect(w.text()).toContain('3 / 5');
    await w.findAll('.cs-feature')[1].trigger('click');
    await flushPromises();
    expect(replaceStuffs).toHaveBeenCalledWith('character', 7, [
      { label: 'PvM Air 200', url: 'https://d-bk.net/fr/d/1', featured: false },
      { label: 'PvM Terre tank 200', url: 'https://d-bk.net/fr/d/2', featured: false },
      { label: 'XP sagesse 168', url: 'https://d-bk.net/fr/d/3', featured: true },
    ]);
    const rows = w.findAll('.cs-row');
    expect(rows.map((r) => r.find('.cs-badge').exists())).toEqual([false, false, true]);
  });

  it('retirer le stuff mis en avant : le suivant prend sa place', async () => {
    const { w, state } = host(CharacterStuffs, { characters: [character([stuff(1, 'A', true), stuff(2, 'B')])] });
    await w.find('.cs-remove').trigger('click');
    await flushPromises();
    expect(replaceStuffs).toHaveBeenLastCalledWith('character', 7, [{ label: 'B', url: 'https://d-bk.net/fr/d/2', featured: true }]);
    expect(w.findAll('.cs-badge')).toHaveLength(1);
    expect(state.value.characters[0].dofusbookUrl).toBe('https://d-bk.net/fr/d/2');
  });

  it('l’ajout : reconnaissance en direct, « Ajouter » inactif tant que le lien ou le nom manque, masqué à 5', async () => {
    const { w } = host(CharacterStuffs, { characters: [character([])] });
    await w.find('.cs-open').trigger('click');
    const [url, label] = w.findAll('.cs-add input');
    const add = () => w.find('.cs-add button[type="submit"]');
    await url.setValue('https://barbofus.com/skins/1');
    expect(w.find('.cs-seen').text()).toBe('Un stuff est un lien Dofusbook : dofusbook.net ou d-bk.net.');
    expect(add().attributes('disabled')).toBeDefined();
    await url.setValue('https://d-bk.net/fr/d/1KjmR');
    expect(w.find('.cs-seen').text()).toMatch(/Dofusbook reconnu$/);
    expect(w.find('.cs-seen .sm').attributes('aria-hidden')).toBe('true');
    expect(add().attributes('disabled')).toBeDefined();
    await label.setValue('PvM Feu 200');
    expect(add().attributes('disabled')).toBeUndefined();
    await w.find('.cs-add').trigger('submit');
    await flushPromises();
    expect(replaceStuffs).toHaveBeenCalledWith('character', 7, [{ label: 'PvM Feu 200', url: 'https://d-bk.net/fr/d/1KjmR', featured: true }]);

    const full = host(CharacterStuffs, { characters: [character([1, 2, 3, 4, 5].map((i) => stuff(i, `S${i}`, i === 1)))] });
    expect(full.w.find('.cs-open').exists()).toBe(false);
  });

  it('un nom vidé reste affiché et rien ne part', async () => {
    const { w } = host(CharacterStuffs, { characters: [character([stuff(1, 'A', true)])] });
    await w.find('.cs-name input').setValue('   ');
    await flushPromises();
    expect(replaceStuffs).not.toHaveBeenCalled();
    expect(w.find('.cs-error').exists()).toBe(true);
  });

  it('les liens sortent en nouvel onglet, nofollow', () => {
    const { w } = host(CharacterStuffs, { characters: [character([stuff(1, 'A', true)])] });
    const a = w.find('.cs-url');
    expect([a.attributes('target'), a.attributes('rel')]).toEqual(['_blank', 'noopener noreferrer nofollow']);
  });
});

describe('Ma bibliothèque', () => {
  it('reconnaît le site en direct ; « Ajouter » inactif tant que le lien n’est pas valable', async () => {
    const { w, state } = host(LibraryLinks, { links: [] });
    const input = w.find('.ll-add input');
    const add = () => w.find('.ll-add button[type="submit"]');
    await input.setValue('http://barbofus.com/skins');
    expect(w.find('.ll-seen').text()).toBe('Lien invalide : il doit commencer par https://');
    expect(add().attributes('disabled')).toBeDefined();
    await input.setValue('https://barbofus.com/skins/42');
    expect(w.find('.ll-seen').text()).toMatch(/Barbofus reconnu$/);
    await input.setValue('https://www.monsite.fr/x');
    expect(w.find('.ll-seen').text()).toMatch(/Autre site : monsite.fr$/);
    expect(add().attributes('disabled')).toBeUndefined();
    await w.find('.ll-add').trigger('submit');
    await flushPromises();
    expect(replaceLinks).toHaveBeenCalledWith([{ label: 'Mon lien', url: 'https://www.monsite.fr/x' }]);
    expect(state.value.links[0].id).toBe(200);
  });

  it('à 6 liens, l’ajout est fermé', () => {
    const links = [1, 2, 3, 4, 5, 6].map((i) => ({ id: i, site: 'AUTRE', siteName: 'Autre site', domain: `s${i}.fr`, label: `L${i}`, url: `https://s${i}.fr` }));
    const { w } = host(LibraryLinks, { links });
    expect(w.find('.ll-add input').attributes('disabled')).toBeDefined();
    expect(w.find('.ll-add button[type="submit"]').attributes('disabled')).toBeDefined();
    expect(w.find('.ll-seen').text()).toContain('Six liens au plus');
  });
});
