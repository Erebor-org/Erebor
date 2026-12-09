<template>
  <div class="rg-page">
    <main class="rg-main">
      <RegistreHeader
        :tiers="tiers"
        :counts="tierCounts"
        :active-count="active.length"
        :active-tier="filters.tier"
        :hovered="hoveredTier"
        :hint="hint"
        @toggle-tier="toggleTier"
        @hover-tier="hoveredTier = $event"
      />

      <ArmyHall3D
        v-if="active.length"
        :members="active"
        :visible-ids="visibleIds"
        :tiers="tiers"
        :active-tier="filters.tier"
        :hovered-tier="hoveredTier"
        :selected-id="sheetId"
        @open="openFromHall"
        @toggle-tier="toggleTier"
        @hover-tier="hoveredTier = $event"
      />

      <ClassFrieze :members="active" :active="filters.cls" @toggle="toggleClass" />
      <FriezeDivider />

      <RegistreToolbar
        v-model:tab="tab"
        v-model:archived-q="archivedQ"
        :view="view"
        :filters="filters"
        :chips="chips"
        :counts="{ active: active.length, archived: archived.length }"
        :found="tab === 'active' ? filtered.length : archivedList.length"
        :recruiters="recruiters"
        :rank-options="rankOptions"
        :tiers="tiers"
        :can-view-warnings="canViewWarnings && warningsLoaded"
        :can-see-ghosts="canSeeGhosts && ghostsLoaded"
        @update:view="setView"
        @set="(key, value) => { filters[key] = value; }"
        @clear="clear"
        @clear-all="clearAll"
      >
        <template #actions>
          <div class="rg-actions">
            <template v-if="canManage">
              <ButtonRoyal size="sm" @click="enrolOpen = true">+ Inscrire un membre</ButtonRoyal>
              <ButtonRoyal size="sm" variant="secondary" @click="openMuleForm(null)">+ Ajouter une mule</ButtonRoyal>
            </template>
            <RegistreTools />
          </div>
        </template>
      </RegistreToolbar>

      <p v-if="error" class="rg-state rg-state--error" role="alert">
        {{ error }}
        <button type="button" class="rg-retry" @click="load">Réessayer</button>
      </p>
      <p v-else-if="loading" class="rg-state" role="status">Ouverture du registre…</p>

      <template v-else>
        <p v-if="!shown.length" class="rg-state">
          {{ tab === 'active' ? 'Aucun membre ne correspond à ces filtres.' : 'Aucun membre archivé ne correspond à cette recherche.' }}
        </p>
        <ul v-else-if="view === 'cards'" class="rg-grid" :aria-label="tab === 'active' ? 'Membres actifs' : 'Membres archivés'">
          <li v-for="m in visible" :key="m.id" class="rg-cell">
            <MemberSlab :member="m" @open="openSheet" />
            <button v-if="m.isArchived && canManage" type="button" class="rg-return" :aria-label="`Réintégrer ${m.pseudo}`" @click="askReturn(m)">Réintégrer</button>
          </li>
        </ul>
        <MemberTable
          v-else
          :members="shown"
          :show-warnings="tab === 'active' && canViewWarnings && warningsLoaded"
          :show-ghosts="tab === 'active' && canSeeGhosts && ghostsLoaded"
          :label="tab === 'active' ? 'Membres actifs' : 'Membres archivés'"
          :action-label="tab === 'archived' && canManage ? 'Réintégrer' : ''"
          @open="openSheet"
          @action="askReturn"
        />
        <div v-if="view === 'cards' && visible.length < shown.length" class="rg-more">
          <ButtonRoyal variant="secondary" @click="limit += PAGE">
            Afficher {{ Math.min(PAGE, shown.length - visible.length) }} de plus
          </ButtonRoyal>
          <span class="rg-more-count">{{ visible.length }} sur {{ shown.length }}</span>
        </div>
      </template>

      <FriezeDivider />
    </main>

    <MemberSheet
      :member="sheetMember"
      :index="sheetIndex"
      :total="sheetList.length"
      :tiers="tiers"
      @close="sheetId = null"
      @prev="step(-1)"
      @next="step(1)"
      @select="sheetId = $event"
      @add-mule="openMuleForm"
    />

    <template v-if="canManage">
      <EnrolmentBook :open="enrolOpen" :tiers="tiers" @close="enrolOpen = false" @open="openCreated" />
      <MuleForm :open="muleOpen" :main-member="muleMain" @close="muleOpen = false" @added="muleOpen = false" />
      <RegistreDialog :open="!!returning" :labelledby="'rg-return-title'" close-label="Annuler" @close="returning = null">
        <h2 id="rg-return-title" class="rg-dialog-title">Réintégrer {{ returning?.pseudo }} ?</h2>
        <p class="rg-dialog-body">{{ returning?.pseudo }} revient dans le registre actif, avec ses mules. Sa date d’arrivée et son historique sont gardés.</p>
        <div class="rg-dialog-actions">
          <button type="button" class="rg-dialog-btn" @click="returning = null">Annuler</button>
          <button type="button" class="rg-dialog-btn rg-dialog-btn--ink" :disabled="busy" @click="confirmReturn">Réintégrer</button>
        </div>
      </RegistreDialog>
    </template>
    <RegistreToasts />

    <button v-show="showTop" type="button" class="rg-top" aria-label="Revenir en haut de la page" @click="toTop">↑</button>
  </div>
