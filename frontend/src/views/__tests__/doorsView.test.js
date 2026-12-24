// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';

// Lot 16 : « Les portes de la Montagne » et recruter un voyageur (maquette V4).
const api = Object.fromEntries(['all', 'accept', 'refuse', 'unlink', 'recruit', 'sheet'].map((k) => [k, vi.fn()]));
const auth = { roles: ['ROLE_USER', 'ROLE_ADMIN'], user: { characterId: 9, roles: ['ROLE_USER', 'ROLE_ADMIN'] } };
vi.mock('@/services/doorsApi', () => ({ doorsApi: Object.fromEntries(['all', 'accept', 'refuse', 'unlink', 'recruit', 'sheet'].map((k) => [k, (...a) => api[k](...a)])) }));
vi.mock('@/services/registreApi', () => ({
  apiError: (e, f) => e?.response?.data?.error ?? f,
  fetchToolCounts: async () => ({ portes: 2 }),
  fetchRanks: async () => [{ id: 1, name: 'Néophyte', requiredDays: 1, lead: false }, { id: 2, name: 'Sentinelle', requiredDays: 30, lead: false }],
  fetchRecruiters: async () => [{ id: 9, pseudo: 'Siisko', class: 'cra' }, { id: 4, pseudo: 'Brumefer', class: 'iop' }],
}));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => auth }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }));
const { default: DoorsView } = await import('../DoorsView.vue');

const discord = (username, more = {}) => ({ username, inGuild: true, isMember: false, isFriend: false, ...more });
const sheet = (id, more = {}) => ({ id, recruitedAt: '2026-12-23', archivedAt: null, recruiter: 'Brumefer', rank: 'Néophyte', ...more });
const now = () => new Date().toISOString();
const DATA = () => ({
  requests: [
    { id: 1, kind: 'MEMBRE', createdAt: now(), username: 'nyx', discord: discord('nyx.elle'), character: { id: 50, pseudo: 'Nyxelle', class: 'sadida', sex: 1 }, sheets: [sheet(50)], blacklisted: false },
    { id: 2, kind: 'ANCIEN', createdAt: now(), username: 'vm', discord: null, character: { id: 51, pseudo: 'Vieux-Masque', class: 'zobal', sex: 0 }, sheets: [sheet(51, { recruitedAt: '2022-02-01', archivedAt: '2024-05-01' }), sheet(52, { recruitedAt: '2025-01-01', archivedAt: '2025-06-01' })], blacklisted: false },
    { id: 3, kind: 'MEMBRE', createdAt: now(), username: 'x', discord: null, character: { id: 53, pseudo: 'Banni', class: 'iop', sex: 0 }, sheets: [sheet(53)], blacklisted: true },
  ],
  linked: [{ userId: 77, username: 'tis', linkedAt: now(), by: null, former: false, discord: discord('tis'), character: { id: 60, pseudo: 'Tisonne', class: 'cra', sex: 1 } }],
  travelers: [{ id: 80, pseudo: 'Brindille', class: 'huppermage', sex: 1, ankamaPseudo: 'Brindille#4821', level: 200, seeksGuild: true, username: 'brindille', joinedSite: '2026-12-01', discord: discord('brindille_') }],
  friends: [
    { userId: 90, username: 'corbalt', forced: false, discord: null, character: { id: 91, pseudo: 'Corbalt', class: 'iop', sex: 0 }, since: '2024-03', until: '2026-08', rank: 'Gardien', server: 'TYLEZIA' },
    { userId: 92, username: 'copain', forced: true, discord: discord('copain'), character: null, since: null, until: null, rank: null, server: null },
  ],
});

let w;
async function open() {
  w = mount(DoorsView, { global: { stubs: { RouterLink: RouterLinkStub } }, attachTo: document.body });
  await flushPromises();
}
const row = (name) => w.findAll('.dr').find((r) => r.text().includes(name));
const press = async (label) => {
  [...document.querySelectorAll('button')].filter((b) => (b.getAttribute('aria-label') || b.textContent).trim() === label).at(-1).click();
  await flushPromises();
};

