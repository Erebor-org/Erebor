<template>
  <RegistreToolsLayout
    tool="warnings"
    :counts="loading ? {} : { warnings: warnings.length }"
    :title="member ? `Les avertissements de ${member.pseudo}` : 'Avertissements'"
    :intro="member ? '' : 'Les avertissements donnés aux membres, du plus récent au plus ancien.'"
  >
    <template v-if="member" #head>
      <div class="wn-member-nav">
        <router-link to="/avertissements" class="tool-btn tool-btn--sm">← Tous les avertissements</router-link>
        <router-link :to="{ path: '/membres', query: { fiche: member.id } }" class="tool-btn tool-btn--sm">Ouvrir sa fiche</router-link>
      </div>
    </template>

    <div class="wn">
      <p v-if="!canManage" class="wn-readonly" role="note">
        <strong>Lecture seule.</strong>
        Seuls les Meneurs modifient ou suppriment un avertissement<template v-if="canAdd"> ; la table ronde peut en ajouter</template>.
      </p>

      <div class="tool-bar">
        <input
          v-model="query"
          type="search"
          class="er-stone-in tool-input"
          placeholder="Pseudo, classe, motif ou auteur…"
          aria-label="Rechercher un avertissement"
        />
        <ErSelect v-model="authorFilter" class="wn-author" trigger-class="er-stone-in tool-input" aria-label="Filtrer par auteur" :options="[{ value: '', label: 'Tous les auteurs' }, ...authors.map((a) => ({ value: a, label: a }))]" />
        <ButtonRoyal v-if="canAdd" size="sm" @click="openCreate">+ Ajouter un avertissement</ButtonRoyal>
      </div>

      <div class="wn-summary" aria-live="polite">
        <span v-if="member" class="tool-chip">
          Membre : {{ member.pseudo }}
          <router-link to="/avertissements" class="tool-chip-x" :aria-label="`Retirer le filtre sur ${member.pseudo}`">×</router-link>
        </span>
        <span><strong>{{ filtered.length }}</strong> avertissement{{ filtered.length > 1 ? 's' : '' }}<template v-if="filtered.length !== scoped.length"> sur {{ scoped.length }}</template></span>
        <span v-if="!member" class="tool-soft">· {{ memberCount }} membre{{ memberCount > 1 ? 's' : '' }} concerné{{ memberCount > 1 ? 's' : '' }}</span>
        <span class="tool-soft">· {{ thisMonth }} ce mois-ci</span>
      </div>

      <ToolPanel
        :open="form.open"
        :title="form.editing ? `Modifier l’avertissement de ${form.editing.character.pseudo}` : 'Ajouter un avertissement'"
        :submit-label="form.editing ? 'Enregistrer' : 'Ajouter'"
        :busy="form.busy"
        @close="closeForm"
        @submit="submitForm"
      >
        <template v-if="!form.editing">
          <div class="wn-grid2">
            <div class="wn-pick">
              <label for="wn-member" class="tool-field">Membre *</label>
              <div v-if="form.character" class="wn-picked">
                <MemberCell :pseudo="form.character.pseudo" :cls="form.character.class" :who="form.character" :rank="form.character.rank" />
                <button type="button" class="tool-chip-x" aria-label="Changer de membre" @click="form.character = null">×</button>
              </div>
              <template v-else>
                <input id="wn-member" v-model="form.memberQuery" class="er-stone-in tool-input" autocomplete="off" placeholder="Rechercher un pseudo…" />
                <ul v-if="form.memberQuery.trim()" class="wn-suggest">
                  <li v-for="c in memberSuggestions" :key="c.id">
                    <button type="button" @click="pickMember(c)"><MemberCell :pseudo="c.pseudo" :cls="c.class" :who="c" :rank="c.rank" /></button>
                  </li>
                  <li v-if="!memberSuggestions.length" class="tool-muted">Aucun membre correspondant</li>
                </ul>
              </template>
            </div>
            <label class="tool-field">Au nom de *
              <ErSelect
                v-model="form.authorId"
                trigger-class="er-stone-in tool-input"
                placeholder="Choisir un lead"
                required
                :disabled="!leads.length"
                :options="leads.map((l) => ({ value: l.id, label: l.pseudo, hint: l.rank?.name }))"
              />
            </label>
          </div>
          <p v-if="leadsError" class="tool-error">{{ leadsError }}</p>
          <p v-if="form.character" class="tool-note">
            {{ form.character.pseudo }} a déjà {{ countFor(form.character.id) }} avertissement{{ countFor(form.character.id) > 1 ? 's' : '' }}.
            Il n’est pas prévenu automatiquement.
          </p>
          <div class="wn-reasons">
            <span class="tool-field">Motifs fréquents</span>
            <button v-for="r in WARNING_REASONS" :key="r" type="button" class="tool-chip wn-reason" @click="form.description = r">{{ r }}</button>
          </div>
        </template>
        <p v-else class="tool-note">
          Donné à {{ form.editing.character.pseudo }} par {{ form.editing.authorCharacter?.pseudo || 'Inconnu' }} le {{ formatDate(form.editing.createdAt) }}.
          Seule la description se modifie.
        </p>
        <label class="tool-field">Description *
          <textarea v-model="form.description" class="er-stone-in tool-input" rows="4" maxlength="1000" required />
        </label>
        <span class="wn-counter">{{ form.description.length }} / 1000</span>
        <p v-if="form.error" class="tool-error" role="alert">{{ form.error }}</p>
      </ToolPanel>

      <ToolTable
        v-model:expanded="expanded"
        label="Avertissements"
        :columns="columns"
        :rows="filtered"
        :loading="loading"
        :error="loadError"
        loading-text="Ouverture des avertissements…"
        :empty-text="emptyText"
        @retry="load"
      >
        <template #cell-date="{ row }">
          <span class="tool-soft">{{ formatDay(row.createdAt) }}</span>
        </template>
        <template #cell-member="{ row }">
          <MemberCell :pseudo="row.character.pseudo" :cls="row.character.class" :who="row.character" :rank="rankOf(row.character.id)">
            <span v-if="countFor(row.character.id) > 1" class="tool-muted">{{ countFor(row.character.id) }} au total</span>
          </MemberCell>
        </template>
        <template #cell-reason="{ row, toggle }">
          <button type="button" class="wn-reason-cell" :title="row.description" @click="toggle">{{ row.description }}</button>
        </template>
        <template #cell-author="{ row }">
          <span :class="{ 'tool-muted': !row.authorCharacter }">{{ row.authorCharacter?.pseudo || 'Inconnu' }}</span>
        </template>
        <template #cell-actions="{ row, open, toggle }">
          <span class="wn-actions">
            <button type="button" class="tool-btn tool-btn--sm" :aria-expanded="open" @click="toggle">{{ open ? 'Réduire' : 'Détails' }}</button>
            <button v-if="canManage" type="button" class="tool-btn tool-btn--sm" :aria-label="`Modifier l’avertissement de ${row.character.pseudo}`" @click="openEdit(row)">Modifier</button>
          </span>
        </template>

        <template #detail="{ row }">
          <div class="wn-detail">
            <span class="tool-field">Description</span>
            <p class="wn-detail-text">{{ row.description }}</p>
            <p class="tool-note">Donné par {{ row.authorCharacter?.pseudo || 'Inconnu' }} le {{ formatDate(row.createdAt) }}.</p>
            <div class="wn-detail-actions">
              <router-link
                v-if="!member"
                :to="memberLink(row.character)"
                class="tool-btn tool-btn--sm"
              >Voir tous ses avertissements</router-link>
              <router-link :to="{ path: '/membres', query: { fiche: row.character.id } }" class="tool-btn tool-btn--sm">Ouvrir sa fiche</router-link>
              <button v-if="canManage" type="button" class="tool-btn tool-btn--sm tool-btn--danger" @click="toDelete = row">Supprimer</button>
            </div>
          </div>
        </template>
      </ToolTable>
    </div>

    <ToolConfirm
      :open="!!toDelete"
      :title="toDelete ? `Supprimer l’avertissement de ${toDelete.character.pseudo} ?` : ''"
      confirm-label="Supprimer"
      :busy="deleting"
      @cancel="toDelete = null"
      @confirm="confirmDelete"
    >
      <p v-if="toDelete">« {{ toDelete.description }} »</p>
      <p>Cette suppression est définitive.</p>
    </ToolConfirm>
  </RegistreToolsLayout>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import axios from '@/config/axios';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolTable from '@/components/registre/tools/ToolTable.vue';
