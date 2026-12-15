<template>
  <FramePanel as="section" variant="pierre" still class="rt" :aria-labelledby="headingId">
    <header class="rt-head">
      <h2 :id="headingId" class="rc-h2">{{ restricted ? 'Mes recrues' : 'Par recruteur : qui reste ?' }}</h2>
      <span class="rc-note">
        Pour chaque délai, on ne compte que les recrues arrivées depuis assez longtemps.<template v-if="since"> Suivi depuis le {{ longDate(since) }}.</template>
      </span>
    </header>

    <p v-if="!rows.length" class="rc-empty">Aucune recrue sur la période.</p>
    <table v-else class="rt-table">
      <caption class="er-sr-only">Recrues par recruteur et part restée après 2 semaines, 2 mois et 4 mois</caption>
      <thead>
        <tr>
          <th scope="col">Recruteur</th>
          <th scope="col" class="rt-num">Recrues</th>
          <th scope="col" class="rt-num">Toujours là</th>
          <th v-for="k in milestones" :key="k" scope="col">Après {{ milestoneLabel(k) }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="r in rows" :key="r.recruiterId">
          <th scope="row" class="rt-who">
            <MemberPortrait :character-id="r.recruiterId" :pseudo="r.pseudo"><img :src="classIcon(r.class, r)" alt="" width="32" height="32" class="rc-portrait" /></MemberPortrait>
            <span class="rt-name">{{ r.pseudo }}</span>
            <span v-if="r.recruiterArchived" class="rc-tag rc-tag--red">parti</span>
          </th>
          <td class="rt-num" data-label="Recrues">{{ r.volume }}</td>
          <td class="rt-num" data-label="Toujours là">{{ r.stillHere }}</td>
          <td v-for="k in milestones" :key="k" :data-label="`Après ${milestoneLabel(k)}`">
            <RateMeter :value="r.retention[`d${k}`]" :milestone="k" />
          </td>
        </tr>
      </tbody>
    </table>

    <p v-if="excluded > 0" class="rc-note">
      {{ excluded }} recrue{{ excluded > 1 ? 's' : '' }} arrivée{{ excluded > 1 ? 's' : '' }} avant le début du suivi
      {{ excluded > 1 ? 'sont écartées' : 'est écartée' }} de ces délais.
    </p>
  </FramePanel>
</template>

<script setup>
// « Par recruteur : qui reste ? » (spec 07) : recrues, toujours là, et la part restée après
// 2 semaines, 2 mois et 4 mois. En périmètre restreint, « Mes recrues » : sa seule ligne.
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import RateMeter from './RateMeter.vue';
import { classIcon } from '@/utils/classes';
import { longDate, milestoneLabel } from '@/utils/plainLanguage';

const props = defineProps({
  rows: { type: Array, default: () => [] },
  milestones: { type: Array, default: () => [14, 61, 122] },
  restricted: { type: Boolean, default: false },
  since: { type: String, default: null }, // début du suivi (AAAA-MM-JJ)
});

const headingId = `rt-h-${useId()}`;
const excluded = computed(() => props.rows.reduce((sum, r) => sum + r.excluded, 0));
</script>

<style scoped>
.rt { display: flex; flex-direction: column; gap: 12px; padding: 20px 22px; min-width: 0; }
.rt-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 16px; }
.rt-table { width: 100%; border-collapse: collapse; }
.rt-table th[scope='col'] {
  padding: 8px 12px 10px;
  border-bottom: 1px solid var(--er-line);
  font-family: var(--er-font-display);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: .16em;
  text-align: left;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.rt-table td,
.rt-who { padding: 12px; border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent); vertical-align: middle; }
.rt-table td:nth-child(n + 4) { width: 22%; }
.rt-who { display: flex; align-items: center; gap: 10px; font-weight: 500; text-align: left; }
.rt-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.rt-num { font-variant-numeric: tabular-nums; }

/* Mobile : une carte par recruteur, un délai par ligne */
@media (max-width: 860px) {
  .rt { padding: 16px 14px; }
  .rt-table thead { display: none; }
  .rt-table, .rt-table tbody, .rt-table tr { display: block; }
  .rt-table tr {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 6px 14px;
    padding: 12px 0;
    border-bottom: 1px solid var(--er-line-soft);
  }
  .rt-table td, .rt-who { padding: 0; border: 0; }
  .rt-who { grid-column: 1 / -1; }
  .rt-table td { display: flex; align-items: baseline; gap: 8px; width: auto !important; }
  .rt-table td:nth-child(n + 4) { grid-column: 1 / -1; display: grid; grid-template-columns: 7.5rem minmax(0, 1fr); align-items: center; }
  .rt-table td::before {
    content: attr(data-label);
    font-family: var(--er-font-display);
    font-size: 11px;
    letter-spacing: .12em;
    text-transform: uppercase;
    color: var(--er-gold-light);
  }
  .rt-table td :deep(.rm--bar) { grid-template-columns: minmax(32px, 1fr) 3rem 3.2rem; gap: 6px; }
}
</style>
