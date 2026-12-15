<template>
  <div ref="rootRef" class="dofus-ornament" :class="`dofus-ornament--${play}`" :style="{ width: `${width}px`, height: `${box.h}px` }">
    <!-- Pièces du jeu, à leur taille d'origine, mises à l'échelle d'un bloc -->
    <div
      v-if="layout && near"
      class="dofus-ornament__art"
      aria-hidden="true"
      :style="{ left: `${box.offX}px`, width: `${layout.natW}px`, height: `${layout.natH}px`, transform: `scale(${box.scale})` }"
    >
      <div v-if="layout.plate.src" class="dofus-ornament__plate" :style="plateStyle" />
      <template v-for="p in layout.pieces" :key="p.part">
        <span v-if="p.frames > 1" class="dofus-ornament__piece dofus-ornament__piece--strip" :class="{ 'dofus-ornament__piece--anim': p.duration > 0, 'is-playing': playing }" :style="animStyle(p)" />
        <img v-else class="dofus-ornament__piece" :src="p.src" alt="" :width="p.w" :height="p.h" :style="{ left: `${p.x}px`, top: `${p.y}px` }" />
      </template>
    </div>

    <!-- Le texte, hors de l'échelle : il ne rapetisse pas avec l'ornement -->
    <div
      class="dofus-ornament__text"
      :class="{ 'dofus-ornament__text--bare': !layout || !layout.plate.src }"
      :style="{ left: `${box.text.x}px`, top: `${box.text.y}px`, width: `${box.text.w}px`, height: `${box.text.h}px` }"
    >
      <strong class="dofus-ornament__pseudo" :style="{ fontSize: `${font.pseudo}px` }">{{ pseudo }}</strong>
      <span v-if="titre" class="dofus-ornament__title" :style="{ fontSize: `${font.title}px` }">« {{ titre }} »</span>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import '@fontsource/lexend/500.css';
import '@fontsource/lexend/700.css';
import { loadOrnaments, ornamentLayout, stripVars } from '@/utils/ornaments';

// Plaque et ornement d'un membre, montés comme en jeu à partir de ornaments/ornaments.json du
// pack (spec 10, § 6 ; règles de montage : tools/dofus-assets/README.md). La plaque garde
// environ 62 % de la largeur demandée et les ailes débordent sur les côtés. Sans pack, ou pour
// un ornement inconnu : une plaque simple aux couleurs du site, avec le même texte.
//
// Les ornements animés défilent en CSS steps() (spec 10.1, § 6), selon `play` :
// - `once` (par défaut) : l'animation part quand l'ornement entre dans l'écran, se joue une fois
//   et reste sur sa dernière image (profil, fiche, classements, accueil, cloche). Pour la rejouer
//   (l'essai de la page Apparence), le parent change la `key` du composant ;
// - `loop` : en boucle (le guide de style) ; `none` : la dernière image, sans animation.
// Sous prefers-reduced-motion : jamais d'animation, la dernière image.
const props = defineProps({
  assetId: { type: Number, default: null },
  pseudo: { type: String, required: true },
  titre: { type: String, default: '' },
  width: { type: Number, default: 420 },
  play: { type: String, default: 'once', validator: (v) => ['once', 'loop', 'none'].includes(v) },
  // `lazy` : les images de l'ornement ne se chargent qu'à l'approche de l'écran (la page Apparence
  // en montre 181, soit près de 900 images : audit des lenteurs). La place est gardée d'avance.
  lazy: { type: Boolean, default: false },
});

// `once` attend que l'ornement soit à l'écran ; `loop` part tout de suite ; `none` jamais.
const rootRef = ref(null);
const playing = ref(props.play === 'loop');
let observer = null;
onMounted(() => {
  if (props.play !== 'once') return;
  if (typeof IntersectionObserver === 'undefined') {
    playing.value = true;
    return;
  }
  observer = new IntersectionObserver((entries) => {
    if (entries.some((e) => e.isIntersecting)) {
      playing.value = true;
      observer?.disconnect();
      observer = null;
    }
  }, { threshold: 0.2 });
  if (rootRef.value) observer.observe(rootRef.value);
});
onBeforeUnmount(() => observer?.disconnect());

const near = ref(!props.lazy);
let nearObserver = null;
onMounted(() => {
  if (near.value) return;
  if (typeof IntersectionObserver === 'undefined') {
    near.value = true;
    return;
  }
  nearObserver = new IntersectionObserver((entries) => {
    if (entries.some((e) => e.isIntersecting)) {
      near.value = true;
      nearObserver?.disconnect();
      nearObserver = null;
    }
  }, { rootMargin: '400px 0px' });
  if (rootRef.value) nearObserver.observe(rootRef.value);
});
onBeforeUnmount(() => nearObserver?.disconnect());

