// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';

// Lot 16 : « Inscrire un membre » avec le pseudo d'un voyageur.
const lookupPseudo = vi.fn();
const createCharacter = vi.fn();
const recruit = vi.fn();
vi.mock('@/services/registreApi', () => ({
  lookupPseudo: (...a) => lookupPseudo(...a), createCharacter: (...a) => createCharacter(...a),
  fetchRecruiters: async () => [{ id: 9, pseudo: 'Siisko', class: 'cra' }],
}));
vi.mock('@/services/doorsApi', () => ({ doorsApi: { recruit: (...a) => recruit(...a) } }));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => ({ user: { characterId: 9 } }) }));
vi.mock('@/composables/useBlacklist', () => ({ useBlacklist: () => ({ ensure: vi.fn(), isPseudoBlacklisted: () => false, isAnkamaBlacklisted: () => false }) }));
const { default: EnrolmentBook } = await import('../EnrolmentBook.vue');

const TRAVELER = { id: 80, pseudo: 'Brindille', class: 'huppermage', ankamaPseudo: 'Brindille#4821', username: 'brindille', discord: { username: 'brindille_' } };
let w;
const registre = { active: ref([{ id: 9, pseudo: 'Siisko' }]), members: ref([]), run: vi.fn(async (call) => { await call(); return true; }) };
const text = () => document.body.textContent;
const press = async (label) => { [...document.querySelectorAll('button')].find((b) => b.textContent.trim() === label).click(); await flushPromises(); };
async function type(pseudo) {
  w = mount(EnrolmentBook, { props: { open: false }, global: { provide: { [REGISTRE_KEY]: registre } }, attachTo: document.body });
  await w.setProps({ open: true });
  await flushPromises();
  const input = document.querySelector('.eb-form input');
  input.value = pseudo;
  input.dispatchEvent(new Event('input'));
  await vi.advanceTimersByTimeAsync(400);
  await flushPromises();
}
const seal = async () => { document.querySelector('.eb-form').dispatchEvent(new Event('submit')); await flushPromises(); };

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
  [lookupPseudo, createCharacter, recruit].forEach((f) => f.mockReset());
  lookupPseudo.mockResolvedValue({ status: 'active', kind: 'character', circle: 'EXTERIEUR', id: 80, pseudo: 'Brindille', traveler: TRAVELER });
});
afterEach(() => { w.unmount(); vi.useRealTimers(); });

describe('inscrire avec le pseudo d’un voyageur', () => {
  it('attend un choix avant de laisser sceller', async () => {
    await type('Brindille');
    expect(text()).toContain('brindille_ sur Discord');
    expect(text()).toContain('À compléter : le personnage');
  });

  it('« Oui, le recruter » reprend la classe et le pseudo Ankama, sur la même ligne', async () => {
    recruit.mockResolvedValue({ id: 80, pseudo: 'Brindille', rank: 'Néophyte' });
    await type('Brindille');
    await press('Oui, le recruter');
    expect(text()).toContain('Tout est prêt');
    await seal();
    expect(createCharacter).not.toHaveBeenCalled();
    expect(recruit).toHaveBeenCalledWith(80, expect.objectContaining({ class: 'huppermage', ankamaPseudo: 'Brindille#4821', recruiterId: 9, confirmed: true, mules: [] }));
  });

  it('« Ce n’est pas lui » crée une fiche et prévient le serveur', async () => {
    createCharacter.mockResolvedValue({ id: 99 });
    await type('Brindille');
    await press('Ce n\'est pas lui');
    const [, ankama] = document.querySelectorAll('.eb-form input');
    ankama.value = 'Autre#1111';
    ankama.dispatchEvent(new Event('input'));
    document.querySelector('.eb-form [role=radio], .eb-form .cp-item, .eb-form .eb-fields button[aria-pressed]')?.click();
    await flushPromises();
    await seal();
    expect(recruit).not.toHaveBeenCalled();
    expect(createCharacter).toHaveBeenCalledWith(expect.objectContaining({ pseudo: 'Brindille', ankamaPseudo: 'Autre#1111', notTheTraveler: true }));
  });
});
