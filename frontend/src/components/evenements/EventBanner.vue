<template>
  <header class="evb">
    <EventIllustration class="evb-img" :illustration="event.illustration" :type="event.type" full eager :icon-size="80" />
    <div class="evb-body">
      <div class="evb-pills">
        <MomentPill :event="event" />
        <TypeChip :type="event.type" />
        <TeamChip :event="event" />
        <span class="evb-season">{{ event.countsForSeason ? `Saison ${event.season}` : 'Pour le plaisir' }}</span>
      </div>
      <h1 class="evb-title er-carved">{{ event.title }}</h1>
      <p class="evb-meta">
        <span>{{ when }}</span>
        <span v-if="event.location">{{ event.location }}</span>
        <span v-if="event.host">Animé par <strong>{{ event.host.pseudo }}</strong></span>
      </p>
    </div>
  </header>
</template>

<script setup>
// La bannière d'un événement (spec 12, § 9.2) : illustration, pastilles, titre, date, lieu du
// rendez-vous et animateur.
import { computed } from 'vue';
import EventIllustration from './EventIllustration.vue';
import MomentPill from './MomentPill.vue';
import TypeChip from './TypeChip.vue';
import TeamChip from './equipes/TeamChip.vue';
import { whenText } from '@/utils/events';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});
const when = computed(() => whenText(props.event.startsAt, props.now));
</script>

<style scoped>
.evb { position: relative; min-height: 290px; overflow: hidden; border: 1px solid var(--er-gold); display: flex; align-items: flex-end; }
.evb-img { position: absolute; inset: 0; }
.evb-img::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, color-mix(in srgb, var(--er-bg) 92%, transparent) 0%, color-mix(in srgb, var(--er-bg) 55%, transparent) 55%, transparent 100%), linear-gradient(transparent 40%, color-mix(in srgb, var(--er-bg) 80%, transparent)); }
.evb-body { position: relative; display: flex; flex-direction: column; gap: 10px; padding: 28px 30px; }
.evb-pills { display: flex; flex-wrap: wrap; gap: 8px; }
.evb-season { padding: 4px 10px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 82%, transparent); font-size: 13px; color: var(--er-text); }
.evb-title { margin: 0; font-family: var(--er-font-display); font-size: clamp(28px, 4vw, 50px); font-weight: 700; line-height: 1.05; color: var(--er-gold-pale); text-wrap: balance; }
.evb-meta { display: flex; flex-wrap: wrap; gap: 4px 0; margin: 0; font-size: 16px; color: var(--er-text); }
.evb-meta span + span::before { content: '·'; margin: 0 10px; color: var(--er-muted); }
.evb-meta strong { color: var(--er-gold-pale); }
@media (max-width: 640px) {
  .evb { min-height: 220px; }
  .evb-body { padding: 18px 16px; }
  .evb-meta { flex-direction: column; font-size: 14px; }
  .evb-meta span + span::before { content: none; }
}
</style>
