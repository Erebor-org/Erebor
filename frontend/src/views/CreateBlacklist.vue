<template>
  <RegistreToolsLayout
    tool="blacklist"
    title="Liste noire"
    intro="Les personnes refusées dans la guilde, avec leurs autres personnages connus. Le registre bloque leur inscription."
    :counts="loading ? {} : { blacklist: entries.length }"
  >
    <div class="bl">
      <div class="tool-bar">
        <input
          v-model="query"
          type="search"
          class="er-stone-in tool-input"
          placeholder="Pseudo, mule ou compte Ankama…"
          aria-label="Rechercher dans la liste noire"
        />
        <span class="tool-bar-count" aria-live="polite">{{ countLabel }}</span>
        <ButtonRoyal size="sm" @click="openCreate">+ Inscrire sur la liste noire</ButtonRoyal>
      </div>

      <ToolPanel
        :open="form.open"
        :title="form.editing ? `Modifier ${form.editing.pseudo}` : 'Inscrire sur la liste noire'"
        :submit-label="form.editing ? 'Enregistrer' : 'Inscrire'"
        :submit-variant="form.editing ? 'primary' : 'danger'"
        :busy="form.busy"
        @close="closeForm"
        @submit="submitForm"
      >
        <div class="bl-grid2">
          <label class="tool-field">Pseudo *
            <input v-model="form.pseudo" class="er-stone-in tool-input" autocomplete="off" required />
          </label>
          <label class="tool-field">Compte Ankama *
            <input v-model="form.ankamaPseudo" class="er-stone-in tool-input" autocomplete="off" required />
          </label>
        </div>
        <label class="tool-field">Raison *
          <textarea v-model="form.reason" class="er-stone-in tool-input" rows="3" required />
        </label>

        <div class="bl-assoc">
          <span class="tool-field">Autres personnages connus (mules, alts)</span>
          <template v-if="form.editing">
            <div class="bl-chips">
              <span v-for="a in form.editing.associatedCharacters" :key="a.id" class="tool-chip">
                {{ a.pseudo }}<span v-if="a.ankamaPseudo" class="tool-muted"> · {{ a.ankamaPseudo }}</span>
              </span>
              <span v-if="!form.editing.associatedCharacters.length" class="tool-muted">Aucun personnage associé connu.</span>
            </div>
            <p class="tool-note">Les personnages associés s'ajoutent et se retirent dans le détail de la ligne.</p>
          </template>
          <template v-else>
            <div v-for="(a, i) in form.associated" :key="i" class="bl-assoc-row">
              <input v-model="a.pseudo" class="er-stone-in tool-input" placeholder="Pseudo du personnage" :aria-label="`Pseudo du personnage associé ${i + 1}`" />
              <input v-model="a.ankamaPseudo" class="er-stone-in tool-input" placeholder="Compte Ankama (facultatif)" :aria-label="`Compte Ankama du personnage associé ${i + 1}`" />
              <button type="button" class="tool-btn" :aria-label="`Retirer le personnage associé ${i + 1}`" @click="form.associated.splice(i, 1)">×</button>
            </div>
            <button type="button" class="tool-btn bl-add" @click="form.associated.push({ pseudo: '', ankamaPseudo: '' })">+ Ajouter un personnage associé</button>
          </template>
        </div>

        <p class="tool-note">Le pseudo et le compte Ankama, comme ceux des personnages associés, bloqueront toute inscription au registre.</p>
        <p v-if="form.error" class="tool-error" role="alert">{{ form.error }}</p>
      </ToolPanel>

      <ToolTable
        v-model:expanded="expanded"
        label="Liste noire"
        :columns="columns"
        :rows="filtered"
        :loading="loading"
        :error="loadError"
        loading-text="Ouverture de la liste noire…"
        :empty-text="entries.length ? 'Personne ne correspond à cette recherche.' : 'Personne n’est inscrit sur la liste noire.'"
        @retry="load"
      >
        <template #cell-who="{ row, toggle }">
          <button type="button" class="bl-who" :aria-expanded="isOpen(row)" @click="toggle">
            <strong>{{ row.pseudo }}</strong>
            <span class="tool-soft">{{ row.ankamaPseudo }}</span>
          </button>
        </template>
        <template #cell-reason="{ row, toggle }">
          <button type="button" class="bl-reason" :title="row.reason" @click="toggle">{{ row.reason }}</button>
        </template>
        <template #cell-assoc="{ row, toggle }">
          <button type="button" class="bl-count" :class="{ 'is-zero': !row.associatedCharacters.length }" @click="toggle">
            {{ row.associatedCharacters.length }}
            <span class="tl-sr">personnage(s) associé(s)</span>
          </button>
        </template>
        <template #cell-by="{ row }">
          <span v-if="row.createdBy" class="bl-by">
            {{ row.createdBy }}
            <span v-if="row.createdAt" class="tool-muted">{{ formatDate(row.createdAt) }}</span>
          </span>
          <span v-else class="tool-muted" title="Inscription antérieure au suivi de l'auteur">—</span>
        </template>
        <template #cell-actions="{ row, open, toggle }">
          <span class="bl-actions">
            <button type="button" class="tool-btn tool-btn--sm" :aria-expanded="open" @click="toggle">{{ open ? 'Réduire' : 'Détails' }}</button>
            <button type="button" class="tool-btn tool-btn--sm" :aria-label="`Modifier ${row.pseudo}`" @click="openEdit(row)">Modifier</button>
            <button type="button" class="tool-btn tool-btn--sm tool-btn--danger" :aria-label="`Retirer ${row.pseudo} de la liste noire`" @click="askDelete(row)">Retirer</button>
          </span>
        </template>

        <template #detail="{ row }">
          <div class="bl-detail">
            <div class="bl-detail-col">
              <span class="tool-field">Raison</span>
              <p class="bl-detail-reason">{{ row.reason }}</p>
              <p class="tool-note">
                <template v-if="row.createdBy">Inscrit par {{ row.createdBy }}<template v-if="row.createdAt"> le {{ formatDate(row.createdAt) }}</template>.</template>
                <template v-else>Inscription antérieure au suivi de l'auteur.</template>
              </p>
              <button type="button" class="tool-btn tool-btn--sm bl-self-start" @click="openEdit(row)">Modifier</button>
            </div>
            <div class="bl-detail-col">
              <span class="tool-field">Personnages associés</span>
              <span v-if="!row.associatedCharacters.length" class="tool-muted">Aucun personnage associé connu.</span>
              <div v-else class="bl-chips">
                <span v-for="a in row.associatedCharacters" :key="a.id" class="tool-chip">
                  {{ a.pseudo }}<span v-if="a.ankamaPseudo" class="tool-muted"> · {{ a.ankamaPseudo }}</span>
                  <button type="button" class="tool-chip-x" :aria-label="`Retirer ${a.pseudo} des personnages associés`" @click="removeAssociated(row, a)">×</button>
                </span>
              </div>
              <form class="bl-assoc-add" @submit.prevent="addAssociated(row)">
                <input v-model="draft(row).pseudo" class="er-stone-in tool-input" placeholder="Pseudo du personnage" aria-label="Pseudo du personnage associé" />
                <input v-model="draft(row).ankamaPseudo" class="er-stone-in tool-input" placeholder="Compte Ankama" aria-label="Compte Ankama du personnage associé (facultatif)" />
                <button type="submit" class="tool-btn" :disabled="!draft(row).pseudo.trim() || draft(row).busy">+ Ajouter</button>
              </form>
            </div>
          </div>
        </template>
      </ToolTable>
    </div>

    <ToolConfirm
      :open="!!toDelete"
      :title="toDelete ? `Retirer ${toDelete.pseudo} de la liste noire ?` : ''"
      confirm-label="Retirer"
      :busy="deleting"
      @cancel="toDelete = null"
      @confirm="confirmDelete"
    >
      <p v-if="toDelete?.associatedCharacters.length">
        Ses {{ toDelete.associatedCharacters.length }} personnage(s) associé(s) seront retirés aussi.
      </p>
      <p>Il pourra de nouveau être inscrit au registre.</p>
    </ToolConfirm>
  </RegistreToolsLayout>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolTable from '@/components/registre/tools/ToolTable.vue';
