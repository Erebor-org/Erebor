<template>
  <section class="mg" aria-labelledby="mg-title">
    <h3 id="mg-title" class="mg-title">Réservé aux recruteurs et à la table ronde</h3>

    <!-- Recrutement -->
    <div class="mg-row">
      <div class="mg-label">Recrutement</div>
      <form v-if="editing === 'rec'" class="mg-form" @submit.prevent="saveRecruitment">
        <label class="mg-field">
          <span>Date d’arrivée</span>
          <ErDateField v-model="rec.date" mode="date" tone="parchment" trigger-class="mg-input" :max="today" min="2000-01-01" required aria-label="Date d’arrivée" />
        </label>
        <label class="mg-field">
          <span>Recruteur</span>
          <ErSelect v-model="rec.recruiterId" tone="parchment" trigger-class="mg-input" aria-label="Recruteur" :options="recruiterOptions.map((r) => ({ value: r.id, label: r.pseudo }))" required />
        </label>
        <p v-if="recError" class="mg-error" role="alert">{{ recError }}</p>
        <div class="mg-actions">
          <button type="submit" class="mg-btn mg-btn--ink" :disabled="!!recError || busy">Enregistrer</button>
          <button type="button" class="mg-btn" @click="editing = ''">Annuler</button>
        </div>
      </form>
      <div v-else class="mg-value">
        <span>{{ recruitmentText }}</span>
        <button type="button" class="mg-link" @click="startRecruitment">Corriger le recrutement</button>
      </div>
    </div>

    <!-- Note de gestion -->
    <div class="mg-row">
      <div class="mg-label">Note de gestion</div>
      <form v-if="editing === 'note'" class="mg-form" @submit.prevent="saveNote">
        <label class="sr-only" for="mg-note">Note de gestion de {{ member.pseudo }}</label>
        <textarea id="mg-note" ref="noteInput" v-model="note" rows="4" class="mg-input mg-textarea" />
        <div class="mg-actions">
          <button type="submit" class="mg-btn mg-btn--ink" :disabled="busy">Enregistrer</button>
          <button type="button" class="mg-btn" @click="editing = ''">Annuler</button>
        </div>
      </form>
      <div v-else class="mg-value">
        <span :class="{ 'mg-muted': !member.notes }" class="mg-note">{{ member.notes || 'Aucune note.' }}</span>
        <button type="button" class="mg-link" @click="startNote">Modifier</button>
      </div>
    </div>

    <!-- Avertissements (table ronde) -->
    <div v-if="registre.canViewWarnings.value" class="mg-row">
      <div class="mg-label">Avertissements</div>
      <div class="mg-block">
        <div class="mg-value">
          <span :class="{ 'mg-alert': member.warnings }">{{ warningText }}</span>
          <button type="button" class="mg-link" :aria-expanded="warnOpen ? 'true' : 'false'" @click="toggleWarnings">
            {{ warnOpen ? 'Masquer' : 'Voir le détail' }}
          </button>
          <RouterLink :to="`/avertissements/${member.id}/${encodeURIComponent(member.pseudo)}`" class="mg-link">Tout voir</RouterLink>
          <button v-if="!member.isArchived && !warnAdd" type="button" class="mg-link" @click="startWarning">+ Avertir</button>
        </div>
        <template v-if="warnOpen">
          <p v-if="warnState === 'loading'" class="mg-muted" role="status">Lecture des avertissements…</p>
          <p v-else-if="warnState === 'error'" class="mg-error" role="alert">Les avertissements n’ont pas pu être lus.</p>
          <ul v-else-if="warnList.length" class="mg-warns">
            <li v-for="w in warnList" :key="w.id">
              <time :datetime="w.createdAt">{{ day(w.createdAt) }}</time>
              <span>{{ w.description }}</span>
              <span v-if="w.authorCharacter" class="mg-muted">· {{ w.authorCharacter.pseudo }}</span>
            </li>
          </ul>
          <p v-else class="mg-muted">Aucun avertissement.</p>
        </template>
        <form v-if="warnAdd" class="mg-form" @submit.prevent="saveWarning">
          <label class="mg-field">
            <span>Motif</span>
            <textarea ref="warnInput" v-model="warnText" rows="3" maxlength="1000" class="mg-input mg-textarea" />
          </label>
          <div class="mg-chips" role="group" aria-label="Motifs suggérés">
            <button v-for="s in SUGGESTED" :key="s" type="button" class="mg-chip" @click="warnText = s">{{ s }}</button>
          </div>
          <label class="mg-field">
            <span>Au nom de</span>
            <ErSelect v-model="warnAuthor" tone="parchment" trigger-class="mg-input" aria-label="Au nom de" :disabled="!leads.length" :options="leads.map((l) => ({ value: l.id, label: l.pseudo, hint: l.rank?.name }))" />
          </label>
          <p v-if="leadsError" class="mg-error" role="alert">{{ leadsError }}</p>
          <div class="mg-actions">
            <button type="submit" class="mg-btn mg-btn--red" :disabled="warnText.trim().length < 5 || !warnAuthor || busy">Enregistrer l’avertissement</button>
            <button type="button" class="mg-btn" @click="warnAdd = false">Annuler</button>
            <span v-if="warnText.trim().length < 5" class="mg-muted">Au moins 5 caractères.</span>
          </div>
        </form>
      </div>
    </div>

    <!-- Veille -->
    <div v-if="registre.canSeeGhosts.value && !member.isArchived" class="mg-row">
      <div class="mg-label">Veille</div>
      <div class="mg-block">
        <div class="mg-value">
          <span>{{ ghostText }}</span>
          <template v-if="!ghostOpen">
            <button v-if="nominee?.hasVoted" type="button" class="mg-link" :disabled="busy" @click="unvote">Retirer mon signalement</button>
            <button v-else-if="!tooRecent && !isMe" type="button" class="mg-link" @click="startGhost">Le mettre sous veille</button>
          </template>
        </div>
        <p v-if="tooRecent" class="mg-muted">Arrivé il y a moins d’un mois : il est déjà suivi dans les recrues à surveiller.</p>
        <form v-if="ghostOpen" class="mg-form" @submit.prevent="sendGhost">
          <label class="mg-field">
            <span>Pourquoi ?</span>
            <textarea ref="ghostInput" v-model="ghostReason" rows="3" maxlength="1000" class="mg-input mg-textarea" />
          </label>
          <div class="mg-actions">
            <button type="submit" class="mg-btn mg-btn--ink" :disabled="ghostLeft > 0 || busy">Envoyer</button>
            <button type="button" class="mg-btn" @click="ghostOpen = false">Annuler</button>
            <span v-if="ghostLeft > 0" class="mg-muted" aria-live="polite">Encore {{ ghostLeft }} caractère(s).</span>
          </div>
        </form>
      </div>
    </div>

    <!-- Départ et retour -->
    <div class="mg-end">
      <button v-if="member.isArchived" type="button" class="mg-btn mg-btn--ink" :disabled="busy" @click="$emit('confirm', { kind: 'return' })">Réintégrer {{ member.pseudo }}</button>
      <button v-else type="button" class="mg-btn mg-btn--red" @click="$emit('confirm', { kind: 'leave' })">Archiver le membre</button>
    </div>
  </section>
