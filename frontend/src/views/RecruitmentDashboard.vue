<template>
  <div class="rd-page">
    <main class="rd-main" :aria-busy="loading ? 'true' : 'false'">
      <!-- En-tête : sur-titre, titre gravé, périmètre, onglets du groupe Statistiques -->
      <header class="rd-head">
        <div class="rd-head-title">
          <Kicker size="lg">Statistiques · Recrutement</Kicker>
          <h1 class="rd-title er-carved">Le tableau du recrutement</h1>
          <p v-if="restricted" class="rd-lead">
            Tu vois <strong>tes recrues</strong><template v-if="data.access.recruiter"> ({{ data.access.recruiter.pseudo }})</template>
            et ta place au classement. Les chiffres des autres recruteurs restent privés.
          </p>
          <p v-else class="rd-lead">Qui arrive, qui reste, et ce que deviennent nos recrues, recruteur par recruteur.</p>
        </div>
        <StatsTabs current="recruitment" :recruitment-access="tabAccess" />
      </header>

      <!-- Semaine affichée, période, réglages des Meneurs -->
      <div class="rd-toolbar">
        <div class="rd-week" role="group" aria-label="Semaine affichée">
          <button type="button" class="rd-week-btn" aria-label="Semaine précédente" :disabled="!data" @click="shiftWeek(-1)">‹</button>
          <span class="rd-week-label" aria-live="polite">{{ data ? weekTitle(data.week) : '…' }}</span>
          <button type="button" class="rd-week-btn" aria-label="Semaine suivante" :disabled="!data || data.week.isCurrent" @click="shiftWeek(1)">›</button>
        </div>
        <button v-if="data && !data.week.isCurrent" type="button" class="rd-btn" @click="setWeek(null)">Cette semaine</button>
        <span class="rd-filter-label" aria-hidden="true">Période</span>
        <SegmentedButtons v-model="months" :options="PERIOD_OPTIONS" aria-label="Période des statistiques par recruteur et des départs" />
        <button
          v-if="data?.access.canConfigure"
          type="button"
          class="rd-btn rd-settings-btn"
          :aria-expanded="showSettings ? 'true' : 'false'"
          aria-controls="rd-settings"
          @click="showSettings = !showSettings"
        >
          Réglages <span aria-hidden="true">{{ showSettings ? '▴' : '▾' }}</span>
        </button>
      </div>

      <!-- Réglages réservés aux Meneurs : ce que voient les Enrôleurs, recruteurs partis -->
      <FramePanel v-if="data?.access.canConfigure && showSettings" id="rd-settings" variant="pierre" still class="rd-settings">
        <Kicker>Réglages des Meneurs</Kicker>
        <label class="rd-setting">
          <span>Ce que voient les Enrôleurs</span>
          <ErSelect
            v-model="adminScope"
            class="rd-scope"
            trigger-class="er-stone-in rd-select"
            :disabled="savingScope"
            :options="[{ value: 'own', label: 'leurs recrues et leur place au classement' }, { value: 'all', label: 'toute la page' }, { value: 'none', label: 'rien (pas d’accès)' }]"
            @change="saveScope"
          />
        </label>
        <label class="rd-setting rd-setting--check">
          <input v-model="hideDeparted" type="checkbox" :disabled="savingHide" @change="saveHideDeparted" />
          <span>Masquer les recruteurs partis des statistiques</span>
        </label>
        <span class="rd-saved" role="status">{{ scopeSaved ? 'Enregistré.' : 'Enregistré automatiquement.' }}</span>
      </FramePanel>

      <p v-if="error" class="rd-error" role="alert">
        {{ error }}
        <button type="button" class="rd-btn" @click="load">Réessayer</button>
      </p>

      <div v-if="loading && !data" class="rd-loading" role="status">Chargement du tableau du recrutement…</div>

      <template v-if="data">
        <div class="rd-grid rd-grid--top">
          <WeekKpis :week="data.week" :restricted="restricted" />
          <Leaderboard
            :entries="data.leaderboard.entries || []"
            :mine="data.leaderboard.mine"
            :restricted="restricted"
            :since="data.retentionSince"
            :months="data.filters.months"
          />
        </div>
        <RecruiterTable :rows="data.recruiters" :milestones="data.milestones" :restricted="restricted" :since="data.retentionSince" />
        <div class="rd-grid rd-grid--halves">
          <Watchlist :items="data.watchlist" :days="data.watchDays" />
          <DepartureHistogram :departures="data.departures" :months="data.filters.months" />
        </div>
        <CohortTable :cohorts="data.cohorts" :milestones="data.milestones" :since="data.retentionSince" />
      </template>
    </main>
  </div>
