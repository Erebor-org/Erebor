// @vitest-environment jsdom
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { flushPromises, mount } from '@vue/test-utils';

vi.mock('@/services/eventsApi', () => ({ events: { draws: vi.fn() } }));
const { useLotoDraws, POLL_MS } = await import('../useLotoDraws');

// Les tirages suivis en direct (spec 12, § 9.3) : une relève toutes les 3 s pendant la soirée,
// jamais avant ni après, ni onglet caché, et plus du tout une fois le gagnant connu.
function host(initial, fetcher) {
  let api;
  const Host = defineComponent({
    setup() {
      api = useLotoDraws('loto', initial, { fetcher });
      return () => h('div');
    },
  });
  const wrapper = mount(Host);
  return { wrapper, api: () => api };
}

const state = (over = {}) => ({ moment: 'LIVE', won: false, draws: [], ...over });
let hidden = false;

beforeEach(() => {
  vi.useFakeTimers();
  hidden = false;
  Object.defineProperty(document, 'hidden', { configurable: true, get: () => hidden });
});
afterEach(() => { vi.useRealTimers(); });

describe('le suivi des tirages', () => {
  it('relève toutes les 3 s pendant la soirée, et s’arrête au gagnant', async () => {
    const fetcher = vi.fn()
      .mockResolvedValueOnce(state({ draws: [{ number: 341 }] }))
      .mockResolvedValueOnce(state({ won: true, draws: [{ number: 341 }, { number: 352 }] }));
    const { wrapper, api } = host(state(), fetcher);
    expect(fetcher).not.toHaveBeenCalled();
    await vi.advanceTimersByTimeAsync(POLL_MS);
    expect(fetcher).toHaveBeenCalledTimes(1);
    expect(api().state.value.draws).toHaveLength(1);
    await vi.advanceTimersByTimeAsync(POLL_MS);
    expect(fetcher).toHaveBeenCalledTimes(2);
    expect(api().active.value).toBe(false);
    await vi.advanceTimersByTimeAsync(POLL_MS * 3);
    expect(fetcher).toHaveBeenCalledTimes(2);
    wrapper.unmount();
  });

  it('ne relève rien avant la soirée', async () => {
    const fetcher = vi.fn();
    const { wrapper } = host(state({ moment: 'REGISTRATION_CLOSED' }), fetcher);
    await vi.advanceTimersByTimeAsync(POLL_MS * 3);
    expect(fetcher).not.toHaveBeenCalled();
    wrapper.unmount();
  });

  it('se met en pause onglet caché et relit au retour', async () => {
    const fetcher = vi.fn().mockResolvedValue(state());
    const { wrapper } = host(state(), fetcher);
    hidden = true;
    document.dispatchEvent(new Event('visibilitychange'));
    await vi.advanceTimersByTimeAsync(POLL_MS * 3);
    expect(fetcher).not.toHaveBeenCalled();
    hidden = false;
    document.dispatchEvent(new Event('visibilitychange'));
    await flushPromises();
    expect(fetcher).toHaveBeenCalledTimes(1);
    wrapper.unmount();
  });

  it('s’arrête quand on quitte la page', async () => {
    const fetcher = vi.fn().mockResolvedValue(state());
    const { wrapper } = host(state(), fetcher);
    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(POLL_MS * 3);
    expect(fetcher).not.toHaveBeenCalled();
  });
});
