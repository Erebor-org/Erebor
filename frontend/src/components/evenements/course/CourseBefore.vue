<template>
  <EventPanel id="course-depart" title="Le départ" :badge="event.startsAt ? `top départ à ${hourText(event.startsAt)}` : ''">
    <div class="co-before">
      <EventCountdown v-if="event.startsAt && Date.parse(event.startsAt) > now.getTime()" :until="event.startsAt" :now="now" label="Le départ dans" />
      <p class="co-box-text co-before-where">
        <template v-if="event.location">Rendez-vous : <strong>{{ event.location }}</strong>. </template>
        Au top départ, donné par l’animateur, <strong>le premier indice s’affiche ici, pour {{ team ? 'toutes les équipes' : 'tous les coureurs' }} en même temps.</strong>
      </p>
    </div>
    <ol class="co-how">
      <li v-for="(s, i) in how" :key="i" class="co-how-step"><span class="co-how-num" aria-hidden="true">{{ i + 1 }}</span><span>{{ s }}</span></li>
    </ol>
  </EventPanel>

  <EventPanel v-if="view.names?.length" id="course-noms" :title="`Les ${view.names.length} personnages à trouver`" badge="plus besoin de les noter">
    <ol class="co-names" :class="{ 'is-unordered': !view.namesOrdered }">
      <li v-for="(n, i) in view.names" :key="n + i" class="co-name"><span v-if="view.namesOrdered" class="co-name-num">{{ i + 1 }}</span>{{ n }}</li>
    </ol>
    <p class="co-box-text">
      <template v-if="view.namesOrdered">Le dernier, {{ view.names[view.names.length - 1] }}, est la ligne d’arrivée.</template>
      <template v-else>Dans le désordre : chaque {{ team ? 'équipe' : 'coureur' }} part d’une étape différente, l’arrivée est la même pour tous.</template>
      Les lieux restent secrets jusqu’à la fin.
    </p>
  </EventPanel>
</template>

<script setup>
// Avant le départ (spec 12.2 § 5.1, maquette Q7) : le compte à rebours, le rendez-vous, « comment
// ça marche » en 4 étapes et, si l'animateur les montre, les personnages à trouver.
import { computed } from 'vue';
import EventCountdown from '@/components/evenements/EventCountdown.vue';
import EventPanel from '@/components/evenements/EventPanel.vue';
import { hourText } from '@/utils/events';
import './course.css';

const props = defineProps({
  event: { type: Object, required: true },
  view: { type: Object, required: true },
  now: { type: Date, required: true },
});

const team = computed(() => props.view.participation === 'TEAM');
const how = computed(() => (team.value
  ? [
    'Lis l’indice sur ta page « Ma course » : il mène au personnage à trouver.',
    'Toute l’équipe sur sa map, le capitaine lui écrit en message privé.',
    'Il vous donne un mot de passe : tapez-le sur le site.',
    'L’indice suivant s’affiche. Le chrono s’arrête à l’arrivée.',
  ]
  : [
    'Lis l’indice sur ta page « Ma course » : il mène au personnage à trouver.',
    'Sur sa map, écris-lui en message privé.',
    'Il te donne un mot de passe : tape-le sur le site.',
    'L’indice suivant s’affiche. Le chrono s’arrête à l’arrivée.',
  ]));
</script>

<style scoped>
.co-before { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 16px 24px; }
.co-before-where { flex: 1 1 280px; font-size: 15px; line-height: 1.55; }
.co-how { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; margin: 0; padding: 0; list-style: none; }
.co-how-step { display: flex; flex-direction: column; gap: 6px; padding: 12px; border: 1px solid var(--er-line); font-size: 14px; line-height: 1.45; color: var(--er-text-soft); }
.co-how-num { font-family: var(--er-font-display); font-size: 24px; font-weight: 700; color: var(--er-gold-light); }
.co-names { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; margin: 0; padding: 0; list-style: none; }
.co-name { display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0 12px; border: 1px solid var(--er-line); font-size: 15px; color: var(--er-text); }
.co-name-num { font-family: var(--er-font-display); font-weight: 700; color: var(--er-gold-light); }
@media (max-width: 900px) {
  .co-how { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  .co-names { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 480px) {
  .co-how, .co-names { grid-template-columns: minmax(0, 1fr); }
}
</style>
