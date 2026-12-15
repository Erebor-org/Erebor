import { describe, expect, it } from 'vitest';
import { computed, ref } from 'vue';
import { useDrawWheel } from '../useDrawWheel';

// Un générateur figé : pickIndex(n) rend la valeur modulo n (pas de rejet pour de petites valeurs).
const fixed = (...values) => {
  let i = 0;
  return () => values[i++ % values.length];
};
const parts = (n) => Array.from({ length: n }, (_, i) => ({ key: `k${i}`, label: `P${i}` }));

describe('useDrawWheel', () => {
  it('ne lance pas sous 2 parts', () => {
    const list = ref(parts(1));
    const d = useDrawWheel({ items: computed(() => list.value) });
    expect(d.canSpin.value).toBe(false);
    expect(d.spin()).toBe(-1);
    expect(d.spinRequest.value).toBeNull();
  });

  it('tire avant l’animation, sans dévoiler la part tirée pendant la rotation', () => {
    const list = ref(parts(5));
    const d = useDrawWheel({ items: computed(() => list.value), rng: fixed(3) });
    const k = d.spin({ min: 1 });
    expect(k).toBe(3);
    expect(d.spinRequest.value).toEqual({ id: 1, index: 3 });
    expect(d.spinning.value).toBe(true);
    expect(d.canSpin.value).toBe(false);
    expect(d.highlight.value).toBe(-1);
    expect(d.result.value).toBeNull();
    // Un second lancement pendant la rotation ne fait rien.
    expect(d.spin()).toBe(-1);

    d.onDone(3);
    expect(d.spinning.value).toBe(false);
    expect(d.highlight.value).toBe(3);
    expect(d.result.value).toEqual({ item: list.value[3], context: { min: 1 } });
    expect(d.history.value).toHaveLength(1);
  });

  it('garde l’or sur la part tirée tant qu’elle est sur la roue', () => {
    const list = ref(parts(4));
    const d = useDrawWheel({ items: computed(() => list.value), rng: fixed(2) });
    d.spin();
    d.onDone();
    expect(d.highlight.value).toBe(2);
    list.value = list.value.filter((p) => p.key !== 'k0');
    expect(d.highlight.value).toBe(1);
    list.value = list.value.filter((p) => p.key !== 'k2');
    expect(d.highlight.value).toBe(-1);
  });

  it('garde les N derniers tirages, le plus récent d’abord', () => {
    const list = ref(parts(10));
    const d = useDrawWheel({ items: computed(() => list.value), historySize: 3, rng: fixed(1, 2, 3, 4) });
    for (let i = 0; i < 4; i += 1) {
      d.spin();
      d.onDone();
    }
    expect(d.history.value.map((h) => h.item.key)).toEqual(['k4', 'k3', 'k2']);
  });

  it('ignore une arrivée sans tirage en cours', () => {
    const d = useDrawWheel({ items: computed(() => parts(3)) });
    d.onDone(1);
    expect(d.result.value).toBeNull();
    expect(d.history.value).toEqual([]);
  });
});
