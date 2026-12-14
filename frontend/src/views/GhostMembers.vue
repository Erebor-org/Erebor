<template>
  <RegistreToolsLayout
    tool="ghosts"
    title="La Veille"
    badge="Bêta"
    :counts="round ? { ghosts: nominees.length } : {}"
    intro="Les leads veillent ensemble sur les membres qui ne donnent plus signe de vie ou dont l’attitude pose question."
  >
    <div class="gh">
      <div class="gh-main">
        <!-- Manche en cours : règle, seuil (Meneur), clôture, puis la recherche pour signaler -->
        <FramePanel variant="pierre" still class="gh-round" aria-labelledby="gh-round-title">
          <div class="gh-round-head">
            <div>
              <h2 id="gh-round-title" class="gh-h2">Manche {{ round ? ofMonth(round.openedAt) : '' }}</h2>
              <p v-if="round" class="gh-rule">
                Un membre est retenu par les leads quand
                <strong>{{ round.threshold }} lead{{ round.threshold > 1 ? 's' : '' }}</strong>
                l'ont signalé ({{ ruleLabel(round.thresholdPercent) }} des {{ round.eligibleVoters }} leads).
              </p>
              <p v-if="round" class="tool-soft gh-small">
                Chaque « vu jouer » annule un signalement. La manche se termine d'elle-même le {{ longDate(round.closesOn) }}.
              </p>
              <p v-else-if="roundError" class="tool-error">
                La manche en cours n'a pas pu être chargée.
                <button type="button" class="tool-btn tool-btn--sm" @click="fetchRound">Réessayer</button>
              </p>
            </div>
            <div v-if="canConfigure && round" class="gh-owner">
              <label class="tool-field gh-threshold">Seuil
                <select
                  v-model.number="percentDraft"
                  class="er-stone-in tool-input"
                  :disabled="isSubmittingThreshold"
                  @change="submitThreshold"
                >
                  <option :value="33">un tiers des leads</option>
                  <option :value="50">la moitié des leads</option>
                  <option :value="67">deux tiers des leads</option>
                </select>
              </label>
              <ButtonRoyal variant="danger" size="sm" @click="showCloseModal = true">Clôturer maintenant</ButtonRoyal>
            </div>
            <p v-else-if="round" class="tool-muted gh-small">Seuil et clôture réglés par les Meneurs.</p>
          </div>

          <div class="gh-search">
            <label class="tool-field" for="gh-search">Mettre un membre sous veille</label>
            <input
              id="gh-search"
              v-model="nominateSearchQuery"
              type="search"
              class="er-stone-in tool-input"
              placeholder="Rechercher un pseudo…"
              autocomplete="off"
            />
            <p class="tool-note">
              Les recrues du dernier mois n'apparaissent pas : elles sont suivies dans « Recrues à surveiller » du tableau de bord du recrutement.
            </p>
            <ul v-if="nominateSearchQuery" class="gh-picks">
              <li v-for="c in filteredCharactersToNominate" :key="c.id">
                <button type="button" class="gh-pick" @click="openVoteModal(c)">
                  <MemberCell :pseudo="c.pseudo" :cls="c.class" :who="c" :rank="c.rank" />
                </button>
              </li>
              <li v-if="!filteredCharactersToNominate.length" class="tool-muted gh-pick-empty">Aucun membre correspondant</li>
            </ul>
          </div>
        </FramePanel>

        <h2 class="gh-h2 gh-section">Sous veille ce mois-ci · {{ nominees.length }}</h2>
        <FramePanel v-if="!nominees.length" variant="pierre" still class="gh-empty">
          <p class="gh-empty-title">Personne n'est sous veille ce mois-ci.</p>
          <p class="tool-soft">Utilise la recherche ci-dessus, ou « Le mettre sous veille » sur la fiche d'un membre.</p>
        </FramePanel>
        <div v-else class="gh-cards">
          <GhostNomineeCard
            v-for="n in paginatedNominees"
            :key="n.id"
            :nominee="n"
            :threshold="round?.threshold || 0"
            :exclusion-rounds="exclusionRounds"
            :can-moderate="canConfigure"
            :busy="busyIds.has(n.id)"
            @vote="openVoteModal"
            @unvote="unvote"
            @reply="reply"
            @delete-comment="deleteComment"
            @delete-vote="askDeleteVote"
            @archive="openArchiveModal"
          />
        </div>
        <Pagination :page="currentPage" :total-pages="totalPages" @update:page="currentPage = $event" />
      </div>

      <aside class="gh-side">
        <!-- Registre de tous les membres déjà signalés -->
        <FramePanel variant="pierre" still class="gh-panel" aria-labelledby="gh-reg-title">
          <h2 id="gh-reg-title" class="gh-h2">Registre de la Veille</h2>
          <p class="tool-soft gh-small">
            « Exclusion à discuter » : retenus au moins {{ exclusionFlags }} fois sur les {{ exclusionRounds }} derniers mois.
          </p>
          <div class="gh-tabs" role="tablist" aria-label="Période du registre">
            <button
              v-for="t in registryTabs"
              :key="t.key"
              type="button"
              role="tab"
              class="gh-tab"
              :aria-selected="registryTab === t.key"
              @click="registryTab = t.key"
            >{{ t.label }} <span class="tool-muted">{{ t.rows.length }}</span></button>
          </div>
          <p v-if="registryError" class="tool-error">
            Le registre n'a pas pu être chargé.
            <button type="button" class="tool-btn tool-btn--sm" @click="fetchRegistry">Réessayer</button>
          </p>
          <p v-else-if="!activeRegistry.rows.length" class="tool-muted gh-small">{{ activeRegistry.empty }}</p>
          <ul v-else class="gh-reg" role="tabpanel">
            <li v-for="e in activeRegistry.rows" :key="e.id" class="gh-reg-row" :class="{ 'is-archived': e.isArchived }">
              <MemberCell :pseudo="e.pseudo" :cls="e.class" :who="e" :rank="e.rank" :muted="e.isArchived">
                <span class="tool-soft">{{ activeRegistry.count(e) }}</span>
              </MemberCell>
              <div class="gh-reg-end">
                <span v-if="e.isArchived" class="tool-tag tool-tag--neutral">Déjà parti</span>
                <span v-else-if="e.eligibleExclusion" class="tool-tag tool-tag--red">⚠️ Exclusion à discuter</span>
                <span v-else-if="e.flagsRecent >= 1" class="tool-tag tool-tag--gold">À suivre</span>
                <button
                  v-if="e.eligibleExclusion && !e.isArchived"
                  type="button"
                  class="tool-btn tool-btn--sm tool-btn--danger"
                  @click="openArchiveModal(e)"
                >Archiver</button>
              </div>
            </li>
          </ul>
        </FramePanel>

        <!-- Manches précédentes -->
        <FramePanel variant="pierre" still class="gh-panel" aria-labelledby="gh-rounds-title">
          <h2 id="gh-rounds-title" class="gh-h2">Manches précédentes</h2>
          <p class="tool-soft gh-small">Qui a été retenu par les leads, mois par mois.</p>
          <p v-if="!closedRounds.length" class="tool-muted gh-small">Aucune manche terminée pour l'instant.</p>
          <ul v-else class="gh-rounds">
            <li v-for="r in closedRounds" :key="r.id">
              <button type="button" class="gh-round-btn" :aria-expanded="!!expandedRounds[r.id]" @click="expandedRounds[r.id] = !expandedRounds[r.id]">
                <span class="gh-round-month">{{ monthName(r.openedAt) }}</span>
                <span class="tool-soft gh-small">
                  {{ r.nomineeCount }} signalé{{ r.nomineeCount > 1 ? 's' : '' }} · {{ r.reachedThresholdCount }} retenu{{ r.reachedThresholdCount > 1 ? 's' : '' }}
                  · terminée le {{ longDate(r.closedAt) }}{{ r.autoClosed ? ' (automatiquement)' : '' }}
                </span>
                <span class="gh-chev" aria-hidden="true">{{ expandedRounds[r.id] ? '−' : '+' }}</span>
              </button>
              <div v-if="expandedRounds[r.id]" class="gh-round-detail">
                <p v-if="!r.reachedThreshold.length" class="tool-muted gh-small">Personne n'a été retenu ce mois-là.</p>
                <span v-for="c in r.reachedThreshold" v-else :key="c.characterId" class="tool-chip">{{ c.pseudo }}</span>
              </div>
            </li>
          </ul>
        </FramePanel>
      </aside>
    </div>

    <VoteReasonModal
      :show="voteModal.show"
      :pseudo="voteModal.character?.pseudo || ''"
      :initial-reason="voteModal.initialReason"
      :busy="voteModal.busy"
      :error="voteModal.error"
      @submit="submitVote"
      @cancel="voteModal.show = false"
    />

    <ToolConfirm
      :open="showCloseModal"
      title="Clôturer la manche maintenant ?"
      confirm-label="Clôturer"
      :busy="isClosingRound"
      @cancel="showCloseModal = false"
      @confirm="confirmClose"
    >
      <p v-if="!retainedNow.length">Personne n'est retenu par les leads pour l'instant.</p>
      <p v-else>
        {{ retainedNow.length }} membre{{ retainedNow.length > 1 ? 's seront retenus' : ' sera retenu' }} par les leads :
        <strong>{{ retainedNow.map((n) => n.pseudo).join(', ') }}</strong>.
      </p>
      <p>Une nouvelle manche démarrera aussitôt.</p>
    </ToolConfirm>

    <ToolConfirm
      :open="!!characterToArchive"
      :title="characterToArchive ? `Archiver ${characterToArchive.pseudo} ?` : ''"
      confirm-label="Archiver"
      :busy="isArchiving"
      @cancel="characterToArchive = null"
      @confirm="confirmArchive"
    >
      <p>Ses mules sont archivées avec lui. Il reste consultable dans les membres archivés et pourra être réintégré.</p>
    </ToolConfirm>

    <ToolConfirm
      :open="!!voteToDelete"
      :title="voteToDelete ? `Supprimer le signalement de ${voteToDelete.entry.author.pseudo} ?` : ''"
      confirm-label="Supprimer le signalement"
      :busy="isDeletingVote"
      @cancel="voteToDelete = null"
      @confirm="confirmDeleteVote"
    >
      <p v-if="voteToDelete">
        Le signalement de {{ voteToDelete.entry.author.pseudo }} sur {{ voteToDelete.nominee.pseudo }} sera retiré de la manche en cours, avec son motif.
      </p>
      <p>Cette suppression est définitive.</p>
    </ToolConfirm>
  </RegistreToolsLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import axios from '@/config/axios';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import Pagination from '@/components/Pagination.vue';
