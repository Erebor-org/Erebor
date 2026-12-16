<template>
  <EventPanel :id="`pot-${event.id}`" title="La cagnotte">
    <div class="pt-total">
      <KamasIcon :size="34" />
      <div>
        <p class="pt-amount">{{ event.pot.kamas ? kamas(event.pot.kamas) : '—' }}</p>
        <p class="pt-sub">kamas<template v-if="itemsCount">, plus {{ itemsCount }} objet{{ itemsCount > 1 ? 's' : '' }}</template></p>
      </div>
    </div>
    <ProgressBar v-if="progress !== null" :value="progress" label="Objectif de la cagnotte" :value-text="`${progress} % de ${kamas(event.pot.goal)} kamas`" />
    <p v-if="event.pot.goal" class="pt-note">Objectif : {{ kamas(event.pot.goal) }} kamas<template v-if="event.host"> · fixé par {{ event.host.pseudo }}</template></p>
    <p v-if="!event.pot.kamas && !itemsCount" class="pt-note">L’animateur annonce la cagnotte ici et sur #évènements dès qu’elle se remplit.</p>

    <div v-if="items.length" class="pt-block">
      <h3 class="pt-h3">Les objets</h3>
      <ul class="pt-items">
        <li v-for="(item, i) in items" :key="i">{{ item }}</li>
      </ul>
    </div>

    <div v-if="event.pot.prizes?.length" class="pt-block">
      <h3 class="pt-h3">Répartition</h3>
      <ol class="pt-prizes">
        <li v-for="p in event.pot.prizes" :key="p.place" class="pt-prize">
          <span class="pt-place" :class="`pt-place--${p.place}`">{{ p.place }}</span>
          <span class="pt-prize-text">{{ prizeText(p) }}</span>
          <span class="pt-prize-kamas">{{ kamas(p.kamas) }}</span>
        </li>
      </ol>
    </div>
    <p v-if="event.pot.updatedAt" class="pt-note">Mise à jour {{ atText(event.pot.updatedAt, now) }}</p>
  </EventPanel>
</template>

<script setup>
// La cagnotte (spec 12, § 9.2) : le total saisi par l'animateur (décision du 16 décembre 2026 :
// pas de dons détaillés), les objets, l'objectif et la répartition par place.
import { computed } from 'vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import EventPanel from './EventPanel.vue';
import KamasIcon from './KamasIcon.vue';
import { atText, kamas, placeText, potProgress } from '@/utils/events';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});
const items = computed(() => String(props.event.pot.items ?? '').split(/\n|,/).map((s) => s.trim()).filter(Boolean));
const itemsCount = computed(() => items.value.length);
const progress = computed(() => potProgress(props.event.pot));
const prizeText = (p) => {
  if (p.percent === 100 && props.event.pot.prizes.length === 1) return props.event.type === 'LOTO' ? 'Le gagnant remporte tout' : 'Le 1ᵉʳ remporte tout';
  return `${placeText(p.place)} : ${p.percent} %`;
};
</script>

<style scoped>
.pt-total { display: flex; align-items: center; gap: 14px; }
.pt-amount { margin: 0; font-family: var(--er-font-display); font-size: 34px; font-weight: 700; line-height: 1; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.pt-sub { margin: 4px 0 0; font-size: 13px; color: var(--er-text-soft); }
.pt-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.pt-block { display: flex; flex-direction: column; gap: 6px; }
.pt-h3 { margin: 0; padding-bottom: 6px; border-bottom: 1px solid var(--er-line-soft); font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold); }
.pt-items { margin: 0; padding-left: 18px; list-style: disc; color: var(--er-text); }
.pt-items li::marker { color: var(--er-gold); }
.pt-prizes { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
.pt-prize { display: grid; grid-template-columns: 24px 1fr auto; align-items: center; gap: 10px; font-size: 14px; }
.pt-place { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; font-size: 12px; font-weight: 700; background: var(--er-panel-2); color: var(--er-text-soft); }
.pt-place--1 { background: var(--er-medal-gold); color: var(--er-on-gold); }
.pt-place--2 { background: var(--er-medal-silver); color: var(--er-on-gold); }
.pt-place--3 { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.pt-prize-kamas { font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
</style>
