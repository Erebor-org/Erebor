<template>
  <div class="en-page">
    <header class="en-hero">
      <Kicker size="lg">Entraide</Kicker>
      <h1 class="en-h1 er-carved">Mes demandes</h1>
    </header>

    <EntraideTabs />

    <div class="em-layout">
      <FramePanel as="section" variant="pierre" still class="em-main" aria-label="Mes demandes et mes inscriptions">
        <div class="em-tabs" role="tablist" aria-label="Listes">
          <button
            v-for="t in TABS"
            :id="`em-tab-${t.key}`"
            :key="t.key"
            type="button"
            role="tab"
            class="em-tab"
            :aria-selected="tab === t.key ? 'true' : 'false'"
            :aria-controls="`em-panel-${t.key}`"
            :tabindex="tab === t.key ? 0 : -1"
            @click="setTab(t.key)"
            @keydown.right.prevent="moveTab(1)"
            @keydown.left.prevent="moveTab(-1)"
          >
            {{ t.label }} <span v-if="lists">({{ lists[t.list].length }})</span>
          </button>
        </div>

        <div :id="`em-panel-${tab}`" role="tabpanel" :aria-labelledby="`em-tab-${tab}`" class="em-panel">
          <p class="en-note em-hint">{{ current.hint }}</p>
          <p v-if="error" class="en-state" role="alert">{{ error }} <button type="button" class="pf-link" @click="load">Réessayer</button></p>
          <p v-else-if="!lists" class="en-state" role="status">Lecture de tes demandes…</p>
          <div v-else-if="!items.length" class="en-state em-empty">
            <p class="en-text">{{ current.empty }}</p>
            <ButtonRoyal v-if="tab === 'mine'" to="/entraide/poster" size="sm">Poster une demande</ButtonRoyal>
            <RouterLink v-else-if="tab !== 'done'" to="/entraide" class="pf-btn">Voir le tableau</RouterLink>
          </div>

          <ul v-else class="em-list">
            <li v-for="r in items" :key="r.id" class="em-row">
              <span class="em-visual" :class="{ 'is-icon': !r.image }">
                <img v-if="r.image" :src="r.image" alt="" loading="lazy" />
                <TypeIcon v-else :icon="typeOf(r.type)?.icon || 'other'" :size="22" />
              </span>
              <div class="em-text">
                <p class="em-chips">
                  <span class="em-kicker">{{ r.typeLabel }}</span>
                  <template v-if="tab === 'mine'">
                    <span class="en-chip en-chip--sm" :class="{ 'en-chip--open': r.status === 'OUVERTE' }">{{ r.statusLabel }}</span>
                    <span v-if="r.pendingCount" class="em-alert">{{ r.pendingCount }} à valider</span>
                  </template>
                  <span v-else-if="tab === 'joined'" class="en-chip en-chip--sm" :class="{ 'en-chip--open': r.myStatus === 'ACCEPTE' }">{{ r.myStatus === 'ACCEPTE' ? 'Acceptée' : 'En attente' }}</span>
                  <span v-else-if="tab === 'invitations'" class="en-chip en-chip--sm em-invited">Invitation{{ r.invitedBy ? ` de ${r.invitedBy.pseudo}` : '' }}</span>
                  <span v-else class="en-chip en-chip--sm">{{ r.statusLabel }}</span>
                </p>
                <h3 class="em-title"><RouterLink :to="`/entraide/demandes/${r.id}`" class="em-link">{{ r.title }}</RouterLink></h3>
                <p class="en-muted em-meta">{{ meta(r) }}</p>
                <CloseConfirm v-if="confirmClose === r.id" class="em-confirm" :busy="busy === `close:${r.id}`" @confirm="close(r)" @cancel="confirmClose = null" />
                <p v-if="rowError[r.id]" class="pf-callout pf-callout--error em-error" role="alert">
                  {{ rowError[r.id] }} <RouterLink :to="`/entraide/demandes/${r.id}`" class="pf-link">Ouvrir la demande</RouterLink>
                </p>
              </div>
              <div class="em-actions">
                <template v-if="tab === 'mine'">
                  <RouterLink :to="`/entraide/demandes/${r.id}`" class="pf-btn">Gérer</RouterLink>
                  <button v-if="confirmClose !== r.id" type="button" class="pf-btn" :disabled="busy !== null" @click="confirmClose = r.id">Clore</button>
                </template>
                <button v-else-if="tab === 'joined'" type="button" class="pf-btn" :disabled="busy !== null" @click="leave(r)">
                  {{ busy === `leave:${r.id}` ? '…' : r.myStatus === 'ACCEPTE' ? 'Me désister' : 'Retirer' }}
                </button>
                <template v-else-if="tab === 'invitations'">
                  <button type="button" class="pf-btn em-accept" :disabled="busy !== null" @click="answer(r, true)">{{ busy === `accept:${r.id}` ? '…' : 'Accepter' }}</button>
                  <button type="button" class="pf-btn" :disabled="busy !== null" @click="answer(r, false)">{{ busy === `decline:${r.id}` ? '…' : 'Décliner' }}</button>
                </template>
                <RouterLink v-else :to="`/entraide/demandes/${r.id}`" class="pf-btn">Voir</RouterLink>
              </div>
            </li>
          </ul>
        </div>
      </FramePanel>

      <aside class="em-side" aria-label="Résumé et rappel">
        <EntraideSummaryCard />
        <FramePanel as="section" variant="pierre" still class="em-card" aria-labelledby="em-dm">
          <h2 id="em-dm" class="em-side-title">Rappel en message privé Discord</h2>
          <DmReminderSetting />
        </FramePanel>
      </aside>
    </div>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EntraideTabs from '@/components/entraide/EntraideTabs.vue';