import ToolPanel from '@/components/registre/tools/ToolPanel.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';
import { apiError } from '@/services/registreApi';
import { WARNING_REASONS } from '@/utils/registreTools';

// Avertissements : une seule vue pour /warnings-management (tous) et /warnings/:id/:pseudo
// (filtrée sur un membre). Lecture pour la table ronde ; ajout pour la table ronde (le serveur
// l'accepte) ; modification et suppression pour les Meneurs. Le serveur reste juge.
const API_URL = import.meta.env.VITE_API_URL;

const route = useRoute();
const auth = useAuthStore();
const { toast, toastError } = useToasts();

const roles = computed(() => auth.user?.roles || []);
const canManage = computed(() => roles.value.includes('ROLE_OWNERS'));
const canAdd = computed(() => canManage.value || roles.value.includes('ROLE_SUPER_ADMIN'));

const warnings = ref([]);
const characters = ref([]);
const leads = ref([]);
const leadsError = ref('');
const loading = ref(true);
const loadError = ref('');
const query = ref('');
const authorFilter = ref('');
const expanded = ref([]);
const toDelete = ref(null);
const deleting = ref(false);

const member = computed(() => {
  const id = Number(route.params.id);
  if (!route.params.id || !Number.isInteger(id)) return null;
  return { id, pseudo: String(route.params.pseudo || '') };
});
watch(member, () => { expanded.value = []; authorFilter.value = ''; });

