import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ref } from 'vue';
import { CYCLE_MS, usePodiumCycle } from '../usePodiumCycle';

// Spec 10.1, § 9 et § 12 : il change toutes les 10 s ; pause au survol, au focus et au bouton ;
// arrêt après un choix ; aucun défilement avec prefers-reduced-motion.
describe('usePodiumCycle', () => {
  beforeEach(() => { vi.useFakeTimers(); });
  afterEach(() => { vi.useRealTimers(); });

  it('change toutes les 10 s', () => {
    const c = usePodiumCycle();
    c.start();
    expect(c.current.value).toBe('ascension');
    vi.advanceTimersByTime(CYCLE_MS - 100);
    expect(c.current.value).toBe('ascension');
    expect(c.progress.value).toBeGreaterThan(0.9);
    vi.advanceTimersByTime(100);
    expect(c.current.value).toBe('precision');
    vi.advanceTimersByTime(CYCLE_MS);
    expect(c.current.value).toBe('ascension');
    c.stop();
  });

  it('se met en pause au survol, au focus et au bouton', () => {
    const c = usePodiumCycle();
    c.start();
    c.setHover(true);
    vi.advanceTimersByTime(CYCLE_MS * 2);
    expect(c.current.value).toBe('ascension');
    c.setHover(false);
    c.setFocus(true);
    vi.advanceTimersByTime(CYCLE_MS * 2);
    expect(c.current.value).toBe('ascension');
    c.setFocus(false);
    c.togglePause();
    vi.advanceTimersByTime(CYCLE_MS * 2);
    expect([c.current.value, c.paused.value]).toEqual(['ascension', true]);
    c.togglePause();
    vi.advanceTimersByTime(CYCLE_MS);
    expect(c.current.value).toBe('precision');
    c.stop();
  });

  it('s’arrête pour la visite après un choix, et l’annonce alors', () => {
    const c = usePodiumCycle();
    c.start();
    expect(c.ariaLive.value).toBe('off');
    c.choose('precision');
    vi.advanceTimersByTime(CYCLE_MS * 3);
    expect([c.current.value, c.running.value, c.ariaLive.value]).toEqual(['precision', false, 'polite']);
    c.stop();
  });

  it('ne défile pas avec prefers-reduced-motion, ni onglet caché', () => {
    const reduced = usePodiumCycle({ reduced: true });
    reduced.start();
    vi.advanceTimersByTime(CYCLE_MS * 3);
    expect([reduced.current.value, reduced.canCycle.value]).toEqual(['ascension', false]);
    reduced.choose('precision');
    expect(reduced.current.value).toBe('precision');
    reduced.stop();

    const hidden = ref(true);
    const c = usePodiumCycle({ hidden });
    c.start();
    vi.advanceTimersByTime(CYCLE_MS * 2);
    expect(c.current.value).toBe('ascension');
    hidden.value = false;
    vi.advanceTimersByTime(CYCLE_MS);
    expect(c.current.value).toBe('precision');
    c.stop();
  });
});