</template>

<script setup>
import ErDateField from '@/components/forms/ErDateField.vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import { WARNING_REASONS } from '@/utils/registreTools';
import { computed, inject, nextTick, reactive, ref, watch } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';
import { fetchCharacterWarnings, fetchLeadCharacters, apiError } from '@/services/registreApi';
import { parseLocalDate } from '@/utils/dashboardFormat';

// Bloc de gestion de la fiche (ROLE_ADMIN ; avertissements : ROLE_SUPER_ADMIN). Chaque geste
// passe par useRegistreActions (API, toast, rechargement ciblé) ; le serveur reste juge.
const props = defineProps({
  member: { type: Object, required: true },
});
const emit = defineEmits(['confirm', 'changed']);

const SUGGESTED = WARNING_REASONS;
const GHOST_MIN = 10;
const WATCH_DAYS = 30; // RecruitmentQueries::WATCH_DAYS : une recrue du dernier mois ne se signale pas

const registre = inject(REGISTRE_KEY);
const auth = useAuthStore();
const busy = ref(false);
const editing = ref('');

const pad = (n) => String(n).padStart(2, '0');
const isoDay = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const today = isoDay(new Date());
const fmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });
const day = (value) => {
  const d = value ? new Date(String(value).replace(' ', 'T')) : null;
  return d && !Number.isNaN(d.getTime()) ? fmt.format(d) : '';
};

