// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';

// Lot 16 : les écrans de l'entrée (maquette V1).
const api = { search: vi.fn(), link: vi.fn(), create: vi.fn() };
const auth = { openSession: vi.fn(), patchUser: vi.fn(), syncRoles: vi.fn() };
const replace = vi.fn();
vi.mock('@/services/entryApi', () => ({ entryApi: { search: (...a) => api.search(...a), link: (...a) => api.link(...a), create: (...a) => api.create(...a) } }));
vi.mock('@/config/axios', () => ({ default: {} }));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => auth }));
vi.mock('vue-router', () => ({ useRouter: () => ({ replace }) }));
const { default: EntryFlow } = await import('../EntryFlow.vue');

const refusal = (code, error = 'non', extra = {}) => Promise.reject({ response: { data: { code, error, ...extra } } });
const discord = { username: 'brindille_', globalName: null, avatarUrl: null };
let w;
const start = (props = {}) => { w = mount(EntryFlow, { props: { ticket: 'T', discord, ...props }, attachTo: document.body }); return w; };
const button = (text) => w.findAll('button').find((b) => b.text().includes(text));
const press = async (text) => { await button(text).trigger('click'); await flushPromises(); };
const send = async () => { await w.find('form').trigger('submit'); await flushPromises(); };
const look = async (pseudo) => { await w.find('#en-pseudo').setValue(pseudo); await send(); };

beforeEach(() => [...Object.values(api), ...Object.values(auth), replace].forEach((f) => f.mockReset()));
afterEach(() => w.unmount());

