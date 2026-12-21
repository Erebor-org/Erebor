<template>
  <div class="en-page st-page">
    <RouterLink :to="`/evenements/${slug}`" class="tv-link st-back">← {{ event?.title ?? 'L’événement' }}</RouterLink>

    <p v-if="!data && !failed" class="tv-state">Chargement de ta station…</p>
    <div v-else-if="failed && !data" class="st-missing">
      <p class="tv-error" role="alert">{{ failed }}</p>
      <ButtonRoyal :to="`/evenements/${slug}`" variant="secondary">Revenir à l’événement</ButtonRoyal>
    </div>

    <FramePanel v-else as="section" variant="pierre" still class="st-panel" aria-labelledby="st-title">
      <div class="st-head">
        <h1 id="st-title" class="st-title">Ma station</h1>
        <span class="co-badge">{{ stateBadge }}</span>
      </div>

      <div v-if="data.steps.length > 1" class="st-tabs" role="tablist" aria-label="Mes personnages">
        <button
          v-for="(s, i) in data.steps" :id="`st-tab-${s.id}`" :key="s.id" type="button" role="tab" class="st-tab"
          :aria-selected="i === active" :aria-controls="`st-step-${s.id}`" :tabindex="i === active ? 0 : -1"
          @click="active = i" @keydown.right.prevent="active = (i + 1) % data.steps.length" @keydown.left.prevent="active = (i - 1 + data.steps.length) % data.steps.length"
        >{{ s.characterName }}</button>
      </div>

      <div v-if="step" :id="`st-step-${step.id}`" class="st-step" :role="data.steps.length > 1 ? 'tabpanel' : undefined" :aria-labelledby="data.steps.length > 1 ? `st-tab-${step.id}` : undefined">
        <div class="st-who">
          <h2 class="st-name">{{ step.characterName }}</h2>
          <p class="st-where">
            {{ step.last ? `Arrivée · étape ${step.position} sur ${step.stepCount}` : `Étape ${step.position} sur ${step.stepCount}` }}<template v-if="step.place"> · {{ step.place }}</template>
            <span v-if="step.mapX !== null" class="co-coords">{{ coords(step.mapX, step.mapY) }}</span>
          </p>
        </div>

        <div class="st-password">
          <p class="st-password-label">Le mot de passe à donner</p>
          <p class="st-password-value">{{ step.password || '—' }}</p>
        </div>
        <p class="co-note">
          <template v-if="team">Donne-le en message privé au capitaine, <strong>seulement quand toute l’équipe est sur ta map</strong>.</template>
          <template v-else>Donne-le en message privé au coureur, <strong>seulement quand il est sur ta map</strong>.</template>
          Tu peux aussi valider d’un clic ci-dessous.
        </p>

        <div class="st-list-head">
          <h3 class="st-list-title">{{ team ? 'Les équipes' : 'Les coureurs' }}</h3>
          <span class="st-list-count">{{ step.passedCount }} sur {{ step.runners.length }} passée{{ step.passedCount > 1 ? 's' : '' }}</span>
        </div>
        <p v-if="data.state === 'PREP'" class="co-box-text">La course n’a pas commencé : la liste s’affiche au top départ.</p>
        <ul v-else class="st-list">
          <li v-for="r in rows" :key="r.runnerId" class="st-row" :class="`is-${r.state.toLowerCase()}`">
            <div class="st-row-who">
              <span class="st-row-name">{{ r.name }}</span>
              <span v-if="team && r.captain" class="st-row-sub">capitaine : {{ r.captain.pseudo }}</span>
              <span class="st-row-state">{{ r.text }}</span>
            </div>
            <button v-if="r.canValidate && data.state === 'RUNNING'" type="button" class="co-ghost-btn" :disabled="busy" :aria-label="`Valider ${r.name}`" @click="validate(r)">Valider</button>
          </li>
        </ul>
        <p class="co-error" role="alert">{{ error }}</p>
      </div>
    </FramePanel>
  </div>
</template>

<script setup>
// « Ma station » (spec 12.2 § 5.3, maquette Q9) : faite pour le téléphone, à côté de l'écran de
// jeu. Le personnage tenu, son étape, le mot de passe en grand, et les coureurs (te cherche depuis,
// passée à, pas encore là) avec « Valider ». Le serveur ne répond qu'à un donneur (404 sinon).
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import { useLivePoll } from '@/composables/useLivePoll';
import { course as courseApi, events, eventsError } from '@/services/eventsApi';
import { chrono, coords, elapsed, stationRows } from '@/utils/eventsCourse';
import '@/components/evenements/course/course.css';

