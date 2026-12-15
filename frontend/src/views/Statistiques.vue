<template>
  <div class="sp-page">
    <Notification ref="notificationRef" />
    <main class="sp-main" :aria-busy="loading ? 'true' : 'false'">
      <!-- En-tête : sur-titre, titre gravé, accroche, onglets du groupe Statistiques -->
      <header class="sp-head">
        <div class="sp-head-title">
          <Kicker size="lg">Statistiques</Kicker>
          <h1 class="sp-title er-carved">Le recensement d’Erebor</h1>
          <p class="sp-lead">La guilde en chiffres : qui nous sommes, quelles classes nous jouons, comment nous grandissons.</p>
        </div>
        <StatsTabs current="overview" :recruitment-access="stats?.recruitmentAccess ?? null" />
      </header>

      <!-- Filtres : rang, recruteur, période d'arrivée ; ils se combinent -->
      <div class="sp-filters">
        <label class="sp-field">
          <span class="er-sr-only">Rang</span>
          <select v-model="roleId" class="er-stone-in sp-select">
            <option value="">Tous les rangs</option>
            <optgroup v-if="breakdown.tiers.length" label="Ancienneté">
              <option v-for="t in breakdown.tiers" :key="t.id" :value="String(t.id)">{{ t.name }}</option>
            </optgroup>
            <optgroup v-if="breakdown.functions.length" label="Fonction">
              <option v-for="f in breakdown.functions" :key="f.id" :value="String(f.id)">{{ f.name }}</option>
            </optgroup>
          </select>
        </label>
        <label class="sp-field">
          <span class="er-sr-only">Recruteur</span>
          <select v-model="recruiterId" class="er-stone-in sp-select">
            <option value="">Tous les recruteurs</option>
            <option v-for="r in recruiters" :key="r.id" :value="String(r.id)">{{ r.pseudo }}</option>
          </select>
        </label>
        <span class="sp-filter-label" aria-hidden="true">Arrivés</span>
        <SegmentedButtons v-model="period" :options="PERIODS" aria-label="Période d’arrivée" />
        <template v-if="period === 'custom'">
          <label class="sp-field">
            <span class="er-sr-only">Arrivés à partir du</span>
            <input v-model="customStart" type="date" class="er-stone-in sp-date" :max="customEnd || today" />
          </label>
          <span class="sp-to" aria-hidden="true">au</span>
          <label class="sp-field">
            <span class="er-sr-only">Arrivés jusqu’au</span>
            <input v-model="customEnd" type="date" class="er-stone-in sp-date" :min="customStart || undefined" :max="today" />
          </label>
        </template>
        <span class="sp-scope" role="status">{{ scopeText }}</span>
      </div>

      <div v-if="chips.length" class="sp-chips">
        <span v-for="c in chips" :key="c.key" class="sp-chip">
          {{ c.label }}
          <button type="button" class="sp-chip-x" :aria-label="`Retirer le filtre ${c.label}`" @click="c.clear">×</button>
        </span>
        <button type="button" class="sp-btn sp-btn--sm" @click="clearAll">Tout effacer</button>
      </div>

      <div v-if="loading && !stats" class="sp-loading" role="status">Chargement du recensement…</div>

      <p v-else-if="loadError && !stats" class="sp-error" role="alert">
        Les statistiques n’ont pas pu être chargées.
        <button type="button" class="sp-btn sp-btn--sm" @click="load">Réessayer</button>
      </p>

      <template v-else-if="stats">
        <p v-if="!stats.totalCharacters" class="sp-empty">
          Aucun membre ne correspond à ces filtres.
          <button v-if="chips.length" type="button" class="sp-btn sp-btn--sm" @click="clearAll">Tout effacer</button>
        </p>

        <!-- Chiffres clés -->
        <section class="sp-kpis" aria-label="Chiffres clés">
          <FramePanel v-for="k in kpis" :key="k.key" variant="pierre" still class="sp-kpi">
            <span class="sp-kpi-label">{{ k.label }}</span>
            <strong class="sp-kpi-value er-carved">{{ k.value }}</strong>
            <span class="sp-kpi-note">{{ k.note }}</span>
          </FramePanel>
        </section>

        <div class="sp-split">
          <!-- Les paliers d'ancienneté (cliquables) et les rangs de fonction -->
          <ChartPanel title="Les paliers d’ancienneté" hint="Clique un palier pour filtrer la page." :table="tierTable">
            <BarRows
              :items="tierItems"
              aria-label="Membres par palier d’ancienneté"
              interactive
              label-width="10rem"
              :round="false"
              @select="toggleRank($event.id)"
            />
            <template #footer>
              <div v-if="breakdown.functions.length" class="sp-functions">
                <Kicker>Rangs de fonction</Kicker>
                <div class="sp-function-list">
                  <button
                    v-for="f in breakdown.functions"
                    :key="f.id"
                    type="button"
                    class="sp-function"
                    :class="{ 'is-active': roleId === String(f.id) }"
                    :aria-pressed="roleId === String(f.id) ? 'true' : 'false'"
                    @click="toggleRank(f.id)"
                  >
                    <img v-if="rankLogo(f.rank)" :src="rankLogo(f.rank)" alt="" width="26" height="26" />
                    {{ f.name }}
                    <strong>{{ f.count }}</strong>
                  </button>
                </div>
              </div>
            </template>
          </ChartPanel>

          <!-- Les figures de la guilde -->
          <FramePanel as="section" variant="pierre" still class="sp-records" aria-labelledby="sp-records-title">
            <h2 id="sp-records-title" class="sp-h2">Les figures de la guilde</h2>
            <dl v-if="records.length" class="sp-record-list">
              <div v-for="r in records" :key="r.key" class="sp-record">
                <dt>{{ r.title }}</dt>
                <dd>
                  <!-- Un membre ouvre sa fiche ; une classe n'est pas un membre (spec 10.1, § 10). -->
                  <MemberPortrait :character-id="r.characterId || null" :pseudo="r.name"><img :src="r.img" alt="" width="42" height="42" class="sp-record-img" /></MemberPortrait>
                  <span class="sp-record-text">
                    <strong>{{ r.name }}</strong>
                    <span>{{ r.detail }}</span>
                  </span>
                </dd>
              </div>
            </dl>
            <p v-else class="sp-note">Personne dans ce périmètre.</p>
          </FramePanel>
        </div>

        <!-- Les classes -->
        <ChartPanel
          title="Les classes"
          hint="Personnages principaux seulement. Survole une classe pour la mettre en avant."
          :table="classTable"
        >
          <BarRows :items="classItems" aria-label="Membres par classe" :columns="2" flow="column" label-width="7.5rem" />
        </ChartPanel>

        <div class="sp-split">
          <!-- Arrivées et départs, mois par mois -->
          <ChartPanel title="Arrivées et départs, mois par mois" :table="flowTable">
            <template #aside>
              <span class="sp-legend">
                <span class="sp-legend-item"><span class="sp-swatch sp-swatch--in"></span>Arrivées · {{ flowSum.arrivals }}</span>
                <span class="sp-legend-item"><span class="sp-swatch sp-swatch--out"></span>Départs · {{ flowSum.tracked ? flowSum.departures : '—' }}</span>
              </span>
            </template>
            <ColumnChart
              :categories="flowCategories"
              :series="flowSeries"
              :aria-label="flowAria"
              min-width="520px"
            />
            <template #footer>
              <p v-for="(n, i) in flowNotes" :key="i" class="sp-note">{{ n }}</p>
            </template>
          </ChartPanel>

          <!-- La taille des équipes (ex-« Butins ») -->
          <ChartPanel title="La taille des équipes" hint="Combien de personnages joue chaque membre, mules comprises." :table="teamTable">
            <BarRows :items="teamItems" aria-label="Membres par taille d’équipe" label-width="6rem" />
          </ChartPanel>
        </div>

        <!-- Les recruteurs -->
        <ChartPanel title="Les recruteurs" :table="recruiterTable">
          <template #aside>
            <RouterLink v-if="stats.recruitmentAccess" to="/recrutement" class="sp-btn sp-btn--sm">Tableau du recrutement →</RouterLink>
          </template>
          <BarRows
            v-if="recruiterItems.length"
            :items="recruiterItems"
            aria-label="Recrues encore présentes, par recruteur"
            :columns="2"
            flow="row"
            label-width="7rem"
          />
          <p v-else class="sp-note">Aucune donnée de recrutement.</p>
          <template #footer>
            <p class="sp-note">Recrues encore présentes dans la guilde. La rétention et le classement détaillé sont dans le tableau du recrutement (enrôleurs et table ronde).</p>
          </template>
        </ChartPanel>

        <p class="sp-note sp-foot">Chiffres au {{ formatLongDate(new Date()) }} · membres archivés exclus · un membre = un personnage principal.</p>
      </template>

      <div v-else class="sp-empty">
        <p>Aucune donnée disponible.</p>
        <p class="sp-note">Les statistiques apparaîtront ici une fois les données chargées.</p>
      </div>
    </main>

    <button v-show="showTop" type="button" class="sp-top" aria-label="Revenir en haut de la page" @click="toTop">↑</button>
  </div>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
