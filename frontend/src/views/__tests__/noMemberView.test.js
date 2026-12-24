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
vi.mock('vue-router', () => ({ useRouter: () => ({ replace }) }));

const user = (member) => ({ username: 'corbalt', roles: ['ROLE_USER'], ...(member === undefined ? {} : { member }) });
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
