<template>
  <!-- Mon équipe, pendant et après la course (par équipes) -->
  <EventPanel v-if="mine && team" id="course-equipe" title="Ton équipe" :badge="mine.runner.name">
    <ul class="co-team">
      <li v-for="m in mine.runner.members" :key="m.userId" class="co-team-row">
        <PersonName :person="m" />
        <span v-if="m.captain" class="co-captain">Capitaine</span>
      </li>
    </ul>
    <p class="co-box-text">Seul le capitaine écrit aux personnages en jeu, pour éviter le flood. Discutez entre vous sur votre canal de groupe ou en vocal.</p>
  </EventPanel>

  <CourseLiveRanking v-if="mine && view.state !== 'PREP' && view.live && event.moment !== 'DONE'" :view="liveView" :mine-id="mine.runner.id" collapsible panel-id="course" />

  <p v-if="mine && view.state === 'RUNNING'" class="co-note">
    Un souci (personnage introuvable, déconnexion) ? Écris à l’animateur en jeu : il peut valider une étape à la main.
  </p>

  <!-- « Ta course » : le temps de chaque étape, après l'arrivée ou la fin -->
  <EventPanel v-if="mine && view.state === 'FINISHED' && mine.passed.length" id="ta-course" title="Ta course" :badge="mine.runner.place ? `${placeText(mine.runner.place)}${mine.runner.chrono !== null ? ` · ${chrono(mine.runner.chrono * 1000)}` : ''}` : ''">
    <table class="eg-table co-run">
      <thead><tr><th scope="col">Étape</th><th scope="col" class="eg-num">Temps</th><th scope="col" class="eg-num">Passée à</th></tr></thead>
      <tbody>
        <tr v-for="p in mine.passed" :key="p.index">
          <td>{{ p.index }}. {{ p.characterName }} <span v-if="p.backup" class="co-run-aid">{{ p.zone ? 'secours et zone' : 'secours' }}</span></td>
          <td class="eg-num">{{ chrono(Date.parse(p.validatedAt) - Date.parse(p.startedAt)) }}</td>
          <td class="eg-num">{{ sinceStart(mine.startedAt, p.validatedAt) }}</td>
        </tr>
      </tbody>
    </table>
  </EventPanel>

  <!-- Aider à l'organisation (spec 12.2 § 5.4) et « Ma station » -->
  <EventPanel v-if="view.me.holder || view.me.helper || view.me.canHelp" id="course-aide" title="Aider à l’orga" :badge="view.me.holder ? 'tu tiens une étape' : ''">
    <template v-if="view.me.holder">
      <p class="co-box-text">Tu tiens une étape : ta station donne le mot de passe et la liste des coureurs.</p>
      <ButtonRoyal :to="`/evenements/${event.slug}/station`" variant="secondary" size="sm">Ouvrir ma station</ButtonRoyal>
    </template>
    <template v-else-if="view.me.helper">
      <p class="co-box-text">Tu t’es proposé : l’animateur te confiera peut-être un personnage à placer en jeu. Ceux qui tiennent une étape ne courent pas.</p>
      <button v-if="registrationOpen" type="button" class="co-ghost-btn" :disabled="busy" @click="help(false)">Retirer ma proposition</button>
    </template>
    <template v-else>
      <p class="co-box-text">Plutôt tenir une étape que courir ? Propose-toi : l’animateur te confie un personnage à placer en jeu. Il faut être là tout le long de la course.</p>
      <button type="button" class="co-ghost-btn" :disabled="busy" @click="help(true)">Je veux aider à l’organisation</button>
    </template>
    <p class="co-error" role="alert">{{ error }}</p>
  </EventPanel>
</template>

<script setup>
// La colonne de droite de la course (spec 12.2 § 5.1 et § 5.4) : mon équipe, le classement en
// direct (replié sur téléphone), « Un souci ? », « Ta course » à la fin, et « Aider à l'orga ».
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventPanel from '@/components/evenements/EventPanel.vue';
import PersonName from '@/components/evenements/PersonName.vue';
import CourseLiveRanking from './CourseLiveRanking.vue';
import { eventsError } from '@/services/eventsApi';
import { placeText } from '@/utils/events';
import { chrono, sinceStart } from '@/utils/eventsCourse';
import './course.css';
import '@/components/evenements/gestion/gestion.css';

const props = defineProps({
  event: { type: Object, required: true },
  view: { type: Object, required: true },
  mine: { type: Object, default: null },
  course: { type: Object, required: true },
});

const busy = ref(false);
const error = ref('');
const team = computed(() => props.view.participation === 'TEAM');
const registrationOpen = computed(() => props.event.moment === 'OPEN');
// « Ma course » porte le classement : on le préfère, il arrive avec ma ligne.
const liveView = computed(() => ({ ...props.view, runners: props.mine?.ranking ?? props.view.runners }));

async function help(offer) {
  busy.value = true;
  error.value = '';
  try {
    await props.course.help(offer);
  } catch (e) {
    error.value = eventsError(e, 'Ça n’a pas marché. Réessaie.');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.co-team { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.co-team-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.co-run td { font-size: 14px; }
.co-run-aid { margin-left: 4px; font-size: 12px; color: var(--er-gold-light); }
</style>
