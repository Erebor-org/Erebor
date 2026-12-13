import { afterEach, describe, expect, it, vi } from 'vitest';

vi.mock('@/config/axios', () => ({ default: {} }));

// Les tests tournent sous Node : un sessionStorage en mémoire.
const store = new Map();
vi.stubGlobal('sessionStorage', {
  getItem: (k) => (store.has(k) ? store.get(k) : null),
  setItem: (k, v) => store.set(k, String(v)),
  removeItem: (k) => store.delete(k),
  clear: () => store.clear(),
});

const { discordLogin } = await import('@/services/profileApi');

// Mot de passe oublié (lot 08, étape 6d) : la marque « connecté par Discord » et la page de retour.
describe('discordLogin', () => {
  afterEach(() => {
    sessionStorage.clear();
    vi.useRealTimers();
  });

  it('reste valable 14 minutes après la connexion par Discord', () => {
    vi.useFakeTimers();
    vi.setSystemTime(new Date('2026-12-13T10:00:00Z'));
    expect(discordLogin.isFresh()).toBe(false);
    discordLogin.mark();
    expect(discordLogin.isFresh()).toBe(true);
    vi.setSystemTime(new Date('2026-12-13T10:14:30Z'));
    expect(discordLogin.isFresh()).toBe(false);
  });

  it('ne rend la page de retour qu’une fois, et seulement une adresse du site', () => {
    discordLogin.setNext('/profil?motdepasse=nouveau');
    expect(discordLogin.takeNext()).toBe('/profil?motdepasse=nouveau');
    expect(discordLogin.takeNext()).toBe(null);
    discordLogin.setNext('//ailleurs.example');
    expect(discordLogin.takeNext()).toBe(null);
    discordLogin.setNext('https://ailleurs.example');
    expect(discordLogin.takeNext()).toBe(null);
  });
});