import ToolPanel from '@/components/registre/tools/ToolPanel.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { useToasts } from '@/composables/useToasts';
import { apiError } from '@/services/registreApi';
import {
  fetchBlacklist, createBlacklistEntry, updateBlacklistEntry, deleteBlacklistEntry,
  addBlacklistCharacter, removeBlacklistCharacter,
} from '@/services/blacklistApi';

// Outil « Liste noire » (spec 05 § 2 et § 10). Les droits : ROLE_ADMIN, vérifié par le serveur.
const { toast, toastError } = useToasts();

const entries = ref([]);
const loading = ref(true);
const loadError = ref('');
const query = ref('');
const expanded = ref([]);

const columns = [
  { key: 'who', label: 'Joueur', width: 'minmax(150px, 210px)' },
  { key: 'reason', label: 'Raison', width: 'minmax(0, 1fr)' },
  { key: 'assoc', label: 'Associés', width: '86px', half: true },
  { key: 'by', label: 'Inscrit par', width: 'minmax(110px, 150px)', half: true },
  { key: 'actions', label: 'Actions', width: '236px', align: 'right' },
];

const norm = (s) => (s || '').toLowerCase().trim();
const filtered = computed(() => {
  const q = norm(query.value);
  if (!q) return entries.value;
  return entries.value.filter((e) => [e.pseudo, e.ankamaPseudo, ...e.associatedCharacters.flatMap((a) => [a.pseudo, a.ankamaPseudo])]
    .some((v) => norm(v).includes(q)));
});
const countLabel = computed(() => (query.value.trim()
  ? `${filtered.value.length} sur ${entries.value.length}`
  : `${entries.value.length} inscrit${entries.value.length > 1 ? 's' : ''}`));
