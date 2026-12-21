<template>
  <FramePanel id="ma-course" as="section" variant="pierre" still class="co-mine" aria-labelledby="ma-course-title">
    <div class="co-mine-head">
      <h2 id="ma-course-title" class="co-mine-title">{{ title }}</h2>
      <span class="co-badge">{{ badge }}</span>
    </div>

    <p v-if="mine.message && state === 'RUNNING'" class="co-note" role="status">
      <strong>L’animateur, {{ hourText(mine.message.at) }} :</strong> {{ mine.message.text }}
    </p>

    <CourseTrail :nodes="nodes" />

    <div class="co-counters">
      <template v-if="state === 'RUNNING'">
        <div class="co-counter"><span class="co-counter-label">Sur cette étape</span><span class="co-counter-value">{{ chrono(elapsed(current.startedAt, nowMs)) }}</span></div>
        <div class="co-counter"><span class="co-counter-label">Depuis le départ</span><span class="co-counter-value">{{ chrono(elapsed(mine.startedAt, nowMs)) }}</span></div>
      </template>
      <template v-else>
        <div class="co-counter"><span class="co-counter-label">{{ state === 'FINISHED' ? 'Ton chrono' : 'Étapes passées' }}</span><span class="co-counter-value">{{ state === 'FINISHED' ? chrono((mine.runner.chrono ?? 0) * 1000) : `${mine.passed.length} / ${mine.stepCount}` }}</span></div>
        <div class="co-counter"><span class="co-counter-label">Aides</span><span class="co-counter-value co-counter-value--sm">{{ aidsUsed }}</span></div>
      </template>
      <div class="co-counter"><span class="co-counter-label">En ce moment</span><span class="co-counter-value">{{ mine.runner.place ? placeText(mine.runner.place) : '—' }}</span></div>
    </div>

    <template v-if="state === 'RUNNING'">
      <div class="co-clue">
        <p class="co-clue-kicker">Étape {{ current.index }} · trouve {{ current.characterName }}</p>
        <p class="co-clue-text">« {{ current.clue }} »</p>
        <p v-if="current.backup" class="co-clue-aid"><strong>Indice de secours :</strong> {{ current.backup }}</p>
        <p v-if="current.zone" class="co-clue-aid"><strong>La zone :</strong> {{ current.zone }}</p>
        <p class="co-clue-note">Indice visible de {{ team ? 'ton équipe' : 'toi' }} seulement. Le nom du personnage suffit pour le reconnaître en jeu.</p>
      </div>

      <div class="co-helps">
        <div class="co-box">
          <h3 class="co-box-title">Indice de secours</h3>
          <p class="co-box-text">
            <template v-if="help.backup.state === 'NONE'">Pas d’indice de secours pour cette étape.</template>
            <template v-else-if="help.backup.state === 'WAIT'">Disponible dans <strong>{{ chrono(help.backup.remaining) }}</strong> ({{ settings.backupAfterMin }} minutes après le début de l’étape).</template>
            <template v-else-if="help.backup.state === 'READY'">Disponible : il reste gratuit.</template>
            <template v-else>Vu : il est sous l’indice.</template>
          </p>
          <button v-if="help.backup.state !== 'NONE' && help.backup.state !== 'SEEN'" type="button" class="co-ghost-btn" :disabled="help.backup.state !== 'READY' || busy" @click="run(course.backup)">Voir l’indice de secours</button>
        </div>
        <div class="co-box">
          <h3 class="co-box-title">La zone</h3>
          <p class="co-box-text">
            <template v-if="help.zone.state === 'NONE'">Pas de zone pour cette étape.</template>
            <template v-else-if="help.zone.state === 'LOCKED'">{{ settings.zoneAfterMin }} minutes après l’indice de secours.</template>
            <template v-else-if="help.zone.state === 'WAIT'">Disponible dans <strong>{{ chrono(help.zone.remaining) }}</strong>.</template>
            <template v-else-if="help.zone.state === 'READY'">Disponible.</template>
            <template v-else>Vue : elle est sous l’indice.</template>
          </p>
          <button v-if="help.zone.state !== 'NONE' && help.zone.state !== 'SEEN'" type="button" class="co-ghost-btn" :disabled="help.zone.state !== 'READY' || busy" @click="run(course.zone)">Voir la zone</button>
        </div>
      </div>

      <form class="co-code" @submit.prevent="submit">
        <h3 class="co-code-title"><label :for="`co-code-${mine.eventId}`">Valider l’étape</label></h3>
        <p class="co-box-text">{{ codeHelp }}</p>
        <div class="co-code-row">
          <input :id="`co-code-${mine.eventId}`" v-model="code" class="pf-input co-code-input" maxlength="100" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="Le mot de passe" />
          <ButtonRoyal type="submit" :disabled="busy || !code.trim()">Valider</ButtonRoyal>
        </div>
        <p class="co-error" role="alert">{{ error }}</p>
        <p v-if="justValidated" class="co-box-text co-ok" role="status">✓ {{ justValidated }}</p>
      </form>
    </template>

    <p v-else-if="state === 'FINISHED'" class="co-note" role="status"><strong>Arrivée !</strong> {{ team ? 'Ton équipe a' : 'Tu as' }} franchi la ligne en {{ chrono((mine.runner.chrono ?? 0) * 1000) }}. Le classement final arrive avec les résultats de l’animateur.</p>
    <p v-else-if="state === 'ABANDONED'" class="co-note" role="status">{{ team ? 'Ton équipe a abandonné' : 'Tu as abandonné' }} : merci d’avoir couru ! Tes étapes passées comptent pour le classement.</p>
    <p v-else class="co-note" role="status">La course est terminée. Tes étapes passées comptent pour le classement.</p>

    <div v-if="state === 'RUNNING' && canAbandon" class="co-mine-foot">
      <button type="button" class="pf-link" :disabled="busy" @click="abandon">{{ team ? 'Abandonner pour l’équipe' : 'Abandonner la course' }}</button>
    </div>
  </FramePanel>
