// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@/services/eventsApi', () => ({ live: vi.fn() }));
const { useLivePoll } = await import('../useLivePoll');

// Le direct de la course (spec 12.2 § 4) : toutes les 5 s, avec l'ETag reçu ; un 304 garde les
// données ; rien quand l'onglet est caché ou la course arrêtée ; l'heure vient du serveur.
function host(fetcher, active) {
  let api;
  const Host = defineComponent({
    setup() {
      api = useLivePoll(() => '/events/course-12/course', active, { fetcher });
      return () => h('div');
    },
  });
  return { wrapper: mount(Host), api: () => api };
}

let hidden = false;
beforeEach(() => {
  vi.useFakeTimers();
  vi.setSystemTime(new Date('2026-12-20T20:00:00Z'));
  hidden = false;
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
});
afterEach(() => { vi.useRealTimers(); });

describe('le direct', () => {
  it('relit toutes les 5 s avec l’ETag, et garde les données sur un 304', async () => {
    const view = { version: 3, serverNow: '2026-12-20T20:00:02Z' };
    const fetcher = vi.fn()
      .mockResolvedValueOnce({ status: 200, data: view, etag: 'W/"a"' })
      .mockResolvedValueOnce({ status: 304, data: null, etag: 'W/"a"' })
      .mockResolvedValueOnce({ status: 200, data: { ...view, version: 4 }, etag: 'W/"b"' });
    const { wrapper, api } = host(fetcher, ref(true));
    await flushPromises();
    expect(fetcher).toHaveBeenLastCalledWith('/events/course-12/course', null);
    expect(api().data.value.version).toBe(3);
    expect(api().offset.value).toBe(2000);

    await vi.advanceTimersByTimeAsync(5000);
    expect(fetcher).toHaveBeenLastCalledWith('/events/course-12/course', 'W/"a"');
    expect(api().data.value.version).toBe(3);

    await vi.advanceTimersByTimeAsync(5000);
    expect(api().data.value.version).toBe(4);
    wrapper.unmount();
  });

  it('ne relit pas un onglet caché, ni une course arrêtée', async () => {
    const fetcher = vi.fn().mockResolvedValue({ status: 200, data: { serverNow: null }, etag: null });
    const active = ref(true);
    const { wrapper } = host(fetcher, active);
    await flushPromises();
    expect(fetcher).toHaveBeenCalledTimes(1);

    hidden = true;
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(15000);
    expect(fetcher).toHaveBeenCalledTimes(1);

    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    await flushPromises();
    expect(fetcher).toHaveBeenCalledTimes(2);

    active.value = false;
    await vi.advanceTimersByTimeAsync(15000);
    expect(fetcher).toHaveBeenCalledTimes(2);
    wrapper.unmount();
  });

  it('remplace les données par la réponse d’une action', async () => {
    const fetcher = vi.fn().mockResolvedValue({ status: 200, data: { version: 1, serverNow: null }, etag: 'W/"a"' });
    const { wrapper, api } = host(fetcher, ref(false));
    await flushPromises();
    api().set({ version: 2, serverNow: '2026-12-20T19:59:59Z' });
    expect(api().data.value.version).toBe(2);
    expect(api().offset.value).toBe(-1000);
    wrapper.unmount();
  });
});
