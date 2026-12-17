// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { reactive } from 'vue';

// Les équipes à l'écran (lot 12.1, spec 12.1 § 12) : le bloc Participation, les états de la carte
// « Je participe », l'onglet Équipes et les résultats par équipe. Le serveur vérifie tout ; on
// teste ce qui s'affiche et ce qui part vers l'API.
const teamsApi = vi.hoisted(() => ({
  create: vi.fn(), update: vi.fn(), join: vi.fn(), invitable: vi.fn(), invite: vi.fn(), cancelInvite: vi.fn(),
  accept: vi.fn(), refuse: vi.fn(), passCaptain: vi.fn(), removeMember: vi.fn(),
}));
const eventsApi = vi.hoisted(() => ({ register: vi.fn(), updateProspection: vi.fn(), withdraw: vi.fn() }));
const admin = vi.hoisted(() => ({
  createTeam: vi.fn(), updateTeam: vi.fn(), dissolveTeam: vi.fn(), composeTeam: vi.fn(), drawTeams: vi.fn(),
  announceTeams: vi.fn(), results: vi.fn(), close: vi.fn(), reopen: vi.fn(), delivered: vi.fn(),
}));
const confirm = vi.hoisted(() => ({ confirmAction: vi.fn(async () => true) }));
vi.mock('@/composables/useConfirm', () => confirm);
vi.mock('@/services/eventsApi', () => ({
  events: eventsApi,
  teams: teamsApi,
  adminEvents: admin,
  eventsError: (e) => e?.message ?? 'Erreur',
}));

const { default: ManageParticipation } = await import('../gestion/ManageParticipation.vue');
const { default: TeamRegistrationPanel } = await import('../equipes/TeamRegistrationPanel.vue');
const { default: RegistrationPanel } = await import('../RegistrationPanel.vue');
const { default: ManageTeamsFree } = await import('../gestion/ManageTeamsFree.vue');
const { default: ManageTeamsDraw } = await import('../gestion/ManageTeamsDraw.vue');
const { default: ManageResultsTeams } = await import('../gestion/ManageResultsTeams.vue');

const NOW = new Date('2026-12-16T11:00:00Z');
const STUBS = { PersonName: { props: ['person'], template: '<span>{{ person.pseudo }}</span>' }, EventCountdown: true, ErSelect: true, TeamHeads: true, ButtonRoyal: { template: '<button v-bind="$attrs"><slot /></button>' } };
const me = { userId: 36, characterId: 7, pseudo: 'Siisko', class: 'ecaflip', sex: 0 };
const kael = { userId: 40, characterId: 8, pseudo: 'Kaelith', class: 'iop', sex: 1 };
const team = (over = {}) => ({
  id: 11, number: 1, name: 'L’équipe de Siisko', customName: null, open: false, captainUserId: 36,
  members: [{ ...me, captain: true }, { ...kael, captain: false }], mine: true, isCaptain: true,
  state: 'invite', size: 2, missing: 0, toSettle: false, invites: [], ...over,
});
const event = (over = {}) => ({
  id: 4, slug: 'quiz', type: 'QUIZ', moment: 'OPEN', registered: 2, capacity: 6,
  participation: 'TEAM', teamFormation: 'FREE', teamMin: 2, teamMax: 4,
  registrationClosesAt: '2026-12-19T18:30:00+01:00',
  me: { character: me, canRegister: false, canCreateTeam: true, registration: null },
  teams: [], myTeam: null, myInvites: [],
  ...over,
});

async function mountWith(component, props) {
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/:p(.*)*', component: { render: () => null } }] });
  const wrapper = mount(component, { props, global: { plugins: [router], stubs: STUBS } });
  await flushPromises();
  return wrapper;
}
const button = (w, text) => w.findAll('button').find((b) => b.text().includes(text));

beforeEach(() => {
  [teamsApi, eventsApi, admin].forEach((api) => Object.values(api).forEach((f) => f.mockReset()));
  confirm.confirmAction.mockResolvedValue(true);
});