import VoteReasonModal from '@/components/ghost/VoteReasonModal.vue';
import GhostNomineeCard from '@/components/ghost/GhostNomineeCard.vue';
import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';
import { parseLocalDate } from '@/utils/dashboardFormat';
import {
  fetchCurrentGhostRound,
  voteGhost,
  unvoteGhost,
  addGhostComment,
  deleteGhostComment,
  deleteGhostVote,
  updateGhostThreshold,
  closeGhostRound,
  fetchGhostRegistry,
  fetchGhostRounds,
  ghostErrorMessage,
} from '@/services/ghostApi';

const API_URL = import.meta.env.VITE_API_URL;
// Même délai que le serveur (RecruitmentQueries::WATCH_DAYS) : les recrues plus jeunes ne se signalent pas.
const RECENT_RECRUIT_DAYS = 30;
const PAGE_SIZE = 24;

const auth = useAuthStore();
const { toast, toastError } = useToasts();

const round = ref(null);
const roundError = ref(false);
const canConfigure = ref(false);
const nominees = ref([]);
const allCharacters = ref([]);
const registry = ref([]);
const registryError = ref(false);
const closedRounds = ref([]);
const expandedRounds = reactive({});
const nominateSearchQuery = ref('');
const percentDraft = ref(50);
const isSubmittingThreshold = ref(false);
const showCloseModal = ref(false);
const isClosingRound = ref(false);
const characterToArchive = ref(null);
const isArchiving = ref(false);
const voteToDelete = ref(null);
const isDeletingVote = ref(false);
const busyIds = ref(new Set());
const currentPage = ref(1);
const registryTab = ref('month');
const voteModal = reactive({ show: false, character: null, initialReason: '', busy: false, error: '' });

