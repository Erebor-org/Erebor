// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils';

// Lot 16 : le statut dans Utilisateurs, et les deux réglages d'ouverture.
const get = vi.fn();
const put = vi.fn();
vi.mock('@/config/axios', () => ({ default: { get: (...a) => get(...a), put: (...a) => put(...a), post: vi.fn(async () => ({ data: {} })) } }));
vi.mock('@/stores/authStore', () => ({ useAuthStore: () => ({ roles: ['ROLE_OWNERS'], user: { roles: ['ROLE_OWNERS'] } }) }));
vi.mock('vue-router', () => ({ useRouter: () => ({ push: vi.fn() }) }));
const { default: ManageUsers } = await import('../ManageUsers.vue');

const user = (id, username, key, more = {}) => ({ id, username, roles: ['ROLE_USER'], characterId: id, character: { id, pseudo: username, class: 'iop', sex: 0, circle: key === 'MEMBRE' ? 'GUILDE' : 'EXTERIEUR' }, status: { key, open: false }, forcedStatus: null, discord: null, hasPassword: true, ...more });
let w;
beforeEach(async () => {
  [get, put].forEach((f) => f.mockReset());
  get.mockImplementation(async (url) => {
    if (url.endsWith('/admin/users')) return { data: [user(1, 'Tisonne', 'MEMBRE'), user(2, 'Brindille', 'VOYAGEUR')] };
    if (url.endsWith('/admin/settings')) return { data: { settings: { 'access.open_to_friends': false, 'access.open_to_travelers': false } } };
    if (url.endsWith('/characters/')) return { data: [{ id: 1, pseudo: 'Tisonne', class: 'iop', isArchived: false }] };
    return { data: {} };
  });
  w = mount(ManageUsers, { global: { stubs: { RouterLink: RouterLinkStub } }, attachTo: document.body });
  await flushPromises();
});
afterEach(() => w.unmount());

describe('utilisateurs : statut et ouverture', () => {
  it('montre le statut ; seul un compte hors guilde peut en recevoir un autre', () => {
    const cells = w.findAll('.tt-cell--status');
    expect(cells.map((c) => c.find('.splate').text())).toEqual(['Membre', 'Voyageur']);
    expect(cells[0].findComponent({ name: 'ErSelect' }).exists()).toBe(false);
    expect(cells[1].findComponent({ name: 'ErSelect' }).props('modelValue')).toBe('');
    expect(w.findAll('.tt-cell--character')[1].findComponent({ name: 'ErSelect' }).props('options')[1].label).toBe('Brindille (hors guilde)');
  });

  it('force un statut, puis revient à l’automatique', async () => {
    const select = () => w.findAll('.tt-cell--status')[1].findComponent({ name: 'ErSelect' });
    put.mockResolvedValueOnce({ data: { user: { status: { key: 'AMI', open: false }, forcedStatus: 'AMI' } } });
    select().vm.$emit('update:modelValue', 'AMI');
    await flushPromises();
    expect(put.mock.calls[0][1]).toEqual({ forcedStatus: 'AMI' });
    expect(w.findAll('.splate')[1].text()).toBe('Ami');
    put.mockResolvedValueOnce({ data: { user: { status: { key: 'VOYAGEUR', open: false }, forcedStatus: null } } });
    select().vm.$emit('update:modelValue', '');
    await flushPromises();
    expect(put.mock.calls[1][1]).toEqual({ forcedStatus: null });
  });

  it('les deux réglages sont coupés au départ ; un refus du serveur remet la case', async () => {
    const boxes = w.findAll('[role=switch]');
    expect(boxes.map((b) => b.element.checked)).toEqual([false, false]);
    put.mockResolvedValueOnce({ data: { settings: { 'access.open_to_friends': true, 'access.open_to_travelers': false } } });
    await boxes[0].setValue(true);
    await flushPromises();
    expect(put.mock.calls[0][1]).toEqual({ 'access.open_to_friends': true });
    expect(boxes[0].element.checked).toBe(true);
    put.mockRejectedValueOnce({ response: { data: { error: 'non' } } });
    await boxes[1].setValue(true);
    await flushPromises();
    expect(boxes[1].element.checked).toBe(false);
  });
});