describe('le bloc Participation', () => {
  const form = (over = {}) => reactive({ participation: 'INDIVIDUAL', teamFormation: 'FREE', teamMin: 2, teamMax: 4, ...over });

  it('passe en équipes et montre la formation, les tailles et la phrase du type', async () => {
    const w = await mountWith(ManageParticipation, { form: form(), type: 'SKIN' });
    expect(w.text()).not.toContain('Équipes libres');
    await button(w, 'Par équipes').trigger('click');
    expect(w.emitted('set')[0]).toEqual(['participation', 'TEAM']);

    await w.setProps({ form: form({ participation: 'TEAM' }) });
    expect(w.text()).toContain('Équipes libres');
    expect(w.text()).toContain('Tirage au sort');
    expect(w.text()).toContain('De 2 à 4 membres par équipe. Les places comptent les équipes.');
    expect(w.text()).toContain('la somme des votes de ses skins');
    expect(w.text()).toContain('Modifiable tant que personne n’est inscrit.');
    await w.find('[aria-label="Au plus : un de plus"]').trigger('click');
    expect(w.emitted('set').at(-1)).toEqual(['teamMax', 5]);
    await w.findAll('[role="radio"]')[1].trigger('click');
    expect(w.emitted('set').at(-1)).toEqual(['teamFormation', 'DRAW']);
  });

  it('se fige une fois des membres inscrits, sauf la taille au tirage', async () => {
    const locked = await mountWith(ManageParticipation, { form: form({ participation: 'TEAM' }), type: 'QUIZ', hasRegistrations: true });
    expect(button(locked, 'Individuelle').attributes('disabled')).toBeDefined();
    expect(locked.find('[aria-label="Au plus : un de plus"]').attributes('disabled')).toBeDefined();
    expect(locked.text()).toContain('la participation ne change plus');

    const drawn = await mountWith(ManageParticipation, { form: form({ participation: 'TEAM', teamFormation: 'DRAW' }), type: 'QUIZ', hasRegistrations: true });
    expect(drawn.find('[aria-label="Au plus : un de plus"]').attributes('disabled')).toBeUndefined();
    expect(drawn.text()).toContain('seule la taille des équipes change encore');
  });
});

