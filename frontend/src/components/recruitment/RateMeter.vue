<template>
  <span
    class="rm"
    :class="[`rm--${variant}`, { 'is-early': !parts, 'is-ink': variant === 'heat' && parts && shade.ink }]"
    :style="variant === 'heat' && parts ? { '--rm-mix': `${shade.mix}%` } : null"
    tabindex="0"
    :aria-label="ariaLabel"
    :aria-describedby="open ? tipId : undefined"
    @mouseenter="open = true"
    @mouseleave="open = false"
    @focus="open = true"
    @blur="open = false"
  >
    <template v-if="parts">
      <span v-if="variant === 'bar'" class="rm-track" aria-hidden="true">
        <span class="rm-fill" :style="{ width: `${parts.rate}%` }"></span>
      </span>
      <strong class="rm-pct">{{ parts.pct }}</strong>
      <span class="rm-ratio">{{ parts.ratio }}</span>
    </template>
    <span v-else class="rm-early">trop tôt</span>
    <ChartTooltip :id="tipId" :visible="open" :title="tip.title" :lines="tip.lines" left="50%" top="0px" />
  </span>
</template>

<script setup>
// Un taux de rétention (spec 07) : barre or (« Par recruteur : qui reste ? ») ou case de la carte
// de chaleur (« Les recrues, mois par mois »), avec « % · n / total », « trop tôt » si le délai
// n'est pas écoulé, et une bulle au survol comme au focus clavier.
import { computed, ref, useId } from 'vue';
import ChartTooltip from '@/components/charts/ChartTooltip.vue';
import { heat, rateParts, rateTip } from '@/utils/recruitment';

const props = defineProps({
  value: { type: Object, default: null }, // { rate, retained, n }
  milestone: { type: Number, default: 61 },
  variant: { type: String, default: 'bar', validator: (v) => ['bar', 'heat'].includes(v) },
});

const tipId = `rm-tip-${useId()}`;
const open = ref(false);
const parts = computed(() => rateParts(props.value));
const tip = computed(() => rateTip(props.value, props.milestone));
const shade = computed(() => heat(parts.value?.rate));
const ariaLabel = computed(() => `${tip.value.title} : ${parts.value ? `${parts.value.pct}, ${parts.value.ratio}` : 'trop tôt'}`);
</script>

<style scoped>
.rm {
  position: relative;
  display: inline-grid;
  align-items: center;
  min-width: 0;
  font-variant-numeric: tabular-nums;
  cursor: default;
}
.rm:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.rm-early { font-size: 14px; color: var(--er-faint); }

/* Barre : piste, pourcentage, ratio */
.rm--bar { grid-template-columns: minmax(48px, 1fr) 3.4rem 3.6rem; gap: 10px; width: 100%; }
.rm--bar.is-early { grid-template-columns: 1fr; }
.rm-track { height: 8px; border-radius: 4px; background: color-mix(in srgb, var(--er-text) 10%, transparent); overflow: hidden; }
.rm-fill { display: block; height: 100%; border-radius: 4px; background: var(--er-chart-rate); }
.rm--bar .rm-pct { justify-self: end; font-weight: 700; color: var(--er-text); }
.rm--bar .rm-ratio { font-size: 13px; color: var(--er-faint); }

/* Case de la carte de chaleur : plus elle est dorée, plus les recrues sont restées */
.rm--heat {
  grid-auto-flow: column;
  justify-content: center;
  gap: 8px;
  width: 100%;
  min-height: 40px;
  padding: 0 8px;
  border: 1px solid transparent;
  background: color-mix(in srgb, var(--er-chart-rate) var(--rm-mix, 12%), transparent);
  color: var(--er-text);
  font-size: 14px;
}
/* Texte sombre sur les cases claires : --er-text en thème clair, le fond de page en sombre */
.rm--heat.is-ink { color: var(--er-text); }
[data-theme='dark'] .rm--heat.is-ink,
[data-theme='royaume'] .rm--heat.is-ink { color: var(--er-bg); }
.rm--heat.is-early { background: transparent; border: 1px dashed var(--er-line-soft); }
.rm--heat .rm-pct { font-weight: 700; }
.rm--heat .rm-ratio { font-weight: 400; }
</style>
