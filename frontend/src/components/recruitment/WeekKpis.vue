<template>
  <FramePanel as="section" variant="pierre" still class="wk" :aria-labelledby="headingId">
    <header class="wk-head">
      <h2 :id="headingId" class="rc-h2">La semaine</h2>
      <span v-if="week.isCurrent" class="rc-badge">en cours</span>
    </header>

    <div class="wk-kpis">
      <div class="wk-kpi">
        <span class="wk-label">{{ week.recruits > 1 ? 'Recrues' : 'Recrue' }}</span>
        <strong class="wk-value er-carved">{{ week.recruits }}</strong>
        <span v-for="(line, i) in compare" :key="i" class="wk-note">{{ line }}</span>
      </div>
      <div class="wk-kpi">
        <span class="wk-label">{{ week.departures > 1 ? 'Départs' : 'Départ' }}</span>
        <strong class="wk-value wk-value--out">{{ week.departures }}</strong>
        <span class="wk-note">archivés cette semaine</span>
      </div>
      <div class="wk-kpi">
        <span class="wk-label">Bilan</span>
        <strong class="wk-value er-carved">{{ signedNet(week.net) }}</strong>
        <span class="wk-note">recrues moins départs</span>
      </div>
    </div>

    <Kicker as="h3" class="wk-list-title">Les recrues de la semaine</Kicker>
    <p v-if="!week.list.length" class="rc-empty">Aucune recrue cette semaine.</p>
    <ul v-else class="wk-list">
      <li v-for="r in week.list" :key="r.characterId" class="wk-row">
        <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo"><img :src="classIcon(r.class, r)" alt="" width="38" height="38" class="rc-portrait" /></MemberPortrait>
        <span class="wk-who">
          <strong>{{ r.pseudo }}</strong>
          <span>{{ weekday(r.recruitedAt) }}<template v-if="r.recruiter"> · recruté par {{ r.recruiter }}</template></span>
        </span>
        <span v-if="r.stillHere" class="rc-tag rc-tag--gold">toujours là</span>
        <span v-else class="rc-tag rc-tag--red">partie le {{ dayMonth(r.leftAt) }}</span>
      </li>
    </ul>
  </FramePanel>
</template>

<script setup>
// « La semaine » (spec 07) : recrues, départs et bilan de la semaine choisie, puis ses recrues.
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import { classIcon } from '@/utils/classes';
import { signedNet } from '@/utils/statistics';
import { dayMonth, weekCompare, weekday } from '@/utils/recruitment';

const props = defineProps({
  week: { type: Object, required: true },
  restricted: { type: Boolean, default: false },
});

const headingId = `wk-h-${useId()}`;
const compare = computed(() => weekCompare(props.week, props.restricted));
</script>

<style scoped>
.wk { display: flex; flex-direction: column; gap: 14px; padding: 20px 22px; min-width: 0; }
.wk-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.wk-kpis { display: grid; grid-template-columns: 1.3fr 1fr 1fr; gap: 12px; }
.wk-kpi {
  display: flex;
  flex-direction: column;
  gap: 2px;
  padding: 12px 14px;
  border: 1px solid var(--er-line-soft);
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
}
.wk-label { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .18em; text-transform: uppercase; color: var(--er-gold-light); }
.wk-value { font-family: var(--er-font-display); font-weight: 700; font-size: 44px; line-height: 1.1; }
.wk-value--out { color: var(--er-chart-out); }
.wk-note { font-size: 14px; line-height: 1.35; color: var(--er-faint); }
.wk-list-title { margin: 4px 0 0; }
.wk-list { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; }
.wk-row {
  display: grid;
  grid-template-columns: 38px minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 7px 0;
  border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent);
}
.wk-row:last-child { border-bottom: 0; }
.wk-who { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.wk-who strong { font-weight: 500; }
.wk-who span { font-size: 14px; color: var(--er-muted); }

@media (max-width: 520px) {
  .wk { padding: 16px 14px; }
  .wk-kpis { grid-template-columns: 1fr 1fr; }
  .wk-kpi:first-child { grid-column: 1 / -1; }
  .wk-value { font-size: 36px; }
}
</style>
