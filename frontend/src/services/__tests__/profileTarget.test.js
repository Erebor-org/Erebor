import { describe, expect, it, vi, beforeEach } from 'vitest';

vi.mock('@/config/axios', () => ({
  default: {
    get: vi.fn(() => Promise.resolve({ data: {} })),
    put: vi.fn(() => Promise.resolve({ data: {} })),
    post: vi.fn(() => Promise.resolve({ data: {} })),
    delete: vi.fn(() => Promise.resolve({ data: {} })),
  },
}));

import axios from '@/config/axios';
import { me, setProfileTarget, profileTarget, withProfileTarget } from '@/services/profileApi';

const lastPath = (method) => axios[method].mock.calls.at(-1)[0].replace(/^.*?(\/(me|members)\/)/, '$1');

// Étape 6 : le profil visé (le sien ou celui d'un membre, pour la table ronde) choisit l'adresse.
describe('profil visé', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    setProfileTarget(null);
  });

  it('vise /me par défaut', async () => {
    await me.profile();
    expect(lastPath('get')).toBe('/me/help-profile');
    await me.updateDungeons([]);
    expect(lastPath('put')).toBe('/me/dungeons');
  });

  it('vise /members/{id}/profile pour un membre, sauf le compte et Discord', async () => {
    setProfileTarget('165');
    expect(profileTarget()).toBe(165);
    await me.profile();
    expect(lastPath('get')).toBe('/members/165/profile');
    await me.update({ voice: 'OUI' });
    expect(lastPath('put')).toBe('/members/165/profile');
    await me.replaceJobs('mule', 7, []);
    expect(lastPath('put')).toBe('/members/165/profile/played/mule/7/jobs');
    await me.validateStep('contact');
    expect(lastPath('post')).toBe('/members/165/profile/onboarding/steps/contact');
    await me.markPrompted();
    expect(lastPath('post')).toBe('/me/onboarding/prompted');
  });

  it('un envoi différé garde le profil de la saisie', async () => {
    setProfileTarget(165);
    const captured = profileTarget();
    setProfileTarget(null); // on a changé de page entre-temps
    await withProfileTarget(captured, () => me.updateDungeons([]));
    expect(lastPath('put')).toBe('/members/165/profile/dungeons');
    expect(profileTarget()).toBeNull();
  });
});