describe('la carte « Je participe »', () => {
  it('sans équipe : les invitations, créer mon équipe, rejoindre une équipe ouverte', async () => {
    const open = team({ id: 12, name: 'Les Bouftous', mine: false, isCaptain: false, open: true, state: 'open', captainUserId: 40, members: [{ ...kael, captain: true }], size: 1, missing: 1 });
    const e = event({
      teams: [open],
      myInvites: [{ id: 3, team: { id: 13, name: 'Les Tofus', size: 2 }, invitedBy: kael }],
    });
    teamsApi.accept.mockResolvedValue(e);
    teamsApi.create.mockResolvedValue(e);
    teamsApi.join.mockResolvedValue(e);
    const w = await mountWith(TeamRegistrationPanel, { event: e, now: NOW });

    expect(w.text()).toContain('Je participe');
    expect(w.text()).toContain('Les Tofus');
    await button(w, 'Accepter').trigger('click');
    expect(teamsApi.accept).toHaveBeenCalledWith('quiz', 3, null);

    await w.find('#trp-new-4').setValue(' Les Wabbits ');
    await w.find('form.trp-create').trigger('submit');
    expect(teamsApi.create).toHaveBeenCalledWith('quiz', 'Les Wabbits', null);

    expect(w.text()).toContain('Ou rejoindre une équipe ouverte');
    await button(w, 'Rejoindre').trigger('click');
    expect(teamsApi.join).toHaveBeenCalledWith('quiz', 12, null);
  });

  it('au loto, demande la prospection avant de créer', async () => {
    const w = await mountWith(TeamRegistrationPanel, { event: event({ type: 'LOTO' }), now: NOW });
    expect(button(w, 'Créer mon équipe').attributes('disabled')).toBeDefined();
    await w.find('#prosp-4').setValue(334);
    expect(button(w, 'Créer mon équipe').attributes('disabled')).toBeUndefined();
  });

  it('membre : mon équipe et « Quitter », sans les outils du capitaine', async () => {
    const mine = team({ isCaptain: false, captainUserId: 40, members: [{ ...kael, captain: true }, { ...me, captain: false }] });
    const e = event({ teams: [mine], myTeam: mine, me: { character: me, registration: { status: 'REGISTERED', userId: 36 }, canCreateTeam: false } });
    teamsApi.removeMember.mockResolvedValue(event());
    const w = await mountWith(TeamRegistrationPanel, { event: e, now: NOW });
    expect(w.text()).toContain('Ma participation');
    expect(w.text()).toContain('Ton équipe');
    expect(w.text()).not.toContain('Inviter un membre');
    expect(w.text()).not.toContain('Passer le capitanat');
    await button(w, 'Quitter l’équipe').trigger('click');
    await flushPromises();
    expect(teamsApi.removeMember).toHaveBeenCalledWith('quiz', 11, 36);
  });

  it('capitaine : nom, ouverture, invitations, retirer', async () => {
    const mine = team({ invites: [{ id: 9, user: { userId: 50, pseudo: 'Mirelune' } }] });
    const e = event({ teams: [mine], myTeam: mine, me: { character: me, registration: { status: 'REGISTERED' }, canCreateTeam: false } });
    teamsApi.update.mockResolvedValue(e);
    teamsApi.removeMember.mockResolvedValue(e);
    teamsApi.cancelInvite.mockResolvedValue(e);
    const w = await mountWith(TeamRegistrationPanel, { event: e, now: NOW });
    expect(w.text()).toContain('Capitaine');
    expect(w.text()).toContain('Inviter un membre');
    expect(w.text()).toContain('Mirelune');
    expect(w.text()).toContain('Passer le capitanat');

    await button(w, 'Ouverte à tous').trigger('click');
    expect(teamsApi.update).toHaveBeenCalledWith('quiz', 11, { open: true });
    await w.find('[aria-label="Retirer Kaelith de l’équipe"]').trigger('click');
    await flushPromises();
    expect(teamsApi.removeMember).toHaveBeenCalledWith('quiz', 11, 40);
    await w.find('[aria-label="Annuler l’invitation de Mirelune"]').trigger('click');
    expect(teamsApi.cancelInvite).toHaveBeenCalledWith('quiz', 11, 9);
  });

  it('au tirage : l’inscription seule, puis « Ton équipe » une fois annoncées', async () => {
    const drawn = { participation: 'TEAM', teamFormation: 'DRAW', teamMin: 3, teamMax: 3 };
    const before = await mountWith(RegistrationPanel, { event: event({ ...drawn, me: { character: me, canRegister: true, registration: null } }), now: NOW });
    expect(before.text()).toContain('Je m’inscris');
    expect(before.text()).toContain('tirées au sort le jour J : tu t’inscris seul');

    const mine = team({ name: 'Équipe 2', captainUserId: 40 });
    const after = await mountWith(RegistrationPanel, {
      event: event({ ...drawn, moment: 'LIVE', teams: [mine], myTeam: mine, me: { character: me, canRegister: false, registration: { status: 'REGISTERED' } } }),
      now: NOW,
    });
    expect(after.text()).toContain('Ton équipe');
    expect(after.text()).toContain('Équipe 2');
    expect(after.text()).toContain('avec Kaelith (capitaine)');
  });
});

