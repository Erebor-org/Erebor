<template>
  <!-- La roue à plat, sans WebGL (spec 11, § 3.4) : la même face, tournée dans un anneau d'or,
       sur un pied de pierre en CSS. Pas de boucle ici : WheelStage3D appelle draw(theta). -->
  <div class="wf" aria-hidden="true">
    <div class="wf-ring">
      <canvas ref="canvasRef" class="wf-canvas" />
      <span class="wf-hub"><span class="wf-gem" /></span>
    </div>
    <span class="wf-foot" />
    <span class="wf-base" />
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
  /** Le canvas de la face (dessiné par utils/wheelFace.js). */
  face: { type: Object, required: true },
});
// `ready` au montage : la roue renvoie aussitôt son angle (draw), même si elle est à l'arrêt.
const emit = defineEmits(['ready']);

const canvasRef = ref(null);
let theta = 0;
let ro = null;

function draw(next = theta) {
  theta = next;
  const cv = canvasRef.value;
  if (!cv || !props.face) return;
  const ctx = cv.getContext('2d');
  if (!ctx) return;
  const s = cv.width / 2;
  ctx.setTransform(1, 0, 0, 1, 0, 0);
  ctx.clearRect(0, 0, cv.width, cv.height);
  ctx.translate(s, s);
  ctx.rotate(theta);
  ctx.drawImage(props.face, -s, -s, s * 2, s * 2);
}

function resize() {
  const cv = canvasRef.value;
  if (!cv) return;
  const px = Math.round((cv.clientWidth || 300) * Math.min(window.devicePixelRatio || 1, 2));
  if (cv.width !== px) {
    cv.width = px;
    cv.height = px;
  }
  draw();
}

onMounted(() => {
  resize();
  if (typeof ResizeObserver !== 'undefined') {
    ro = new ResizeObserver(resize);
    ro.observe(canvasRef.value);
  }
  emit('ready');
});
onBeforeUnmount(() => ro?.disconnect());

defineExpose({ draw });
</script>

<style scoped>
.wf { --wf-gold-deep: color-mix(in srgb, var(--er-gold) 70%, var(--er-bg)); position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; }
.wf-ring {
  position: relative;
  z-index: 1;
  width: 86%;
  margin-top: 5%;
  aspect-ratio: 1;
  padding: 2.4%;
  border-radius: 50%;
  background: conic-gradient(from 210deg, var(--wf-gold-deep), var(--er-gold-light), var(--er-gold), var(--wf-gold-deep), var(--er-gold-pale), var(--er-gold), var(--wf-gold-deep));
  box-shadow: 0 18px 40px rgba(0, 0, 0, .55), inset 0 0 0 2px rgba(0, 0, 0, .35);
}
.wf-canvas { display: block; width: 100%; height: 100%; border-radius: 50%; }
/* Le moyeu : un dôme d'or et sa gemme rouge, comme sur la roue 3D. */
.wf-hub {
  position: absolute;
  top: 50%;
  left: 50%;
  width: 17%;
  aspect-ratio: 1;
  transform: translate(-50%, -50%);
  border-radius: 50%;
  background: radial-gradient(circle at 38% 32%, var(--er-gold-pale), var(--er-gold) 45%, var(--wf-gold-deep));
  box-shadow: 0 4px 10px rgba(0, 0, 0, .55);
  display: flex;
  align-items: center;
  justify-content: center;
}
.wf-gem {
  width: 42%;
  aspect-ratio: 1;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, var(--er-state-cherche), var(--er-red) 55%, var(--er-bg));
  box-shadow: 0 0 0 2px var(--wf-gold-deep);
}
.wf-foot {
  width: 11%;
  height: 9%;
  margin-top: -2%;
  background: linear-gradient(90deg, var(--er-bg), var(--er-panel-2) 50%, var(--er-bg));
  border-left: 1px solid var(--er-line);
  border-right: 1px solid var(--er-line);
}
.wf-base {
  width: 48%;
  height: 7%;
  background: linear-gradient(180deg, var(--er-panel-2), var(--er-bg));
  border-top: 3px solid var(--er-gold);
}
</style>