</template>

<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, provide, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import RegistreHeader from '@/components/registre/RegistreHeader.vue';
import ClassFrieze from '@/components/registre/ClassFrieze.vue';
import FriezeDivider from '@/components/registre/FriezeDivider.vue';
import RegistreToolbar from '@/components/registre/RegistreToolbar.vue';
import MemberSlab from '@/components/registre/MemberSlab.vue';
import MemberTable from '@/components/registre/MemberTable.vue';
import MemberSheet from '@/components/registre/MemberSheet.vue';
import RegistreTools from '@/components/registre/RegistreTools.vue';
import RegistreToasts from '@/components/registre/RegistreToasts.vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import { REGISTRE_KEY, useRegistreActions } from '@/composables/useRegistreActions';
// Les formulaires de gestion ne sont chargés que pour qui peut s'en servir.
const EnrolmentBook = defineAsyncComponent(() => import('@/components/registre/EnrolmentBook.vue'));
const MuleForm = defineAsyncComponent(() => import('@/components/registre/MuleForm.vue'));
// La salle 3D (et Three.js) ne se chargent qu'à la demande.
const ArmyHall3D = defineAsyncComponent(() => import('@/components/registre/ArmyHall3D.vue'));
import { useRegistre } from '@/composables/useRegistre';
import { useRegistreFilters } from '@/composables/useRegistreFilters';
import { matchesQuery } from '@/utils/registre';

// Le registre (/membres) : en-tête et légende des paliers, salle 3D, frise des classes, barre
// d'outils et filtres, fiches ou tableau, archivés, fiche parchemin. Gestion (ROLE_ADMIN, le
// serveur reste juge) : enrôlement, ajout de mule, gestes de la fiche, réintégration, outils.
const PAGE = 24;
const VIEW_KEY = 'erebor-default-member-view';

const {
  members, active, archived, ranks, tiers, rankOrder, ghostRound, loading, error, load, refresh,
  canManage, canViewWarnings, canSeeGhosts,
} = useRegistre();
const { filters, filtered, chips, clear, clearAll, toggleTier, toggleClass } = useRegistreFilters({ active, tiers, rankOrder });

const tab = ref('active');
const archivedQ = ref('');
const view = ref(localStorage.getItem(VIEW_KEY) === 'list' ? 'table' : 'cards');
const limit = ref(PAGE);

function setView(value) {
  view.value = value;
  localStorage.setItem(VIEW_KEY, value === 'table' ? 'list' : 'cards');
}

// Les compteurs ne sont affichés que s'ils ont été chargés (null : refus ou erreur serveur).
const warningsLoaded = computed(() => active.value.some((m) => m.warnings !== null) || !active.value.length);
const ghostsLoaded = computed(() => active.value.some((m) => m.ghosts !== null) || !active.value.length);

