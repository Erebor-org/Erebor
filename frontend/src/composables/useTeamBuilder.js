// « Construis ton équipe » (spec 11, § 5) : l'état de l'équipe, les tirages, les relances et
// la sauvegarde sur l'appareil. Le hasard reste à la roue : chaque personnage tiré l'est par
// pickIndex (crypto, rejet contre le biais) AVANT l'animation, sur la roue figée au clic ;
// WheelStage3D ne fait que le montrer. Le sexe et (avec l'option) l'élément sont tirés de même.
//
//   const t = useTeamBuilder();
//   <WheelStage3D :segments="t.segments.value" :highlight="t.highlight.value"
//                 :spin-request="t.spinRequest.value" @done="t.onDone" />
import { computed, ref, watch } from 'vue';
import { useWheelSave } from '@/composables/useWheelSave';
import { prefersReducedMotion } from '@/composables/useMountain';
import { recommendedElements } from '@/utils/classRoles';
import { classIcon, classLabel } from '@/utils/classes';
import { cryptoUint32, pickIndex } from '@/utils/wheelMath';
import {
  OLD_SAVE_KEY, SAVE_KEY, addChosen, applyDraw, createTeam, drawPool, fromOldClassSave, isFull, rerollPool,
  sanitizeTeamSave,
} from '@/utils/teamState';

/** La part tirée reste en or ce temps, puis le personnage rejoint l'équipe (§ 5.2). */
export const LAND_MS = 900;
/** La pause entre deux tirages enchaînés. */
export const CHAIN_PAUSE_MS = 650;
/** « Derniers tirages » : les classes tirées de la session, les plus récentes d'abord. */
export const HISTORY_SIZE = 6;

/** La part de la roue : le portrait (homme) et le nom. */
export const classSegment = (key) => ({ key, label: classLabel(key), image: classIcon(key) });