const exclusionFlags = computed(() => round.value?.exclusionRule?.flags ?? 2);
const exclusionRounds = computed(() => round.value?.exclusionRule?.rounds ?? 3);
const myCharacterId = computed(() => auth.user?.character?.id ?? auth.user?.characterId ?? null);

const filteredCharactersToNominate = computed(() => {
  const query = nominateSearchQuery.value.trim().toLowerCase();
  const limit = new Date();
  limit.setDate(limit.getDate() - RECENT_RECRUIT_DAYS);
  const nominated = new Set(nominees.value.map((n) => n.id));
  return allCharacters.value
    .filter((c) => !c.isArchived && !nominated.has(c.id) && c.id !== myCharacterId.value)
    .filter((c) => !c.createdAt || parseLocalDate(c.createdAt) <= limit)
    .filter((c) => c.pseudo.toLowerCase().includes(query))
    .slice(0, 20);
});

const totalPages = computed(() => Math.max(1, Math.ceil(nominees.value.length / PAGE_SIZE)));
const paginatedNominees = computed(() => nominees.value.slice((currentPage.value - 1) * PAGE_SIZE, currentPage.value * PAGE_SIZE));
watch(totalPages, (n) => { if (currentPage.value > n) currentPage.value = n; });

const isRetained = (n) => !!round.value && n.retained >= round.value.threshold;
const retainedNow = computed(() => nominees.value.filter(isRetained));

