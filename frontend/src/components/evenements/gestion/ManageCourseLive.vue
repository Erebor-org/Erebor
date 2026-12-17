<template>
  <div class="eg-section">
    <p v-if="!admin && !poll.error.value" class="eg-empty">Chargement du direct…</p>
    <p v-else-if="!admin" class="eg-msg eg-msg--error" role="alert">{{ loadError }}</p>

    <template v-else>
      <!-- Avant le départ : le grand bouton -->
      <div v-if="admin.state === 'PREP'" class="cl-start">
        <p class="eg-intro">
          {{ admin.stepCount }} étape{{ admin.stepCount > 1 ? 's' : '' }} ·
          {{ team ? 'les équipes partent' : 'les coureurs partent' }} ensemble au top départ.
          <template v-if="detail.startsAt">Prévu à {{ hourText(detail.startsAt) }}.</template>
          Les inscriptions doivent être closes et les présents pointés.
        </p>
        <p v-if="admin.startProblem" class="cl-problem" role="status">Pas encore possible : {{ admin.startProblem }}</p>
        <ButtonRoyal size="lg" :disabled="busy || Boolean(admin.startProblem)" @click="start">Top départ</ButtonRoyal>
        <p class="eg-help">Le premier indice s’affiche alors sur la page de chaque {{ team ? 'équipe' : 'coureur' }}, les donneurs reçoivent leur station, et Discord annonce le départ.</p>
      </div>

      <template v-else>
        <div class="cl-top">
          <div class="co-counter"><span class="co-counter-label">{{ admin.state === 'RUNNING' ? 'Depuis le top départ' : 'Durée de la course' }}</span><span class="co-counter-value">{{ chrono(raceMs) }}</span></div>
          <div class="co-counter"><span class="co-counter-label">Arrivées</span><span class="co-counter-value">{{ arrived }} / {{ admin.runners.length }}</span></div>
          <div v-if="admin.state === 'RUNNING'" class="cl-top-actions">
            <button type="button" class="pf-btn" :disabled="busy" @click="messageOpen = !messageOpen">{{ team ? 'Message à toutes les équipes' : 'Message à tous les coureurs' }}</button>
            <ButtonRoyal :disabled="busy" @click="finish">Terminer la course</ButtonRoyal>
          </div>
          <p v-else class="cl-done">Course terminée{{ admin.finishedAt ? ` à ${hourText(admin.finishedAt)}` : '' }}. Les résultats se publient dans l’onglet <button type="button" class="pf-link" @click="emit('go', 'resultats')">Résultats</button>.</p>
        </div>

        <form v-if="messageOpen && admin.state === 'RUNNING'" class="cl-message" @submit.prevent="sendMessage">
          <label class="pf-label" for="cl-message">Le message (affiché sur « Ma course » et envoyé dans la cloche)</label>
          <div class="cl-message-row">
            <input id="cl-message" v-model="message" class="pf-input" maxlength="200" placeholder="Paranoia est bien dans la dimension, cherchez toutes les maps." />
            <button type="submit" class="pf-btn" :disabled="busy || !message.trim()">Envoyer</button>
          </div>
          <p v-if="admin.message" class="eg-help">Dernier message, {{ hourText(admin.message.at) }} : « {{ admin.message.text }} »</p>
        </form>

        <div class="eg-scroll">
          <table class="eg-table cl-table">
            <thead>
              <tr>
                <th scope="col">{{ team ? 'Équipe' : 'Coureur' }}</th>
                <th v-for="(s, i) in admin.steps" :key="s.id" scope="col" class="cl-th-step">{{ i + 1 }} · {{ s.characterName }}</th>
                <th scope="col" class="eg-num">Chrono</th>
                <th scope="col"><span class="pf-sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="r in admin.runners" :key="r.id" :class="{ 'is-out': r.abandonedAt }">
                <th scope="row" class="cl-who">
                  <span class="cl-who-name">{{ r.name }}</span>
                  <span v-if="team" class="cl-who-sub">{{ r.members.map((m) => m.pseudo).join(' · ') }}</span>
                  <span v-if="r.abandonedAt" class="cl-who-sub">abandon</span>
                </th>
                <td v-for="s in admin.steps" :key="s.id" class="cl-td">
                  <span class="cl-cell" :class="`is-${cellTone(r.cells[s.id], nowMs)}`">
                    {{ cellText(r.cells[s.id], admin.startedAt, nowMs) }}
                    <small v-if="cellAids(r.cells[s.id])">{{ cellAids(r.cells[s.id]) }}</small>
                  </span>
                </td>
                <td class="eg-num cl-chrono" :class="{ 'is-finished': r.finishedAt }">{{ r.finishedAt ? chrono((r.chrono ?? 0) * 1000) : r.abandonedAt ? '—' : chrono(raceMs) }}</td>
                <td class="cl-actions">
                  <div v-if="admin.state === 'RUNNING'" class="cl-actions-in">
                    <button v-if="!r.finishedAt && !r.abandonedAt" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Valider l’étape de ${r.name}`" @click="validate(r)">Valider l’étape</button>
                    <span class="cl-actions-links">
                      <button v-if="r.validated > 0" type="button" class="pf-link" :disabled="busy" :aria-label="`Annuler la dernière validation de ${r.name}`" @click="cancel(r)">Annuler</button>
                      <button v-if="!r.finishedAt && !r.abandonedAt" type="button" class="pf-link" :disabled="busy" :aria-label="`Noter l’abandon de ${r.name}`" @click="abandon(r)">Abandon</button>
                    </span>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="eg-msg" role="status">{{ done }}</p>
        <p class="eg-msg eg-msg--error" role="alert">{{ error }}</p>

        <div class="cl-bottom">
          <section class="cl-col" aria-labelledby="cl-watch">
            <h3 id="cl-watch" class="cl-kicker">À surveiller</h3>
            <p v-if="!watched.length" class="eg-help">Personne n’est bloqué : rien à signaler.</p>
            <ul v-else class="cl-watch">
              <li v-for="w in watched" :key="`${w.kind}-${w.runner.id}`" class="cl-watch-item" :class="`is-${w.kind === 'FINISH' ? 'ok' : w.tone}`">
                <strong>{{ w.title }}</strong>
                <span v-if="w.text">{{ w.text }}</span>
              </li>
            </ul>
          </section>
          <section class="cl-col" aria-labelledby="cl-feed">
            <h3 id="cl-feed" class="cl-kicker">Le fil</h3>
            <p v-if="!admin.feed.length" class="eg-help">Rien encore.</p>
            <ol v-else class="cl-feed">
              <li v-for="(f, i) in admin.feed.slice(0, 40)" :key="`${f.at}-${f.kind}-${i}`" class="cl-feed-item">
                <span class="cl-feed-time">{{ sinceStart(admin.startedAt, f.at) }}</span>
                <span class="cl-feed-text">{{ feedText(f) }}</span>
                <span class="cl-feed-note">{{ feedNote(f) }}</span>
              </li>
            </ol>
          </section>
        </div>
        <p class="eg-help">Jaune : l’aide est due ({{ WARN_MIN }} min sur l’étape). Rouge : bloqué depuis plus de {{ LATE_MIN }} min. « Valider l’étape » sert si le donneur ne peut pas le faire (déconnexion, mot de passe mal transmis).</p>
      </template>
    </template>
  </div>
</template>

<script setup>
// L'onglet « En direct » de la gestion (spec 12.2 § 5.2, maquette Q8) : avant le départ, le
// Top départ ; ensuite le chrono, le tableau coureurs × étapes (jaune après 10 min, rouge après
// 20), « Valider l'étape », « Annuler », « À surveiller », le fil, le message et « Terminer ».
// Le direct s'interroge toutes les 5 s ; les droits sont vérifiés par le serveur à chaque appel.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { useLivePoll } from '@/composables/useLivePoll';
import { useManageAction } from '@/composables/useManageAction';
import { confirmAction } from '@/composables/useConfirm';
import { adminCourse, eventsError } from '@/services/eventsApi';
import { hourText } from '@/utils/events';
import { LATE_MIN, WARN_MIN, cellAids, cellText, cellTone, chrono, elapsed, feedNote, feedText, runnersText, sinceStart, watchList } from '@/utils/eventsCourse';
import './gestion.css';
import '@/components/profil/profil.css';
import '@/components/evenements/course/course.css';

const props = defineProps({ detail: { type: Object, required: true } });
const emit = defineEmits(['go']);

const { busy, error, done, run } = useManageAction();
const loadError = ref('');
const active = ref(true);
const poll = useLivePoll(() => `/admin/events/${props.detail.id}/course`, active, {
  onError: (e) => { loadError.value = eventsError(e, 'Le direct ne répond pas. Réessaie dans un instant.'); },
});
const admin = poll.data;

const clientNow = ref(Date.now());
const ticker = setInterval(() => { clientNow.value = Date.now(); }, 1000);
onBeforeUnmount(() => clearInterval(ticker));
const nowMs = computed(() => clientNow.value + poll.offset.value);

const team = computed(() => admin.value?.participation === 'TEAM');
const raceMs = computed(() => {
  const a = admin.value;
  if (!a?.startedAt) return 0;
  return a.finishedAt ? Date.parse(a.finishedAt) - Date.parse(a.startedAt) : elapsed(a.startedAt, nowMs.value);
});
const arrived = computed(() => admin.value?.runners.filter((r) => r.finishedAt).length ?? 0);
// Une fois la course terminée, il ne reste que les arrivées.
const watched = computed(() => watchList(admin.value, nowMs.value).filter((w) => admin.value.state === 'RUNNING' || w.kind === 'FINISH'));
watch(() => admin.value?.state, (state) => { active.value = state !== 'FINISHED'; });
const messageOpen = ref(false);
const message = ref('');

/** Une action de la régie : sa réponse est la régie à jour. */
async function act(call, success) {
  const next = await run(call, success);
  if (next) poll.set(next);
  return next;
}

const currentStep = (r) => {
  const entry = Object.entries(r.cells).find(([, c]) => c.state === 'HERE');
  return entry ? admin.value.steps.find((s) => s.id === Number(entry[0])) : null;
};

async function start() {
  const ok = await confirmAction({
    title: 'Donner le top départ ?',
    body: `Le premier indice s’affiche tout de suite pour ${team.value ? 'toutes les équipes' : 'tous les présents'}. On ne peut plus changer l’ordre des étapes ensuite.`,
    confirmLabel: 'Top départ',
  });
  if (ok) act(() => adminCourse.start(props.detail.id), 'C’est parti !');
}

async function validate(r) {
  const step = currentStep(r);
  const ok = await confirmAction({
    title: `Valider ${step ? `« ${step.characterName} »` : 'l’étape'} pour ${r.name} ?`,
    body: 'À faire si le donneur ne peut pas valider lui-même. L’indice suivant s’affiche tout de suite.',
    confirmLabel: 'Valider l’étape',
  });
  if (ok) act(() => adminCourse.validate(props.detail.id, r.id), `Étape validée pour ${r.name}.`);
}

async function cancel(r) {
  const ok = await confirmAction({
    title: `Annuler la dernière validation de ${r.name} ?`,
    body: 'Le coureur revient sur cette étape, avec son indice ; son chrono d’arrivée s’efface s’il était arrivé.',
    confirmLabel: 'Annuler la validation',
    danger: true,
  });
  if (ok) act(() => adminCourse.cancel(props.detail.id, r.id), `Validation annulée pour ${r.name}.`);
}

async function abandon(r) {
  const ok = await confirmAction({
    title: `Noter l’abandon de ${r.name} ?`,
    body: 'Ses étapes passées comptent pour le classement. Il ne pourra plus valider d’étape.',
    confirmLabel: 'Noter l’abandon',
    danger: true,
  });
  if (ok) act(() => adminCourse.abandon(props.detail.id, r.id), `Abandon noté pour ${r.name}.`);
}

async function sendMessage() {
  const next = await act(() => adminCourse.message(props.detail.id, message.value.trim()), 'Message envoyé.');
  if (next) {
    message.value = '';
    messageOpen.value = false;
  }
}

async function finish() {
  const still = admin.value.runners.filter((r) => !r.finishedAt && !r.abandonedAt).length;
  const ok = await confirmAction({
    title: 'Terminer la course ?',
    body: still ? `${runnersText(still, team.value)} ${still > 1 ? 'courent' : 'court'} encore : leurs étapes passées comptent pour le classement.` : 'Tout le monde est arrivé. Les résultats se préparent ensuite dans l’onglet Résultats.',
    confirmLabel: 'Terminer la course',
    danger: Boolean(still),
  });
  if (ok) act(() => adminCourse.finish(props.detail.id), 'Course terminée.');
}
</script>

<style scoped>
.cl-start { display: flex; flex-direction: column; align-items: center; gap: 14px; padding: 28px 20px; border: 1px dashed var(--er-line); text-align: center; }
.cl-start .eg-intro { align-self: stretch; text-align: left; }
.cl-problem { margin: 0; padding: 10px 14px; border: 1px solid var(--warning); background: color-mix(in srgb, var(--warning) 10%, transparent); color: var(--er-text); font-size: 14px; }
.cl-top { display: flex; flex-wrap: wrap; align-items: stretch; gap: 12px; }
.cl-top .co-counter { min-width: 180px; }
.cl-top-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-left: auto; }
.cl-done { flex: 1 1 260px; align-self: center; margin: 0; font-size: 14px; color: var(--er-text-soft); }
.cl-message { display: flex; flex-direction: column; gap: 6px; padding: 12px; border: 1px solid var(--er-line); }
.cl-message-row { display: flex; gap: 8px; }
.cl-message-row .pf-input { flex: 1; min-width: 0; }
.cl-table { min-width: 760px; }
.cl-th-step { font-size: 10px !important; text-align: center !important; }
.cl-who { min-width: 140px; text-align: left; }
.cl-who > span { display: block; }
.cl-who-name { font-family: var(--er-font-display); font-size: 15px; font-weight: 600; color: var(--er-text); }
.cl-who-sub { font-size: 12px; font-weight: 400; color: var(--er-muted); }
tr.is-out .cl-who-name { color: var(--er-text-soft); }
.cl-td { padding: 4px !important; }
.cl-cell { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 40px; min-width: 64px; padding: 2px 4px; border: 1px solid var(--er-line); font-size: 13px; color: var(--er-text); font-variant-numeric: tabular-nums; text-align: center; }
.cl-cell small { font-size: 10px; color: var(--er-muted); }
.cl-cell.is-empty { border-style: dashed; border-color: var(--er-line-soft); color: var(--er-faint); }
.cl-cell.is-passed { background: color-mix(in srgb, var(--success) 12%, transparent); border-color: color-mix(in srgb, var(--success) 45%, transparent); }
.cl-cell.is-here { border-color: var(--er-gold); color: var(--er-gold-pale); }
.cl-cell.is-warn { border-color: var(--warning); background: color-mix(in srgb, var(--warning) 16%, transparent); color: var(--er-text); }
.cl-cell.is-late { border-color: var(--error); background: color-mix(in srgb, var(--error) 18%, transparent); color: var(--er-text); }
.cl-chrono { font-family: var(--er-font-display); font-size: 16px; font-weight: 700; color: var(--er-gold-pale); }
.cl-chrono.is-finished { color: var(--success); }
.cl-actions { white-space: nowrap; }
.cl-actions-in { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; }
.cl-actions-links { display: flex; gap: 10px; font-size: 13px; }
.cl-bottom { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; }
.cl-col { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.cl-kicker { margin: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 500; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.cl-watch { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.cl-watch-item { display: flex; flex-direction: column; gap: 4px; padding: 10px 14px; border-left: 3px solid var(--er-gold); background: color-mix(in srgb, var(--er-bg) 50%, transparent); font-size: 14px; color: var(--er-text-soft); }
.cl-watch-item strong { color: var(--er-gold-pale); }
.cl-watch-item.is-late { border-left-color: var(--error); }
.cl-watch-item.is-late strong { color: var(--er-text); }
.cl-watch-item.is-warn { border-left-color: var(--warning); }
.cl-watch-item.is-ok { border-left-color: var(--success); }
.cl-watch-item.is-ok strong { color: var(--success); }
.cl-feed { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.cl-feed-item { display: grid; grid-template-columns: 64px minmax(0, 1fr) auto; align-items: baseline; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); font-size: 14px; }
.cl-feed-time { font-family: var(--er-font-display); font-size: 16px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.cl-feed-text { color: var(--er-text); }
.cl-feed-note { font-size: 12px; color: var(--er-muted); text-align: right; }
@media (max-width: 900px) {
  .cl-bottom { grid-template-columns: minmax(0, 1fr); }
  .cl-top-actions { margin-left: 0; }
}
</style>