const isOpen = (row) => expanded.value.includes(row.id);

const dateFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
const formatDate = (iso) => dateFmt.format(new Date(iso));

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    entries.value = await fetchBlacklist();
  } catch (e) {
    loadError.value = apiError(e, 'Impossible d’ouvrir la liste noire.');
  } finally {
    loading.value = false;
  }
}
onMounted(load);

function replace(entry) {
  const i = entries.value.findIndex((e) => e.id === entry.id);
  if (i >= 0) entries.value[i] = entry;
}

// ── Inscrire, modifier ────────────────────────────────────────────────────
const form = reactive({ open: false, editing: null, pseudo: '', ankamaPseudo: '', reason: '', associated: [], error: '', busy: false });

function openCreate() {
  Object.assign(form, { open: true, editing: null, pseudo: '', ankamaPseudo: '', reason: '', associated: [], error: '' });
}
function openEdit(entry) {
  Object.assign(form, { open: true, editing: entry, pseudo: entry.pseudo, ankamaPseudo: entry.ankamaPseudo, reason: entry.reason, associated: [], error: '' });
}
function closeForm() {
  if (!form.busy) form.open = false;
}
async function submitForm() {
  const pseudo = form.pseudo.trim();
  const ankamaPseudo = form.ankamaPseudo.trim();
  const reason = form.reason.trim();
  if (!pseudo || !ankamaPseudo || !reason) {
    form.error = 'Le pseudo, le compte Ankama et la raison sont requis.';
    return;
  }
  form.busy = true;
  form.error = '';
  try {
    if (form.editing) {
      replace(await updateBlacklistEntry(form.editing.id, { pseudo, ankamaPseudo, reason }));
      toast(`${pseudo} a été mis à jour.`);
    } else {
      const associatedCharacters = form.associated
        .filter((a) => a.pseudo.trim())
        .map((a) => ({ pseudo: a.pseudo.trim(), ankamaPseudo: a.ankamaPseudo.trim() || null }));
      entries.value.push(await createBlacklistEntry({ pseudo, ankamaPseudo, reason, associatedCharacters }));
      toast(`${pseudo} est inscrit sur la liste noire.`);
    }
    form.busy = false;
    form.open = false;
  } catch (e) {
    form.error = apiError(e, 'L’enregistrement a échoué.');
    form.busy = false;
  }
}

