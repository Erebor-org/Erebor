<template>
  <EventPanel :id="panelId" :title="title" :badge="badge" :collapsible="collapsible">
    <p v-if="!rows.length" class="co-box-text">Personne ne court encore.</p>
    <ol v-else class="co-live">
      <li v-for="r in rows" :key="r.id" class="co-live-row" :class="{ 'is-mine': r.mine, 'is-out': r.abandoned }">
        <span class="co-live-place" aria-hidden="true">{{ r.place }}</span>
        <span class="co-live-who">
          <span class="co-live-name"><span class="pf-sr-only">{{ r.place }}ᵉ : </span>{{ r.name }}<template v-if="team && r.members.length"> · {{ peopleText(r.members) }}</template></span>
          <span class="co-live-bar" aria-hidden="true"><span v-for="(b, i) in r.bar" :key="i" class="co-live-seg" :class="`is-${b}`" /></span>
        </span>
        <span class="co-live-end">
          <span class="co-live-time">{{ r.time || (r.lastValidatedAt ? sinceStart(startedAt, r.lastValidatedAt) : '—') }}</span>
          <span class="co-live-label">{{ r.label }}</span>
        </span>
      </li>
    </ol>
    <p class="co-live-foot">{{ foot }}</p>
  </EventPanel>
</template>

<script setup>
// Le classement en direct (spec 12.2 § 5.1 et § 6) : sans lieu, sans indice, sans personnage.
// Les étapes passées en barre, puis le chrono à l'arrivée, ou l'heure de la dernière validation.
import { computed } from 'vue';
import EventPanel from '@/components/evenements/EventPanel.vue';
import { liveRows, peopleText, sinceStart } from '@/utils/eventsCourse';
import './course.css';

const props = defineProps({
  view: { type: Object, required: true },
  mineId: { type: Number, default: null },
  collapsible: { type: Boolean, default: false },
  title: { type: String, default: 'En direct' },
  panelId: { type: String, default: 'course' },
});

const team = computed(() => props.view.participation === 'TEAM');
const startedAt = computed(() => props.view.startedAt);
const rows = computed(() => liveRows(props.view.runners ?? props.view.ranking ?? [], props.view.stepCount, props.mineId));
const badge = computed(() => (props.view.state === 'RUNNING' ? 'mis à jour toutes les 5 s' : 'course terminée'));
const foot = computed(() => (props.view.settings?.livePublic ? 'Visible de tous, sans les lieux ni les indices.' : 'Visible des coureurs seulement, sans les lieux ni les indices.'));
</script>

<style scoped>
.co-live { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.co-live-row { display: grid; grid-template-columns: 28px minmax(0, 1fr) auto; align-items: center; gap: 10px; padding: 9px 6px; border-bottom: 1px solid var(--er-line-soft); }
.co-live-row.is-mine { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.co-live-row.is-out { opacity: .7; }
.co-live-place { display: grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; border: 1px solid var(--er-line); font-size: 12px; font-weight: 700; color: var(--er-text-soft); }
.co-live-who { display: flex; flex-direction: column; gap: 5px; min-width: 0; }
.co-live-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; color: var(--er-text); }
.co-live-bar { display: flex; gap: 3px; }
.co-live-seg { width: 14px; height: 5px; background: var(--er-line-soft); }
.co-live-seg.is-done { background: var(--success); }
.co-live-end { display: flex; flex-direction: column; align-items: flex-end; }
.co-live-time { font-family: var(--er-font-display); font-size: 17px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.co-live-label { font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.co-live-foot { margin: 0; font-size: 13px; color: var(--er-faint); }
</style>