</template>

<script setup>
// « Le tableau du recrutement » (spec 07). Le périmètre (toute la page, ses seules recrues, ou
// rien) est décidé par le serveur (RecruitmentAccess) : la page n'affiche que ce qu'il renvoie.
// Le mode TV a été supprimé (décision du 10 décembre 2026).
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, onMounted, ref, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import StatsTabs from '@/components/charts/StatsTabs.vue';
import WeekKpis from '@/components/recruitment/WeekKpis.vue';
import Leaderboard from '@/components/recruitment/Leaderboard.vue';
import RecruiterTable from '@/components/recruitment/RecruiterTable.vue';
import Watchlist from '@/components/recruitment/Watchlist.vue';
import CohortTable from '@/components/recruitment/CohortTable.vue';
import DepartureHistogram from '@/components/recruitment/DepartureHistogram.vue';
import { fetchRecruitmentDashboard, updateAdminScope, updateHideDepartedRecruiters } from '@/services/recruitmentApi';
import { shiftIsoWeek } from '@/utils/dashboardFormat';
import { weekTitle } from '@/utils/recruitment';

const PERIOD_OPTIONS = [
  { value: 3, label: '3 mois' },
  { value: 6, label: '6 mois' },
  { value: 12, label: '12 mois' },
  { value: 0, label: 'Depuis toujours' },
];

const data = ref(null);
const loading = ref(false);
const error = ref('');
const denied = ref(false);
const week = ref(null); // null = semaine en cours
const months = ref(12);
const showSettings = ref(false);
const adminScope = ref('own');
const savingScope = ref(false);
const scopeSaved = ref(false);
const hideDeparted = ref(false);
const savingHide = ref(false);

const restricted = computed(() => data.value?.access.scope === 'own');
// L'onglet « Recrutement » reste affiché pendant le chargement ; il disparaît sur un refus.
const tabAccess = computed(() => (data.value ? data.value.access.scope : denied.value ? null : 'own'));

let requestId = 0;
async function load() {
  const id = ++requestId;
  loading.value = true;
  error.value = '';
  try {
    const result = await fetchRecruitmentDashboard({ week: week.value, months: months.value });
    if (id !== requestId) return;
    data.value = result;
    denied.value = false;
    adminScope.value = result.access.adminScope;
    hideDeparted.value = result.access.hideDepartedRecruiters;
  } catch (e) {
    if (id !== requestId) return;
    denied.value = e.response?.status === 403;
    error.value = denied.value
      ? 'Tu n’as pas accès au tableau du recrutement.'
      : 'Impossible de charger le tableau du recrutement.';
  } finally {
    if (id === requestId) loading.value = false;
  }
}
watch(months, load);

function setWeek(value) {
  week.value = value;
  load();
}

function shiftWeek(offset) {
  setWeek(shiftIsoWeek(data.value?.filters.week, offset));
}

let savedTimer = null;
function flashSaved() {
  scopeSaved.value = true;
  clearTimeout(savedTimer);
  savedTimer = setTimeout(() => { scopeSaved.value = false; }, 2000);
}

async function saveScope() {
  savingScope.value = true;
  scopeSaved.value = false;
  try {
    await updateAdminScope(adminScope.value);
    flashSaved();
  } catch {
    error.value = 'Le réglage d’accès n’a pas pu être enregistré.';
    adminScope.value = data.value.access.adminScope;
  } finally {
    savingScope.value = false;
  }
}

// Recharge le tableau : le classement et le tableau par recruteur changent.
async function saveHideDeparted() {
  savingHide.value = true;
  scopeSaved.value = false;
  try {
    await updateHideDepartedRecruiters(hideDeparted.value);
    await load();
    flashSaved();
  } catch {
    error.value = 'Le réglage des recruteurs partis n’a pas pu être enregistré.';
    hideDeparted.value = data.value.access.hideDepartedRecruiters;
  } finally {
    savingHide.value = false;
  }
}

onMounted(() => {
  document.title = 'Le tableau du recrutement · Erebor';
  load();
});
</script>

<style scoped>
.rd-page {
  min-height: 100%;
  background: var(--er-bg-glow), var(--er-bg);
  color: var(--er-text);
  font-family: var(--er-font-body);
}
/* Royaume : la chaîne de montagnes derrière le titre, comme sur la page Statistiques. */
[data-theme='royaume'] .rd-page {
  background: url('@/assets/textures/montagnes.webp') center -40px / 2400px auto no-repeat;
}
.rd-main {
  max-width: 1340px;
  margin: 0 auto;
  padding: 22px 40px 72px;
  display: flex;
  flex-direction: column;
  gap: 20px;
}
.rd-main[aria-busy='true'] > .rd-grid,
.rd-main[aria-busy='true'] > section { opacity: .7; }