const columns = computed(() => [
  { key: 'date', label: 'Date', width: '110px', half: true },
  { key: 'member', label: 'Membre', width: 'minmax(240px, 1.2fr)' },
  { key: 'reason', label: 'Motif', width: 'minmax(0, 2fr)' },
  { key: 'author', label: 'Auteur', width: 'minmax(110px, .8fr)', half: true },
  { key: 'actions', label: '', width: canManage.value ? '190px' : '100px', align: 'right' },
]);

const byCharacter = computed(() => {
  const counts = new Map();
  warnings.value.forEach((w) => counts.set(w.character.id, (counts.get(w.character.id) || 0) + 1));
  return counts;
});
const countFor = (id) => byCharacter.value.get(id) || 0;
const rankById = computed(() => new Map(characters.value.map((c) => [c.id, c.rank])));
const rankOf = (id) => rankById.value.get(id) || null;

const scoped = computed(() => (member.value ? warnings.value.filter((w) => w.character.id === member.value.id) : warnings.value));
const authors = computed(() => [...new Set(scoped.value.map((w) => w.authorCharacter?.pseudo || 'Inconnu'))]
  .sort((a, b) => a.localeCompare(b, 'fr', { sensitivity: 'base' })));
const filtered = computed(() => {
  const q = query.value.trim().toLowerCase();
  return scoped.value.filter((w) => {
    if (authorFilter.value && (w.authorCharacter?.pseudo || 'Inconnu') !== authorFilter.value) return false;
    if (!q) return true;
    return [w.character.pseudo, w.character.class, w.description, w.authorCharacter?.pseudo]
      .some((v) => (v || '').toLowerCase().includes(q));
  });
});
const memberCount = computed(() => new Set(filtered.value.map((w) => w.character.id)).size);
const thisMonth = computed(() => {
  const now = new Date();
  return filtered.value.filter((w) => {
    const d = parseDate(w.createdAt);
    return d && d.getFullYear() === now.getFullYear() && d.getMonth() === now.getMonth();
  }).length;
});
const emptyText = computed(() => {
  if (scoped.value.length) return 'Aucun avertissement ne correspond à cette recherche.';
  return member.value ? `${member.value.pseudo} n’a reçu aucun avertissement.` : 'Aucun avertissement pour l’instant.';
});

function parseDate(value) {
  if (!value) return null;
  const d = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(d.getTime()) ? null : d;
}
function formatDay(value) {
  const d = parseDate(value);
  return d ? new Intl.DateTimeFormat('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(d) : '—';
}
function formatDate(value) {
  const d = parseDate(value);
  return d ? new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' }).format(d) : '—';
}
const memberLink = (c) => `/avertissements/${c.id}/${encodeURIComponent(c.pseudo)}`;

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await axios.get(`${API_URL}/warnings`);
    warnings.value = data.sort((a, b) => (parseDate(b.createdAt) || 0) - (parseDate(a.createdAt) || 0));
  } catch (error) {
    loadError.value = apiError(error, 'Les avertissements n’ont pas pu être chargés.');
  } finally {
    loading.value = false;
  }
}
async function loadCharacters() {
  try {
    characters.value = (await axios.get(`${API_URL}/characters/`)).data;
  } catch {
    characters.value = [];
  }
}
async function loadLeads() {
  leadsError.value = '';
  try {
    leads.value = (await axios.get(`${API_URL}/characters/lead`)).data;
  } catch {
    leadsError.value = 'La liste des leads n’a pas pu être chargée.';
  }
}