async function act(call) {
  busy.value = true;
  try {
    const ok = await call();
    if (ok) emit('changed');
    return ok;
  } finally {
    busy.value = false;
  }
}

// ── recrutement ─────────────────────────────────────────────────────────
const rec = reactive({ date: '', recruiterId: null });
const recruiterOptions = computed(() => {
  const list = registre.active.value.filter((m) => m.id !== props.member.id);
  const current = props.member.recruiter;
  // un recruteur archivé reste proposé s'il est déjà celui du membre (correction de date)
  if (current && !list.some((m) => m.id === current.id)) list.push({ id: current.id, pseudo: `${current.pseudo} (archivé)` });
  return list.slice().sort((a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' }));
});
const recruitmentText = computed(() => {
  const d = parseLocalDate(props.member.createdAt);
  const when = d ? `arrivé le ${fmt.format(d)}` : 'date inconnue';
  return `${when}, recruté par ${props.member.recruiter?.pseudo || 'personne'}`;
});
const recError = computed(() => {
  if (!rec.date) return 'La date d’arrivée est obligatoire.';
  if (rec.date > today) return 'La date ne peut pas être dans le futur.';
  if (rec.date < '2000-01-01') return 'La date est trop ancienne.';
  if (!rec.recruiterId) return 'Le recruteur est obligatoire.';
  return '';
});
function startRecruitment() {
  rec.date = props.member.createdAt || today;
  rec.recruiterId = props.member.recruiter?.id ?? null;
  editing.value = 'rec';
}
async function saveRecruitment() {
  if (recError.value) return;
  const body = {};
  if (rec.date !== props.member.createdAt) body.recruitedAt = rec.date;
  if (rec.recruiterId !== props.member.recruiter?.id) body.recruiterId = rec.recruiterId;
  if (!Object.keys(body).length) { editing.value = ''; return; }
  if (await act(() => registre.correctRecruitment(props.member, body))) editing.value = '';
}

// ── note ────────────────────────────────────────────────────────────────
const note = ref('');
const noteInput = ref(null);
async function startNote() {
  note.value = props.member.notes || '';
  editing.value = 'note';
  await nextTick();
  noteInput.value?.focus();
}
async function saveNote() {
  if (await act(() => registre.saveNotes(props.member, note.value.trim()))) editing.value = '';
}

// ── avertissements ──────────────────────────────────────────────────────
const warnOpen = ref(false);
const warnState = ref('idle');
const warnList = ref([]);
const warnAdd = ref(false);
const warnText = ref('');
const warnAuthor = ref(null);
const warnInput = ref(null);
const leads = ref([]);
const leadsError = ref('');
const warningText = computed(() => {
  const n = props.member.warnings || 0;
  return n ? `${n} avertissement${n > 1 ? 's' : ''}` : 'Aucun avertissement';
});
async function loadWarnings() {
  warnState.value = 'loading';
  try {
    warnList.value = await fetchCharacterWarnings(props.member.id);
    warnState.value = 'ready';
  } catch {
    warnState.value = 'error';
  }
}
function toggleWarnings() {
  warnOpen.value = !warnOpen.value;
  if (warnOpen.value) loadWarnings();
}
async function startWarning() {
  warnAdd.value = true;
  warnText.value = '';
  leadsError.value = '';
  await nextTick();
  warnInput.value?.focus();
  if (!leads.value.length) {
    try {
      leads.value = await fetchLeadCharacters();
    } catch (e) {
      leadsError.value = apiError(e, 'La liste des auteurs possibles n’a pas pu être lue.');
    }
  }
  // par défaut : son propre personnage, s'il porte un rang lead (exigé par le serveur)
  const mine = leads.value.find((l) => l.id === auth.user?.characterId);
  warnAuthor.value = (mine || leads.value[0])?.id ?? null;
}
async function saveWarning() {
  const text = warnText.value.trim();
  if (text.length < 5 || !warnAuthor.value) return;
  if (await act(() => registre.addWarning(props.member, warnAuthor.value, text))) {
    warnAdd.value = false;
    if (warnOpen.value) loadWarnings();
  }
}

// ── fantôme ─────────────────────────────────────────────────────────────
const ghostOpen = ref(false);
const ghostReason = ref('');
const ghostInput = ref(null);
const nominee = computed(() => registre.ghostRound.value?.nominees?.find((n) => n.id === props.member.id) || null);
const isMe = computed(() => auth.user?.characterId === props.member.id);
const tooRecent = computed(() => props.member.days !== null && props.member.days < WATCH_DAYS);
const ghostLeft = computed(() => Math.max(0, GHOST_MIN - ghostReason.value.trim().length));
const ghostText = computed(() => {
  const n = nominee.value?.voteCount || 0;
  const round = n ? `Signalé ${n} fois cette manche${nominee.value.hasVoted ? ', dont par toi' : ''}.` : 'Pas signalé cette manche.';
  const recent = props.member.ghosts ? ` ${props.member.ghosts} signalement(s) récent(s).` : '';
  return round + recent;
});
async function startGhost() {
  ghostReason.value = '';
  ghostOpen.value = true;
  await nextTick();
  ghostInput.value?.focus();
}
async function sendGhost() {
  if (ghostLeft.value > 0) return;
  if (await act(() => registre.ghostVote(props.member, ghostReason.value.trim()))) ghostOpen.value = false;
}
const unvote = () => act(() => registre.ghostUnvote(props.member));

watch(() => props.member.id, () => {
  editing.value = '';
  warnOpen.value = false;
  warnAdd.value = false;
  ghostOpen.value = false;
  warnList.value = [];
});
</script>

<style scoped>
.mg {
  padding: 16px 18px 14px;
  border: 1px solid var(--er-parchment-line);
  background: color-mix(in srgb, var(--er-parchment-stain) 18%, transparent);
  display: flex;
  flex-direction: column;
  gap: 12px;
}
.mg-title { margin: 0; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-red); }
.mg-row { display: grid; grid-template-columns: 150px 1fr; gap: 12px; align-items: start; }
.mg-label { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: var(--er-ink-muted); padding-top: 3px; }
.mg-value { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px 14px; font-size: 16px; }
.mg-block { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.mg-note { white-space: pre-line; }
.mg-muted { color: var(--er-ink-muted); font-style: italic; }
.mg-alert { color: var(--er-ink-red); }
.mg-link { padding: 0; border: 0; background: none; color: var(--er-ink-red); font: inherit; font-size: 15px; text-decoration: underline; cursor: pointer; }
.mg-link:disabled { opacity: .5; cursor: default; }
.mg-form { display: flex; flex-direction: column; gap: 8px; }
.mg-field { display: flex; flex-direction: column; gap: 3px; font-size: 14px; color: var(--er-ink-soft); }
:deep(.mg-input) {
  padding: 6px 9px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font: inherit;
  font-size: 16px;
}
.mg-textarea { resize: vertical; min-height: 70px; }
.mg-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.mg-btn {
  padding: 6px 12px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.mg-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.mg-btn--red { background: var(--er-ink-red); border-color: var(--er-ink-red); color: var(--er-parchment); }
.mg-btn:disabled { opacity: .45; cursor: default; }
.mg-error { margin: 0; font-size: 14px; color: var(--er-ink-red); }
.mg-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.mg-chip {
  padding: 3px 10px;
  border: 1px solid var(--er-parchment-line);
  border-radius: 999px;
  background: transparent;
  color: var(--er-ink-soft);
  font: inherit;
  font-size: 13px;
  cursor: pointer;
}
.mg-warns { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; font-size: 15px; }
.mg-warns li { display: flex; flex-wrap: wrap; gap: 4px 10px; }
.mg-warns time { color: var(--er-ink-muted); min-width: 120px; }
.mg-end { display: flex; justify-content: flex-end; padding-top: 4px; border-top: 1px dashed var(--er-parchment-line); }
.mg-link:focus-visible, .mg-btn:focus-visible, :deep(.mg-input:focus-visible), .mg-chip:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
@media (max-width: 560px) {
  .mg-row { grid-template-columns: 1fr; gap: 4px; }
}
</style>