const route = useRoute();
const slug = computed(() => route.params.slug);
const event = ref(null);
const active = ref(0);
const busy = ref(false);
const error = ref('');
const failed = ref('');

const running = ref(true);
const poll = useLivePoll(() => `/events/${slug.value}/course/station`, running, {
  onError: (e) => { failed.value = eventsError(e, 'Tu ne tiens aucune étape de cette course.'); },
});
const data = poll.data;

// L'heure du serveur, à la seconde.
const clientNow = ref(Date.now());
const ticker = setInterval(() => { clientNow.value = Date.now(); }, 1000);
onBeforeUnmount(() => clearInterval(ticker));
const nowMs = computed(() => clientNow.value + poll.offset.value);

const team = computed(() => data.value?.participation === 'TEAM');
const step = computed(() => data.value?.steps[Math.min(active.value, data.value.steps.length - 1)] ?? null);
const rows = computed(() => stationRows(step.value, data.value?.startedAt, nowMs.value));
const stateBadge = computed(() => {
  const d = data.value;
  if (d.state === 'PREP') return 'avant le départ';
  if (d.state === 'FINISHED') return 'course terminée';
  return `En cours · ${chrono(elapsed(d.startedAt, nowMs.value))}`;
});

// Le direct s'arrête une fois la course terminée.
watch(() => data.value?.state, (state) => { running.value = state !== 'FINISHED'; });

events.detail(slug.value).then((e) => { event.value = e; }).catch(() => {});

async function validate(r) {
  busy.value = true;
  error.value = '';
  try {
    poll.set(await courseApi.validateAtStation(slug.value, step.value.id, r.runnerId));
  } catch (e) {
    error.value = eventsError(e, 'La validation n’a pas marché. Réessaie.');
    poll.refresh(true);
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.st-page { max-width: 560px; display: flex; flex-direction: column; gap: 16px; }
.st-back { align-self: flex-start; font-size: 15px; }
.st-missing { display: flex; flex-direction: column; align-items: flex-start; gap: 14px; }
.st-panel { display: flex; flex-direction: column; gap: 16px; }
.st-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding-bottom: 10px; border-bottom: 1px solid var(--er-line-soft); }
.st-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; letter-spacing: .04em; color: var(--er-gold-pale); }
.st-tabs { display: flex; gap: 4px; overflow-x: auto; border-bottom: 1px solid var(--er-line); }
.st-tab { min-height: 44px; padding: 0 14px; font: inherit; font-size: 15px; color: var(--er-text-soft); background: none; border: 0; border-bottom: 2px solid transparent; cursor: pointer; white-space: nowrap; }
.st-tab[aria-selected='true'] { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); font-weight: 700; }
.st-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.st-step { display: flex; flex-direction: column; gap: 14px; }
.st-who { display: flex; flex-direction: column; gap: 4px; }
.st-name { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-gold-pale); }
.st-where { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0; font-size: 14px; color: var(--er-text-soft); }
.st-password { display: flex; flex-direction: column; gap: 8px; }
.st-password-label { margin: 0; font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.st-password-value {
  margin: 0; padding: 14px 12px; border: 2px dashed var(--er-gold); background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  font-family: var(--er-font-display); font-size: 36px; font-weight: 600; letter-spacing: .12em; text-align: center; text-transform: uppercase;
  color: var(--er-gold-pale); overflow-wrap: anywhere; user-select: all;
}
.st-list-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.st-list-title { margin: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 500; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.st-list-count { font-size: 13px; color: var(--er-muted); }
.st-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.st-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 56px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
.st-row-who { display: flex; flex-direction: column; gap: 1px; min-width: 0; }
.st-row-name { font-size: 16px; font-weight: 700; color: var(--er-text); }
.st-row-sub { font-size: 13px; color: var(--er-muted); }
.st-row-state { font-size: 13px; color: var(--er-muted); font-variant-numeric: tabular-nums; }
.is-here .st-row-state { color: var(--warning); font-weight: 700; }
.is-passed .st-row-state { color: var(--success); }
.is-abandoned { opacity: .65; }
@media (max-width: 480px) {
  .st-password-value { font-size: 28px; }
}
</style>
