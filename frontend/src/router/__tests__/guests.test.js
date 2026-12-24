// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';

// Lot 16 : ce que l'adresse ouvre à un ami ou à un voyageur. Le serveur refuse de toute façon le reste.
vi.mock('@/config/axios', () => ({ default: { get: vi.fn(async () => ({ data: {} })) }, startDisconnectPolling: vi.fn() }));
window.scrollTo = vi.fn();
const { default: router } = await import('../index.js');
const { useAuthStore } = await import('@/stores/authStore');

async function go(user, path) {
  const auth = useAuthStore();
  auth.token = 't';
  auth.user = { username: 'x', roles: ['ROLE_USER'], ...user };
  await router.push('/theme-demo');
  await router.push(path);
  return router.currentRoute.value.path;
}
const traveler = (open, more = {}) => ({ member: false, characterId: 5, status: { key: 'VOYAGEUR', open }, request: null, ...more });

beforeEach(() => { localStorage.clear(); setActivePinia(createPinia()); });

describe('les adresses d’un voyageur', () => {
  it('site fermé : une seule page', async () => {
    for (const path of ['/accueil', '/roue/classes', '/profil', '/membres']) expect(await go(traveler(false), path)).toBe('/sans-membre');
  }, 30_000);

  it('site ouvert : l’accueil, les deux outils et son profil ; le reste ramène à l’accueil', async () => {
    for (const path of ['/accueil', '/roue/classes', '/roue/nombres', '/profil']) expect(await go(traveler(true), path)).toBe(path);
    for (const path of ['/membres', '/roue/membres', '/taverne', '/entraide', '/statistiques', '/portes', '/profil/parcours', '/sans-membre']) expect(await go(traveler(true), path)).toBe('/accueil');
  }, 30_000);

  it('ouvert mais sans personnage : la page d’entrée ; avec une demande, les deux', async () => {
    expect(await go(traveler(true, { characterId: null }), '/accueil')).toBe('/sans-membre');
    const waiting = traveler(true, { characterId: null, request: { state: 'EN_ATTENTE' } });
    expect(await go(waiting, '/sans-membre')).toBe('/sans-membre');
    expect(await go(waiting, '/accueil')).toBe('/accueil');
  }, 30_000);

  it('« Retrouve ton personnage du registre » rouvre la page d’entrée', async () => {
    expect(await go(traveler(true), '/sans-membre?rejoindre=1')).toBe('/sans-membre');
  }, 30_000);
});