// ── Personnages associés (dans la ligne dépliée) ──────────────────────────
const drafts = reactive({});
const draft = (row) => (drafts[row.id] ??= { pseudo: '', ankamaPseudo: '', busy: false });

async function addAssociated(row) {
  const d = draft(row);
  const pseudo = d.pseudo.trim();
  if (!pseudo) return;
  d.busy = true;
  try {
    replace(await addBlacklistCharacter(row.id, { pseudo, ankamaPseudo: d.ankamaPseudo.trim() || null }));
    d.pseudo = '';
    d.ankamaPseudo = '';
    toast(`${pseudo} est associé à ${row.pseudo}.`);
  } catch (e) {
    toastError(apiError(e, 'L’ajout du personnage associé a échoué.'));
  } finally {
    d.busy = false;
  }
}
async function removeAssociated(row, a) {
  try {
    replace(await removeBlacklistCharacter(row.id, a.id));
    toast(`${a.pseudo} n’est plus associé à ${row.pseudo}.`);
  } catch (e) {
    toastError(apiError(e, 'Le retrait du personnage associé a échoué.'));
  }
}

// ── Retirer de la liste noire ──────────────────────────────────────────────
const toDelete = ref(null);
const deleting = ref(false);
function askDelete(entry) {
  toDelete.value = entry;
}
async function confirmDelete() {
  const entry = toDelete.value;
  deleting.value = true;
  try {
    await deleteBlacklistEntry(entry.id);
    entries.value = entries.value.filter((e) => e.id !== entry.id);
    expanded.value = expanded.value.filter((k) => k !== entry.id);
    toast(`${entry.pseudo} est retiré de la liste noire.`);
    toDelete.value = null;
  } catch (e) {
    toastError(apiError(e, `Le retrait de ${entry.pseudo} a échoué.`));
  } finally {
    deleting.value = false;
  }
}
</script>

<style scoped>
.bl { display: flex; flex-direction: column; gap: 16px; }
.bl-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.bl-assoc { display: flex; flex-direction: column; gap: 8px; }
.bl-assoc-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; }
.bl-add { align-self: flex-start; }
.bl-chips { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }

/* Cellules cliquables (déplient la ligne), sans allure de bouton. */
.bl-who, .bl-reason, .bl-count {
  display: block;
  width: 100%;
  min-width: 0;
  padding: 0;
  border: 0;
  background: none;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.bl-who { display: flex; flex-direction: column; line-height: 1.25; }
.bl-who strong { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bl-who span { font-size: 14px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.bl-reason { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--er-text-soft); }
.bl-count { color: var(--er-gold-light); font-weight: 700; }
.bl-count.is-zero { color: var(--er-faint); font-weight: 400; }
.bl-who:focus-visible, .bl-reason:focus-visible, .bl-count:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.bl-by { display: flex; flex-direction: column; line-height: 1.25; }
.bl-by span { font-size: 13px; }
.bl-actions { display: inline-flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }

.bl-detail { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 20px; }
.bl-detail-col { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.bl-detail-reason { margin: 0; white-space: pre-line; }
.bl-self-start { align-self: flex-start; }
.bl-assoc-add { display: grid; grid-template-columns: 1fr 1fr auto; gap: 8px; }
.bl-assoc-add .tool-input { min-height: 40px; }
.tl-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 900px) {
  .bl-detail { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 720px) {
  .bl-grid2, .bl-assoc-row, .bl-assoc-add { grid-template-columns: minmax(0, 1fr); }
  .bl-assoc-row { border-left: 2px solid var(--er-line); padding-left: 8px; }
  .bl-actions { justify-content: stretch; width: 100%; }
  .bl-actions > * { flex: 1; }
  .bl-reason { white-space: normal; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
}
</style>