// « Le recensement d'Erebor » (spec 07) : la page Statistiques, pour tout membre connecté.
// Les comptes viennent de GET /statistics (SQL agrégé) ; la mise en forme de utils/statistics.js.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Notification from '@/components/NotificationCenter.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ChartPanel from '@/components/charts/ChartPanel.vue';
import BarRows from '@/components/charts/BarRows.vue';
import ColumnChart from '@/components/charts/ColumnChart.vue';
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import StatsTabs from '@/components/charts/StatsTabs.vue';
import { fetchRanks, fetchRecruiters, fetchStatistics } from '@/services/statisticsApi';
import { rankLogo } from '@/utils/rankTiers';
import { classIcon } from '@/utils/classes';
import { formatDuration, seniorityDays } from '@/utils/seniority';
import {
  PERIODS, classExtremes, classRows, decimal, flowMonths, flowTotals, formatLongDate, isoDay,
  medianLabel, percent, periodChipLabel, periodRange, plural, rankBreakdown, recruiterRows,
  signedNet, teamRows,
} from '@/utils/statistics';

defineOptions({ name: 'GuildStatistics' });

const notificationRef = ref(null);
const stats = ref(null);
const loading = ref(true);
const loadError = ref(false);
const ranks = ref([]);
const recruiters = ref([]);
const today = isoDay(new Date());

