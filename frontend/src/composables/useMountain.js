import { nextTick, onBeforeUnmount, onMounted, ref, shallowRef, unref, watch } from 'vue';

// Enveloppe Vue de la scène Three.js de la montagne (src/three/mountainScene.js).
// - Three.js n'est chargé qu'ici, par import dynamique : il ne pèse pas sur le premier affichage.
// - Une seule boucle d'animation, en pause quand le bloc sort de l'écran ou que l'onglet est caché.
// - prefers-reduced-motion : la scène est figée (rendue, mais sans mouvement).
// - Relief de 120 × 65 sur mobile ou écran étroit (< 768 px), 240 × 130 sinon.
// - status : 'loading' → 'ready', ou 'fallback' (pas de WebGL, contexte perdu, erreur de chargement).

/** Nombre de colonnes de la grille du relief (les lignes suivent : 65 et 130). */
export const MOBILE_GRID = 120;
export const DESKTOP_GRID = 240;

export function pickGridSize(width, coarsePointer) {
  return width < 768 || coarsePointer ? MOBILE_GRID : DESKTOP_GRID;
}

export function prefersReducedMotion() {
  return typeof window !== 'undefined' && !!window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
}

function hasWebGL() {
  try {
    const c = document.createElement('canvas');
    return !!(c.getContext('webgl2') || c.getContext('webgl'));
  } catch {
    return false;
  }
}

/**
 * @param {import('vue').Ref<HTMLCanvasElement|null>} canvasRef
 * @param {{ currentRank: import('vue').Ref<number>|number, observeRef?: import('vue').Ref<HTMLElement|null>,
 *   onFrame?: (markers: number[][], pois: number[][]) => void, forceFallback?: import('vue').Ref<boolean>|boolean }} options
 */
export function useMountain(canvasRef, options = {}) {
  const status = ref('loading');
  const fallbackReason = ref(null);
  const reducedMotion = ref(prefersReducedMotion());
  const api = shallowRef(null);

  let visible = true;
  let observer = null;
  let motionQuery = null;
  let unmounted = false;

  const sync = () => api.value?.setRunning(visible && !document.hidden);
  const onVisibility = () => sync();
  const fail = (reason) => {
    fallbackReason.value = reason;
    status.value = 'fallback';
    api.value?.destroy();
    api.value = null;
  };

  const create = async () => {
    const canvas = unref(canvasRef);
    if (!canvas) return;
    if (unref(options.forceFallback)) { fail('forced'); return; }
    if (!hasWebGL()) { fail('no-webgl'); return; }
    let createMountain;
    try {
      ({ createMountain } = await import('@/three/mountainScene'));
    } catch {
      fail('load-error');
      return;
    }
    if (unmounted) return;
    const coarse = !!window.matchMedia?.('(pointer: coarse)').matches;
    const instance = createMountain(canvas, {
      currentRank: unref(options.currentRank) ?? -1,
      reducedMotion: reducedMotion.value,
      gridSize: pickGridSize(window.innerWidth, coarse),
      onFrame: (markers, pois) => options.onFrame?.(markers, pois),
      onReady: () => { status.value = 'ready'; },
      onError: (reason) => fail(reason),
    });
    if (!instance) return; // onError a déjà basculé sur la version de secours
    api.value = instance;
    sync();
  };

  // Changer la préférence de mouvement en cours de route : on recrée la scène.
  const onMotionChange = (e) => {
    reducedMotion.value = e.matches;
    if (status.value === 'fallback') return;
    api.value?.destroy();
    api.value = null;
    status.value = 'loading';
    create();
  };

  onMounted(() => {
    const target = unref(options.observeRef) || unref(canvasRef);
    if (target && typeof IntersectionObserver !== 'undefined') {
      observer = new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; sync(); }, { rootMargin: '80px' });
      observer.observe(target);
    }
    document.addEventListener('visibilitychange', onVisibility);
    motionQuery = window.matchMedia?.('(prefers-reduced-motion: reduce)');
    motionQuery?.addEventListener?.('change', onMotionChange);
    create();
  });

  onBeforeUnmount(() => {
    unmounted = true;
    observer?.disconnect();
    document.removeEventListener('visibilitychange', onVisibility);
    motionQuery?.removeEventListener?.('change', onMotionChange);
    api.value?.destroy();
    api.value = null;
  });

  watch(() => unref(options.currentRank), (i) => api.value?.setCurrentRank(i ?? -1));
  // Forcer la version de secours (démo /styleguide, tests) ou revenir à la 3D.
  watch(() => unref(options.forceFallback), (forced) => {
    if (forced) { fail('forced'); return; }
    if (status.value === 'fallback' && fallbackReason.value === 'forced') {
      fallbackReason.value = null;
      status.value = 'loading';
      nextTick(create); // le canvas réapparaît (v-show) avant la création
    }
  });

  return { status, fallbackReason, reducedMotion, api };
}
