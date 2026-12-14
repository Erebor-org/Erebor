<template>
  <RegistreToolsLayout
    tool="ranks"
    :counts="isLoading ? {} : { ranks: members.length }"
    title="Rangs de fonction"
    intro="Les rangs donnés par la guilde plutôt que par l'ancienneté : table ronde, enrôleurs, troubadours."
  >
    <div class="sr">
      <p class="sr-note" role="note">
        Seul le rang du personnage change : les droits du compte sur le site se règlent dans
        <router-link to="/utilisateurs">Utilisateurs</router-link>.
      </p>

      <div class="tool-bar">
        <input
          v-model="searchQuery"
          type="search"
          class="er-stone-in tool-input"
          placeholder="Pseudo ou compte Ankama…"
          aria-label="Rechercher un membre à un rang de fonction"
        />
        <span class="tool-bar-count">{{ members.length }} membre{{ members.length > 1 ? 's' : '' }}</span>
        <ButtonRoyal size="sm" :disabled="isLoading || !!loadError" @click="openAddPanel">+ Attribuer un rang</ButtonRoyal>
      </div>

      <ToolPanel
        :open="add.open"
        title="Attribuer un rang de fonction"
        submit-label="Attribuer"
        busy-label="Attribution…"
        :busy="isSubmitting"
        @close="closeAddPanel"
        @submit="assignRank"
      >
        <div class="tool-field">
          <label for="sr-candidate">1. Le personnage *</label>
        </div>
        <div v-if="add.candidate" class="sr-picked">
          <MemberCell :pseudo="add.candidate.pseudo" :cls="add.candidate.class" :who="add.candidate" :rank="add.candidate.rank">
            <span class="tool-muted">{{ add.candidate.ankamaPseudo }} · {{ formatSeniority(add.candidate.seniorityDays) }}</span>
          </MemberCell>
          <button type="button" class="tool-chip-x" aria-label="Changer de personnage" @click="add.candidate = null">×</button>
        </div>
        <template v-else>
          <input
            id="sr-candidate"
            v-model="add.query"
            class="er-stone-in tool-input"
            autocomplete="off"
            placeholder="Pseudo ou compte Ankama…"
          />
          <ul class="sr-suggest">
            <li v-for="c in filteredCandidates" :key="c.id">
              <button type="button" @click="add.candidate = c">
                <MemberCell :pseudo="c.pseudo" :cls="c.class" :who="c" :rank="c.rank">
                  <span class="tool-muted">{{ c.ankamaPseudo }}</span>
                </MemberCell>
              </button>
            </li>
            <li v-if="!filteredCandidates.length" class="tool-muted sr-suggest-empty">Aucun personnage trouvé</li>
          </ul>
        </template>

        <fieldset class="sr-cards">
          <legend class="tool-field">2. Le rang *</legend>
          <label v-for="r in orderedRanks" :key="r.id" class="sr-card" :class="{ 'is-on': add.rankId === r.id }">
            <input v-model="add.rankId" type="radio" name="sr-rank" :value="r.id" class="tl-sr" />
            <img :src="rankImg(r)" alt="" width="40" height="40" />
            <span>{{ r.name }}</span>
          </label>
        </fieldset>
        <p v-if="add.error" class="tool-error" role="alert">{{ add.error }}</p>
      </ToolPanel>

      <p v-if="isLoading" class="tool-muted" role="status">Chargement des rangs…</p>
      <p v-else-if="loadError" class="tool-error" role="alert">
        {{ loadError }}
        <button type="button" class="tool-btn tool-btn--sm" @click="fetchData">Réessayer</button>
      </p>

      <div v-else class="sr-grid">
        <FramePanel
          v-for="g in groupedMembers"
          :key="g.rank.id"
          as="section"
          variant="pierre"
          still
          class="sr-rank"
          :aria-labelledby="`sr-rank-${g.rank.id}`"
        >
          <header class="sr-head">
            <img :src="rankImg(g.rank)" alt="" width="52" height="52" />
            <div class="sr-head-text">
              <h2 :id="`sr-rank-${g.rank.id}`" class="sr-title">{{ g.rank.name }}</h2>
              <p v-if="g.rank.description" class="tool-soft sr-desc">{{ g.rank.description }}</p>
            </div>
            <span class="sr-count">{{ g.total }}</span>
          </header>
          <p v-if="!g.members.length" class="tool-muted sr-empty">
            {{ searchQuery ? 'Aucun résultat' : 'Aucun personnage à ce rang' }}
          </p>
          <ul v-else class="sr-list">
            <li v-for="m in g.members" :key="m.id" class="sr-row">
              <MemberCell :pseudo="m.pseudo" :cls="m.class" :who="m">
                <span class="tool-muted">{{ m.ankamaPseudo }} · {{ formatSeniority(m.seniorityDays) }}</span>
              </MemberCell>
              <div class="sr-actions">
                <select
                  class="er-stone-in tool-input sr-change"
                  :value="m.rank.id"
                  :disabled="savingId === m.id"
                  :aria-label="`Changer le rang de fonction de ${m.pseudo}`"
                  @change="changeSpecialRank(m, Number($event.target.value), $event)"
                >
                  <option v-for="r in orderedRanks" :key="r.id" :value="r.id">{{ r.name }}</option>
                </select>
                <button type="button" class="tool-btn tool-btn--sm tool-btn--danger" :aria-label="`Retirer le rang de ${m.pseudo}`" @click="openRemove(m)">Retirer</button>
              </div>
            </li>
          </ul>
        </FramePanel>
      </div>
    </div>

    <ToolConfirm
      :open="!!memberToRemove"
      :title="memberToRemove ? `Retirer le rang de ${memberToRemove.pseudo} ?` : ''"
      confirm-label="Retirer le rang"
      :busy="isSubmitting"
      @cancel="memberToRemove = null"
      @confirm="removeSpecialRank"
    >
      <template v-if="memberToRemove">
        <p>{{ memberToRemove.pseudo }} n'aura plus le rang {{ memberToRemove.rank.name }}. Choisis son nouveau rang :</p>
        <p class="tool-note">
          {{ formatSeniority(memberToRemove.seniorityDays) }} dans la guilde<template v-if="seniorityRankName"> : le rang d'ancienneté est {{ seniorityRankName }}</template>.
        </p>
        <select v-model.number="selectedClassicRankId" class="er-stone-in tool-input" aria-label="Nouveau rang d'ancienneté">
          <option v-for="r in classicRanks" :key="r.id" :value="r.id">{{ r.name }}</option>
        </select>
      </template>
    </ToolConfirm>
  </RegistreToolsLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import axios from '@/config/axios';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolPanel from '@/components/registre/tools/ToolPanel.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { getRankVisual } from '@/utils/rankTiers';