const archivedList = computed(() => archived.value
  .filter((m) => matchesQuery(m, archivedQ.value, { withMules: false }))
  .sort((a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' })));
const shown = computed(() => (tab.value === 'active' ? filtered.value : archivedList.value));
const visible = computed(() => shown.value.slice(0, limit.value));
watch([filters, tab, archivedQ], () => { limit.value = PAGE; });

const tierCounts = computed(() => {
  const counts = {};
  active.value.forEach((m) => { if (m.tierName) counts[m.tierName] = (counts[m.tierName] || 0) + 1; });
  return counts;
});
const recruiters = computed(() => [...new Set(active.value.map((m) => m.recruiter?.pseudo).filter(Boolean))]
  .sort((a, b) => a.localeCompare(b, 'fr', { sensitivity: 'base' })));
const rankOptions = computed(() => {
  const present = new Set(active.value.map((m) => m.rank?.name).filter(Boolean));
  return ranks.value.map((r) => r.name).filter((n) => present.has(n));
});

// Fiche : on suit l'id, la position se recalcule dans la liste affichée. Un personnage
// estompé de la salle (hors filtre) s'ouvre seul, sans voisins.
const sheetId = ref(null);
const sheetList = computed(() => {
  if (sheetId.value === null || shown.value.some((m) => m.id === sheetId.value)) return shown.value;
  return active.value.filter((m) => m.id === sheetId.value);
});
const sheetIndex = computed(() => sheetList.value.findIndex((m) => m.id === sheetId.value));
const sheetMember = computed(() => (sheetIndex.value >= 0 ? sheetList.value[sheetIndex.value] : null));
const openSheet = (m) => { sheetId.value = m.id; };
// Lien direct vers une fiche (depuis les avertissements) : /membres?fiche={id}.
const route = useRoute();
watch(() => route.query.fiche, (v) => {
  const id = Number(v);
  if (Number.isInteger(id) && id > 0) sheetId.value = id;
}, { immediate: true });
function openFromHall(m) {
  tab.value = 'active';
  sheetId.value = m.id;
}
function step(delta) {
  const next = sheetList.value[sheetIndex.value + delta];
  if (next) sheetId.value = next.id;
}

// Gestion : gestes partagés par la fiche et les formulaires (API, toast, rechargement ciblé).
const actions = useRegistreActions({ refresh, active });
provide(REGISTRE_KEY, { ...actions, members, active, ghostRound, canManage, canViewWarnings, canSeeGhosts });

const enrolOpen = ref(false);
const muleOpen = ref(false);
const muleMain = ref(null);
function openMuleForm(member) {
  muleMain.value = member && !member.isArchived ? member : null;
  muleOpen.value = true;
}
function openCreated(id) {
  enrolOpen.value = false;
  tab.value = 'active';
  sheetId.value = id;
}

// Réintégrer depuis l'onglet Archivés, après confirmation.
const returning = ref(null);
const busy = ref(false);
const askReturn = (m) => { returning.value = m; };
async function confirmReturn() {
  const m = returning.value;
  if (!m) return;
  busy.value = true;
  const ok = await actions.unarchive(m);
  busy.value = false;
  if (ok) returning.value = null;
}

// Salle 3D : mêmes filtres que la liste (estompés hors filtre), survol des paliers partagé.
const hoveredTier = ref(-1);
const visibleIds = computed(() => (filtered.value.length < active.value.length ? new Set(filtered.value.map((m) => m.id)) : null));
const hint = 'Survole un personnage pour le reconnaître, clique pour ouvrir sa fiche. Un étendard ou un palier filtre son bataillon.';

// Retour en haut : le défilement se fait dans .app-scroll (App.vue).
const showTop = ref(false);
let scroller = null;
const onScroll = () => { showTop.value = scroller.scrollTop > 700; };
function toTop() {
  const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  scroller?.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
}

onMounted(() => {
  document.title = 'Le registre · Erebor';
  scroller = document.querySelector('.app-scroll');
  scroller?.addEventListener('scroll', onScroll, { passive: true });
  load();
});
onBeforeUnmount(() => scroller?.removeEventListener('scroll', onScroll));
</script>

<style scoped>
.rg-page {
  min-height: 100%;
  background: var(--er-bg-glow), var(--er-bg);
  color: var(--er-text);
  font-family: var(--er-font-body);
}
/* Royaume : la chaîne de montagnes derrière le titre et la salle (maquette registre, `.realm`),
   posée sur la pierre du fond de page. Illustration fixe, sans souris. */
[data-theme='royaume'] .rg-page {
  background: url('@/assets/textures/montagnes.webp') center -40px / 2400px auto no-repeat;
}
.rg-main {
  max-width: 1340px;
  margin: 0 auto;
  padding: 24px 40px 72px;
  display: flex;
  flex-direction: column;
  gap: 28px;
}
.rg-grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
  gap: 18px;
}
.rg-grid > li { display: flex; }
.rg-more { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.rg-more-count { font-size: 14px; color: var(--er-faint); }
.rg-state { margin: 0; padding: 32px 0; text-align: center; color: var(--er-muted); }
.rg-state--error { color: var(--er-red-bright); }
.rg-retry {
  margin-left: 12px;
  padding: 4px 12px;
  border: 1px solid var(--er-gold);
  background: transparent;
  color: var(--er-gold-light);
  font: inherit;
  cursor: pointer;
}
.rg-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; }
.rg-cell { flex-direction: column; gap: 6px; }
.rg-return {
  align-self: flex-end;
  padding: 4px 12px;
  border: 1px solid var(--er-gold);
  background: transparent;
  color: var(--er-gold-light);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.rg-return:hover { background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.rg-dialog-title { margin: 0 40px 8px 0; font-family: var(--er-font-display); font-size: 24px; color: var(--er-ink); }
.rg-dialog-body { margin: 0 0 18px; font-size: 16px; color: var(--er-ink-soft); }
.rg-dialog-actions { display: flex; justify-content: flex-end; gap: 8px; }
.rg-dialog-btn {
  padding: 8px 14px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.rg-dialog-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.rg-dialog-btn:disabled { opacity: .45; cursor: default; }
.rg-return:focus-visible, .rg-dialog-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.rg-top {
  position: fixed;
  right: 24px;
  bottom: 24px;
  z-index: 30;
  width: 44px;
  height: 44px;
  border: 1px solid var(--er-gold);
  background: var(--er-panel);
  color: var(--er-gold-light);
  font-size: 20px;
  cursor: pointer;
  box-shadow: var(--er-shadow-panel);
}
.rg-retry:focus-visible, .rg-top:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
@media (max-width: 767px) {
  .rg-main { padding: 16px 16px 56px; gap: 22px; }
  .rg-grid { grid-template-columns: 1fr; }
}
</style>