.rd-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px 24px; }
.rd-head-title { display: flex; flex-direction: column; gap: 8px; }
.rd-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: clamp(32px, 4.4vw, 50px);
  line-height: 1.05;
  text-wrap: balance;
}
.rd-lead { margin: 0; max-width: 760px; font-size: 19px; color: var(--er-text-soft); }
.rd-lead strong { color: var(--er-gold-pale); font-weight: 700; }

/* Barre d'outils */
.rd-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.rd-week {
  display: inline-grid;
  grid-template-columns: 44px minmax(13rem, auto) 44px;
  align-items: center;
  min-height: 44px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
}
.rd-week-btn {
  width: 44px;
  height: 42px;
  border: 0;
  background: transparent;
  color: var(--er-gold-pale);
  font-size: 24px;
  line-height: 1;
  cursor: pointer;
}
.rd-week-btn:disabled { opacity: .35; cursor: default; }
.rd-week-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.rd-week-label { font-family: var(--er-font-display); font-size: 15px; text-align: center; white-space: nowrap; }
.rd-filter-label {
  margin-left: 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .16em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.rd-settings-btn { margin-left: auto; }

.rd-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 14px;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  color: var(--er-text);
  font: inherit;
  font-size: 15px;
  white-space: nowrap;
  cursor: pointer;
}
.rd-btn:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.rd-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

/* Réglages des Meneurs */
.rd-settings { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 24px; padding: 14px 20px; }
.rd-setting { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 10px; font-size: 16px; }
.rd-scope { display: inline-block; min-width: 320px; max-width: 100%; vertical-align: middle; }
:deep(.rd-select) { min-height: 40px; padding: 0 10px; font-size: 15px; }
:deep(.rd-select:focus-visible) { outline: 2px solid var(--ring); outline-offset: 1px; }
.rd-setting--check { cursor: pointer; }
.rd-setting--check input { width: 18px; height: 18px; accent-color: var(--er-gold); cursor: pointer; }
.rd-saved { font-size: 14px; color: var(--er-faint); }

.rd-error {
  margin: 0;
  padding: 10px 14px;
  border-left: 3px solid var(--er-red-bright);
  background: color-mix(in srgb, var(--er-red) 22%, transparent);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}
.rd-loading { padding: 48px 0; text-align: center; color: var(--er-muted); }

.rd-grid { display: grid; gap: 20px; align-items: stretch; }
.rd-grid--top { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
.rd-grid--halves { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; }

@media (max-width: 1100px) {
  .rd-grid--top, .rd-grid--halves { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 767px) {
  .rd-main { padding: 16px 16px 56px; gap: 16px; }
  .rd-lead { font-size: 17px; }
  .rd-week { width: 100%; grid-template-columns: 44px minmax(0, 1fr) 44px; }
  .rd-week-label { white-space: normal; font-size: 14px; }
  .rd-filter-label { margin-left: 0; flex-basis: 100%; }
  .rd-settings-btn { margin-left: 0; }
  .rd-settings { padding: 12px 14px; }
}
</style>

<!-- Pièces communes aux blocs du tableau (components/recruitment/*) -->
<style>
.rc-h2 { margin: 0; font-family: var(--er-font-display); font-weight: 600; font-size: 24px; color: var(--er-text); }
.rc-note { margin: 0; font-size: 14px; color: var(--er-faint); }
.rc-empty { margin: 0; padding: 12px 0; color: var(--er-muted); }
.rc-portrait { flex: none; border-radius: 50%; object-fit: cover; }
.rc-badge,
.rc-tag {
  display: inline-flex;
  align-items: center;
  min-height: 24px;
  padding: 0 8px;
  border: 1px solid;
  font-size: 13px;
  line-height: 1.2;
  white-space: nowrap;
}
.rc-badge,
.rc-tag--gold {
  border-color: color-mix(in srgb, var(--er-gold) 55%, transparent);
  background: color-mix(in srgb, var(--er-gold) 16%, transparent);
  color: var(--er-gold-pale);
}
.rc-tag--red {
  border-color: color-mix(in srgb, var(--er-chart-out) 70%, transparent);
  background: color-mix(in srgb, var(--er-chart-out) 20%, transparent);
  color: var(--er-text);
}
@media (max-width: 640px) { .rc-h2 { font-size: 21px; } }
</style>