const entry = ref(null);
async function load() {
  const all = props.assetId != null ? await loadOrnaments() : null;
  entry.value = all?.[String(props.assetId)] ?? null;
}
onMounted(load);
watch(() => props.assetId, load);

const layout = computed(() => (entry.value ? ornamentLayout(entry.value) : null));

// Échelle : l'ornement entier tient dans la largeur, mais la plaque garde au moins 62 % de la
// largeur demandée (les grandes ailes débordent alors, comme en jeu).
const box = computed(() => {
  const W = props.width;
  if (!layout.value) {
    const h = Math.round(Math.max(44, W * 0.17));
    const plate = { x: Math.round(W * 0.19), y: 0, w: Math.round(W * 0.62), h };
    return { h, scale: 1, offX: 0, plate, text: plate };
  }
  const { natW, natH, plate, text } = layout.value;
  const scale = Math.max(W / natW, (W * 0.62) / plate.w);
  const offX = Math.round((W - natW * scale) / 2);
  return {
    h: Math.round(natH * scale),
    scale,
    offX,
    plate: { x: Math.round(offX + plate.x * scale), y: Math.round(plate.y * scale), w: Math.round(plate.w * scale), h: Math.round(plate.h * scale) },
    text: { x: Math.round(offX + text.x * scale), y: Math.round(text.y * scale), w: Math.round(text.w * scale), h: Math.round(text.h * scale) },
  };
});

// Taille du texte selon la hauteur de sa zone, bornée pour rester lisible.
const font = computed(() => {
  const h = box.value.text.h;
  const pseudo = Math.round(Math.min(24, Math.max(14, h * 0.4)));
  return { pseudo, title: Math.round(Math.min(18, Math.max(12, pseudo * 0.74))) };
});

const plateStyle = computed(() => {
  const p = layout.value.plate;
  return {
    left: `${p.x}px`, top: `${p.y}px`, width: `${p.w}px`, height: `${p.h}px`,
    borderWidth: p.borderWidth,
    borderImageSource: `url("${p.src}")`,
    borderImageSlice: `${p.slice} fill`,
  };
});

function animStyle(p) {
  return {
    left: `${p.x}px`, top: `${p.y}px`, width: `${p.w}px`, height: `${p.h}px`,
    backgroundImage: `url("${p.src}")`,
    backgroundSize: `${p.w * p.frames}px ${p.h}px`,
    ...stripVars(p, props.play),
  };
}
</script>

<style scoped>
.dofus-ornament { position: relative; flex: none; }
.dofus-ornament__art { position: absolute; top: 0; transform-origin: 0 0; pointer-events: none; }
.dofus-ornament__plate {
  position: absolute;
  box-sizing: border-box;
  border-style: solid;
  border-image-repeat: stretch;
}
.dofus-ornament__piece { position: absolute; max-width: none; }
.dofus-ornament__piece--strip { background-repeat: no-repeat; background-position: 0 0; }
/* En boucle : toutes les images, puis on recommence. */
.dofus-ornament--loop .dofus-ornament__piece--anim.is-playing {
  animation: dofus-ornament-strip var(--orn-duration) steps(var(--orn-steps)) var(--orn-delay) infinite;
}
/* Une fois : de la première à la dernière image, puis on reste sur la dernière. */
.dofus-ornament--once .dofus-ornament__piece--anim.is-playing {
  animation: dofus-ornament-strip var(--orn-duration) steps(var(--orn-steps)) var(--orn-delay) 1 forwards;
}
.dofus-ornament--none .dofus-ornament__piece--anim { background-position: var(--orn-last) 0; }
.dofus-ornament__text {
  position: absolute;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 1px;
  padding: 0 6px;
  box-sizing: border-box;
  text-align: center;
  font-family: 'Lexend', var(--er-font-body, sans-serif);
  line-height: 1.1;
  text-shadow: 0 2px 3px rgba(0, 0, 0, .8);
}
/* Sans pack : une plaque simple aux couleurs du site */
.dofus-ornament__text--bare {
  border: 1px solid var(--er-line);
  border-radius: 6px;
  background: linear-gradient(180deg, var(--er-panel-2), var(--er-panel));
}
.dofus-ornament__pseudo { font-weight: 700; color: var(--er-text); overflow-wrap: anywhere; }
.dofus-ornament__title { font-weight: 500; color: var(--er-gold-pale); overflow-wrap: anywhere; }

@keyframes dofus-ornament-strip {
  to { background-position: var(--orn-end) 0; }
}
@media (prefers-reduced-motion: reduce) {
  .dofus-ornament__piece--anim { animation: none !important; background-position: var(--orn-last) 0 !important; }
}
</style>
