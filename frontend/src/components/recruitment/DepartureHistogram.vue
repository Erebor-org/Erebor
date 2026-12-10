<template>
  <ChartPanel title="Quand partent-ils ?" :table="table">
    <template #aside>
      <span class="rc-note">{{ headline }}<template v-if="departures.medianDays != null"> · médiane {{ medianDays }}</template></span>
    </template>

    <p class="dh-legend">
      <span class="dh-legend-item"><span class="dh-swatch dh-swatch--early"></span>Avant 2 mois · {{ split.early }}</span>
      <span class="dh-legend-item"><span class="dh-swatch dh-swatch--late"></span>Après 2 mois · {{ split.late }}</span>
    </p>
    <ColumnChart :categories="categories" :series="series" :aria-label="ariaLabel" :height="220" show-values min-width="460px" />

    <template #footer>
      <p v-if="departures.medianDays != null" class="rc-note">La moitié d’entre eux sont partis dans {{ medianText }}.</p>
      <p v-else-if="!departures.total" class="rc-note">Aucun départ daté {{ months ? `ces ${months} derniers mois` : 'depuis le début du suivi' }}.</p>
      <p v-if="departures.undatedExcluded" class="rc-note">
        {{ departures.undatedExcluded }} départ{{ departures.undatedExcluded > 1 ? 's' : '' }} plus ancien{{ departures.undatedExcluded > 1 ? 's' : '' }}, sans date connue, {{ departures.undatedExcluded > 1 ? 'ne sont' : "n'est" }} pas compté{{ departures.undatedExcluded > 1 ? 's' : '' }}.
      </p>
    </template>
  </ChartPanel>
</template>

<script setup>
// « Quand partent-ils ? » (spec 07) : le temps passé dans la guilde par les membres partis, en
// 7 tranches ; rouge avant 2 mois (trop tôt), or après. Effectif au-dessus de chaque colonne.
import { computed } from 'vue';
import ChartPanel from '@/components/charts/ChartPanel.vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import { durationLabel } from '@/utils/plainLanguage';
import { plural } from '@/utils/statistics';
import { departureHeadline, departureSplit, isEarly, shortBucketLabel } from '@/utils/recruitment';

const props = defineProps({
  departures: { type: Object, required: true },
  months: { type: Number, default: 12 },
});

const buckets = computed(() => props.departures.buckets || []);
const split = computed(() => departureSplit(buckets.value));
const headline = computed(() => departureHeadline(props.departures.total, props.months));
const medianDays = computed(() => plural(Math.round(props.departures.medianDays), 'jour'));
const medianText = computed(() => {
  const d = Math.round(props.departures.medianDays);
  return d <= 7 ? 'la première semaine' : `les ${durationLabel(d)} qui ont suivi leur arrivée`;
});

const categories = computed(() => buckets.value.map((b) => ({
  key: b.label,
  label: shortBucketLabel(b.label),
  title: b.label,
  tipLines: [plural(b.count, 'départ'), { text: isEarly(b) ? 'avant 2 mois' : 'après 2 mois', accent: true }],
})));
const series = computed(() => [{
  key: 'departures',
  label: 'Départs',
  color: 'var(--er-chart-qty)',
  colors: buckets.value.map((b) => (isEarly(b) ? 'var(--er-chart-out)' : 'var(--er-chart-qty)')),
  values: buckets.value.map((b) => b.count),
}]);
const ariaLabel = computed(() => `Temps passé dans la guilde par les membres partis : ${buckets.value.map((b) => `${b.label}, ${b.count}`).join(' ; ')}.`);
const table = computed(() => ({
  caption: `Départs selon le temps passé dans la guilde (${headline.value})`,
  columns: ['Temps passé', 'Départs', 'Moment'],
  rows: buckets.value.map((b) => [b.label, b.count, isEarly(b) ? 'avant 2 mois' : 'après 2 mois']),
}));
</script>

<style scoped>
.dh-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 0; font-size: 14px; color: var(--er-text-soft); }
.dh-legend-item { display: inline-flex; align-items: center; gap: 6px; }
.dh-swatch { width: 12px; height: 12px; border-radius: 2px; }
.dh-swatch--early { background: var(--er-chart-out); }
.dh-swatch--late { background: var(--er-chart-qty); }
</style>
