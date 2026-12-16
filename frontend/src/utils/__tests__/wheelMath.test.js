import { describe, expect, it } from 'vitest';
import { angleAt, easeOutQuart, indexAt, pickIndex, spinPlan, targetAngle, wrapAngle } from '../wheelMath';

// Un générateur figé (mulberry32), qui rend des entiers de 32 bits : les tests sont reproductibles.
function seeded(seed) {
  let a = seed >>> 0;
  return () => {
    a = (a + 0x6d2b79f5) >>> 0;
    let t = a;
    t = Math.imul(t ^ (t >>> 15), t | 1);
    t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
    return (t ^ (t >>> 14)) >>> 0;
  };
}

describe('pickIndex (spec 11, § 3.4)', () => {
  it('reste dans les bornes', () => {
    const rng = seeded(1);
    for (let n = 1; n <= 200; n++) {
      for (let i = 0; i < 50; i++) {
        const k = pickIndex(n, rng);
        expect(Number.isInteger(k)).toBe(true);
        expect(k).toBeGreaterThanOrEqual(0);
        expect(k).toBeLessThan(n);
      }
    }
  });

  it('ne biaise pas : chaque part sort à peu près autant (n = 7, 70 000 tirages)', () => {
    const rng = seeded(42);
    const n = 7;
    const counts = new Array(n).fill(0);
    for (let i = 0; i < 70000; i++) counts[pickIndex(n, rng)]++;
    // Écart attendu ~ √(10 000) = 100 ; on tolère 5 %.
    counts.forEach((c) => expect(Math.abs(c - 10000)).toBeLessThan(500));
  });

  it('rejette les valeurs au-delà du dernier multiple de n (pas de biais du modulo)', () => {
    // n = 3 : 2³² = 3·1 431 655 765 + 1, donc 4 294 967 295 est rejeté.
    const values = [4294967295, 4294967294, 5];
    const rng = () => values.shift();
    expect(pickIndex(3, rng)).toBe(4294967294 % 3);
    expect(values).toEqual([5]);
  });

  it('refuse un nombre de parts invalide et un générateur cassé', () => {
    expect(() => pickIndex(0)).toThrow(RangeError);
    expect(() => pickIndex(2.5)).toThrow(RangeError);
    expect(() => pickIndex(3, () => 4294967295)).toThrow();
  });

  it('marche sans générateur fourni (crypto du navigateur, ou repli)', () => {
    const k = pickIndex(10);
    expect(k).toBeGreaterThanOrEqual(0);
    expect(k).toBeLessThan(10);
  });
});

describe('targetAngle et indexAt', () => {
  it('pour n de 2 à 200 et 1 000 tirages simulés, l’arrivée tombe toujours sur k', { timeout: 20000 }, () => {
    const rng = seeded(7);
    let theta = 0.35;
    for (let n = 2; n <= 200; n++) {
      for (let i = 0; i < 1000; i++) {
        const k = pickIndex(n, rng);
        const plan = spinPlan({ theta, k, n, reduced: i % 10 === 0, rng });
        expect(indexAt(plan.to, n)).toBe(k);
        expect(plan.to).toBeGreaterThan(theta);
        theta = plan.to;
      }
    }
  });

  it('est cohérent : la cible sans écart tombe au milieu de la part', () => {
    for (const n of [2, 3, 12, 48, 81, 150, 200]) {
      for (let k = 0; k < n; k++) {
        const to = targetAngle(1.234, k, n, 5, 0);
        expect(indexAt(to, n)).toBe(k);
        const part = (Math.PI * 2) / n;
        // Juste avant et juste après : on reste dans la part k (± presque une demi-part).
        expect(indexAt(to - part * 0.49, n)).toBe(k);
        expect(indexAt(to + part * 0.49, n)).toBe(k);
      }
    }
  });

  it('fait 5 ou 6 tours complets, et aucun sous prefers-reduced-motion', () => {
    const rng = seeded(3);
    for (let i = 0; i < 200; i++) {
      const p = spinPlan({ theta: 0, k: 0, n: 12, rng });
      const turns = (p.to - p.from) / (Math.PI * 2);
      expect(turns).toBeGreaterThan(5);
      expect(turns).toBeLessThan(7);
      expect(p.duration).toBeGreaterThanOrEqual(4300);
      expect(p.duration).toBeLessThanOrEqual(5000);
      const r = spinPlan({ theta: 0, k: 0, n: 12, reduced: true, rng });
      expect((r.to - r.from) / (Math.PI * 2)).toBeLessThan(1.01);
      expect(r.duration).toBe(500);
    }
  });

  it('indexAt suit la rotation : la part sous le pointeur change dans l’ordre inverse', () => {
    const n = 4;
    const part = Math.PI / 2;
    expect(indexAt(0.001, n)).toBe(3);
    expect(indexAt(-0.001, n)).toBe(0);
    expect(indexAt(-part - 0.001, n)).toBe(1);
    expect(indexAt(0, 0)).toBe(-1);
  });
});

describe('easeOutQuart, angleAt et wrapAngle', () => {
  it('part de 0, finit à 1 et ralentit', () => {
    expect(easeOutQuart(0)).toBe(0);
    expect(easeOutQuart(1)).toBe(1);
    expect(easeOutQuart(2)).toBe(1);
    expect(easeOutQuart(-1)).toBe(0);
    expect(easeOutQuart(0.5)).toBeCloseTo(0.9375);
  });

  it('angleAt va de from à to', () => {
    const plan = { from: 1, to: 11, duration: 1000 };
    expect(angleAt(plan, 0)).toBe(1);
    expect(angleAt(plan, 1000)).toBe(11);
    expect(angleAt(plan, 5000)).toBe(11);
  });

  it('wrapAngle ramène dans [0, 2π)', () => {
    expect(wrapAngle(-0.5)).toBeCloseTo(Math.PI * 2 - 0.5);
    expect(wrapAngle(Math.PI * 4 + 1)).toBeCloseTo(1);
  });
});