describe('l’onglet Équipes', () => {
  const detail = (over = {}) => ({
    id: 4, title: 'Quiz', type: 'QUIZ', status: 'PUBLISHED', moment: 'OPEN', capacity: 6,
    participation: 'TEAM', teamFormation: 'FREE', teamMin: 2, teamMax: 4,
    registrationClosesAt: '2026-12-19T18:30:00+01:00',
    teams: [team(), team({ id: 12, name: 'Les Bouftous', captainUserId: 40, members: [{ ...kael, captain: true }], size: 1, missing: 1 })],
    unplaced: [{ userId: 60, pseudo: 'Orphelin' }],
    participants: [],
    toSettle: true,
    ...over,
  });

  it('en équipes libres : la liste, l’état, le détail et les actions', async () => {
    admin.updateTeam.mockResolvedValue(detail());
    admin.dissolveTeam.mockResolvedValue(detail());
    const w = await mountWith(ManageTeamsFree, { detail: detail(), now: NOW });
    expect(w.text()).toContain('2 équipes sur 6 places · 1 prête');
    expect(w.text()).toContain('Il manque 1 membre');
    expect(w.text()).toContain('sous le minimum');
    expect(w.text()).toContain('Sans équipe · 1');

    await button(w, 'Nommer capitaine').trigger('click');
    expect(admin.updateTeam).toHaveBeenCalledWith(4, 11, { captainUserId: 40 });
    await button(w, 'Dissoudre').trigger('click');
    await flushPromises();
    expect(admin.dissolveTeam).toHaveBeenCalledWith(4, 11);
  });

  it('au tirage : ce que donne le tirage, « Tirer au sort », puis « Annoncer »', async () => {
    const participants = Array.from({ length: 14 }, (_, i) => ({ userId: i + 1, pseudo: `M${i}`, present: true }));
    const base = { teamFormation: 'DRAW', teamMin: 2, teamMax: 3, moment: 'LIVE', teams: [], participants, toSettle: false };
    admin.drawTeams.mockResolvedValue({ ...detail(base), short: [] });
    const w = await mountWith(ManageTeamsDraw, { detail: detail(base), now: NOW });
    expect(w.text()).toContain('14 présents → 5 équipes (4 de 3, 1 de 2)');
    expect(button(w, 'Annoncer les équipes').attributes('disabled')).toBeDefined();
    await button(w, 'Tirer au sort').trigger('click');
    await flushPromises();
    expect(admin.drawTeams).toHaveBeenCalledWith(4);

    const drawn = await mountWith(ManageTeamsDraw, { detail: detail({ ...base, teams: [team({ name: 'Équipe 1' })] }), now: NOW });
    expect(drawn.text()).toContain('Tirer à nouveau');
    admin.announceTeams.mockResolvedValue(detail(base));
    await button(drawn, 'Annoncer les équipes').trigger('click');
    await flushPromises();
    expect(admin.announceTeams).toHaveBeenCalledWith(4);
  });

  it('au tirage, attend la clôture des inscriptions', async () => {
    const w = await mountWith(ManageTeamsDraw, { detail: detail({ teamFormation: 'DRAW', moment: 'OPEN', teams: [], participants: [{ userId: 1, present: null }] }), now: NOW });
    expect(button(w, 'Tirer au sort').attributes('disabled')).toBeDefined();
    expect(w.text()).toContain('une fois les inscriptions closes');
  });
});

describe('les résultats par équipe', () => {
  const detail = (over = {}) => ({
    id: 4, title: 'Quiz', type: 'QUIZ', status: 'PUBLISHED', startsAt: '2026-12-01T20:00:00Z',
    participation: 'TEAM', scoring: { participation: 5, places: { 1: 20, 2: 10 } },
    pot: { kamas: 1_000_000, prizes: [{ place: 1, percent: 100 }] },
    absents: [],
    resultsDraft: [
      { teamId: 4, name: 'Les Bouftous', classable: true, place: 1, kamasWon: null, proposedKamas: 1_000_000, people: [{ ...me, deliveredAt: null }, { ...kael, deliveredAt: null }, { userId: 50, pseudo: 'Mirelune', deliveredAt: null }] },
      { teamId: 5, name: 'Les Tofus', classable: true, place: null, kamasWon: null, proposedKamas: null, people: [{ userId: 51, pseudo: 'Ombre', deliveredAt: null }] },
      { teamId: null, people: [{ userId: 60, pseudo: 'Orphelin' }] },
    ],
    ...over,
  });

  it('une ligne par équipe, la part de chacun et les présents sans équipe', async () => {
    const w = await mountWith(ManageResultsTeams, { detail: detail() });
    expect(w.text()).toContain('Les Bouftous');
    expect(w.text()).toContain('part : 333');
    expect(w.text()).toContain('Présents sans équipe · 1');
    expect(w.text()).toContain('Orphelin');
  });

  it('enregistre par équipe', async () => {
    admin.results.mockResolvedValue(detail());
    const w = await mountWith(ManageResultsTeams, { detail: detail() });
    await button(w, 'Enregistrer').trigger('click');
    expect(admin.results).toHaveBeenCalledWith(4, [
      { teamId: 4, place: 1, kamasWon: 1_000_000, itemsWon: null, note: null },
      { teamId: 5, place: null, kamasWon: null, itemsWon: null, note: null },
    ]);
  });

  it('coche « remis » membre par membre une fois enregistré', async () => {
    const saved = detail();
    saved.resultsDraft[0].kamasWon = 1_000_000;
    admin.delivered.mockResolvedValue(saved);
    const w = await mountWith(ManageResultsTeams, { detail: saved });
    const switches = w.findAll('button.eg-switch');
    await switches[1].trigger('click');
    expect(admin.delivered).toHaveBeenCalledWith(4, 40, true);
  });
});