describe('entrer sur le site', () => {
  it('propose trois chemins et place le focus sur le titre suivant', async () => {
    start();
    expect(w.findAll('.ec-choice')).toHaveLength(3);
    expect(w.text()).toContain('Jamais ton e-mail ni tes messages');
    await press('Je suis dans la guilde');
    expect(document.activeElement.textContent).toBe('Quel est ton personnage ?');
  });

  it('membre avec le rôle : relié tout de suite', async () => {
    start();
    await press('Je suis dans la guilde');
    api.search.mockResolvedValue({ pseudo: 'Tisonne', class: 'cra', sex: 1, since: '2026-05', until: null, direct: true });
    await look(' tisonne ');
    expect(api.search).toHaveBeenCalledWith('MEMBRE', 'tisonne', 'T');
    expect(w.text()).toContain('dans la guilde depuis mai 2026');
    api.link.mockResolvedValue({ token: 'jwt', user: { username: 'Tisonne', member: true } });
    expect(button('C\'est moi, entrer')).toBeTruthy();
    await send();
    expect(api.link).toHaveBeenCalledWith('MEMBRE', 'Tisonne', 'T');
    expect(auth.openSession).toHaveBeenCalledWith('jwt', { username: 'Tisonne', member: true }, '/profil/parcours');
  });

  it('membre sans le rôle : une demande, puis la page d\'attente', async () => {
    start();
    await press('Je suis dans la guilde');
    api.search.mockResolvedValue({ pseudo: 'Nyxelle', class: 'iop', sex: 0, since: null, until: null, direct: false });
    await look('Nyxelle');
    expect(w.text()).toContain('Un enrôleur va vérifier');
    expect(button('Envoyer la demande')).toBeTruthy();
    api.link.mockResolvedValue({ token: 'jwt', user: { username: 'Nyxelle', member: false } });
    await send();
    expect(auth.openSession.mock.calls[0][2]).toBe('/sans-membre');
  });

  it('changer le pseudo après la recherche oblige à chercher de nouveau', async () => {
    start();
    await press('Je suis dans la guilde');
    api.search.mockResolvedValue({ pseudo: 'Tisonne', class: 'cra', sex: 1, since: null, until: null, direct: true });
    await look('Tisonne');
    await w.find('#en-pseudo').setValue('Autre');
    expect(button('C\'est moi, entrer')).toBeFalsy();
    expect(button('Chercher')).toBeTruthy();
  });

  it('introuvable : le message du serveur ; un ancien peut créer son personnage', async () => {
    start();
    await press('Je suis dans la guilde');
    api.search.mockImplementation(() => refusal('not_found', 'Aucune fiche libre à ce nom.'));
    await look('Rien');
    expect(w.text()).toContain('Aucune fiche libre à ce nom.');
    expect(button('Créer mon personnage')).toBeFalsy();
    await press('Retour');
    await press('J\'ai quitté la guilde');
    await look('Rien');
    expect(w.text()).toContain('Pas de trace de toi');
    await press('Créer mon personnage');
    expect(w.text()).toContain('Crée ton personnage');
  });

  it('le formulaire vérifie, montre la fiche en direct et envoie les bons champs', async () => {
    start();
    await press('Je découvre le site');
    await send();
    expect(w.find('[role=alert]').text()).toBe('Écris ton pseudo en jeu.');
    await w.find('#cf-pseudo').setValue('Brindille');
    await send();
    expect(w.find('[role=alert]').text()).toBe('Choisis ta classe.');
    await press('Huppermage');
    await w.find('#cf-level').setValue('300');
    await send();
    expect(w.find('[role=alert]').text()).toBe('Le niveau va de 1 à 200.');
    await w.find('#cf-level').setValue('164');
    const sheet = w.find('.cv').text();
    expect(sheet).toContain('Brindille');
    expect(sheet).toContain('Huppermage · niveau 164');
    expect(sheet).toContain('Voyageur');
    expect(sheet).toContain('Tylezia');
    expect(w.find('#cf-ankama').exists()).toBe(false);
    await w.find('input[type=checkbox]').setValue(true);
    await send();
    expect(w.find('[role=alert]').text()).toContain('pseudo Ankama');
    await w.find('#cf-ankama').setValue('Brindille#4821');
    await press('Femme');
    api.create.mockResolvedValue({ token: 'jwt', user: { username: 'Brindille', member: false } });
    await send();
    expect(api.create).toHaveBeenCalledWith({ pseudo: 'Brindille', server: 'TYLEZIA', class: 'huppermage', sex: 1, level: 164, seeksGuild: true, ankamaPseudo: 'Brindille#4821' }, 'T');
  });

  it('un autre serveur : pas de recherche de guilde, même cochée avant', async () => {
    start();
    await press('Je découvre le site');
    await w.find('#cf-pseudo').setValue('Loin');
    await press('Iop');
    await w.find('input[type=checkbox]').setValue(true);
    await w.find('#cf-ankama').setValue('loin#1');
    await press('Un autre');
    expect(w.find('input[type=checkbox]').exists()).toBe(false);
    api.create.mockResolvedValue({ token: 'jwt', user: { member: false } });
    await send();
    expect(api.create.mock.calls[0][0]).toMatchObject({ server: 'AUTRE', seeksGuild: false, ankamaPseudo: null });
  });

  it('pseudo pris : « C\'est moi » reprend le pseudo, « Changer » garde la saisie', async () => {
    start();
    await press('Je découvre le site');
    await w.find('#cf-pseudo').setValue('siisko');
    await press('Iop');
    api.create.mockImplementation(() => refusal('pseudo_taken', 'pris', { pseudo: 'Siisko', inRegistry: true }));
    await send();
    expect(w.text()).toContain('Siisko est dans le registre');
    await press('Changer de pseudo');
    expect(w.find('#cf-pseudo').element.value).toBe('siisko');
    await send();
    await press('C\'est moi');
    expect(w.find('#en-pseudo').element.value).toBe('Siisko');
  });

  it('refus, ticket expiré, Discord déjà pris', async () => {
    start();
    await press('Je découvre le site');
    await w.find('#cf-pseudo').setValue('Banni');
    await press('Iop');
    api.create.mockImplementation(() => refusal('refused'));
    await send();
    expect(w.text()).toContain('Nous ne pouvons pas ouvrir ce compte');
    expect(w.text()).not.toMatch(/blacklist/i);
    await press('Retour');
    await press('Je découvre le site');
    api.create.mockImplementation(() => refusal('discord_ticket'));
    await send();
    expect(w.emitted('expired')).toHaveLength(1);
    api.create.mockImplementation(() => refusal('discord_taken'));
    await send();
    expect(w.emitted('discord-taken')).toHaveLength(1);
  });

  it('un compte déjà connecté garde sa session', async () => {
    start({ ticket: null, discord: null, friend: true });
    expect(w.text()).not.toContain('Jamais ton e-mail');
    await press('J\'ai quitté la guilde');
    api.search.mockResolvedValue({ pseudo: 'Corbalt', class: 'enutrof', sex: 0, since: '2024-03', until: '2026-01', direct: true });
    await look('Corbalt');
    expect(w.text()).toContain('membre de mars 2024 à janvier 2026');
    expect(w.text()).toContain('Ami de la Montagne');
    api.link.mockResolvedValue({ user: { username: 'corbalt', member: false } });
    await send();
    expect(auth.openSession).not.toHaveBeenCalled();
    expect(auth.patchUser).toHaveBeenCalled();
    expect(replace).toHaveBeenCalledWith('/sans-membre');
  });
});
