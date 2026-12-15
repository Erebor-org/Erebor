// Les calculs des Roues (spec 11, § 3.4) : le tirage et l'angle d'arrivée.
//
// Le résultat est tiré AVANT l'animation, sur la liste figée au clic : la roue ne fait que le
// montrer. Le tirage passe par crypto.getRandomValues, avec un rejet contre le biais du modulo.
//
// Convention d'angle (celle de la référence `roues-roue3d.reference.js`) : la part i occupe
// [i·part, (i+1)·part] dans le sens horaire depuis le haut, et la roue tourne de θ. La part
// sous le pointeur (en haut) est floor(((−θ) mod 2π) / part).

const TAU = Math.PI * 2;
const UINT32 = 2 ** 32;

/** Un entier non signé de 32 bits, du générateur du navigateur (repli : Math.random). */
export function cryptoUint32() {
  const c = globalThis.crypto;
  if (c && typeof c.getRandomValues === 'function') {
    return c.getRandomValues(new Uint32Array(1))[0];
  }
  return Math.floor(Math.random() * UINT32);
}

/**
 * Un index uniforme dans [0, n). `rng` rend un entier de [0, 2³²) ; les valeurs au-delà du
 * dernier multiple de n sont rejetées, pour que chaque index ait exactement la même chance.
 */
export function pickIndex(n, rng = cryptoUint32) {
  if (!Number.isInteger(n) || n < 1) throw new RangeError(`pickIndex: n invalide (${n})`);
  if (n === 1) return 0;
  const limit = Math.floor(UINT32 / n) * n;
  for (let guard = 0; guard < 64; guard++) {
    const x = rng();
    if (x < limit) return x % n;
  }
  // 64 rejets de suite n'arrivent pas avec un vrai générateur (probabilité < 2⁻⁶⁴).
  throw new Error('pickIndex: générateur défaillant');
}

/** Un réel de [0, 1), pour ce qui ne décide rien (durée, écart d'arrivée, nombre de tours). */
export function cryptoUnit(rng = cryptoUint32) {
  return rng() / UINT32;
}

/** θ ramené dans [0, 2π). */
export function wrapAngle(theta) {
  return ((theta % TAU) + TAU) % TAU;
}

/** La part sous le pointeur quand la roue a tourné de θ. */
export function indexAt(theta, n) {
  if (!n) return -1;
  return Math.min(n - 1, Math.floor(wrapAngle(-theta) / (TAU / n)));
}

/**
 * L'angle d'arrivée pour que la part k s'arrête sous le pointeur, depuis θ : `turns` tours
 * complets, plus un écart `jitter` (en radians, à garder sous la demi-part). Toujours au-delà
 * de θ (la roue ne recule jamais).
 */
export function targetAngle(theta, k, n, turns, jitter = 0) {
  const part = TAU / n;
  const base = theta - wrapAngle(theta);
  let to = base + TAU * turns + (TAU - (k + 0.5) * part) + jitter;
  while (to <= theta + 0.01) to += TAU;
  return to;
}

/** Ralentissement en fin de course (quartique). */
export function easeOutQuart(t) {
  const c = Math.min(1, Math.max(0, t));
  return 1 - (1 - c) ** 4;
}

/**
 * Le plan d'un tirage déjà décidé (part k) : d'où, jusqu'où et combien de temps.
 * 5 ou 6 tours, 4,3 à 5 s, écart dans ±30 % de la part ; sous prefers-reduced-motion,
 * aucun tour complet et 0,5 s.
 */
export function spinPlan({ theta, k, n, reduced = false, rng = cryptoUint32 }) {
  const part = TAU / n;
  const turns = reduced ? 0 : 5 + (cryptoUnit(rng) < 0.5 ? 0 : 1);
  const jitter = (cryptoUnit(rng) - 0.5) * part * 0.6;
  return {
    from: theta,
    to: targetAngle(theta, k, n, turns, jitter),
    duration: reduced ? 500 : 4300 + cryptoUnit(rng) * 700,
    target: k,
  };
}

/** L'angle à l'instant `elapsed` (ms) d'un plan de tirage. */
export function angleAt(plan, elapsed) {
  return plan.from + (plan.to - plan.from) * easeOutQuart(elapsed / plan.duration);
}