import EntraideSummaryCard from '@/components/entraide/EntraideSummaryCard.vue';
import DmReminderSetting from '@/components/entraide/DmReminderSetting.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import CloseConfirm from '@/components/entraide/CloseConfirm.vue';
import { loadEntraideSummary } from '@/components/entraide/entraideSummary';
import { helpRequests, myEntraide, entraideError } from '@/services/entraideApi';
import { MAX_ACTIVE_PER_AUTHOR, places, typeOf } from '@/utils/entraide';
import '@/components/entraide/entraide.css';

// M6 : mes demandes (à gérer, à clore), mes inscriptions (retirer, me désister), les
// invitations reçues (accepter, décliner) et les sorties terminées des 30 derniers jours.
// L'onglet vit dans l'adresse (?onglet=invitations) : une notification peut y mener.
const TABS = [
  { key: 'mine', query: null, list: 'mine', label: 'Mes demandes', hint: `Tes demandes ouvertes (${MAX_ACTIVE_PER_AUTHOR} au plus). Celles à valider sont signalées en rouge.`, empty: 'Tu n’as aucune demande ouverte.' },
  { key: 'joined', query: 'inscriptions', list: 'joined', label: 'Mes inscriptions', hint: 'Les sorties où tu t’es inscrit, en attente ou acceptées.', empty: 'Tu n’es inscrit à aucune sortie.' },
  { key: 'invitations', query: 'invitations', list: 'invitations', label: 'Invitations', hint: 'Un membre t’invite : accepte pour entrer directement dans le groupe.', empty: 'Aucune invitation pour l’instant.' },
  { key: 'done', query: 'terminees', list: 'done', label: 'Terminées', hint: 'Tes demandes closes ou terminées des 30 derniers jours.', empty: 'Rien de terminé ces 30 derniers jours.' },
];

const route = useRoute();
const router = useRouter();
const tab = ref(TABS.find((t) => t.query && t.query === route.query.onglet)?.key || 'mine');
const lists = ref(null);
const error = ref('');
const busy = ref(null);
const confirmClose = ref(null);
const rowError = ref({});

const current = computed(() => TABS.find((t) => t.key === tab.value));
const items = computed(() => (lists.value ? lists.value[current.value.list] : []));

function setTab(key) {
  tab.value = key;
  confirmClose.value = null;
}
function moveTab(step) {
  const i = TABS.findIndex((t) => t.key === tab.value);
  const next = TABS[(i + step + TABS.length) % TABS.length];
  setTab(next.key);
  document.getElementById(`em-tab-${next.key}`)?.focus();
}
watch(tab, (key) => {
  const q = TABS.find((t) => t.key === key).query;
  router.replace({ query: q ? { onglet: q } : {} });
});
watch(() => route.query.onglet, (value) => {
  const key = TABS.find((t) => t.query && t.query === value)?.key || 'mine';
  if (key !== tab.value) tab.value = key;
});

// Seule la dernière lecture lancée compte (une plus ancienne ne remet pas une ligne déjà partie).
let loadSeq = 0;
async function load() {
  const seq = ++loadSeq;
  error.value = '';
  try {
    const data = await myEntraide.requests();
    if (seq === loadSeq) lists.value = data;
  } catch (e) {
    if (seq === loadSeq) error.value = entraideError(e, 'Tes demandes n’ont pas pu être lues.');
  }
}
load();

function meta(r) {
  const parts = [];
  if (tab.value !== 'mine' && r.author) parts.push(r.author.pseudo);
  parts.push(r.when.label, `${r.slots.accepted} / ${places(r.slots.total)}`);
  if (tab.value === 'mine') parts.push(r.acceptance === 'AUTO' ? 'premiers inscrits' : 'tu valides les inscriptions');
  if (tab.value === 'joined' && r.myCharacter) parts.push(`avec ${r.myCharacter.pseudo}`);
  if (tab.value === 'invitations' && r.invitationMessage) parts.push(`« ${r.invitationMessage} »`);
  return parts.join(' · ');
}

