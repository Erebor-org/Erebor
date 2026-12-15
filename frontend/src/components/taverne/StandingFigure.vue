<template>
  <figure class="sf" :class="[`sf--${tone}`, { 'sf--compact': compact, 'sf--breathe': breathe }]" :style="{ '--sf-w': `${width}px`, '--sf-h': `${figureHeight}px` }">
    <!-- La plaque et l'ornement flottent au-dessus de la tête, ancrés par le bas (spec 10, § 6) -->
    <div class="sf-plate">
      <DofusOrnament v-if="showPlate" :asset-id="ornament" :pseudo="pseudo" :titre="title || ''" :width="ornamentWidth" />
    </div>
    <div class="sf-body">
      <span class="sf-glow" aria-hidden="true" />
      <DofusImage
        v-if="figureSrc"
        class="sf-figure"
        :src="figureSrc"
        :fallback="figureFallback"
        :alt="alt"
        :height="figureHeight"
        loading="lazy"
      />
      <span v-else class="sf-figure sf-figure--empty" aria-hidden="true" />
      <!-- Socle en fausse 3D : dalle de pierre vue de trois quarts -->
      <span class="sf-pedestal" aria-hidden="true">
        <span class="sf-top" />
        <span class="sf-front" />
      </span>
    </div>
    <figcaption v-if="$slots.default" class="sf-caption"><slot /></figcaption>
  </figure>
</template>

<script setup>
// Un membre debout sur son socle (fiche, podium, profil, Apparence sans 3D) : le skin du jeu
// (pose d'attente du pack), la plaque du pseudo avec son titre dans l'ornement, au-dessus de la
// tête, jamais sur le personnage. Le socle est en fausse 3D (CSS) : la vraie 3D est réservée à
// la page Apparence (une scène par page).
import { computed } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DofusOrnament from '@/components/dofus/DofusOrnament.vue';
import { classHead, idle } from '@/utils/dofusAssets';
import { skinImg } from '@/utils/taverne';

const props = defineProps({
  pseudo: { type: String, default: '' },
  title: { type: String, default: '' },
  ornament: { type: Number, default: null },
  skin: { type: String, default: null },
  breedId: { type: Number, default: null },
  sex: { type: Number, default: 0 },
  width: { type: Number, default: 300 },
  figureHeight: { type: Number, default: 250 },
  ornamentWidth: { type: Number, default: 300 },
  showPlate: { type: Boolean, default: true },
  tone: { type: String, default: 'stone', validator: (v) => ['stone', 'parchment'].includes(v) },
  compact: { type: Boolean, default: false },
  /** Une respiration lente du personnage (révélation des Roues) ; coupée si l'on réduit les animations. */
  breathe: { type: Boolean, default: false },
});

const figureSrc = computed(() => skinImg(props.skin) || idle(props.breedId, props.sex, 0) || classHead(props.breedId, props.sex, 'big'));
const figureFallback = computed(() => [idle(props.breedId, props.sex, 0), classHead(props.breedId, props.sex, 'big')].filter(Boolean));
const alt = computed(() => (props.pseudo ? `${props.pseudo}, debout sur son socle` : ''));
</script>

<style scoped>
.sf { display: flex; flex-direction: column; align-items: center; width: var(--sf-w); max-width: 100%; margin: 0; }
.sf-plate { display: flex; justify-content: center; align-items: flex-end; width: 100%; margin-bottom: 4px; }
.sf-body { position: relative; display: flex; flex-direction: column; align-items: center; width: 100%; }
.sf-glow {
  position: absolute;
  bottom: 30px;
  left: 50%;
  width: 70%;
  height: 70%;
  transform: translateX(-50%);
  border-radius: 50%;
  background: radial-gradient(closest-side, color-mix(in srgb, var(--er-gold) 26%, transparent), transparent);
  pointer-events: none;
}
.sf-figure { position: relative; z-index: 2; height: var(--sf-h); width: auto; max-width: 100%; object-fit: contain; margin-bottom: -22px; filter: drop-shadow(0 8px 10px rgba(0, 0, 0, .45)); }
.sf-figure--empty { width: calc(var(--sf-h) * .42); }

/* Le socle : une dalle carrée vue de trois quarts (losange) et sa tranche */
.sf-pedestal { position: relative; z-index: 1; width: 72%; height: 64px; }
.sf-top {
  position: absolute;
  inset: 0 0 18px;
  clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%);
  background:
    linear-gradient(135deg, color-mix(in srgb, var(--er-gold) 32%, var(--er-panel-2)), var(--er-panel) 70%);
}
.sf-top::after {
  content: '';
  position: absolute;
  inset: 14% 18%;
  clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%);
  border: 0;
  background: color-mix(in srgb, var(--er-gold) 22%, transparent);
}
.sf-front {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 41px;
  clip-path: polygon(0 12%, 50% 56%, 100% 12%, 100% 44%, 50% 100%, 0 44%);
  background: linear-gradient(90deg, var(--er-bg), var(--er-panel-2) 50%, var(--er-bg));
}
.sf--parchment .sf-top { background: linear-gradient(135deg, var(--er-ink-gold), var(--er-ink) 75%); }
.sf--parchment .sf-top::after { background: color-mix(in srgb, var(--er-parchment) 25%, transparent); }
.sf--parchment .sf-front { background: linear-gradient(90deg, var(--er-ink), var(--er-ink-soft) 50%, var(--er-ink)); }
.sf--parchment .sf-glow { background: radial-gradient(closest-side, var(--er-parchment-fold), transparent); }
.sf--breathe .sf-figure { transform-origin: 50% 92%; animation: sf-breathe 3.4s 1s ease-in-out infinite; }
@keyframes sf-breathe {
  0%, 100% { transform: scale(1, 1); }
  50% { transform: scale(1.012, 1.026) translateY(-2px); }
}
@media (prefers-reduced-motion: reduce) {
  .sf--breathe .sf-figure { animation: none; }
}
.sf-caption { margin-top: 8px; text-align: center; }
.sf--compact .sf-pedestal { height: 44px; }
.sf--compact .sf-front { height: 28px; }
.sf--compact .sf-top { inset: 0 0 12px; }
</style>