const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
const registryTabs = computed(() => [
  {
    key: 'month',
    label: 'Ce mois-ci',
    rows: registry.value.filter((e) => e.currentRoundRetained > 0),
    count: (e) => plural(e.currentRoundRetained, 'signalement'),
    empty: 'Personne n’est signalé ce mois-ci.',
  },
  {
    key: 'recent',
    label: `${exclusionRounds.value} derniers mois`,
    rows: registry.value.filter((e) => e.flagsRecent > 0),
    count: (e) => `retenu ${e.flagsRecent} fois`,
    empty: `Personne n’a été retenu sur les ${exclusionRounds.value} derniers mois.`,
  },
  {
    key: 'all',
    label: 'Depuis toujours',
    rows: registry.value,
    count: (e) => (e.flagsTotal ? `retenu ${e.flagsTotal} fois` : 'jamais retenu'),
    empty: 'Personne n’a encore été signalé.',
  },
]);
const activeRegistry = computed(() => registryTabs.value.find((t) => t.key === registryTab.value));

function monthName(value) {
  const d = parseLocalDate(value);
  return d ? new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(d) : '';
}
function ofMonth(value) {
  const m = monthName(value);
  return /^[aeiouy]/i.test(m) ? `d'${m}` : `de ${m}`;
}
function longDate(value) {
  const d = parseLocalDate(value);
  if (!d) return '—';
  return `${d.getDate() === 1 ? '1er' : d.getDate()} ${new Intl.DateTimeFormat('fr-FR', { month: 'long' }).format(d)}`;
}
function ruleLabel(percent) {
  return { 33: 'un tiers', 50: 'la moitié', 67: 'deux tiers' }[percent] || `${percent} %`;
}

function upsertNominee(state) {
  if (!state || !state.thread) return;
  const index = nominees.value.findIndex((n) => n.id === state.id);
  if (state.voteCount === 0) {
    if (index !== -1) nominees.value.splice(index, 1);
    return;
  }
  if (index === -1) nominees.value.unshift(state);
  else nominees.value[index] = state;
}

async function fetchRound() {
  roundError.value = false;
  try {
    const data = await fetchCurrentGhostRound();
    round.value = data.round;
    nominees.value = data.nominees;
    canConfigure.value = data.canConfigure;
    percentDraft.value = data.round.thresholdPercent;
  } catch {
    roundError.value = true;
  }
}
async function fetchRegistry() {
  registryError.value = false;
  try {
    registry.value = await fetchGhostRegistry();
  } catch {
    registryError.value = true;
  }
}
async function fetchClosedRounds() {
  try {
    closedRounds.value = await fetchGhostRounds();
  } catch {
    closedRounds.value = [];
  }
}
async function fetchCharacters() {
  try {
    allCharacters.value = (await axios.get(`${API_URL}/characters/`)).data;
  } catch {
    allCharacters.value = [];
  }
}

