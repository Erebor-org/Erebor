<template>
  <div ref="rootRef" class="ws" :style="{ '--ws-max': `${size}px` }">
    <div class="ws-stage" role="img" :aria-label="label">
      <canvas v-show="mode !== 'fallback'" ref="canvasRef" class="ws-canvas" aria-hidden="true" />
      <WheelFallback2D v-if="mode === 'fallback'" ref="fallbackRef" :face="face" @ready="draw" />
      <!-- Le pointeur : un battant d'or avec sa gemme, posé sur le haut de la roue. Il bat à chaque
           clou franchi (transform posé directement, sans état réactif à chaque image). -->
      <svg
        class="ws-pointer"
        :style="{ left: `${anchor.x * 100}%`, top: `${anchor.y * 100}%` }"
        viewBox="0 0 40 64"
        aria-hidden="true"
      >
        <g ref="pointerRef" class="ws-pointer-arm">
          <path d="M20 62 L7 20 Q6 6 20 3 Q34 6 33 20 Z" fill="url(#ws-gold)" style="stroke: var(--er-ink)" stroke-width="1.5" stroke-linejoin="round" />
          <path d="M20 55 L12 22 Q12 11 20 9" fill="none" style="stroke: var(--er-gold-pale)" stroke-opacity=".7" stroke-width="1.4" />
          <circle cx="20" cy="19" r="6.2" fill="url(#ws-gem)" style="stroke: var(--er-ink)" stroke-width="1.2" />
          <circle cx="18.2" cy="17.2" r="1.7" fill="#fff" fill-opacity=".7" />
        </g>
        <defs>
          <linearGradient id="ws-gold" x1="0" x2="1" y1="0" y2="0">
            <stop offset="0" style="stop-color: var(--ws-gold-deep)" />
            <stop offset=".45" style="stop-color: var(--er-gold-pale)" />
            <stop offset="1" style="stop-color: var(--er-gold)" />
          </linearGradient>
          <radialGradient id="ws-gem" cx=".4" cy=".35" r=".7">
            <stop offset="0" style="stop-color: var(--er-state-cherche)" />
            <stop offset=".6" style="stop-color: var(--er-red)" />
            <stop offset="1" style="stop-color: var(--er-bg)" />
          </radialGradient>
        </defs>
      </svg>
    </div>
    <WheelTicker v-if="ticker" :segment="tickSegment" :spinning="spinning" />
  </div>
</template>