beforeEach(() => {
  Object.values(api).forEach((f) => f.mockReset());
  api.all.mockImplementation(async () => DATA());
  auth.roles = ['ROLE_USER', 'ROLE_ADMIN'];
});
afterEach(() => w.unmount());

describe('les portes', () => {
  it('trois onglets avec leur nombre, et ce qu’il faut pour reconnaître la personne', async () => {
    await open();
    expect(w.findAll('[role=tab]').map((t) => t.text())).toEqual(['Demandes à vérifier (3)', 'Voyageurs qui cherchent une guilde (1)', 'Amis de la Montagne (2)']);
    expect(row('Nyxelle').text()).toContain('en guilde depuis le 23 décembre 2026, enrôleur : Brumefer');
    expect(row('Nyxelle').text()).toContain('pas encore de rôle membre');
    expect(row('Vieux-Masque').text()).toContain('compte sans Discord');
  });

  it('valide une demande, puis relit la liste', async () => {
    await open();
    api.accept.mockResolvedValue({});
    await press('Valider la demande de Nyxelle');
    expect(api.accept).toHaveBeenCalledWith(1, 50);
    expect(api.all).toHaveBeenCalledTimes(2);
  });

  it('pseudo en double : la fiche se choisit d’abord ; blacklist : on ne peut que refuser', async () => {
    await open();
    expect(row('Vieux-Masque').text()).toContain('2 fiches à ce pseudo');
    expect(row('Vieux-Masque').find('.btn-royal').attributes('disabled')).toBeDefined();
    expect(row('Banni').find('.btn-royal').attributes('disabled')).toBeDefined();
    expect(row('Banni').text()).toContain('blacklist');
  });

  it('refuser demande confirmation', async () => {
    await open();
    api.refuse.mockResolvedValue({});
    await press('Refuser la demande de Nyxelle');
    expect(api.refuse).not.toHaveBeenCalled();
    await press('Refuser');
    expect(api.refuse).toHaveBeenCalledWith(1);
  });

  it('délier : la table ronde seulement', async () => {
    await open();
    expect(row('Tisonne').text()).toContain('relié tout seul par son rôle Discord');
    expect(w.text()).not.toContain('Délier');
    w.unmount();
    auth.roles = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
    await open();
    api.unlink.mockResolvedValue({});
    await press('Délier le compte de Tisonne');
    await press('Délier');
    expect(api.unlink).toHaveBeenCalledWith(77);
  });

  it('les amis gardent leur passé, sans rang', async () => {
    await open();
    await w.findAll('[role=tab]')[2].trigger('click');
    expect(row('Corbalt').text()).toContain('dans la guilde de mars 2024 à août 2026');
    expect(row('Corbalt').text()).not.toContain('Gardien');
    expect(row('copain').text()).toContain('statut choisi par un Meneur');
  });

  it('recrute un voyageur sur la même ligne, après avoir vérifié la personne', async () => {
    await open();
    await w.findAll('[role=tab]')[1].trigger('click');
    await press('Recruter Brindille');
    expect(w.text()).toContain('Néophyte');
    expect(w.text()).toContain('Enrôleur : Siisko');
    await w.find('form').trigger('submit');
    expect(w.text()).toContain('puis coche la case');
    expect(api.recruit).not.toHaveBeenCalled();
    await w.find('input[type=checkbox]').setValue(true);
    api.recruit.mockResolvedValue({ id: 80, pseudo: 'Brindille', rank: 'Néophyte' });
    await w.find('form').trigger('submit');
    await flushPromises();
    const [id, body] = api.recruit.mock.calls[0];
    expect(id).toBe(80);
    expect(body).toMatchObject({ pseudo: 'Brindille', ankamaPseudo: 'Brindille#4821', class: 'huppermage', recruiterId: 9, confirmed: true });
    expect(w.find('[role=tablist]').exists()).toBe(true);
  });
});