function openVoteModal(character, initialReason = '') {
  Object.assign(voteModal, { show: true, character, initialReason, busy: false, error: '' });
}
async function submitVote(reason) {
  const character = voteModal.character;
  voteModal.busy = true;
  voteModal.error = '';
  try {
    upsertNominee(await voteGhost(character.id, reason));
    voteModal.show = false;
    nominateSearchQuery.value = '';
    toast(voteModal.initialReason ? 'Signalement modifié.' : `${character.pseudo} mis sous veille.`);
    fetchRegistry();
  } catch (error) {
    voteModal.error = ghostErrorMessage(error, 'Le signalement n’a pas pu être enregistré.');
  } finally {
    voteModal.busy = false;
  }
}
async function unvote(nominee) {
  try {
    upsertNominee(await unvoteGhost(nominee.id));
    toast('Signalement retiré.');
    fetchRegistry();
  } catch (error) {
    toastError(ghostErrorMessage(error, 'Le signalement n’a pas pu être retiré.'));
  }
}
function setBusy(id, on) {
  const next = new Set(busyIds.value);
  if (on) next.add(id); else next.delete(id);
  busyIds.value = next;
}
async function reply(nominee, { kind, body, done }) {
  setBusy(nominee.id, true);
  try {
    upsertNominee(await addGhostComment(nominee.id, body, kind));
    done();
    if (kind === 'seen_active') toast('Merci : un signalement est annulé.');
  } catch (error) {
    toastError(ghostErrorMessage(error, 'Le message n’a pas pu être envoyé.'));
  } finally {
    setBusy(nominee.id, false);
  }
}
async function deleteComment(nominee, commentId) {
  try {
    upsertNominee(await deleteGhostComment(commentId));
  } catch (error) {
    toastError(ghostErrorMessage(error, 'Le message n’a pas pu être supprimé.'));
  }
}
function askDeleteVote(nominee, entry) {
  voteToDelete.value = { nominee, entry };
}
async function confirmDeleteVote() {
  if (!voteToDelete.value || isDeletingVote.value) return;
  isDeletingVote.value = true;
  const { entry } = voteToDelete.value;
  try {
    upsertNominee(await deleteGhostVote(entry.id));
    toast(`Signalement de ${entry.author.pseudo} supprimé.`);
    voteToDelete.value = null;
    fetchRegistry();
  } catch (error) {
    toastError(ghostErrorMessage(error, 'Le signalement n’a pas pu être supprimé.'));
    if (error.response?.status === 409) {
      voteToDelete.value = null;
      fetchRound();
    }
  } finally {
    isDeletingVote.value = false;
  }
}

async function submitThreshold() {
  isSubmittingThreshold.value = true;
  try {
    round.value = await updateGhostThreshold(percentDraft.value);
    toast('Règle du seuil mise à jour.');
  } catch (error) {
    percentDraft.value = round.value?.thresholdPercent ?? 50;
    toastError(ghostErrorMessage(error, 'Le seuil n’a pas pu être mis à jour.'));
  } finally {
    isSubmittingThreshold.value = false;
  }
}
async function confirmClose() {
  if (isClosingRound.value) return;
  isClosingRound.value = true;
  try {
    const result = await closeGhostRound(round.value?.id);
    round.value = result.newRound;
    nominees.value = [];
    showCloseModal.value = false;
    const count = result.reachedThreshold.length;
    toast(count > 0 ? `Manche clôturée : ${count} membre(s) retenu(s) par les leads.` : 'Manche clôturée : personne n’a été retenu.');
    await Promise.all([fetchRegistry(), fetchClosedRounds()]);
  } catch (error) {
    toastError(ghostErrorMessage(error, 'La manche n’a pas pu être clôturée.'));
    if (error.response?.status === 409) {
      showCloseModal.value = false;
      await fetchRound();
    }
  } finally {
    isClosingRound.value = false;
  }
}

