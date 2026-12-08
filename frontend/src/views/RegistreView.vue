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
          <RouterLink to="/membres/gestion" class="rg-manage">
            {{ canManage ? 'Gérer les membres' : 'Vote fantôme et ancienne vue' }}
          </RouterLink>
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
          <li v-for="m in visible" :key="m.id"><MemberSlab :member="m" @open="openSheet" /></li>
        </ul>
        <MemberTable
          v-else
          :members="shown"
          :show-warnings="tab === 'active' && canViewWarnings && warningsLoaded"
          :show-ghosts="tab === 'active' && canSeeGhosts && ghostsLoaded"
          :label="tab === 'active' ? 'Membres actifs' : 'Membres archivés'"
          @open="openSheet"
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
    />

    <button v-show="showTop" type="button" class="rg-top" aria-label="Revenir en haut de la page" @click="toTop">↑</button>
  </div>
</template>

<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import RegistreHeader from '@/components/registre/RegistreHeader.vue';
import ClassFrieze from '@/components/registre/ClassFrieze.vue';
import FriezeDivider from '@/components/registre/FriezeDivider.vue';
import RegistreToolbar from '@/components/registre/RegistreToolbar.vue';
import MemberSlab from '@/components/registre/MemberSlab.vue';
import MemberTable from '@/components/registre/MemberTable.vue';
import MemberSheet from '@/components/registre/MemberSheet.vue';
// La salle 3D (et Three.js) ne se chargent qu'à la demande.
const ArmyHall3D = defineAsyncComponent(() => import('@/components/registre/ArmyHall3D.vue'));
import { useRegistre } from '@/composables/useRegistre';
import { useRegistreFilters } from '@/composables/useRegistreFilters';
import { matchesQuery } from '@/utils/registre';

// Le registre (/membres), consultation : en-tête et légende des paliers, frise des classes,
// barre d'outils et filtres, fiches ou tableau, archivés, fiche parchemin. Les gestes de
// gestion (enrôler, archiver, renommer, notes…) restent sur /membres/gestion jusqu'à l'étape 3.
const PAGE = 24;
const VIEW_KEY = 'erebor-default-member-view';

const { active, archived, ranks, tiers, rankOrder, loading, error, load, canManage, canViewWarnings, canSeeGhosts } = useRegistre();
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
function openFromHall(m) {
  tab.value = 'active';
  sheetId.value = m.id;
}
function step(delta) {
  const next = sheetList.value[sheetIndex.value + delta];
  if (next) sheetId.value = next.id;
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
[data-theme='royaume'] .rg-page { background: transparent; }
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
.rg-manage {
  font-size: 15px;
  color: var(--er-gold-light);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.rg-manage:hover { color: var(--er-gold-pale); }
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
.rg-retry:focus-visible, .rg-manage:focus-visible, .rg-top:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
@media (max-width: 767px) {
  .rg-main { padding: 16px 16px 56px; gap: 22px; }
  .rg-grid { grid-template-columns: 1fr; }
}
</style>
