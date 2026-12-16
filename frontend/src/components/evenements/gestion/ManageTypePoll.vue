<template>
  <FramePanel as="section" variant="pierre" still class="mt" aria-labelledby="mt-title">
    <h2 id="mt-title" class="mt-title">Le prochain type</h2>

    <!-- Le vote en cours (ou le dernier) : les résultats, et le clore. -->
    <template v-if="poll">
      <p class="mt-question">{{ poll.question }}</p>
      <p class="eg-help mt-sub">{{ poll.total }} vote{{ poll.total > 1 ? 's' : '' }} · {{ poll.open ? `jusqu’au ${atText(poll.closesAt, now)}` : 'vote clos' }}</p>
      <ul class="mt-options">
        <li v-for="o in poll.options" :key="o.id" class="mt-option">
          <span class="mt-bar" :style="{ width: `${share(o.votes)}%` }" aria-hidden="true" />
          <span class="mt-label">{{ o.label }}</span>
          <span class="mt-votes">{{ o.votes }}</span>
        </li>
      </ul>
      <form v-if="poll.open && editing" class="mt-form" @submit.prevent="saveEnd">
        <label for="mt-end" class="pf-label">Fin du vote</label>
        <ErDateField id="mt-end" v-model="end" required />
        <div class="mt-buttons">
          <button type="submit" class="pf-btn pf-btn--sm" :disabled="busy || !end">Enregistrer</button>
          <button type="button" class="pf-btn pf-btn--sm" @click="editing = false">Annuler</button>
        </div>
      </form>
      <div v-else-if="poll.open" class="mt-buttons">
        <button type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="startEdit">Changer la fin</button>
        <button type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="closePoll">Clore le vote</button>
      </div>
    </template>
    <p v-else class="eg-help mt-sub">Aucun vote lancé pour l’instant.</p>

    <!-- Lancer un vote : seulement quand aucun n'est ouvert. -->
    <template v-if="!poll?.open">
      <button v-if="!creating" type="button" class="pf-btn pf-btn--sm mt-start" @click="startCreate">Lancer un vote</button>
      <form v-else class="mt-form" @submit.prevent="create">
        <label for="mt-q" class="pf-label">Question</label>
        <input id="mt-q" v-model="draft.question" class="pf-input" maxlength="120" required />
        <fieldset class="mt-set">
          <legend class="pf-label">Propositions (2 à 6)</legend>
          <div v-for="(o, i) in draft.options" :key="i" class="mt-row">
            <input v-model="draft.options[i]" class="pf-input" maxlength="60" :aria-label="`Proposition ${i + 1}`" />
            <button v-if="draft.options.length > 2" type="button" class="pf-btn pf-btn--sm" :aria-label="`Retirer la proposition ${i + 1}`" @click="draft.options.splice(i, 1)">×</button>
          </div>
          <div class="mt-quick">
            <button v-for="t in quickTypes" :key="t" type="button" class="pf-link" :disabled="draft.options.length >= 6" @click="addOption(t)">+ {{ t }}</button>
            <button type="button" class="pf-link" :disabled="draft.options.length >= 6" @click="draft.options.push('')">+ Autre</button>
          </div>
        </fieldset>
        <label for="mt-closes" class="pf-label">Fin du vote</label>
        <ErDateField id="mt-closes" v-model="draft.closesAt" required />
        <div class="mt-buttons">
          <button type="submit" class="pf-btn pf-btn--sm" :disabled="busy">Ouvrir le vote</button>
          <button type="button" class="pf-btn pf-btn--sm" @click="creating = false">Annuler</button>
        </div>
      </form>
    </template>

    <!-- Les idées des membres (« Proposer une idée » sur la page des événements). -->
    <div class="mt-ideas">
      <button type="button" class="mt-ideas-toggle" :aria-expanded="String(ideasOpen)" aria-controls="mt-ideas-list" @click="toggleIdeas">
        Idées des membres
        <span v-if="unseen" class="eg-badge eg-badge--red">{{ unseen }} nouvelle{{ unseen > 1 ? 's' : '' }}</span>
        <span aria-hidden="true">{{ ideasOpen ? '▴' : '▾' }}</span>
      </button>
      <div v-if="ideasOpen" id="mt-ideas-list">
        <p v-if="ideas === null" class="eg-help">Chargement…</p>
        <p v-else-if="!ideas.length" class="eg-help">Aucune idée envoyée pour l’instant.</p>
        <template v-else>
          <ul class="mt-idea-list">
            <li v-for="idea in ideas" :key="idea.id" :class="{ 'is-new': !idea.seen }">
              <p class="mt-idea-text">{{ idea.text }}</p>
              <p class="eg-help mt-sub"><template v-if="idea.author">{{ idea.author.pseudo }} · </template>{{ shortDay(idea.createdAt) }}<template v-if="!idea.seen"> · nouvelle</template></p>
            </li>
          </ul>
          <button v-if="unseen" type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="markSeen">Tout marquer comme lu</button>
        </template>
      </div>
    </div>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </FramePanel>
</template>

