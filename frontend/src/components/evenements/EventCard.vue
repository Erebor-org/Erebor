<template>
  <article class="evc" :class="{ 'evc--cancelled': event.moment === 'CANCELLED' }">
    <RouterLink :to="`/evenements/${event.slug}`" class="evc-link">
      <EventIllustration class="evc-img" :illustration="event.illustration" :type="event.type" :icon-size="40">
        <div class="evc-badges">
          <MomentPill :event="event" />
          <span class="evc-chips"><TypeChip :type="event.type" /><TeamChip :event="event" short /></span>
        </div>
      </EventIllustration>
      <div class="evc-body">
        <h3 class="evc-title">{{ event.title }}</h3>
        <p class="evc-date">{{ dateLine }}</p>
        <p class="evc-state" :class="{ 'is-mine': mine }">{{ stateLine }}</p>
        <div class="evc-foot">
          <span v-if="event.pot.kamas" class="evc-pot"><KamasIcon :size="15" />{{ kamas(event.pot.kamas) }}<span class="tv-sr-only"> kamas</span></span>
          <span v-else class="evc-pot evc-pot--none">Sans cagnotte</span>
          <span v-if="event.winners.length" class="evc-winner">
            <span class="tv-sr-only">Gagnant : </span>
            <PersonName :person="event.winners[0]" :laurels="laurels" :head="true" />
            <span v-if="event.winners.length > 1" class="evc-more">+{{ event.winners.length - 1 }}</span>
          </span>
          <span v-else class="evc-count">{{ countLine }}</span>
        </div>
      </div>
    </RouterLink>
  </article>
</template>

<script setup>
// Une carte de la page des événements (spec 12, § 9.1 ; maquette Q1) : illustration, pastille du
// moment, type, titre, date, ligne d'état, cagnotte, et le gagnant pour un terminé. La carte
// entière mène à la page de l'événement.
import { computed } from 'vue';
import EventIllustration from './EventIllustration.vue';
import KamasIcon from './KamasIcon.vue';
import MomentPill from './MomentPill.vue';
import PersonName from './PersonName.vue';
import TypeChip from './TypeChip.vue';
import TeamChip from './equipes/TeamChip.vue';
import { cardCountLine, cardDateLine, cardStateLine, kamas } from '@/utils/events';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
  laurels: { type: Array, default: () => [] },
});
const dateLine = computed(() => cardDateLine(props.event, props.now));
const stateLine = computed(() => cardStateLine(props.event, props.now));
const countLine = computed(() => cardCountLine(props.event));
const mine = computed(() => ['REGISTERED', 'WAITLIST'].includes(props.event.myRegistration));
</script>

<style scoped>
.evc { position: relative; display: flex; border: 1px solid var(--er-line); background: var(--er-panel); transition: border-color .15s ease, transform .15s ease; }
.evc:hover, .evc:focus-within { border-color: var(--er-gold); transform: translateY(-2px); }
.evc-link { display: flex; flex-direction: column; width: 100%; color: inherit; text-decoration: none; }
.evc-link:focus-visible { outline: 2px solid var(--er-gold); outline-offset: 2px; }
.evc-img { aspect-ratio: 16 / 7.5; }
.evc-img::after { content: ''; position: absolute; inset: auto 0 0; height: 40%; background: linear-gradient(transparent, var(--er-panel)); pointer-events: none; }
.evc-badges { position: absolute; inset: 10px 10px auto; z-index: 1; display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.evc-chips { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
.evc-body { display: flex; flex-direction: column; gap: 6px; flex: 1; padding: 14px 16px 16px; }
.evc-title { margin: 0; font-family: var(--er-font-display); font-size: 19px; font-weight: 700; line-height: 1.2; color: var(--er-gold-pale); }
.evc-date { margin: 0; font-size: 14px; color: var(--er-text); }
.evc-state { margin: 0; font-size: 13px; color: var(--er-text-soft); }
.evc-state.is-mine { color: var(--er-el-air); }
.evc-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: auto; padding-top: 8px; }
.evc-pot { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.evc-pot--none { font-weight: 400; font-size: 13px; color: var(--er-muted); }
.evc-count { font-size: 13px; color: var(--er-muted); }
.evc-winner { display: inline-flex; align-items: center; gap: 6px; min-width: 0; font-size: 14px; color: var(--er-text); }
.evc-winner :deep(.tv-head) { width: 30px; height: 30px; }
.evc-more { font-size: 12px; color: var(--er-muted); }
.evc--cancelled .evc-img { filter: grayscale(.8); opacity: .7; }
.evc--cancelled .evc-title { color: var(--er-text-soft); text-decoration: line-through; text-decoration-color: var(--er-red-bright); }
@media (prefers-reduced-motion: reduce) {
  .evc { transition: none; }
  .evc:hover, .evc:focus-within { transform: none; }
}
</style>
