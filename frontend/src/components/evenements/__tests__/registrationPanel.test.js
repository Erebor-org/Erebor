// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';

// L'inscription à un événement (spec 12, § 9.2) : la prospection du loto, la liste d'attente,
// le personnage principal obligatoire. Le serveur vérifie tout ; on teste ce que le membre voit
// et ce qui part vers l'API.
const api = vi.hoisted(() => ({ register: vi.fn(), updateProspection: vi.fn(), withdraw: vi.fn() }));
const confirm = vi.hoisted(() => ({ confirmAction: vi.fn() }));
vi.mock('@/composables/useConfirm', () => confirm);
vi.mock('@/services/eventsApi', () => ({
  events: api,
  eventsError: (e) => e?.message ?? 'Erreur',
}));

const { default: RegistrationPanel } = await import('../RegistrationPanel.vue');

const NOW = new Date('2026-12-16T11:00:00Z');
const character = { userId: 36, characterId: 7, pseudo: 'Siisko', class: 'ecaflip', sex: 0 };
const event = (over = {}, me = {}) => ({
  id: 4, slug: 'loto', type: 'LOTO', moment: 'OPEN', registered: 6, capacity: 20,
  registrationClosesAt: '2026-12-19T18:30:00+01:00',
  me: { character, canRegister: true, registration: null, ...me },
  ...over,
});

async function setup(props) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] });
  const wrapper = mount(RegistrationPanel, {
    props: { now: NOW, ...props },
    global: { plugins: [router], stubs: { PersonName: true, EventCountdown: true } },
  });
  await flushPromises();
  return wrapper;
}

beforeEach(() => { Object.values(api).forEach((f) => f.mockReset()); });

describe('l’inscription', () => {
  it('envoie la prospection du loto avec l’inscription', async () => {
    const updated = event({}, { registration: { status: 'REGISTERED', prospection: 334 } });
    api.register.mockResolvedValue(updated);
    const w = await setup({ event: event() });
    const input = w.find('input[type="number"]');
    expect(input.attributes()).toMatchObject({ min: '0', max: '2000' });
    await input.setValue(334);
    await w.find('form').trigger('submit');
    await flushPromises();
    expect(api.register).toHaveBeenCalledWith('loto', 334);
    expect(w.emitted('update:event')[0]).toEqual([updated]);
  });

  it('n’envoie pas de prospection hors loto', async () => {
    api.register.mockResolvedValue(event());
    const w = await setup({ event: event({ type: 'QUIZ', slug: 'quiz' }) });
    expect(w.find('input[type="number"]').exists()).toBe(false);
    await w.find('form').trigger('submit');
    expect(api.register).toHaveBeenCalledWith('quiz', null);
  });

  it('propose la liste d’attente quand les places sont prises', async () => {
    const w = await setup({ event: event({ type: 'QUIZ', registered: 20, capacity: 20 }) });
    expect(w.text()).toContain('M’inscrire sur la liste d’attente');
    expect(w.text()).toContain('Les 20 places sont prises');
  });

  it('renvoie au profil sans personnage principal', async () => {
    const w = await setup({ event: event({}, { character: null }) });
    expect(w.text()).toContain('il te faut un personnage principal');
    expect(w.find('form').exists()).toBe(false);
  });

  it('montre l’inscription, et ne modifie la prospection que si elle change', async () => {
    const w = await setup({ event: event({}, { registration: { status: 'REGISTERED', prospection: 334 } }) });
    expect(w.text()).toContain('Tu es inscrit');
    const modify = w.findAll('button').find((b) => b.text() === 'Modifier');
    expect(modify.attributes('disabled')).toBeDefined();
    await w.find('input[type="number"]').setValue(352);
    expect(modify.attributes('disabled')).toBeUndefined();
  });

  it('se désinscrit après confirmation seulement', async () => {
    confirm.confirmAction.mockReset().mockResolvedValueOnce(false).mockResolvedValueOnce(true);
    api.withdraw.mockResolvedValue(event());
    const w = await setup({ event: event({ type: 'QUIZ' }, { registration: { status: 'WAITLIST', waitlistPosition: 2, prospection: null } }) });
    expect(w.text()).toContain('liste d’attente, n° 2');
    const leave = w.findAll('button').find((b) => b.text() === 'Me désinscrire');
    await leave.trigger('click');
    await flushPromises();
    expect(confirm.confirmAction).toHaveBeenCalledWith(expect.objectContaining({ title: 'Te désinscrire de cet événement ?', danger: true }));
    expect(api.withdraw).not.toHaveBeenCalled();
    await leave.trigger('click');
    await flushPromises();
    expect(api.withdraw).toHaveBeenCalledWith('loto');
  });

  it('dit pourquoi on ne peut pas encore s’inscrire', async () => {
    const w = await setup({ event: event({ moment: 'POLL' }, { canRegister: false }) });
    expect(w.text()).toContain('une fois la date choisie');
  });

  it('affiche l’erreur du serveur', async () => {
    api.register.mockRejectedValue(new Error('Les inscriptions sont closes.'));
    const w = await setup({ event: event({ type: 'QUIZ' }) });
    await w.find('form').trigger('submit');
    await flushPromises();
    expect(w.text()).toContain('Les inscriptions sont closes.');
  });
});
