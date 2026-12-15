// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';

// Spec 10.1, § 10 et § 12 : un clic (ou Entrée : un vrai bouton) sur un portrait ouvre la bonne
// fiche ; Échap la ferme et rend le focus ; rien sur une page scellée ; un simple membre ne voit
// aucune action de gestion.
vi.mock('@/router', () => ({ default: { push: vi.fn(), replace: vi.fn() } }));
vi.mock('@/config/axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: {} })) }, startDisconnectPolling: vi.fn() }));
const CHARACTERS = [
  { id: 10, pseudo: 'Bardrum', ankamaPseudo: 'Bardrum#1', class: 'Enutrof', sex: 0, createdAt: '2025-01-01', rank: { id: 1, name: 'Néophyte', requiredDays: 0 }, recruiter: { id: 11, pseudo: 'Siisko', class: 'Iop', sex: 0 }, mules: [], isArchived: false },
  { id: 11, pseudo: 'Siisko', ankamaPseudo: 'Siisko#1', class: 'Iop', sex: 0, createdAt: '2020-01-01', rank: { id: 1, name: 'Néophyte', requiredDays: 0 }, recruiter: null, mules: [], isArchived: false },
];
const fetchCharacters = vi.fn(() => Promise.resolve(CHARACTERS));
vi.mock('@/services/registreApi', () => ({
  fetchCharacters: (...a) => fetchCharacters(...a),
  fetchRanks: () => Promise.resolve([{ id: 1, name: 'Néophyte', requiredDays: 0, lead: false }]),
  fetchWarningCounts: () => Promise.resolve({}),
  fetchGhostTotals: () => Promise.resolve({}),
  fetchCurrentGhostRound: () => Promise.resolve(null),
  apiError: () => 'erreur',
}));
vi.mock('@/services/profileApi', () => ({ members: { helpProfile: () => Promise.resolve({ empty: true }) } }));
vi.mock('@/services/taverneApi', () => ({ rewards: { member: () => Promise.resolve({ card: null, rewards: [], curve: [] }) } }));

const { useAuthStore } = await import('@/stores/authStore');
const { useMemberSheetStore } = await import('@/stores/memberSheetStore');
const MemberPortrait = (await import('@/components/royaume/MemberPortrait.vue')).default;
const MemberSheetHost = (await import('../MemberSheetHost.vue')).default;

function setup({ sealed = false, roles = ['ROLE_USER'] } = {}) {
  const pinia = createPinia();
  setActivePinia(pinia);
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { render: () => null } }] });
  useAuthStore().user = { username: 'moi', roles, sealed };
  const Page = defineComponent({
    setup: () => () => h('div', [
      h(MemberPortrait, { characterId: 10, pseudo: 'Bardrum', list: [10, 11] }, () => h('img', { alt: '' })),
      h(MemberPortrait, { characterId: null, pseudo: 'Un membre d’Erebor' }, () => h('img', { alt: '' })),
      h(MemberSheetHost),
    ]),
  });
  return { pinia, router, Page };
}

describe('la fiche partout', () => {
  beforeEach(() => { fetchCharacters.mockClear(); document.body.innerHTML = ''; });
  afterEach(() => { document.body.innerHTML = ''; });

  it('un portrait est un vrai bouton qui ouvre la bonne fiche, avec sa liste', async () => {
    const { pinia, router, Page } = setup();
    await router.push('/');
    const w = mount(Page, { global: { plugins: [pinia, router] }, attachTo: document.body });
    const buttons = w.findAll('button.mpo');
    expect(buttons).toHaveLength(1);
    expect(buttons[0].attributes('type')).toBe('button');
    expect(buttons[0].attributes('aria-label')).toBe('Voir la fiche de Bardrum');

    await buttons[0].trigger('click');
    await flushPromises();
    const sheet = useMemberSheetStore();
    expect([sheet.id, sheet.ids()]).toEqual([10, [10, 11]]);
    expect(fetchCharacters).toHaveBeenCalledTimes(1);
    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain('Bardrum');
    expect(router.currentRoute.value.query.fiche).toBe('10');
    w.unmount();
  });

  it('Échap ferme la fiche et rend le focus au portrait', async () => {
    const { pinia, router, Page } = setup();
    await router.push('/');
    const w = mount(Page, { global: { plugins: [pinia, router] }, attachTo: document.body });
    const portrait = w.find('button.mpo');
    portrait.element.focus();
    await portrait.trigger('click');
    await flushPromises();
    const dialog = document.body.querySelector('[role="dialog"]');
    expect(dialog).not.toBeNull();
    dialog.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    await nextTick();
    expect(useMemberSheetStore().id).toBeNull();
    expect(document.body.querySelector('[role="dialog"]')).toBeNull();
    expect(document.activeElement).toBe(portrait.element);
    expect(router.currentRoute.value.query.fiche).toBeUndefined();
    w.unmount();
  });

  it('un simple membre ne voit aucune action de gestion', async () => {
    const { pinia, router, Page } = setup();
    await router.push('/');
    const w = mount(Page, { global: { plugins: [pinia, router] }, attachTo: document.body });
    await w.find('button.mpo').trigger('click');
    await flushPromises();
    const text = document.body.querySelector('[role="dialog"]').textContent;
    expect(text).not.toContain('Renommer');
    expect(text).not.toContain('Archiver');
    w.unmount();
  });

  it('pendant une partie d’Erebordle, un clic montre le message de scellé, pas la fiche', async () => {
    const { pinia, router, Page } = setup({ sealed: true });
    await router.push('/');
    const w = mount(Page, { global: { plugins: [pinia, router] }, attachTo: document.body });
    await w.find('button.mpo').trigger('click');
    await flushPromises();
    expect(fetchCharacters).not.toHaveBeenCalled();
    expect(document.body.textContent).toContain('Les registres sont scellés');
    expect(document.body.textContent).not.toContain('Bardrum#1');
    w.unmount();
  });

  it('?fiche=<id> dans l’adresse ouvre la fiche, sur n’importe quelle page', async () => {
    const { pinia, router, Page } = setup();
    await router.push('/?fiche=11');
    const w = mount(Page, { global: { plugins: [pinia, router] }, attachTo: document.body });
    await flushPromises();
    expect(useMemberSheetStore().id).toBe(11);
    expect(document.body.querySelector('[role="dialog"]')?.textContent).toContain('Siisko');
    w.unmount();
  });
});
