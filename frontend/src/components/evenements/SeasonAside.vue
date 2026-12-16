<template>
  <FramePanel as="section" variant="pierre" still class="sa" aria-labelledby="sa-title">
    <div class="sa-head">
      <h2 id="sa-title" class="sa-title">Saison {{ season }}</h2>
      <RouterLink to="/evenements/classement" class="sa-link">Le classement →</RouterLink>
    </div>
    <p class="sa-sub">Points de la saison · {{ played }} événement{{ played > 1 ? 's' : '' }} joué{{ played > 1 ? 's' : '' }}</p>
    <ol v-if="top.length" class="sa-list">
      <li v-for="row in top" :key="row.person.userId ?? row.rank" class="sa-row" :class="{ 'is-me': row.me }">
        <span class="sa-rank" :class="`sa-rank--${medal(row.rank)}`">{{ row.rank }}</span>
        <span class="sa-who">
          <PersonName :person="row.person" :laurels="laurels" />
          <span class="sa-line">{{ seasonLine(row) }}</span>
        </span>
        <span class="sa-pts">{{ row.points }} <small>pts</small></span>
      </li>
    </ol>
    <p v-else class="sa-empty">Personne n’a encore marqué de points cette saison. Le premier événement ouvre le classement.</p>
    <div v-if="me && !meShown" class="sa-row sa-row--me is-me">
      <span class="sa-rank">{{ me.rank }}</span>
      <span class="sa-who">
        <span class="sa-me">Toi · <PersonName :person="me.person" :laurels="laurels" :head="false" /></span>
        <span class="sa-line">{{ seasonLine(me) }}</span>
      </span>
      <span class="sa-pts">{{ me.points }} <small>pts</small></span>
    </div>
  </FramePanel>
</template>

<script setup>
// Le classement de la saison en colonne (spec 12, § 9.1) : le top 5, puis ma ligne si je n'y suis
// pas. Les places et le départage viennent du serveur.
import { computed } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import PersonName from './PersonName.vue';
import { seasonLine } from '@/utils/events';

const props = defineProps({
  ranking: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});

const season = computed(() => props.ranking.season ?? props.ranking.seasons?.at(-1));
const top = computed(() => props.ranking.rows.slice(0, 5));
const me = computed(() => props.ranking.me);
const meShown = computed(() => top.value.some((r) => r.me));
const played = computed(() => props.ranking.events.filter((e) => e.done).length);
const medal = (rank) => ({ 1: 'gold', 2: 'silver', 3: 'bronze' })[rank] ?? 'plain';
</script>

<style scoped>
.sa { display: flex; flex-direction: column; gap: 10px; }
.sa-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.sa-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-gold-pale); }
.sa-link { font-size: 13px; color: var(--er-gold); }
.sa-sub { margin: 0; font-size: 13px; color: var(--er-muted); }
.sa-list { margin: 4px 0 0; padding: 0; list-style: none; }
.sa-row { display: grid; grid-template-columns: 26px minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 9px 0; border-bottom: 1px solid var(--er-line-soft); }
.sa-row:last-child { border-bottom: 0; }
.sa-row.is-me .sa-who { color: var(--er-gold-pale); }
.sa-row--me { margin-top: 6px; padding: 10px 10px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.sa-rank { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; font-size: 12px; font-weight: 700; background: var(--er-panel-2); color: var(--er-text-soft); }
.sa-rank--gold { background: var(--er-medal-gold); color: var(--er-on-gold); }
.sa-rank--silver { background: var(--er-medal-silver); color: var(--er-on-gold); }
.sa-rank--bronze { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.sa-who { display: flex; flex-direction: column; gap: 2px; min-width: 0; font-weight: 700; color: var(--er-text); }
.sa-who :deep(.tv-head) { width: 32px; height: 32px; }
.sa-line { padding-left: 40px; font-size: 12px; font-weight: 400; color: var(--er-muted); }
.sa-row--me .sa-line { padding-left: 0; }
.sa-me { display: inline-flex; gap: 4px; }
.sa-pts { font-family: var(--er-font-display); font-size: 18px; font-weight: 700; color: var(--er-gold-pale); white-space: nowrap; }
.sa-pts small { font-size: 12px; color: var(--er-gold); }
.sa-empty { margin: 0; font-size: 14px; color: var(--er-text-soft); }
</style>