</template>

<script setup>
// « Ma course » (spec 12.2 § 5.1, maquettes Q7 et Q9) : la frise, les compteurs, l'indice sur un
// parchemin, les aides avec leur décompte, le mot de passe. Les décomptes partent de l'heure du
// serveur (`nowMs`) ; c'est le serveur qui refuse une aide trop tôt ou un mauvais mot de passe.
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import CourseTrail from './CourseTrail.vue';
import { confirmAction } from '@/composables/useConfirm';
import { eventsError } from '@/services/eventsApi';
import { hourText, placeText } from '@/utils/events';
import { aids, chrono, elapsed, myState, trail } from '@/utils/eventsCourse';
import './course.css';
import '@/components/profil/profil.css';

const props = defineProps({
  mine: { type: Object, required: true },
  course: { type: Object, required: true },
  names: { type: Array, default: () => [] },
  namesOrdered: { type: Boolean, default: false },
  nowMs: { type: Number, required: true },
});

const code = ref('');
const busy = ref(false);
const error = ref('');
const justValidated = ref('');

const team = computed(() => props.mine.participation === 'TEAM');
const state = computed(() => myState(props.mine));
const current = computed(() => props.mine.current);
const settings = computed(() => props.mine.settings);
const nodes = computed(() => trail(props.mine, props.names, props.namesOrdered));
const help = computed(() => aids(current.value, props.nowMs));
const title = computed(() => (team.value ? `Ma course · ${props.mine.runner.name}` : 'Ma course'));
const badge = computed(() => {
  if (state.value === 'RUNNING') return `Étape ${current.value.index} sur ${props.mine.stepCount}`;
  if (state.value === 'FINISHED') return 'Arrivée';
  if (state.value === 'ABANDONED') return 'Abandon';
  return 'Terminée';
});
const canAbandon = computed(() => !team.value || props.mine.runner.isCaptain);
const aidsUsed = computed(() => {
  const z = props.mine.passed.filter((p) => p.zone).length;
  const b = props.mine.passed.filter((p) => p.backup).length;
  if (!b) return 'aucune';
  return `${b} secours${z ? `, ${z} zone${z > 1 ? 's' : ''}` : ''}`;
});
const codeHelp = computed(() => {
  const who = current.value?.characterName ?? 'ton personnage';
  if (!team.value) return `Sur la map de ${who} ? Écris-lui en message privé : il te donne un mot de passe, tape-le ici.`;
  const captain = props.mine.runner.captain?.pseudo;
  return `Toute l’équipe sur la map de ${who} ? ${captain ? `${captain} lui écrit` : 'Le capitaine lui écrit'} en message privé. Il donne un mot de passe : tape-le ici.`;
});

async function run(action) {
  busy.value = true;
  error.value = '';
  try {
    return await action();
  } catch (e) {
    error.value = eventsError(e, 'Ça n’a pas marché. Réessaie.');
    return null;
  } finally {
    busy.value = false;
  }
}

async function submit() {
  justValidated.value = '';
  const next = await run(() => props.course.code(code.value));
  if (next?.validated) {
    code.value = '';
    justValidated.value = next.validated.finished ? 'Arrivée !' : `${next.validated.characterName} trouvé : voici l’indice suivant.`;
  }
}

async function abandon() {
  const ok = await confirmAction({
    title: team.value ? 'Abandonner pour toute l’équipe ?' : 'Abandonner la course ?',
    body: 'Les étapes déjà passées comptent pour le classement. On ne peut pas reprendre la course ensuite.',
    confirmLabel: 'Abandonner',
    danger: true,
  });
  if (ok) await run(props.course.abandon);
}
</script>

<style scoped>
.co-mine { display: flex; flex-direction: column; gap: 16px; scroll-margin-top: 90px; }
.co-mine-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 12px; }
.co-mine-title { margin: 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 600; color: var(--er-gold-pale); }
.co-helps { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
.co-code { display: flex; flex-direction: column; gap: 8px; padding: 14px; border: 1px solid var(--er-line); }
.co-code-title { margin: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 500; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.co-code-row { display: flex; gap: 10px; }
.co-code-input { flex: 1; min-width: 0; min-height: 48px; font-size: 18px; }
.co-counter-value--sm { font-size: 18px; }
.co-mine-foot { display: flex; justify-content: flex-end; padding-top: 10px; border-top: 1px dashed var(--er-line-soft); }
@media (max-width: 640px) {
  .co-mine { gap: 12px; }
  .co-mine-title { font-size: 21px; }
  .co-helps { grid-template-columns: minmax(0, 1fr); gap: 8px; }
  .co-code { padding: 10px; }
}
</style>
