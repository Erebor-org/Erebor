<template>
  <div ref="rootRef" class="ps" @pointermove="onMove" @pointerleave="onLeave">
    <!-- La plaque et l'ornement, au-dessus de la tête (HTML : lisibles, hors de la 3D) -->
    <div class="ps-plate">
      <!-- « À l'essai » : chaque essai rejoue l'animation une fois (nouvelle clé). -->
      <DofusOrnament :key="replay" :asset-id="ornament" :pseudo="pseudo" :titre="title || ''" :width="ornamentWidth" />
    </div>
    <div v-show="status !== 'fallback'" class="ps-stage">
      <canvas ref="canvasRef" class="ps-canvas" role="img" :aria-label="label" />
    </div>
    <StandingFigure
      v-if="status === 'fallback'"
      :pseudo="pseudo"
      :skin="skin"
      :breed-id="breedId"
      :sex="sex"
      :show-plate="false"
      :width="320"
      :figure-height="300"
    />
  </div>
</template>

<script setup>
// Le personnage sur son socle en vraie 3D (page Apparence, spec 10 § 6) : la seule scène Three.js
// de la page, chargée à la demande, en pause hors écran ou onglet caché, figée sous
// prefers-reduced-motion. Sans WebGL : le socle en fausse 3D (StandingFigure).
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import DofusOrnament from '@/components/dofus/DofusOrnament.vue';
import StandingFigure from './StandingFigure.vue';
import { idle } from '@/utils/dofusAssets';
import { skinImg } from '@/utils/taverne';
import { prefersReducedMotion } from '@/composables/useMountain';

const props = defineProps({
  pseudo: { type: String, default: '' },
  title: { type: String, default: '' },
  ornament: { type: Number, default: null },
  skin: { type: String, default: null },
  breedId: { type: Number, default: null },
  sex: { type: Number, default: 0 },
  ornamentWidth: { type: Number, default: 420 },
  /** Change à chaque essai d'une récompense : l'ornement rejoue son animation (spec 10.1, § 6). */
  replay: { type: Number, default: 0 },
});

const rootRef = ref(null);
const canvasRef = ref(null);
const status = ref('loading');
const api = shallowRef(null);
const reduced = prefersReducedMotion();
const skinUrl = computed(() => skinImg(props.skin) || idle(props.breedId, props.sex, 0));
const label = computed(() => `${props.pseudo || 'Ton personnage'} debout sur son socle de pierre`);

function hasWebGL() {
  try {
    const c = document.createElement('canvas');
    return !!(c.getContext('webgl2') || c.getContext('webgl'));
  } catch {
    return false;
  }
}

let visible = true;
let observer = null;
const sync = () => api.value?.setRunning(visible && !document.hidden);
const onVisibility = () => sync();
const fail = () => {
  status.value = 'fallback';
  api.value?.destroy();
  api.value = null;
};

let unmounted = false;
onMounted(async () => {
  if (!hasWebGL()) { fail(); return; }
  let createPedestal;
  try {
    ({ createPedestal } = await import('@/three/pedestalScene'));
  } catch {
    fail();
    return;
  }
  if (unmounted || !canvasRef.value) return;
  const instance = createPedestal(canvasRef.value, {
    skinUrl: skinUrl.value,
    reducedMotion: reduced,
    onReady: () => { status.value = 'ready'; },
    onError: fail,
  });
  if (!instance) return;
  api.value = instance;
  if (typeof IntersectionObserver !== 'undefined') {
    observer = new IntersectionObserver(([e]) => { visible = e.isIntersecting; sync(); }, { rootMargin: '60px' });
    observer.observe(rootRef.value);
  }
  document.addEventListener('visibilitychange', onVisibility);
  sync();
});
onBeforeUnmount(() => {
  unmounted = true;
  observer?.disconnect();
  document.removeEventListener('visibilitychange', onVisibility);
  api.value?.destroy();
});

watch(skinUrl, (url) => api.value?.setSkin(url));

function onMove(e) {
  if (!api.value || e.pointerType === 'touch') return;
  const r = rootRef.value.getBoundingClientRect();
  api.value.setTilt(((e.clientX - r.left) / r.width) * 2 - 1, ((e.clientY - r.top) / r.height) * 2 - 1);
}
const onLeave = () => api.value?.setTilt(0, 0);
</script>

<style scoped>
.ps { display: flex; flex-direction: column; align-items: center; width: 100%; }
/* Hauteur réservée à la plaque : essayer un ornement ne fait pas sauter la scène */
.ps-plate { display: flex; justify-content: center; align-items: flex-end; width: 100%; min-height: 150px; margin-bottom: -6px; position: relative; z-index: 2; }
@media (max-width: 640px) { .ps-plate { min-height: 104px; } }
.ps-stage { width: 100%; max-width: 380px; aspect-ratio: 1 / 1.05; }
.ps-canvas { display: block; width: 100%; height: 100%; }
</style>