// ------------------------------------------------------------------ filtres
const roleId = ref('');
const recruiterId = ref('');
const period = ref('all');
const customStart = ref('');
const customEnd = ref('');

const range = computed(() => periodRange(period.value, { start: customStart.value, end: customEnd.value }));
const rankName = computed(() => ranks.value.find((r) => String(r.id) === roleId.value)?.name ?? '');
const recruiterName = computed(() => recruiters.value.find((r) => String(r.id) === recruiterId.value)?.pseudo ?? '');
const periodActive = computed(() => !!(range.value.startDate || range.value.endDate));

const chips = computed(() => {
  const list = [];
  if (roleId.value) list.push({ key: 'rank', label: `Rang : ${rankName.value || '…'}`, clear: () => { roleId.value = ''; } });
  if (recruiterId.value) list.push({ key: 'rec', label: `Recrues de ${recruiterName.value || '…'}`, clear: () => { recruiterId.value = ''; } });
  if (periodActive.value) {
    list.push({ key: 'period', label: periodChipLabel(period.value, { start: customStart.value, end: customEnd.value }), clear: clearPeriod });
  }
  return list;
});

function clearPeriod() {
  period.value = 'all';
  customStart.value = '';
  customEnd.value = '';
}
function clearAll() {
  roleId.value = '';
  recruiterId.value = '';
  clearPeriod();
}
function toggleRank(id) {
  roleId.value = roleId.value === String(id) ? '' : String(id);
}

const scopeText = computed(() => {
  if (!stats.value) return '';
  const all = stats.value.activeMembersTotal;
  if (!chips.value.length) return `${plural(all, 'membre actif', 'membres actifs')}, archivés exclus`;
  return `Filtré : ${plural(stats.value.totalCharacters, 'membre')} sur ${all}`;
});