<script setup>
// Le vote du prochain type et les idées des membres (spec 12, § 9.6 et § 9.7) : lancer un vote
// (2 à 6 propositions et une fin), changer sa fin, le clore ; lire les idées et les marquer lues.
import { confirmAction } from '@/composables/useConfirm';
import { computed, reactive, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ErDateField from '@/components/forms/ErDateField.vue';
import { useManageAction } from '@/composables/useManageAction';
import { useNow } from '@/composables/useNow';
import { adminEvents } from '@/services/eventsApi';
import { EVENT_TYPES, atText, shortDay } from '@/utils/events';
import { addMinutes, parisInput } from '@/utils/eventsManage';
import './gestion.css';

const props = defineProps({
  poll: { type: Object, default: null },
  ideasUnseen: { type: Number, default: 0 },
});
const emit = defineEmits(['changed']);

const now = useNow();
const { busy, error, done, run } = useManageAction();
const editing = ref(false);
const end = ref('');
const creating = ref(false);
const draft = reactive({ question: '', options: ['', ''], closesAt: '' });
const ideasOpen = ref(false);
const ideas = ref(null);
const seenLocally = ref(false);

const unseen = computed(() => (seenLocally.value ? 0 : props.ideasUnseen));
const quickTypes = computed(() => Object.entries(EVENT_TYPES)
  .filter(([key]) => key !== 'AUTRE')
  .map(([, t]) => t.label)
  .filter((label) => !draft.options.some((o) => o.trim().toLowerCase() === label.toLowerCase())));
const share = (votes) => (props.poll?.total ? Math.round((votes / props.poll.total) * 100) : 0);

function startEdit() {
  end.value = parisInput(props.poll.closesAt);
  editing.value = true;
}
async function saveEnd() {
  if (await run(() => adminEvents.updateTypePoll(props.poll.id, { closesAt: end.value }), 'Fin du vote changée.')) {
    editing.value = false;
    emit('changed');
  }
}
async function closePoll() {
  if (!(await confirmAction({ title: 'Clore le vote maintenant ?', confirmLabel: 'Clore le vote' }))) return;
  if (await run(() => adminEvents.updateTypePoll(props.poll.id, { close: true }), 'Vote clos.')) emit('changed');
}

function startCreate() {
  // Par défaut, une semaine de vote, jusqu'à 21 h.
  Object.assign(draft, { question: 'Quel événement le mois prochain ?', options: ['', ''], closesAt: addMinutes(`${parisInput(new Date().toISOString()).slice(0, 10)}T21:00`, 7 * 24 * 60) });
  creating.value = true;
}
function addOption(label) {
  const empty = draft.options.findIndex((o) => !o.trim());
  if (empty >= 0) draft.options[empty] = label;
  else draft.options.push(label);
}
async function create() {
  const body = { question: draft.question.trim(), closesAt: draft.closesAt, options: draft.options.map((o) => o.trim()).filter(Boolean) };
  if (await run(() => adminEvents.createTypePoll(body), 'Vote ouvert : il apparaît sur la page des événements.')) {
    creating.value = false;
    emit('changed');
  }
}

async function toggleIdeas() {
  ideasOpen.value = !ideasOpen.value;
  if (ideasOpen.value && ideas.value === null) {
    const r = await run(() => adminEvents.ideas());
    ideas.value = r ? r.items : [];
  }
}
async function markSeen() {
  if (await run(() => adminEvents.ideasSeen())) {
    ideas.value = ideas.value.map((i) => ({ ...i, seen: true }));
    seenLocally.value = true;
    emit('changed');
  }
}
</script>

<style scoped>
.mt { display: flex; flex-direction: column; gap: 10px; padding: 20px; }
.mt-title { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-gold-pale); }
.mt-question { margin: 0; font-weight: 700; }
.mt-sub { margin: 0; }
.mt-options { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; }
.mt-option { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 10px; overflow: hidden; border: 1px solid var(--er-line); font-size: 14px; }
.mt-bar { position: absolute; inset: 0 auto 0 0; background: color-mix(in srgb, var(--er-gold) 16%, transparent); }
.mt-label, .mt-votes { position: relative; }
.mt-votes { font-weight: 700; font-variant-numeric: tabular-nums; color: var(--er-gold-light); }
.mt-form { display: flex; flex-direction: column; gap: 8px; padding-top: 6px; }
.mt-form .pf-label { margin-bottom: 0; }
.mt-set { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; border: 0; min-width: 0; }
.mt-row { display: flex; gap: 6px; }
.mt-quick { display: flex; flex-wrap: wrap; gap: 4px 12px; font-size: 13px; }
.mt-quick .pf-link:disabled { opacity: .4; cursor: not-allowed; }
.mt-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
.mt-start { align-self: flex-start; }
.mt-ideas { display: flex; flex-direction: column; gap: 8px; padding-top: 10px; border-top: 1px solid var(--er-line); }
.mt-ideas-toggle { display: flex; align-items: center; gap: 8px; min-height: 40px; padding: 0; font: inherit; font-weight: 700; color: var(--er-text); background: none; border: 0; cursor: pointer; text-align: left; }
.mt-ideas-toggle > span:last-child { margin-left: auto; color: var(--er-gold-light); }
.mt-ideas-toggle:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.mt-idea-list { display: flex; flex-direction: column; gap: 8px; max-height: 320px; margin: 0 0 8px; padding: 0; overflow-y: auto; list-style: none; }
.mt-idea-list li { padding: 8px 10px; border: 1px solid var(--er-line-soft); }
.mt-idea-list li.is-new { border-color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
.mt-idea-text { margin: 0 0 4px; font-size: 14px; line-height: 1.45; white-space: pre-line; overflow-wrap: anywhere; }
</style>
