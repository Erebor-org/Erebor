// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

// Le profil (GET /user/profile) n'est lu qu'une fois à la fois, et une lecture de moins de 30 s
// suffit, sauf demande expresse (verrou d'Erebordle) : audit des lenteurs.
const get = vi.fn();
vi.mock('@/config/axios', () => ({ default: { get: (...a) => get(...a) }, startDisconnectPolling: vi.fn() }));
vi.mock('@/router', () => ({ default: { push: vi.fn(), currentRoute: { value: { path: '/' } } } }));

const profile = { username: 'siisko', roles: ['ROLE_USER'] };

describe('syncRoles', () => {
  beforeEach(async () => {
    vi.resetModules();
    get.mockReset();
    localStorage.setItem('token', 't');
    localStorage.setItem('user', JSON.stringify(profile));
    setActivePinia(createPinia());
  });

  it('partage une lecture en cours et garde une lecture récente', async () => {
    const { useAuthStore } = await import('@/stores/authStore');
    const auth = useAuthStore();
    let resolve;
    get.mockReturnValue(new Promise((r) => { resolve = r; }));

    const a = auth.syncRoles();
    const b = auth.syncRoles();
    resolve({ data: { ...profile, roles: ['ROLE_ADMIN'] } });
    expect(await a).toBe(true);
    expect(await b).toBe(true);
    expect(get).toHaveBeenCalledTimes(1);
    expect(auth.roles).toEqual(['ROLE_ADMIN']);

    expect(await auth.syncRoles()).toBe(true);
    expect(get).toHaveBeenCalledTimes(1);
  });

  it('relit quand on le demande, et après un échec', async () => {
    const { useAuthStore } = await import('@/stores/authStore');
    const auth = useAuthStore();
    get.mockRejectedValueOnce(new Error('réseau'));
    expect(await auth.syncRoles()).toBe(false);

    get.mockResolvedValue({ data: profile });
    expect(await auth.syncRoles()).toBe(true);
    expect(await auth.syncRoles({ force: true })).toBe(true);
    expect(get).toHaveBeenCalledTimes(3);
  });
});