// ------------------------------------------------------------------ chargement
let requestId = 0;
async function load() {
  const id = ++requestId;
  loading.value = true;
  loadError.value = false;
  try {
    const data = await fetchStatistics({
      roleId: roleId.value,
      recruiterId: recruiterId.value,
      startDate: range.value.startDate,
      endDate: range.value.endDate,
    });
    if (id === requestId) stats.value = data;
  } catch (error) {
    if (id !== requestId) return;
    loadError.value = true;
    console.error('Error fetching statistics:', error);
    notificationRef.value?.showNotification('Erreur lors de la récupération des statistiques', 'error');
  } finally {
    if (id === requestId) loading.value = false;
  }
}
watch([roleId, recruiterId, () => range.value.startDate, () => range.value.endDate], load);

async function loadLists() {
  const [r, rec] = await Promise.allSettled([fetchRanks(), fetchRecruiters()]);
  if (r.status === 'fulfilled') ranks.value = r.value;
  else notificationRef.value?.showNotification('Erreur lors de la récupération des rangs', 'error');
  if (rec.status === 'fulfilled') recruiters.value = rec.value;
  else notificationRef.value?.showNotification('Erreur lors de la récupération des recruteurs', 'error');
}

// ------------------------------------------------------------------ blocs
const total = computed(() => stats.value?.totalCharacters ?? 0);

const kpis = computed(() => {
  const s = stats.value;
  const mules = s.totalCharactersIncludingMules - s.totalCharacters;
  return [
    { key: 'members', label: 'Membres', value: s.totalCharacters, note: 'personnages principaux actifs' },
    { key: 'chars', label: 'Personnages', value: s.totalCharactersIncludingMules, note: 'en comptant les mules' },
    { key: 'mules', label: 'Mules', value: mules, note: s.totalCharacters ? `en moyenne ${decimal(mules / s.totalCharacters)} par membre` : 'aucun membre' },
    {
      key: 'median',
      label: 'Ancienneté médiane',
      value: medianLabel(s.medianSeniorityDays),
      note: 'la moitié des membres est là depuis plus longtemps',
    },
  ];
});

const breakdown = computed(() => rankBreakdown(ranks.value, stats.value?.memberRolesDistribution, total.value));

const tierItems = computed(() => breakdown.value.tiers.map((t) => ({
  key: t.id,
  id: t.id,
  label: t.name,
  sub: t.condition,
  count: t.count,
  pct: t.pct,
  img: rankLogo(t.rank, t.index),
  active: roleId.value === String(t.id),
  tip: {
    title: t.name,
    lines: [
      plural(t.count, 'membre'),
      `${t.pct} % des membres affichés`,
      { text: roleId.value === String(t.id) ? 'Clique pour retirer le filtre' : 'Clique pour filtrer la page', accent: true },
    ],
  },
})));
const tierTable = computed(() => ({
  caption: 'Membres par palier d’ancienneté, puis par rang de fonction',
  columns: ['Rang', 'Seuil', 'Membres', 'Part'],
  rows: [
    ...breakdown.value.tiers.map((t) => [t.name, t.condition, t.count, `${t.pct} %`]),
    ...breakdown.value.functions.map((f) => [f.name, 'fonction', f.count, `${percent(f.count, total.value)} %`]),
  ],
}));

const classes = computed(() => classRows(stats.value?.classCounts, total.value));
const classItems = computed(() => classes.value.map((c) => ({
  key: c.key,
  label: c.label,
  count: c.count,
  pct: c.pct,
  img: classIcon(c.key),
  tip: { title: c.label, lines: [plural(c.count, 'membre'), `${c.pct} % des membres affichés`] },
})));
const classTable = computed(() => ({
  caption: 'Membres par classe (personnages principaux)',
  columns: ['Classe', 'Membres', 'Part'],
  rows: classes.value.map((c) => [c.label, c.count, `${c.pct} %`]),
}));