function openArchiveModal(entry) {
  characterToArchive.value = entry;
}
async function confirmArchive() {
  const target = characterToArchive.value;
  if (!target || isArchiving.value) return;
  isArchiving.value = true;
  try {
    await axios.put(`${API_URL}/characters/${target.id}/archive`, { isArchived: true });
    nominees.value = nominees.value.filter((n) => n.id !== target.id);
    const entry = registry.value.find((e) => e.id === target.id);
    if (entry) entry.isArchived = true;
    toast(`${target.pseudo} a bien été archivé.`);
    characterToArchive.value = null;
  } catch (error) {
    toastError(ghostErrorMessage(error, 'L’archivage a échoué.'));
  } finally {
    isArchiving.value = false;
  }
}

onMounted(async () => {
  await fetchRound();
  await Promise.all([fetchCharacters(), fetchRegistry(), fetchClosedRounds()]);
});
</script>

<style scoped>
.gh { display: grid; grid-template-columns: minmax(0, 1fr) 360px; gap: 22px; align-items: start; }
.gh-main, .gh-side { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.gh-h2 { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-gold-pale); }
.gh-section { margin-top: 6px; }
.gh-small { margin: 0; font-size: 14px; }
.gh-round { display: flex; flex-direction: column; gap: 18px; padding: 20px 22px; }
.gh-round-head { display: flex; justify-content: space-between; gap: 18px; flex-wrap: wrap; }
.gh-round-head > div:first-child { flex: 1 1 320px; display: flex; flex-direction: column; gap: 6px; }
.gh-rule { margin: 0; }
.gh-rule strong { color: var(--er-gold-light); }
.gh-owner { display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap; }
.gh-threshold { min-width: 200px; }
.gh-search { display: flex; flex-direction: column; gap: 6px; padding-top: 14px; border-top: 1px solid var(--er-line-soft); }
.gh-picks { max-height: 18rem; overflow-y: auto; margin: 0; padding: 4px; list-style: none; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .3); }
.gh-pick { display: block; width: 100%; padding: 6px 8px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.gh-pick:hover, .gh-pick:focus-visible { background: rgba(212, 175, 55, .1); outline: none; box-shadow: inset 0 0 0 1px var(--er-gold); }
.gh-pick-empty { padding: 10px; }
.gh-empty { padding: 28px 22px; text-align: center; }
.gh-empty-title { margin: 0 0 4px; font-size: 18px; }
.gh-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 380px), 1fr)); gap: 16px; }
.gh-panel { display: flex; flex-direction: column; gap: 10px; padding: 18px; }
.gh-tabs { display: flex; gap: 4px; flex-wrap: wrap; border-bottom: 1px solid var(--er-line); }
.gh-tab { min-height: 40px; padding: 6px 10px; border: 0; border-bottom: 2px solid transparent; background: none; color: var(--er-text-soft); font: inherit; font-size: 14px; cursor: pointer; }
.gh-tab[aria-selected='true'] { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.gh-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.gh-reg { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; max-height: 32rem; overflow-y: auto; }
.gh-reg-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
.gh-reg-row.is-archived { opacity: .6; }
.gh-reg-end { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex: none; }
.gh-rounds { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; }
.gh-round-btn { display: grid; grid-template-columns: 1fr auto; gap: 2px 8px; width: 100%; padding: 8px 4px; border: 0; border-bottom: 1px solid var(--er-line-soft); background: none; color: inherit; font: inherit; text-align: left; cursor: pointer; }
.gh-round-btn:focus-visible { outline: 2px solid var(--ring); }
.gh-round-month { font-weight: 700; text-transform: capitalize; }
.gh-round-btn .gh-small { grid-column: 1; }
.gh-chev { grid-column: 2; grid-row: 1 / span 2; align-self: center; color: var(--er-gold-light); font-size: 20px; }
.gh-round-detail { display: flex; flex-wrap: wrap; gap: 6px; padding: 8px 4px; }
@media (max-width: 1180px) {
  .gh { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 600px) {
  .gh-round { padding: 16px 14px; }
  .gh-owner { width: 100%; }
  .gh-owner > * { flex: 1 1 100%; }
}
</style>
