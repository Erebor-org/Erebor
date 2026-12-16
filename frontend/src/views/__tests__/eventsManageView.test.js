// @vitest-environment jsdom
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';

// La page de gestion (spec 12, § 9.7) : la liste triée, le premier événement choisi d'office,
// les onglets dans l'adresse. Les onglets eux-mêmes sont remplacés par des bouchons.
const api = vi.hoisted(() => ({ list: vi.fn(), detail: vi.fn(), members: vi.fn() }));
vi.mock('@/services/eventsApi', () => ({
  adminEvents: api,
  eventsError: (e, fallback) => e?.message ?? fallback,
}));

const { default: EventsManageView } = await import('../evenements/EventsManageView.vue');

const item = (id, moment, over = {}) => ({ id, slug: `e${id}`, type: 'QUIZ', title: `Événement ${id}`, moment, status: 'PUBLISHED', registered: 0, pending: {}, ...over });
const detailOf = (id) => ({ ...item(id, 'OPEN'), registered: 3, waitlist: 1, poll: { slots: [] }, startsAt: '2027-01-08T20:00:00Z' });

async function setup(path = '/evenements/gestion') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/evenements/gestion', component: EventsManageView },
      { path: '/:p(.*)*', component: { render: () => null } },
    ],
  });
  router.push(path);
  await router.isReady();
  const tab = (name) => ({ name, props: ['detail'], template: `<p class="stub">${name}</p>` });
  const wrapper = mount({ template: '<RouterView />' }, {
    global: {
      plugins: [router],
      stubs: {
        ManageInfos: tab('infos'), ManagePoll: tab('sondage'), ManageRegistrations: tab('inscrits'), ManagePot: tab('cagnotte'), ManageResults: tab('resultats'),
        ManageTypePoll: true, MomentPill: true, TypeChip: true, EventIllustration: true,
      },
    },
  });
  await flushPromises();
  return { wrapper, router };
}

beforeEach(() => {
  Object.values(api).forEach((f) => f.mockReset());
  api.list.mockResolvedValue({ items: [item(1, 'DONE'), item(2, 'OPEN'), item(3, 'RESULTS_PENDING', { pending: { results: true } })], ideasUnseen: 0, typePoll: null });
  api.detail.mockImplementation((id) => Promise.resolve(detailOf(id)));
  api.members.mockResolvedValue({ items: [] });
});

describe('la gestion des événements', () => {
  it('choisit d’office ce qui attend une action', async () => {
    const { wrapper, router } = await setup();
    expect(router.currentRoute.value.query.evenement).toBe('3');
    expect(api.detail).toHaveBeenCalledWith(3);
    expect(wrapper.findAll('.ml-name').map((n) => n.text())).toEqual(['Événement 3', 'Événement 2', 'Événement 1']);
    expect(wrapper.find('.ml-item.is-current').text()).toContain('Résultats');
  });

  it('garde l’onglet dans l’adresse et montre les compteurs', async () => {
    const { wrapper, router } = await setup('/evenements/gestion?evenement=2&onglet=inscrits');
    expect(api.detail).toHaveBeenCalledWith(2);
    expect(wrapper.find('.stub').text()).toBe('inscrits');
    expect(wrapper.find('#em-tab-inscrits').text()).toContain('4');
    await wrapper.find('#em-tab-cagnotte').trigger('click');
    await flushPromises();
    expect(router.currentRoute.value.query.onglet).toBe('cagnotte');
    expect(wrapper.find('.stub').text()).toBe('cagnotte');
  });

  it('dit pourquoi la liste ne charge pas', async () => {
    api.list.mockRejectedValue(new Error('Réservé aux animateurs.'));
    const { wrapper } = await setup();
    expect(wrapper.find('[role="alert"]').text()).toContain('Réservé aux animateurs.');
  });
});