import { useToasts } from '@/composables/useToasts';
import { apiError } from '@/services/registreApi';

// Rangs de fonction (Meneurs) : une dalle par rang, changer, retirer (vers un rang d'ancienneté),
// attribuer. Endpoints inchangés : /admin/special-ranks.
const API_URL = import.meta.env.VITE_API_URL;
const ORDER = ['vieux roi', 'main du roi', 'conseiller', 'enroleur', 'troubadour'];
const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();

const { toast, toastError } = useToasts();

const isLoading = ref(true);
const loadError = ref('');
const isSubmitting = ref(false);
const savingId = ref(null);
const members = ref([]);
const candidates = ref([]);
const specialRanks = ref([]);
const classicRanks = ref([]);
const searchQuery = ref('');
const memberToRemove = ref(null);
const selectedClassicRankId = ref(null);
const add = reactive({ open: false, query: '', candidate: null, rankId: null, error: '' });

const rankImg = (r) => getRankVisual(r).img;
const formatSeniority = (days) => `${days} jour${days > 1 ? 's' : ''}`;
const matches = (c, query) => {
  const q = query.trim().toLowerCase();
  if (!q) return true;
  return c.pseudo.toLowerCase().includes(q) || (c.ankamaPseudo || '').toLowerCase().includes(q);
};

const orderedRanks = computed(() => [...specialRanks.value].sort((a, b) => {
  const ia = ORDER.indexOf(norm(a.name));
  const ib = ORDER.indexOf(norm(b.name));
  return (ia === -1 ? 99 : ia) - (ib === -1 ? 99 : ib) || a.name.localeCompare(b.name, 'fr');
}));
const groupedMembers = computed(() => orderedRanks.value.map((rank) => {
  const all = members.value.filter((m) => m.rank.id === rank.id);
  return { rank, total: all.length, members: all.filter((m) => matches(m, searchQuery.value)) };
}));
const filteredCandidates = computed(() => candidates.value.filter((c) => matches(c, add.query)).slice(0, 30));
const seniorityRankName = computed(() => classicRanks.value.find((r) => r.id === memberToRemove.value?.seniorityRankId)?.name);

async function fetchData() {
  isLoading.value = true;
  loadError.value = '';
  try {
    const { data } = await axios.get(`${API_URL}/admin/special-ranks`);
    members.value = data.members;
    candidates.value = data.candidates;
    specialRanks.value = data.specialRanks;
    classicRanks.value = data.classicRanks;
  } catch {
    loadError.value = 'Impossible de charger les rangs de fonction.';
  } finally {
    isLoading.value = false;
  }
}

async function changeSpecialRank(member, rankId, event) {
  if (member.rank.id === rankId) return;
  const rank = specialRanks.value.find((r) => r.id === rankId);
  savingId.value = member.id;
  try {
    const { data } = await axios.put(`${API_URL}/admin/special-ranks/${member.id}`, { rankId });
    Object.assign(member, data);
    toast(`${member.pseudo} est maintenant ${rank?.name || data.rank.name}.`);
  } catch (error) {
    event.target.value = member.rank.id; // le sélecteur revient au rang réel
    toastError(apiError(error, 'Le rang n’a pas pu être changé.'));
  } finally {
    savingId.value = null;
  }
}