const records = computed(() => {
  const r = stats.value?.records || {};
  const { top, rare } = classExtremes(classes.value);
  const list = [];
  if (r.elder) {
    list.push({ key: 'elder', characterId: r.elder.id, title: 'Le doyen', img: classIcon(r.elder.class, r.elder), name: r.elder.pseudo, detail: `dans la guilde depuis ${formatDuration(seniorityDays(r.elder.recruitedAt))}` });
  }
  if (r.newest) {
    const since = `dans la guilde depuis ${formatDuration(seniorityDays(r.newest.recruitedAt))}`;
    list.push({ key: 'newest', characterId: r.newest.id, title: 'La dernière recrue', img: classIcon(r.newest.class, r.newest), name: r.newest.pseudo, detail: r.newest.recruiter ? `${since}, recrue de ${r.newest.recruiter}` : since });
  }
  if (r.biggestTeam) {
    const m = r.biggestTeam.mules;
    list.push({ key: 'team', characterId: r.biggestTeam.id, title: 'La plus grande équipe', img: classIcon(r.biggestTeam.class, r.biggestTeam), name: r.biggestTeam.pseudo, detail: `${m + 1} personnages : 1 principal et ${plural(m, 'mule')}` });
  }
  if (top) {
    list.push({ key: 'top', title: 'La classe la plus jouée', img: classIcon(top.key), name: top.label, detail: `${plural(top.count, 'membre')}, ${top.pct} %` });
  }
  if (rare) {
    list.push({ key: 'rare', title: 'La classe la plus rare', img: classIcon(rare.key), name: rare.label, detail: plural(rare.count, 'membre') });
  }
  return list;
});

const months = computed(() => flowMonths(stats.value?.flows));
const flowSum = computed(() => flowTotals(months.value));
const flowCategories = computed(() => months.value.map((m) => ({
  key: m.key,
  label: m.label,
  title: m.title,
  tipLines: [
    plural(m.arrivals, 'arrivée'),
    m.departures === null ? 'départs : pas encore suivis' : plural(m.departures, 'départ'),
    ...(m.net === null ? [] : [{ text: `solde ${signedNet(m.net)}`, accent: true }]),
  ],
})));
const flowSeries = computed(() => [
  { key: 'in', label: 'Arrivées', color: 'var(--er-chart-qty)', values: months.value.map((m) => m.arrivals) },
  { key: 'out', label: 'Départs', color: 'var(--er-chart-out)', values: months.value.map((m) => m.departures) },
]);
const flowAria = computed(() => `Arrivées et départs par mois, sur les 12 derniers mois : ${flowSum.value.arrivals} arrivées${flowSum.value.tracked ? `, ${flowSum.value.departures} départs suivis` : ''}.`);
const flowTable = computed(() => ({
  caption: 'Arrivées et départs par mois (12 derniers mois)',
  columns: ['Mois', 'Arrivées', 'Départs', 'Solde'],
  rows: months.value.map((m) => [m.title, m.arrivals, m.departures ?? 'pas encore suivi', m.net === null ? '—' : signedNet(m.net)]),
}));
const flowNotes = computed(() => {
  const since = stats.value?.flows?.departuresTrackedSince;
  const notes = [since
    ? `Les départs ne sont suivis que depuis le journal de la guilde, ouvert le ${formatLongDate(since)} : les mois d’avant n’en montrent pas.`
    : 'Les départs ne sont pas encore suivis : le journal de la guilde est vide.'];
  if (recruiterId.value) notes.push(`Arrivées et départs des recrues de ${recruiterName.value || 'ce recruteur'}, archivés compris.`);
  if (roleId.value || periodActive.value) notes.push('Le rang et la période d’arrivée ne s’appliquent pas à ce graphique : il montre toujours les 12 derniers mois, archivés compris.');
  return notes;
});