<script setup>
// La roue des trois pages (spec 11, § 3) : une vraie roue 3D (Three.js, chargé à la demande),
// la seule scène 3D de ces pages. Sans WebGL, la même face à plat (WheelFallback2D), avec le
// même pointeur, le même bandeau et le même tirage.
//
// Le parent choisit le résultat AVANT l'animation (utils/wheelMath.pickIndex) et le passe dans
// `spinRequest` : la roue ne fait que le montrer, puis émet `done(index)`.
// Une seule boucle requestAnimationFrame, qui ne tourne que s'il y a quelque chose à animer, et
// jamais hors écran ou onglet caché. Aucun mouvement lié à la souris.
import { computed, onBeforeUnmount, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import WheelFallback2D from './WheelFallback2D.vue';
import WheelTicker from './WheelTicker.vue';
import { drawWheelFace, faceKey, FACE_SIZE } from '@/utils/wheelFace';
import { angleAt, indexAt, spinPlan, wrapAngle } from '@/utils/wheelMath';
import { prefersReducedMotion } from '@/composables/useMountain';

const props = defineProps({
  /** Les parts, dans l'ordre d'affichage : [{ key, label, image? }]. */
  segments: { type: Array, default: () => [] },
  /** L'index mis en valeur (résultat, élimination en cours), ou -1. */
  highlight: { type: Number, default: -1 },
  /** { id, index } : un nouvel id lance l'animation vers index. */
  spinRequest: { type: Object, default: null },
  /** Largeur maximale de la roue, en px. */
  size: { type: Number, default: 560 },
  /** Le bandeau « Sous le pointeur ». */
  ticker: { type: Boolean, default: true },
  /** Forcer la roue à plat (démo du guide de style). */
  forceFallback: { type: Boolean, default: false },
});
const emit = defineEmits(['done', 'tick']);

const IDLE_SPEED = 0.07; // rad/s
const FALLBACK_ANCHOR = { x: 0.5, y: 0.062 / 1.22 };

const rootRef = ref(null);
const canvasRef = ref(null);
const fallbackRef = ref(null);
const pointerRef = ref(null);
const mode = ref(props.forceFallback ? 'fallback' : 'loading');
const anchor = ref({ ...FALLBACK_ANCHOR });
const tickIndex = ref(-1);
const spinning = ref(false);
const reduced = prefersReducedMotion();

const label = computed(() => `Roue de tirage, ${props.segments.length} part${props.segments.length > 1 ? 's' : ''}`);
const tickSegment = computed(() => props.segments[tickIndex.value] || null);

// ---------- la face ----------
const face = typeof document !== 'undefined' ? document.createElement('canvas') : null;
if (face) {
  face.width = FACE_SIZE;
  face.height = FACE_SIZE;
}
const images = new Map();
const imageState = reactive({ loaded: 0 });
function image(url) {
  let entry = images.get(url);
  if (!entry) {
    const img = new Image();
    entry = { img, ok: false };
    images.set(url, entry);
    img.onload = () => {
      entry.ok = img.naturalWidth > 0;
      imageState.loaded++;
    };
    img.onerror = () => { entry.ok = false; };
    img.decoding = 'async';
    img.src = url;
  }
  return entry.ok ? entry.img : null;
}

let paintedKey = '';
let paintQueued = false;
const key = computed(() => faceKey(props.segments, props.highlight, imageState.loaded));
function paint() {
  paintQueued = false;
  if (!face || dead) return;
  paintedKey = key.value;
  const layout = drawWheelFace(face.getContext('2d'), props.segments, { size: FACE_SIZE, highlight: props.highlight, image });
  scene.value?.setPegs(layout.pegs);
  scene.value?.markFaceDirty();
  requestFrame();
}
// Les images arrivent par paquets : un seul redessin à l'image suivante.
function queuePaint() {
  if (paintQueued) return;
  paintQueued = true;
  requestAnimationFrame(() => { if (key.value !== paintedKey) paint(); else paintQueued = false; });
}
watch(key, queuePaint);

// ---------- le mouvement ----------
let theta = 0.35;
let plan = null;
let planStart = 0;
let doneTimer = 0;
let spun = false;
let clap = 0;
let lastTime = 0;
let raf = 0;
let visible = true;
let dead = false;

const idleOn = () => !reduced && !spun && props.highlight < 0 && !plan;

function requestFrame() {
  if (raf || dead || !visible || (typeof document !== 'undefined' && document.hidden)) return;
  raf = requestAnimationFrame(frame);
}

function frame(now) {
  raf = 0;
  const dt = lastTime ? Math.min(0.1, (now - lastTime) / 1000) : 0;
  lastTime = now;
  if (plan) {
    theta = angleAt(plan, now - planStart);
    if (now - planStart >= plan.duration) finish();
  } else if (idleOn()) {
    theta += IDLE_SPEED * dt;
  }
  const n = props.segments.length;
  const i = n ? indexAt(theta, n) : -1;
  if (i !== tickIndex.value) {
    if (plan && tickIndex.value >= 0 && !reduced) clap = 1;
    tickIndex.value = i;
    emit('tick', i);
  }
  clap *= 0.82;
  if (clap < 0.01) clap = 0;
  if (pointerRef.value) pointerRef.value.style.transform = clap ? `rotate(${(-22 * clap).toFixed(2)}deg)` : '';
  draw();
  if (plan || idleOn() || clap) requestFrame();
  else lastTime = 0;
}

function draw() {
  if (mode.value === 'fallback') fallbackRef.value?.draw(theta);
  else scene.value?.render(theta);
}

function start(k) {
  const n = props.segments.length;
  if (!n || k < 0 || k >= n) return;
  clearTimeout(doneTimer);
  plan = spinPlan({ theta, k, n, reduced });
  planStart = performance.now();
  spun = true;
  spinning.value = true;
  // Onglet caché ou roue hors écran : la boucle s'arrête, mais le tirage finit quand même à l'heure.
  doneTimer = setTimeout(() => { if (plan) { theta = plan.to; finish(); draw(); } }, plan.duration + 80);
  lastTime = 0;
  requestFrame();
}

function finish() {
  if (!plan) return;
  const k = plan.target;
  theta = wrapAngle(plan.to);
  plan = null;
  clearTimeout(doneTimer);
  spinning.value = false;
  const n = props.segments.length;
  tickIndex.value = n ? indexAt(theta, n) : -1;
  emit('done', k);
}

watch(() => props.spinRequest?.id, (id) => {
  if (id !== undefined && id !== null) start(props.spinRequest.index);
});
watch(() => props.highlight, () => requestFrame());

// ---------- la scène ----------
const scene = shallowRef(null);
function hasWebGL() {
  try {
    const c = document.createElement('canvas');
    return !!(c.getContext('webgl2') || c.getContext('webgl'));
  } catch {
    return false;
  }
}
function toFallback() {
  scene.value?.destroy();
  scene.value = null;
  mode.value = 'fallback';
  anchor.value = { ...FALLBACK_ANCHOR };
  requestAnimationFrame(() => { draw(); requestFrame(); });
}
watch(() => props.forceFallback, (on) => {
  if (on) toFallback();
  else if (mode.value === 'fallback') boot();
});

async function boot() {
  if (props.forceFallback || !hasWebGL()) { toFallback(); return; }
  mode.value = 'loading';
  let createWheel;
  try {
    ({ createWheel } = await import('@/three/wheelScene'));
  } catch {
    toFallback();
    return;
  }
  if (dead || !canvasRef.value || props.forceFallback) return;
  const instance = createWheel(canvasRef.value, { face, onError: toFallback });
  if (!instance) { toFallback(); return; }
  scene.value = instance;
  anchor.value = instance.pointerAnchor();
  mode.value = '3d';
  paint();
}

let observer = null;
const onVisibility = () => {
  if (document.hidden) {
    cancelAnimationFrame(raf);
    raf = 0;
  } else {
    lastTime = 0;
    requestFrame();
  }
};

onMounted(() => {
  paint();
  // La face est d'abord dessinée avec la police de repli, puis redessinée quand Cinzel est prête.
  document.fonts?.load?.('700 40px Cinzel').then(() => { if (!dead) paint(); }).catch(() => {});
  if (typeof IntersectionObserver !== 'undefined') {
    observer = new IntersectionObserver(([e]) => {
      visible = e.isIntersecting;
      if (visible) { lastTime = 0; requestFrame(); } else { cancelAnimationFrame(raf); raf = 0; }
    }, { rootMargin: '60px' });
    observer.observe(rootRef.value);
  }
  document.addEventListener('visibilitychange', onVisibility);
  boot();
});

onBeforeUnmount(() => {
  dead = true;
  cancelAnimationFrame(raf);
  clearTimeout(doneTimer);
  observer?.disconnect();
  document.removeEventListener('visibilitychange', onVisibility);
  scene.value?.destroy();
  scene.value = null;
  images.forEach(({ img }) => { img.onload = null; img.onerror = null; });
  images.clear();
});

defineExpose({ mode });
</script>

<style scoped>
.ws { --ws-gold-deep: color-mix(in srgb, var(--er-gold) 70%, var(--er-bg)); display: flex; flex-direction: column; align-items: center; gap: 12px; width: 100%; max-width: var(--ws-max); margin: 0 auto; }
.ws-stage { position: relative; width: 100%; aspect-ratio: 1 / 1.22; margin-top: 40px; }
.ws-canvas { display: block; width: 100%; height: 100%; }
.ws-pointer {
  position: absolute;
  z-index: 2;
  width: 9%;
  min-width: 30px;
  max-width: 46px;
  transform: translate(-50%, -88%);
  filter: drop-shadow(0 4px 4px rgba(0, 0, 0, .5));
  overflow: visible;
  pointer-events: none;
}
.ws-pointer-arm { transform-origin: 20px 10px; transform-box: view-box; }
</style>
