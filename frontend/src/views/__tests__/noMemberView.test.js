// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';

// Correctif des accès : la page d'un compte sans membre actif, et ce qui y mène.
const get = vi.fn();
const replace = vi.fn();
const push = vi.fn();
vi.mock('@/config/axios', () => ({ default: { get: (...a) => get(...a) }, startDisconnectPolling: vi.fn() }));
vi.mock('@/router', () => ({ default: { push: (...a) => push(...a), currentRoute: { value: { path: '/' } } } }));
vi.mock('vue-router', () => ({ useRouter: () => ({ replace }), useRoute: () => ({ query: {} }) }));

const user = (member, more = {}) => ({ username: 'corbalt', roles: ['ROLE_USER'], characterId: 7, character: { id: 7, pseudo: 'Corbalt', circle: 'GUILDE' }, ...more, ...(member === undefined ? {} : { member }) });
let wrapper;
async function open(stored, answer) {
  localStorage.setItem('token', 't');
  localStorage.setItem('user', JSON.stringify(stored));
  get.mockResolvedValue({ data: answer });
  const { default: View } = await import('@/views/NoMemberView.vue');
  wrapper = mount(View);
  await flushPromises();
  return wrapper;
}

describe('compte sans membre actif', () => {
  beforeEach(() => {
    vi.resetModules();
    vi.useFakeTimers();
    [get, replace, push].forEach((f) => f.mockReset());
    localStorage.clear();
    setActivePinia(createPinia());
  });
  afterEach(() => {
    wrapper?.unmount();
    vi.useRealTimers();
  });

  it('explique quoi faire, et reste là tant que la fiche est archivée', async () => {
    const w = await open(user(false), user(false));
    expect(w.text()).toContain('Ton compte n\'est relié à aucun membre actif d\'Erebor');
    expect(w.text()).toContain('demande à un enrôleur de réactiver ta fiche');
    expect(replace).not.toHaveBeenCalled();
  });

  it('rouvre le site tout seul quand la fiche est réactivée', async () => {
    await open(user(false), user(false));
    get.mockResolvedValue({ data: user(true) });
    await vi.advanceTimersByTimeAsync(60_000);
    expect(replace).toHaveBeenCalledWith('/accueil');
  });

  it('sans personnage : les trois chemins, et la demande refusée est expliquée', async () => {
    const none = { characterId: null, character: null, request: { state: 'REFUSEE', kind: 'MEMBRE', pseudo: 'Nyxelle' } };
    const w = await open(user(false, none), user(false, none));
    expect(w.text()).toContain('Qui frappe à la porte ?');
    expect(w.text()).toContain('n\'a pas reconnu « Nyxelle »');
    expect(w.text()).not.toContain('Discord, ta présence');
  });

  it('une demande en attente : le nom, et rien à refaire', async () => {
    const pending = { characterId: null, character: null, request: { state: 'EN_ATTENTE', kind: 'MEMBRE', pseudo: 'Nyxelle', class: 'cra', sex: 1, createdAt: new Date().toISOString() } };
    const w = await open(user(false, pending), user(false, pending));
    expect(w.text()).toContain('Un enrôleur va te répondre');
    expect(w.text()).toContain('Nyxelle');
    expect(w.text()).not.toContain('Qui frappe');
  });

  it('demande en attente et site ouvert aux voyageurs : « Voir le site » (lot 16)', async () => {
    const pending = (open) => ({ characterId: null, character: null, status: { key: 'VOYAGEUR', open }, request: { state: 'EN_ATTENTE', kind: 'MEMBRE', pseudo: 'Nyxelle', class: 'cra', sex: 1, createdAt: new Date().toISOString() } });
    const w = await open(user(false, pending(false)), user(false, pending(false)));
    expect(w.text()).not.toContain('Voir le site');
    get.mockResolvedValue({ data: user(false, pending(true)) });
    await vi.advanceTimersByTimeAsync(60_000);
    expect(w.text()).toContain('Voir le site');
    expect(w.text()).toContain('tu te promènes sur le site comme un voyageur');
    expect(replace).not.toHaveBeenCalled();
  });

  it('un voyageur voit sa fiche, et peut dire qu\'il est dans la guilde', async () => {
    const traveler = { status: { key: 'VOYAGEUR' }, character: { id: 7, pseudo: 'Brindille', class: 'huppermage', sex: 1, circle: 'EXTERIEUR', server: 'TYLEZIA' } };
    const w = await open(user(false, traveler), user(false, traveler));
    expect(w.text()).toContain('Ton personnage est prêt');
    expect(w.text()).toContain('Fiche de voyage');
    await w.findAll('button').find((b) => b.text() === 'Je suis dans la guilde').trigger('click');
    expect(w.text()).toContain('Quel est ton personnage ?');
    await w.findAll('button').find((b) => b.text() === 'Retour').trigger('click');
    expect(w.text()).toContain('Ton personnage est prêt');
  });

  it('déconnecte', async () => {
    const w = await open(user(false), user(false));
    await w.find('button').trigger('click');
    expect(localStorage.getItem('token')).toBeNull();
    expect(replace).not.toHaveBeenCalled();
  });

  it('un compte gardé d’avant le correctif reste membre jusqu’à la réponse du serveur', async () => {
    localStorage.setItem('token', 't');
    localStorage.setItem('user', JSON.stringify(user()));
    const { useAuthStore } = await import('@/stores/authStore');
    const auth = useAuthStore();
    expect(auth.isMember).toBe(true);
    auth.patchUser({ member: false });
    expect(auth.isMember).toBe(false);
  });
});