const teams = computed(() => teamRows(stats.value?.bootyCounts, total.value));
const teamItems = computed(() => teams.value.map((t) => ({
  key: t.key,
  label: t.label,
  pill: t.key,
  count: t.count,
  pct: t.pct,
  tip: { title: `${t.key} · ${t.label}`, lines: [plural(t.count, 'membre'), `${t.size} ${t.size > 1 ? 'personnages' : 'personnage'} chacun`, `${t.pct} % des membres affichés`] },
})));
const teamTable = computed(() => ({
  caption: 'Membres par taille d’équipe (personnage principal et mules actives)',
  columns: ['Équipe', 'Membres', 'Part'],
  rows: teams.value.map((t) => [`${t.key} · ${t.label}`, t.count, `${t.pct} %`]),
}));

const recruiterList = computed(() => recruiterRows(stats.value?.recruiterPerformance));
const recruiterItems = computed(() => recruiterList.value.map((r) => ({
  key: r.id ?? r.pseudo,
  label: r.pseudo,
  position: r.position,
  count: r.count,
  valueText: plural(r.count, 'recrue'),
  img: classIcon(r.class, r),
  tip: { title: r.pseudo, lines: [`${plural(r.count, 'recrue')} encore ${r.count > 1 ? 'présentes' : 'présente'}`, `${r.pct} % des recrues présentes`] },
})));
const recruiterTable = computed(() => ({
  caption: 'Recrues encore présentes, par recruteur',
  columns: ['Recruteur', 'Recrues présentes', 'Part'],
  rows: recruiterList.value.map((r) => [`${r.position}. ${r.pseudo}`, r.count, `${r.pct} %`]),
}));

// ------------------------------------------------------------------ retour en haut
// Le défilement se fait dans .app-scroll (App.vue).
const showTop = ref(false);
let scroller = null;
const onScroll = () => { showTop.value = scroller.scrollTop > 700; };
function toTop() {
  const smooth = !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  scroller?.scrollTo({ top: 0, behavior: smooth ? 'smooth' : 'auto' });
}

onMounted(() => {
  document.title = 'Le recensement · Erebor';
  scroller = document.querySelector('.app-scroll');
  scroller?.addEventListener('scroll', onScroll, { passive: true });
  loadLists();
  load();
});
onBeforeUnmount(() => scroller?.removeEventListener('scroll', onScroll));

</script>

<style scoped>
.sp-page {
  min-height: 100%;
  background: var(--er-bg-glow), var(--er-bg);
  color: var(--er-text);
  font-family: var(--er-font-body);
}
/* Royaume : la chaîne de montagnes derrière le titre, posée sur la pierre du fond de page. */
[data-theme='royaume'] .sp-page {
  background: url('@/assets/textures/montagnes.webp') center -40px / 2400px auto no-repeat;
}
.sp-main {
  max-width: 1340px;
  margin: 0 auto;
  padding: 22px 40px 72px;
  display: flex;
  flex-direction: column;
  gap: 24px;
}
.sp-main[aria-busy='true'] > :not(.sp-head):not(.sp-filters):not(.sp-chips) { opacity: .7; transition: opacity .15s; }

/* En-tête */
.sp-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px 24px; }
.sp-head-title { display: flex; flex-direction: column; gap: 8px; }
.sp-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: clamp(34px, 4.6vw, 52px);
  line-height: 1.05;
  text-wrap: balance;
}
.sp-lead { margin: 0; max-width: 720px; font-size: 19px; color: var(--er-text-soft); }

/* Filtres */
.sp-filters { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
.sp-field { display: contents; }
.sp-select,
.sp-date {
  min-height: 44px;
  padding: 0 12px;
  font: inherit;
  font-size: 16px;
}
.sp-select:focus-visible,
.sp-date:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.sp-filter-label {
  margin-left: 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .16em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.sp-to { color: var(--er-faint); }
.sp-scope { margin-left: auto; font-size: 15px; color: var(--er-faint); }

.sp-chips { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: -12px; }
.sp-chip {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 32px;
  padding: 0 4px 0 10px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  font-size: 14px;
}
.sp-chip-x {
  display: inline-grid;
  place-items: center;
  width: 30px;
  height: 30px;
  padding: 0;
  border: 0;
  background: transparent;
  color: var(--er-gold-light);
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
}
.sp-chip-x:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }

.sp-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 40px;
  padding: 0 14px;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  color: var(--er-text);
  font: inherit;
  font-size: 15px;
  text-decoration: none;
  white-space: nowrap;
  cursor: pointer;
}
.sp-btn--sm { min-height: 36px; padding: 0 10px; font-size: 14px; }
.sp-btn:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.sp-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

