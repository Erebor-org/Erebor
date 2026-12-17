// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

// La réinitialisation de l'énigme du jour (décision du 15 décembre 2026) : le panneau n'existe
// que pour le Meneur, demande une confirmation, et le bandeau prévient tout le monde ensuite.
const owner = { value: false };
vi.mock('@/stores/authStore', () => ({
  useAuthStore: () => ({ get isOwner() { return owner.value; }, syncRoles: vi.fn() }),
}));
vi.mock('@/utils/taverneSeal', () => ({ setSealed: vi.fn() }));

const view = (extra = {}) => ({
  game: 'DOFUSDLE', level: 'NORMAL', status: null, started: false, guesses: [], hints: [], hintUnlocks: [4, 8, 12],
  maxGuesses: 15, maxScore: 50, x2: false, resetAt: null, ...extra,
});
vi.mock('@/services/taverneApi', () => ({
  taverne: {
    daily: vi.fn(async () => view()),
    reset: vi.fn(async () => ({ ...view({ resetAt: '2026-12-15T21:30:00+01:00' }), erased: 2 })),
  },
  taverneError: () => 'erreur',
}));

import { taverne } from '@/services/taverneApi';
import DailyPlay from '../DailyPlay.vue';

async function setup() {
  const wrapper = mount(DailyPlay, {
    props: { game: 'DOFUSDLE', slug: 'dofusdle', kind: 'monsters', level: 'NORMAL' },
    global: { stubs: { RouterLink: true, GuessInput: true, GuessGrid: true, HintBar: true, DofusImage: true, TaverneHead: true } },
  });
  await flushPromises();
  return wrapper;
}
const button = (w, text) => w.findAll('button').find((b) => b.text() === text);

beforeEach(() => {
  owner.value = false;
  vi.clearAllMocks();
});

describe('DailyPlay : réinitialisation par le Meneur', () => {
  it('ne montre rien à un membre sans le rôle Meneur', async () => {
    const w = await setup();
    expect(w.find('.dp-reset').exists()).toBe(false);
    expect(button(w, 'Réinitialiser l’énigme')).toBeUndefined();
  });

  it('demande confirmation, réinitialise ce niveau et affiche le bandeau', async () => {
    owner.value = true;
    const w = await setup();
    expect(w.find('.dp-reset').text()).toContain('Énigme Normal');
    expect(w.find('.dp-reset-banner').exists()).toBe(false);

    await button(w, 'Réinitialiser l’énigme').trigger('click');
    expect(taverne.reset).not.toHaveBeenCalled();
    await button(w, 'Non').trigger('click');
    await button(w, 'Réinitialiser l’énigme').trigger('click');
    await button(w, 'Oui, réinitialiser').trigger('click');
    await flushPromises();

    expect(taverne.reset).toHaveBeenCalledWith('dofusdle', 'NORMAL');
    expect(w.find('.dp-reset-done').text()).toBe('Énigme réinitialisée : 2 parties effacées.');
    expect(w.find('.dp-reset-banner').text()).toContain('remplacée par le Meneur à 21:30');
    expect(w.find('.dp-intro').exists()).toBe(true);
  });

  it('dit quand le serveur a remplacé une cible d’Avis qui n’était pas un recherché', async () => {
    taverne.daily.mockResolvedValueOnce(view({ game: 'AVIS', resetAt: '2026-12-17T10:05:00+01:00', resetAuto: true }));
    const w = await setup();
    const banner = w.find('.dp-reset-banner').text();
    expect(banner).toContain('remplacée à 10:05 : sa cible n’était pas un monstre recherché');
    expect(banner).not.toContain('Meneur');
  });
});