// Après un geste réussi, la ligne quitte sa liste tout de suite (`move` : la liste d'où elle part,
// et celle où elle arrive) ; les listes et les chiffres se relisent ensuite, sans faire attendre
// le bouton (audit des lenteurs).
function moveRow(id, from, to) {
  if (!lists.value) return;
  const row = (lists.value[from] || []).find((r) => r.id === id);
  const next = { ...lists.value, [from]: (lists.value[from] || []).filter((r) => r.id !== id) };
  if (row && to) next[to] = [row, ...(next[to] || []).filter((r) => r.id !== id)];
  lists.value = next;
}

async function act(key, id, action, fallback, move = null) {
  busy.value = key;
  rowError.value = { ...rowError.value, [id]: '' };
  try {
    await action();
    if (move) moveRow(id, move[0], move[1]);
    load();
    loadEntraideSummary(true).catch(() => {});
    return true;
  } catch (e) {
    rowError.value = { ...rowError.value, [id]: entraideError(e, fallback) };
    return false;
  } finally {
    busy.value = null;
  }
}

async function close(r) {
  if (await act(`close:${r.id}`, r.id, () => helpRequests.close(r.id), 'La demande n’a pas pu être close.', ['mine', null])) confirmClose.value = null;
}
const leave = (r) => act(`leave:${r.id}`, r.id, () => helpRequests.leave(r.id), 'Le retrait n’a pas pu être enregistré.', ['joined', null]);
// Accepter avec le personnage principal (le serveur le choisit) ; un autre personnage se choisit
// sur la demande elle-même.
const answer = (r, accept) => act(
  `${accept ? 'accept' : 'decline'}:${r.id}`,
  r.id,
  () => (accept ? helpRequests.acceptInvitation(r.id, {}) : helpRequests.declineInvitation(r.id)),
  'La réponse n’a pas pu être envoyée.',
  ['invitations', null],
);
</script>

<style scoped>
.em-layout { display: grid; grid-template-columns: minmax(0, 1fr) 420px; gap: 24px; align-items: start; margin-top: 24px; }
.em-main { padding: 18px 22px 10px; min-width: 0; }
.em-tabs { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: none; border-bottom: 1px solid var(--er-line); }
.em-tabs::-webkit-scrollbar { display: none; }
.em-tab {
  min-height: 44px;
  padding: 0 14px;
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .14em;
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--er-text-soft);
  background: transparent;
  border: 1px solid var(--er-line-soft);
  border-bottom: 0;
  cursor: pointer;
}
.em-tab:hover { color: var(--er-gold-pale); }
.em-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.em-tab[aria-selected='true'] { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 14%, var(--er-panel)); border-color: var(--er-line); box-shadow: inset 0 2px 0 var(--er-gold); }
.em-panel { padding-top: 14px; }
.em-hint { margin-bottom: 6px; }
.em-empty { display: flex; flex-direction: column; align-items: center; gap: 12px; margin: 10px 0 14px; }
.em-list { margin: 0; padding: 0; list-style: none; }
.em-row {
  display: grid;
  grid-template-columns: 56px minmax(0, 1fr) auto;
  align-items: center;
  gap: 6px 16px;
  padding: 16px 0;
  border-bottom: 1px solid var(--er-line-soft);
}
.em-row:last-child { border-bottom: 0; }
.em-visual { display: grid; place-items: center; width: 54px; height: 54px; }
.em-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.em-visual.is-icon { color: var(--er-gold-light); border: 1px solid var(--er-line); border-radius: 50%; }
.em-text { min-width: 0; }
.em-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; margin: 0; }
.em-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .22em; text-transform: uppercase; color: var(--er-gold-light); }
.em-alert { padding: 2px 8px; font-size: 13px; font-weight: 700; color: var(--er-on-red); background: var(--er-red-bright); }
.em-invited { border-color: var(--er-state-cherche); }
.em-title { margin: 6px 0 2px; font-family: var(--er-font-display); font-size: 19px; font-weight: 600; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.em-link { color: inherit; text-decoration: none; }
.em-link:hover { text-decoration: underline; }
.em-link:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.em-meta { margin: 0; font-size: 14px; overflow-wrap: anywhere; }
.em-confirm, .em-error { margin-top: 10px; }
.em-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
.em-accept { border-color: var(--success); }
.em-side { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
.em-card { padding: 20px 22px; }
.em-side-title { margin: 0 0 14px; font-family: var(--er-font-display); font-size: 18px; font-weight: 600; color: var(--er-gold-pale); }

@media (max-width: 1100px) {
  .em-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .em-main { padding: 14px 14px 6px; }
  .em-row { grid-template-columns: 46px minmax(0, 1fr); }
  .em-visual { width: 44px; height: 44px; }
  .em-actions { grid-column: 2; justify-content: flex-start; }
}
</style>
