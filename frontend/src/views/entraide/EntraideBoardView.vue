<template>
  <div class="en-page">
    <header class="en-hero">
      <Kicker size="lg">Entraide</Kicker>
      <h1 class="en-h1 er-carved">Le tableau des demandes</h1>
      <p class="en-intro">
        Un donjon à faire, un succès à tenter, un craft à trouver : poste ta demande, la guilde s'inscrit.
        Chaque nouvelle demande est aussi annoncée dans #entraide sur Discord.
      </p>
    </header>

    <EntraideTabs />

    <section class="eb-filters" aria-label="Filtres du tableau">
      <div class="en-seg eb-scroll" role="group" aria-label="Type de demande">
        <button type="button" :aria-pressed="type === null" @click="type = null">Toutes</button>
        <button v-for="t in TYPES" :key="t.code" type="button" :aria-pressed="type === t.code" @click="type = t.code">{{ t.filter }}</button>
      </div>
      <div class="en-seg eb-scroll" role="group" aria-label="Quand">
        <button v-for="w in WHEN_FILTERS" :key="w.code" type="button" :aria-pressed="when === w.code" @click="when = w.code">{{ w.label }}</button>
      </div>
      <button type="button" class="en-toggle" :aria-pressed="match" @click="match = !match">
        <StateIcon icon="check" :size="14" /> Me correspond
      </button>
      <label class="eb-search">
        <span class="pf-sr-only">Chercher une demande</span>
        <input v-model="search" type="search" class="pf-input" placeholder="Chercher un donjon, un métier…" maxlength="80" />
      </label>
    </section>

    <p class="en-note eb-help">
      <template v-if="!loading && !error">{{ total }} demande{{ total > 1 ? 's' : '' }} {{ filtered ? 'trouvée' : 'ouverte' }}{{ total > 1 ? 's' : '' }} · </template>
      « Me correspond » croise la demande avec ton profil : donjons que tu fais passer ou où tu es partant, tes métiers, tes créneaux.
    </p>

    <p v-if="error" class="en-state" role="alert">{{ error }} <button type="button" class="pf-link" @click="load">Réessayer</button></p>
    <p v-else-if="loading && !items.length" class="en-state">Chargement des demandes…</p>
    <div v-else-if="!items.length" class="en-state eb-empty">
      <p class="en-text">{{ filtered ? 'Aucune demande ne correspond à ces filtres.' : 'Aucune demande ouverte pour le moment.' }}</p>
      <div class="eb-empty-actions">
        <button v-if="filtered" type="button" class="pf-btn" @click="reset">Retirer les filtres</button>
        <ButtonRoyal to="/entraide/poster" size="sm">Poster la première demande</ButtonRoyal>
      </div>
    </div>
    <div v-else class="eb-grid" :aria-busy="loading">
      <HelpRequestCard v-for="r in items" :key="r.id" :request="r" />
    </div>

    <p class="en-note eb-foot">
      Les demandes datées se ferment {{ DATED_EXPIRY_HOURS }} heures après l'heure prévue ; « dès que possible », après {{ ASAP_EXPIRY_DAYS }} jours.
      Tes propres demandes sont dans « Mes demandes ».
    </p>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import EntraideTabs from '@/components/entraide/EntraideTabs.vue';
import HelpRequestCard from '@/components/entraide/HelpRequestCard.vue';
import { helpRequests, entraideError } from '@/services/entraideApi';
import { ASAP_EXPIRY_DAYS, DATED_EXPIRY_HOURS, TYPES, WHEN_FILTERS } from '@/utils/entraide';
import '@/components/entraide/entraide.css';

// M1 : le tableau des demandes ouvertes des autres membres. Les filtres vivent dans l'adresse
// (?type=DONJON&quand=TODAY&moi=1&q=…) pour survivre au retour depuis une demande.
const route = useRoute();
const router = useRouter();

const type = ref(TYPES.some((t) => t.code === route.query.type) ? route.query.type : null);
const when = ref(WHEN_FILTERS.some((w) => w.code === route.query.quand) ? route.query.quand : 'ALL');
const match = ref(route.query.moi === '1');
const search = ref(typeof route.query.q === 'string' ? route.query.q : '');

const items = ref([]);
const total = ref(0);
const loading = ref(true);
const error = ref('');
const filtered = computed(() => type.value !== null || when.value !== 'ALL' || match.value || search.value.trim() !== '');

let requestId = 0;
async function load() {
  const id = ++requestId;
  loading.value = true;
  error.value = '';
  try {
    const params = { when: when.value };
    if (type.value) params.type = type.value;
    if (match.value) params.match = 1;
    if (search.value.trim()) params.q = search.value.trim();
    const data = await helpRequests.board(params);
    if (id !== requestId) return; // une réponse plus récente est déjà là
    items.value = data.items;
    total.value = data.total;
  } catch (e) {
    if (id === requestId) error.value = entraideError(e, 'Le tableau n’a pas pu être chargé.');
  } finally {
    if (id === requestId) loading.value = false;
  }
}

function syncQuery() {
  const query = {};
  if (type.value) query.type = type.value;
  if (when.value !== 'ALL') query.quand = when.value;
  if (match.value) query.moi = '1';
  if (search.value.trim()) query.q = search.value.trim();
  router.replace({ query });
}

function reset() {
  type.value = null;
  when.value = 'ALL';
  match.value = false;
  search.value = '';
}

watch([type, when, match], () => { syncQuery(); load(); });

// La recherche part 300 ms après la dernière frappe.
let timer = null;
watch(search, () => {
  clearTimeout(timer);
  timer = setTimeout(() => { syncQuery(); load(); }, 300);
});
onBeforeUnmount(() => clearTimeout(timer));

load();
</script>

<style scoped>
.eb-filters { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 22px; }
.eb-search { flex: 1 1 190px; min-width: 0; }
.eb-help { margin: 12px 0 26px; }
.eb-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 28px 22px; }
.eb-grid[aria-busy='true'] { opacity: .6; }
.eb-empty { display: flex; flex-direction: column; align-items: center; gap: 14px; }
.eb-empty-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
.eb-foot { margin-top: 28px; }

@media (max-width: 1100px) {
  .eb-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 760px) {
  /* Filtres en pastilles qui défilent */
  .eb-filters { flex-wrap: nowrap; flex-direction: column; gap: 10px; margin-top: 16px; }
  .eb-scroll { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; max-width: 100%; }
  .eb-scroll::-webkit-scrollbar { display: none; }
  .eb-filters .en-toggle { align-self: flex-start; }
  .eb-search { flex: none; }
  .eb-grid { grid-template-columns: minmax(0, 1fr); gap: 24px; }
}
</style>