export function useTeamBuilder({ rng = cryptoUint32, timers = globalThis, reduced = prefersReducedMotion() } = {}) {
  const store = useWheelSave(SAVE_KEY, { version: 1, sanitize: sanitizeTeamSave });
  const oldStore = useWheelSave(OLD_SAVE_KEY, { version: 1, sanitize: fromOldClassSave });

  function initial() {
    const saved = store.load();
    if (saved) return saved;
    const old = oldStore.load();
    oldStore.clear();
    return old ?? createTeam();
  }

  const state = ref(initial());
  /** idle, spinning (la roue tourne), landing (la part tirée est en or). */
  const phase = ref('idle');
  /** Le tirage en cours : { index, kind: 'draw'|'reroll', role, pool, k }. */
  const job = ref(null);
  const chaining = ref(false);
  const spinRequest = ref(null);
  const history = ref([]);
  /** Le dernier personnage arrivé : { index, key, kind }. */
  const last = ref(null);
  /** La roue du dernier tirage ({ pool, k }) : montrée, la part tirée en or, une fois l'équipe complète. */
  const lastSpin = ref(null);
  let spinCount = 0;
  let timer = null;

  const spinning = computed(() => phase.value !== 'idle');
  const full = computed(() => isFull(state.value));
  const pool = computed(() => drawPool(state.value));
  /** L'équipe vient d'être complétée par la roue : on garde la roue du dernier tirage. */
  const showLast = computed(() => !job.value && full.value && Boolean(lastSpin.value));
  /** La roue : figée pendant un tirage, la dernière une fois l'équipe complète, sinon les classes possibles. */
  const wheelKeys = computed(() => {
    if (job.value) return job.value.pool;
    return showLast.value ? lastSpin.value.pool : pool.value;
  });
  const segments = computed(() => wheelKeys.value.map(classSegment));
  /** La roue tourne à partir de 2 parts (§ 9). */
  const canDraw = computed(() => !spinning.value && !full.value && pool.value.length >= 2);
  /** Jamais d'or pendant la rotation : ce serait dévoiler le tirage. */
  const highlight = computed(() => {
    if (phase.value === 'landing' && job.value) return job.value.k;
    return showLast.value ? lastSpin.value.k : -1;
  });
  /** La place en cours de tirage (cerclée d'or), ou -1. */
  const drawingIndex = computed(() => (job.value ? job.value.index : -1));

  const status = computed(() => {
    const s = state.value;
    if (phase.value === 'spinning') {
      return job.value?.kind === 'reroll' ? `La roue tourne pour la place ${job.value.index + 1}…` : 'La roue tourne…';
    }
    if (phase.value === 'landing') return `${classLabel(job.value.pool[job.value.k])} rejoint l’équipe…`;
    if (full.value) return s.size === 1 ? 'Ton personnage est prêt.' : `L’équipe est complète : ${s.size} personnages.`;
    const n = pool.value.length;
    if (n === 0) return 'Plus aucune classe sur la roue : change le réglage de l’étape 3.';
    if (n === 1) return 'Une seule classe possible : choisis-la à l’étape 2, ou remets des classes sur la roue.';
    return `Personnage ${s.slots.length + 1} sur ${s.size} : ${n} classes sur la roue`;
  });

  watch(state, (s) => store.save(s));

  /** Change l'équipe hors tirage : `fn(state)` rend le nouvel état. */
  function update(fn) {
    if (spinning.value) return;
    stopChain();
    const before = state.value.slots.map((x) => x.cls).join();
    state.value = fn(state.value);
    // La roue du dernier tirage reste tant que la composition ne change pas (palier, élément, sexe).
    if (state.value.slots.map((x) => x.cls).join() !== before || !full.value) lastSpin.value = null;
  }

  /** Arrête un enchaînement en attente (une modification à la main l'interrompt). */
  function stopChain() {
    chaining.value = false;
    if (timer && phase.value === 'idle') {
      timers.clearTimeout(timer);
      timer = null;
    }
  }

  function start(next) {
    const k = pickIndex(next.pool.length, rng);
    job.value = { ...next, k };
    phase.value = 'spinning';
    spinRequest.value = { id: ++spinCount, index: k };
  }

  /** Tire la prochaine place. Rend vrai si la roue part. */
  function draw() {
    if (!canDraw.value) {
      chaining.value = false;
      return false;
    }
    start({ index: state.value.slots.length, kind: 'draw', role: null, pool: pool.value });
    return true;
  }

  /** « Enchaîner les N tirages restants » : des tirages de roue, l'un après l'autre. */
  function chain() {
    if (!canDraw.value) return false;
    chaining.value = true;
    return draw();
  }

  /** Les classes possibles pour relancer la place (orientée par un rôle, ou non). */
  const rerollKeys = (index, role = null) => rerollPool(state.value, index, role);
  const canReroll = (index, role = null) => !spinning.value
    && Boolean(state.value.slots[index]) && !state.value.slots[index].chosen
    && rerollKeys(index, role).length >= 2;

  /** « Relancer » : la roue tourne pour cette place seulement. */
  function reroll(index, role = null) {
    if (!canReroll(index, role)) return false;
    chaining.value = false;
    start({ index, kind: 'reroll', role, pool: rerollKeys(index, role) });
    return true;
  }

  /** La roue est arrivée : la part tirée passe en or, puis le personnage rejoint l'équipe. */
  function onDone() {
    if (phase.value !== 'spinning' || !job.value) return;
    phase.value = 'landing';
    timer = timers.setTimeout(land, reduced ? 250 : LAND_MS);
  }

  function land() {
    timer = null;
    const j = job.value;
    if (phase.value !== 'landing' || !j) return;
    const key = j.pool[j.k];
    const s = state.value;
    const elements = recommendedElements(key, s.tier);
    const sex = pickIndex(2, rng);
    const ei = s.drawElement && elements.length ? pickIndex(elements.length, rng) : 0;
    state.value = applyDraw(s, j.index, key, { sex, ei });
    history.value = [{ key, label: classLabel(key) }, ...history.value].slice(0, HISTORY_SIZE);
    last.value = { index: j.index, key, kind: j.kind, at: spinCount };
    lastSpin.value = { pool: j.pool, k: j.k };
    job.value = null;
    phase.value = 'idle';
    if (chaining.value && canDraw.value) {
      timer = timers.setTimeout(() => {
        timer = null;
        if (chaining.value) draw();
      }, reduced ? 200 : CHAIN_PAUSE_MS);
    } else {
      chaining.value = false;
    }
  }

  /** Ajoute une classe choisie à l'étape 2 (le sexe affiché est tiré, comme pour les autres). */
  function choose(key) {
    update((s) => addChosen(s, key, pickIndex(2, rng)));
  }

  function dispose() {
    if (timer) timers.clearTimeout(timer);
    timer = null;
    chaining.value = false;
  }

  return {
    state, phase, job, chaining, spinRequest, history, last,
    spinning, full, pool, wheelKeys, segments, canDraw, highlight, drawingIndex, status,
    update, draw, chain, reroll, canReroll, rerollKeys, onDone, choose, dispose,
  };
}