// Panneau d'ajout ou de modification.
const form = reactive({ open: false, editing: null, character: null, memberQuery: '', authorId: '', description: '', busy: false, error: '' });
const memberSuggestions = computed(() => {
  const q = form.memberQuery.trim().toLowerCase();
  if (!q) return [];
  return characters.value.filter((c) => !c.isArchived && c.pseudo.toLowerCase().includes(q)).slice(0, 8);
});
function defaultAuthor() {
  const mine = auth.user?.character?.id ?? auth.user?.characterId ?? null;
  return leads.value.some((l) => l.id === mine) ? mine : '';
}
function openCreate() {
  const preset = member.value ? characters.value.find((c) => c.id === member.value.id) || null : null;
  Object.assign(form, { open: true, editing: null, character: preset, memberQuery: '', authorId: defaultAuthor(), description: '', busy: false, error: '' });
}
function openEdit(row) {
  Object.assign(form, { open: true, editing: row, character: null, memberQuery: '', authorId: '', description: row.description, busy: false, error: '' });
}
function closeForm() {
  if (!form.busy) form.open = false;
}
function pickMember(c) {
  form.character = c;
  form.memberQuery = '';
}
async function submitForm() {
  const description = form.description.trim();
  if (!description) { form.error = 'La description est obligatoire.'; return; }
  if (!form.editing && (!form.character || !form.authorId)) { form.error = 'Choisis le membre et le lead au nom duquel tu avertis.'; return; }
  form.busy = true;
  form.error = '';
  try {
    if (form.editing) {
      const { data } = await axios.put(`${API_URL}/warnings/${form.editing.id}`, { description });
      const i = warnings.value.findIndex((w) => w.id === form.editing.id);
      // La réponse ne porte pas la classe du membre : on garde celle déjà connue.
      if (i !== -1) warnings.value[i] = { ...warnings.value[i], ...data, character: warnings.value[i].character };
      toast('Avertissement mis à jour.');
    } else {
      const { data } = await axios.post(`${API_URL}/warnings`, {
        characterId: form.character.id,
        authorCharacterId: form.authorId,
        description,
      });
      warnings.value.unshift({ ...data, character: { ...data.character, class: form.character.class } });
      toast(`Avertissement ajouté pour ${form.character.pseudo}.`);
    }
    form.busy = false;
    form.open = false;
  } catch (error) {
    form.error = error?.response?.data?.errors?.join(' ') || apiError(error, 'L’avertissement n’a pas pu être enregistré.');
    form.busy = false;
  }
}

async function confirmDelete() {
  const target = toDelete.value;
  if (!target || deleting.value) return;
  deleting.value = true;
  try {
    await axios.delete(`${API_URL}/warnings/${target.id}`);
    warnings.value = warnings.value.filter((w) => w.id !== target.id);
    toast(`Avertissement de ${target.character.pseudo} supprimé.`);
    toDelete.value = null;
  } catch (error) {
    toastError(apiError(error, 'L’avertissement n’a pas pu être supprimé.'));
  } finally {
    deleting.value = false;
  }
}

onMounted(() => {
  load();
  loadCharacters();
  if (canAdd.value) loadLeads();
});
</script>

<style scoped>
.wn { display: flex; flex-direction: column; gap: 14px; }
.wn-member-nav { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px; }
.wn-member-nav a, .wn-detail-actions a { text-decoration: none; display: inline-flex; align-items: center; }
.wn-readonly { margin: 0; padding: 10px 14px; border-left: 3px solid var(--er-gold); background: rgba(0, 0, 0, .28); color: var(--er-text-soft); }
.wn-readonly strong { color: var(--er-gold-light); }
.wn-author { max-width: 220px; }
.wn-summary { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 15px; }
.wn-summary .tool-chip a { text-decoration: none; }
.wn-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; align-items: start; }
.wn-pick { position: relative; display: flex; flex-direction: column; gap: 6px; }
.wn-picked { display: flex; align-items: center; justify-content: space-between; gap: 8px; min-height: 44px; padding: 4px 8px; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .3); }
.wn-suggest { margin: 4px 0 0; padding: 4px; list-style: none; max-height: 16rem; overflow-y: auto; border: 1px solid var(--er-line); background: var(--er-panel-2, #1a1012); }
.wn-suggest button { display: block; width: 100%; padding: 4px 6px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.wn-suggest button:hover, .wn-suggest button:focus-visible { background: rgba(212, 175, 55, .1); outline: none; box-shadow: inset 0 0 0 1px var(--er-gold); }
.wn-suggest li.tool-muted { padding: 8px; }
.wn-reasons { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.wn-reasons .tool-field { width: 100%; }
.wn-reason { cursor: pointer; font: inherit; font-size: 14px; }
.wn-reason:hover, .wn-reason:focus-visible { border-color: var(--er-gold); color: var(--er-gold-pale); outline: none; }
.wn-counter { align-self: flex-end; font-size: 13px; color: var(--er-faint); }
.wn-reason-cell { display: block; width: 100%; min-width: 0; padding: 0; border: 0; background: none; color: var(--er-text-soft); font: inherit; text-align: left; cursor: pointer; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wn-reason-cell:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.wn-actions { display: inline-flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.wn-detail { display: flex; flex-direction: column; gap: 8px; }
.wn-detail-text { margin: 0; white-space: pre-line; }
.wn-detail-actions { display: flex; gap: 6px; flex-wrap: wrap; }
@media (max-width: 720px) {
  .wn-grid2 { grid-template-columns: 1fr; }
  .wn-author { max-width: none; }
}
</style>