.sp-loading, .sp-empty { padding: 48px 0; text-align: center; color: var(--er-muted); }
.sp-empty p { margin: 0 0 6px; }
.sp-error {
  margin: 0;
  padding: 10px 14px;
  border-left: 3px solid var(--er-red-bright);
  background: color-mix(in srgb, var(--er-red) 22%, transparent);
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

/* Chiffres clés */
.sp-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; }
.sp-kpi { display: flex; flex-direction: column; gap: 4px; padding: 18px 20px; }
.sp-kpi-label { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.sp-kpi-value { font-family: var(--er-font-display); font-weight: 700; font-size: 46px; line-height: 1.05; }
.sp-kpi-note { font-size: 14px; color: var(--er-faint); }

.sp-split { display: grid; grid-template-columns: minmax(0, 1.45fr) minmax(0, 1fr); gap: 20px; align-items: start; }
.sp-h2 { margin: 0; font-family: var(--er-font-display); font-weight: 600; font-size: 24px; }
.sp-note { margin: 0; font-size: 14px; color: var(--er-faint); }
.sp-foot { text-align: center; }

/* Rangs de fonction */
.sp-functions { display: flex; flex-direction: column; gap: 8px; padding-top: 12px; border-top: 1px solid var(--er-line-soft); }
.sp-function-list { display: flex; flex-wrap: wrap; gap: 8px; }
.sp-function {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 10px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  color: var(--er-text);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.sp-function strong { color: var(--er-gold-pale); }
.sp-function:hover { border-color: var(--er-gold); }
.sp-function.is-active { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 16%, transparent); }
.sp-function:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

/* Figures */
.sp-records { display: flex; flex-direction: column; gap: 14px; padding: 20px 22px; }
.sp-record-list { margin: 0; display: flex; flex-direction: column; gap: 12px; }
.sp-record { display: flex; flex-direction: column; gap: 4px; padding-bottom: 10px; border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 14%, transparent); }
.sp-record:last-child { border-bottom: 0; padding-bottom: 0; }
.sp-record dt { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .18em; text-transform: uppercase; color: var(--er-gold-light); }
.sp-record dd { margin: 0; display: flex; align-items: center; gap: 12px; }
.sp-record-img { flex: none; width: 42px; height: 42px; border-radius: 50%; object-fit: cover; }
.sp-record-text { display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.sp-record-text > span { font-size: 14px; color: var(--er-muted); }

/* Légende des arrivées et départs */
.sp-legend { display: flex; flex-wrap: wrap; gap: 6px 16px; font-size: 14px; color: var(--er-text-soft); }
.sp-legend-item { display: inline-flex; align-items: center; gap: 6px; }
.sp-swatch { width: 12px; height: 12px; border-radius: 2px; }
.sp-swatch--in { background: var(--er-chart-qty); }
.sp-swatch--out { background: var(--er-chart-out); }

.sp-top {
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
.sp-top:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

@media (max-width: 1100px) {
  .sp-split { grid-template-columns: minmax(0, 1fr); }
  .sp-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 767px) {
  .sp-main { padding: 16px 16px 56px; gap: 20px; }
  .sp-lead { font-size: 17px; }
  .sp-select, .sp-date { flex: 1 1 100%; }
  .sp-filter-label { margin-left: 0; }
  .sp-scope { flex-basis: 100%; margin-left: 0; }
  .sp-kpi { padding: 14px 16px; }
  .sp-kpi-value { font-size: 36px; }
}
@media (max-width: 480px) {
  .sp-kpis { gap: 10px; }
  .sp-kpi { padding: 12px 12px; }
  .sp-kpi-label { font-size: 11px; letter-spacing: .14em; }
  .sp-kpi-value { font-size: 30px; }
  .sp-kpi-note { font-size: 13px; }
}
@media (prefers-reduced-motion: reduce) {
  .sp-main[aria-busy='true'] > * { transition: none; }
}
</style>
