import { onBeforeUnmount, onMounted, ref, shallowRef, unref, watch } from 'vue';
import { prefersReducedMotion } from './useMountain';

// Enveloppe Vue de la salle de l'armée (src/three/hallScene.js), comme useMountain :
// - Three.js et la scène ne sont chargés qu'ici, par import dynamique ;
// - une seule boucle, en pause quand la salle sort de l'écran ou que l'onglet est caché ;
// - prefers-reduced-motion : scène figée ;
// - la scène est recréée quand la liste des membres change (chargement, réintégration…) ;
// - status : 'loading' → 'ready', ou 'fallback' (pas de WebGL, contexte perdu, erreur).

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
 * @param {{ members: import('vue').Ref<object[]>, observeRef?: import('vue').Ref<HTMLElement|null>,
 *   onFrame?: (view: object) => void, onCreated?: (api: object) => void }} options
 *   members : sortie de toHallMembers() ; la scène n'est créée qu'avec au moins un membre.
 */
export function useHall(canvasRef, options) {
  const status = ref('loading');
  const fallbackReason = ref(null);
  const reducedMotion = ref(prefersReducedMotion());
  const api = shallowRef(null);

  let visible = true;
  let observer = null;
  let motionQuery = null;
  let unmounted = false;
  let generation = 0;

  const sync = () => api.value?.setRunning(visible && !document.hidden);
  const onVisibility = () => sync();
  const drop = () => { api.value?.destroy(); api.value = null; };
  const fail = (reason) => {
    fallbackReason.value = reason;
    status.value = 'fallback';
    drop();
  };

  const create = async () => {
    const run = ++generation;
    drop();
    const canvas = unref(canvasRef);
    const members = unref(options.members) || [];
    if (!canvas || !members.length) return;
    if (!hasWebGL()) { fail('no-webgl'); return; }
    status.value = 'loading';
    let createHall;
    try {
      ({ createHall } = await import('@/three/hallScene'));
    } catch {
      fail('load-error');
      return;
    }
    if (unmounted || run !== generation) return;
    const coarse = !!window.matchMedia?.('(pointer: coarse)').matches;
    const instance = createHall(canvas, {
      members,
      reducedMotion: reducedMotion.value,
      maxDpr: window.innerWidth < 768 || coarse ? 1.5 : 2,
      onFrame: (view) => options.onFrame?.(view),
      onReady: () => { status.value = 'ready'; },
      onError: (reason) => fail(reason),
    });
    if (!instance) return;
    api.value = instance;
    options.onCreated?.(instance);
    sync();
  };

  const onMotionChange = (e) => {
    reducedMotion.value = e.matches;
    if (status.value !== 'fallback') create();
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

  watch(() => unref(options.members), () => { if (status.value !== 'fallback') create(); });

  onBeforeUnmount(() => {
    unmounted = true;
    observer?.disconnect();
    document.removeEventListener('visibilitychange', onVisibility);
    motionQuery?.removeEventListener?.('change', onMotionChange);
    drop();
  });

  return { status, fallbackReason, reducedMotion, api };
}