function openAddPanel() {
  Object.assign(add, { open: true, query: '', candidate: null, rankId: null, error: '' });
}
function closeAddPanel() {
  if (!isSubmitting.value) add.open = false;
}
async function assignRank() {
  if (!add.candidate || !add.rankId) {
    add.error = 'Choisis un personnage et un rang.';
    return;
  }
  const candidate = add.candidate;
  isSubmitting.value = true;
  add.error = '';
  try {
    const { data } = await axios.put(`${API_URL}/admin/special-ranks/${candidate.id}`, { rankId: add.rankId });
    candidates.value = candidates.value.filter((c) => c.id !== candidate.id);
    members.value = [...members.value, data].sort((a, b) => a.pseudo.localeCompare(b.pseudo));
    toast(`${data.pseudo} est maintenant ${data.rank.name}.`);
    add.open = false;
  } catch (error) {
    add.error = apiError(error, 'Le rang n’a pas pu être attribué.');
  } finally {
    isSubmitting.value = false;
  }
}

function openRemove(member) {
  memberToRemove.value = member;
  selectedClassicRankId.value = member.seniorityRankId;
}
async function removeSpecialRank() {
  const member = memberToRemove.value;
  if (!member || !selectedClassicRankId.value) return;
  isSubmitting.value = true;
  try {
    const { data } = await axios.post(`${API_URL}/admin/special-ranks/${member.id}/remove`, { rankId: selectedClassicRankId.value });
    members.value = members.value.filter((m) => m.id !== member.id);
    candidates.value = [...candidates.value, data].sort((a, b) => a.pseudo.localeCompare(b.pseudo));
    toast(`${data.pseudo} n'a plus de rang de fonction (nouveau rang : ${data.rank.name}).`);
    memberToRemove.value = null;
  } catch (error) {
    toastError(apiError(error, 'Le rang n’a pas pu être retiré.'));
  } finally {
    isSubmitting.value = false;
  }
}

onMounted(fetchData);
</script>

<style scoped>
.sr { display: flex; flex-direction: column; gap: 16px; }
.sr-note { margin: 0; padding: 10px 14px; border-left: 3px solid var(--er-gold); background: rgba(0, 0, 0, .28); color: var(--er-text-soft); }
.sr-note a { color: var(--er-gold-light); }
.sr-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 420px), 1fr)); gap: 16px; align-items: start; }
.sr-rank { display: flex; flex-direction: column; gap: 10px; padding: 18px 20px; }
.sr-head { display: flex; align-items: center; gap: 12px; padding-bottom: 10px; border-bottom: 1px solid var(--er-line-soft); }
.sr-head img { flex: none; object-fit: contain; }
.sr-head-text { flex: 1; min-width: 0; }
.sr-title { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-gold-pale); }
.sr-desc { margin: 2px 0 0; font-size: 14px; }
.sr-count { flex: none; min-width: 36px; padding: 2px 8px; border: 1px solid var(--er-line); text-align: center; font-weight: 700; color: var(--er-gold-light); }
.sr-empty { margin: 0; font-size: 15px; }
.sr-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.sr-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
.sr-row:last-child { border-bottom: 0; }
.sr-actions { display: flex; gap: 6px; flex: none; align-items: center; }
.sr-change { min-height: 36px; padding-top: 4px; padding-bottom: 4px; width: 150px; font-size: 14px; }
.sr-picked { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 10px; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .3); }
.sr-suggest { max-height: 14rem; overflow-y: auto; margin: 0; padding: 4px; list-style: none; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .3); }
.sr-suggest button { display: block; width: 100%; padding: 4px 6px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.sr-suggest button:hover, .sr-suggest button:focus-visible { background: rgba(212, 175, 55, .1); outline: none; box-shadow: inset 0 0 0 1px var(--er-gold); }
.sr-suggest-empty { padding: 8px; }
.sr-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 8px; margin: 0; padding: 0; border: 0; }
.sr-cards legend { margin-bottom: 8px; padding: 0; }
.sr-card { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 10px 6px; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .25); text-align: center; font-size: 14px; cursor: pointer; }
.sr-card img { object-fit: contain; }
.sr-card.is-on { border-color: var(--er-gold); background: rgba(212, 175, 55, .12); color: var(--er-gold-pale); }
.sr-card:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.tl-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
@media (max-width: 600px) {
  .sr-rank { padding: 16px 14px; }
  .sr-row { flex-direction: column; align-items: stretch; }
  .sr-actions > * { flex: 1; }
  .sr-change { width: auto; }
}
</style>
