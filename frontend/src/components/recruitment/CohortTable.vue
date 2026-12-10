<template>
  <FramePanel as="section" variant="pierre" still class="ct" :aria-labelledby="headingId">
    <header class="ct-head">
      <h2 :id="headingId" class="rc-h2">Les recrues, mois par mois</h2>
      <span class="rc-note">Pour les recrues arrivées chaque mois : combien sont restées après 2 semaines, 2 mois et 4 mois.</span>
    </header>

    <p v-if="!cohorts.length" class="rc-empty">Aucun mois suivi pour l’instant.</p>
    <table v-else class="ct-table">
      <caption class="er-sr-only">Part des recrues de chaque mois restée après 2 semaines, 2 mois et 4 mois</caption>
      <thead>
        <tr>
          <th scope="col">Arrivées en</th>
          <th scope="col">Recrues</th>
          <th scope="col">Toujours là</th>
          <th v-for="k in milestones" :key="k" scope="col">{{ milestoneLabel(k) }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="c in cohorts" :key="c.month" :class="{ 'is-empty': !c.recruits }">
          <th scope="row" class="ct-month">{{ monthYear(c.month) }}</th>
          <td class="ct-num" data-label="Recrues">{{ c.recruits }}</td>
          <td class="ct-num" data-label="Toujours là">{{ c.recruits ? c.stillHere : '' }}</td>
          <td v-for="k in milestones" :key="k" class="ct-cell" :data-label="milestoneLabel(k)">
            <RateMeter v-if="c.recruits" :value="c.retention[`d${k}`]" :milestone="k" variant="heat" />
          </td>
        </tr>
      </tbody>
    </table>

    <p class="rc-note">
      « trop tôt » : le délai n’est pas encore écoulé pour ce mois. Plus la case est dorée, plus les recrues sont restées.<template v-if="since"> Le suivi des départs a commencé le {{ longDate(since) }} : les recrues arrivées avant ne comptent pas.</template>
    </p>
  </FramePanel>
</template>

<script setup>
// « Les recrues, mois par mois » (spec 07) : une ligne par mois d'arrivée, puis la rétention à
// chaque délai en carte de chaleur (dégradé de --er-chart-rate). Les mois sans recrue restent.
import { useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import RateMeter from './RateMeter.vue';
import { longDate, milestoneLabel } from '@/utils/plainLanguage';
import { monthYear } from '@/utils/recruitment';

defineProps({
  cohorts: { type: Array, default: () => [] },
  milestones: { type: Array, default: () => [14, 61, 122] },
  since: { type: String, default: null }, // début du suivi (AAAA-MM-JJ)
});

const headingId = `ct-h-${useId()}`;
</script>

<style scoped>
.ct { display: flex; flex-direction: column; gap: 12px; padding: 20px 22px; min-width: 0; }
.ct-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 16px; }
.ct-table { width: 100%; border-collapse: separate; border-spacing: 0; }
.ct-table th[scope='col'] {
  padding: 8px 12px 10px;
  border-bottom: 1px solid var(--er-line);
  font-family: var(--er-font-display);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: .16em;
  text-align: left;
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--er-gold-light);
}
.ct-table td,
.ct-month { padding: 7px 12px; border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent); vertical-align: middle; }
.ct-month { font-weight: 500; text-align: left; white-space: nowrap; }
.ct-num { font-variant-numeric: tabular-nums; }
.ct-cell { width: 24%; padding-left: 6px; padding-right: 6px; }
.ct-table tr.is-empty .ct-month,
.ct-table tr.is-empty .ct-num { color: var(--er-faint); }

/* Mobile : une carte par mois, les trois cases en ligne */
@media (max-width: 860px) {
  .ct { padding: 16px 14px; }
  .ct-table thead { display: none; }
  .ct-table, .ct-table tbody, .ct-table tr { display: block; }
  .ct-table tr {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 6px 8px;
    padding: 10px 0;
    border-bottom: 1px solid var(--er-line-soft);
  }
  .ct-table td, .ct-month { padding: 0; border: 0; width: auto; }
  .ct-month { grid-column: 1 / 2; }
  .ct-table td { display: flex; flex-direction: column; gap: 3px; }
  .ct-table td::before {
    content: attr(data-label);
    font-family: var(--er-font-display);
    font-size: 11px;
    letter-spacing: .14em;
    text-transform: uppercase;
    color: var(--er-gold-light);
  }
  .ct-table tr.is-empty .ct-cell { display: none; }
  .ct-cell :deep(.rm--heat) { flex-direction: column; grid-auto-flow: row; gap: 0; padding: 4px; }
}
</style>
