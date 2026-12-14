<template>
  <div class="en-page tv-page">
    <div class="tv-layout">
      <div class="tv-main">
        <header>
          <Kicker size="lg">Les classements<template v-if="season"> · saison de {{ seasonLabel(season) }}</template></Kicker>
          <h1 class="tv-h1 er-carved">Le tableau d’honneur</h1>
          <p class="tv-intro">Deux Renommées qui ne se mélangent jamais : celle des jeux et celle de l’entraide. Une saison dure un mois.</p>
        </header>

        <div class="lv-bar">
          <div class="lv-tabs" role="tablist" aria-label="Classement">
            <button
              v-for="t in TABS"
              :key="t.key"
              type="button"
              role="tab"
              class="lv-tab"
              :class="{ 'is-active': tab === t.key }"
              :aria-selected="tab === t.key ? 'true' : 'false'"
              @click="go({ tab: t.key })"
            >
              {{ t.label }}
            </button>
          </div>
          <div v-if="tab !== 'duels'" class="en-seg" role="group" aria-label="Période">
            <button v-for="p in periods" :key="p.key" type="button" :aria-pressed="period === p.key ? 'true' : 'false'" @click="go({ periode: p.key })">
              {{ p.label }}
            </button>
          </div>
        </div>

        <div v-if="tab === 'libre'" class="lv-free">
          <div class="en-seg" role="group" aria-label="Jeu">
            <button v-for="g in FREE_GAMES" :key="g.slug" type="button" :aria-pressed="freeGame.slug === g.slug ? 'true' : 'false'" @click="go({ jeu: g.slug, niveau: undefined })">
              {{ g.label }}
            </button>
          </div>
          <div v-if="freeGame.levels.length > 1" class="en-seg" role="group" aria-label="Difficulté">
            <button v-for="l in freeGame.levels" :key="l" type="button" :aria-pressed="freeLevel === l ? 'true' : 'false'" @click="go({ niveau: l.toLowerCase() })">
              {{ LEVEL_LABELS[l] }}
            </button>
          </div>
        </div>

        <p v-if="loading && !data" class="tv-state">Chargement du classement…</p>
        <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>
        <FramePanel v-else-if="data?.comingSoon" variant="gradient">
          <h2 class="tv-h2">Duels · Elo</h2>
          <p class="tv-note">Les duels arrivent bientôt : Mêlée de sorts et Chaîne de zone, en direct contre un membre, avec une cote Elo par saison.</p>
        </FramePanel>

        <template v-else-if="data">
          <p v-if="!data.items.length" class="tv-state">{{ emptyText }}</p>
          <template v-else>
            <LadderPodium :rows="data.podium" :points-text="pointsText" />

            <FramePanel variant="gradient" flush class="lv-table-wrap">
              <table class="lv-table">
                <caption class="tv-sr-only">{{ captionText }}</caption>
                <thead>
                  <tr>
                    <th scope="col" class="lv-rank">Rang</th>
                    <th scope="col">Membre</th>
                    <th scope="col" class="lv-num">{{ tab === 'libre' ? 'Trouvés' : 'Renommée' }}</th>
                    <th v-if="tab === 'libre'" scope="col" class="lv-num">Essais</th>
                    <th v-if="tab === 'libre'" scope="col" class="lv-num">Durée</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="r in rows" :key="`${r.rank}-${r.characterId ?? 'x'}-${r.me}`" :class="{ 'is-me': r.me, 'is-sep': r.sep }">
                    <td class="lv-rank">{{ r.rank }}</td>
                    <td>
                      <span class="lv-member">
                        <TaverneHead :breed-id="r.breedId" :sex="r.sex" :cls="r.class" :pseudo="r.hidden ? '' : r.pseudo" />
                        <span class="lv-name">
                          <strong>{{ r.pseudo }}<template v-if="r.me"> · toi</template></strong>
                          <span v-if="r.title" class="tv-row-title">« {{ r.title }} »</span>
                          <span v-if="r.me && r.gap" class="tv-note">{{ r.gap }}</span>
                        </span>
                      </span>
                    </td>
                    <td class="lv-num"><strong>{{ fmt(r.points) }}</strong></td>
                    <td v-if="tab === 'libre'" class="lv-num">{{ r.tries ?? '–' }}</td>
                    <td v-if="tab === 'libre'" class="lv-num">{{ fmtDuration(r.durationMs) }}</td>
                  </tr>
                </tbody>
              </table>
            </FramePanel>
            <p v-if="data.total > data.items.length" class="tv-note">{{ data.total }} membres classés ; les {{ data.items.length }} premiers sont affichés, et ta ligne.</p>
          </template>
        </template>
      </div>

      <aside class="tv-side" aria-label="Saison et réglages">
        <FramePanel variant="gradient">
          <h2 class="tv-h2 tv-h2--row">Fin de saison <span v-if="daysLeft" class="tv-tag">dans {{ daysLeft }} jour{{ daysLeft > 1 ? 's' : '' }}</span></h2>
          <p class="tv-note lv-text">Le 1er du mois à minuit, le podium des jeux du mois reçoit son ornement et son titre :</p>
          <ul class="lv-medals">
            <li v-for="(m, i) in ['#1', '#2', '#3']" :key="m"><span class="lv-medal" :style="{ background: MEDALS[i] }" aria-hidden="true" />À l’échelle de Gargandyas {{ m }}</li>
          </ul>
          <p class="tv-note">Les duels auront aussi leur podium. Annonce dans #taverne.</p>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2">Comment on gagne</h2>
          <ul class="lv-how">
            <li>50 par jeu du jour au premier essai, −5 par essai de plus ; les indices sont gratuits</li>
            <li>Le jeu ×2 du jour compte double ; Dofusdle Expert compte ×1,5</li>
            <li>L’entraide : 30 par sortie réalisée en aidant, confirmée par l’auteur</li>
            <li>Le mode libre ne compte pas : il a ses records (à égalité, le moins d’essais)</li>
          </ul>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2">Ma ligne</h2>
          <label class="lv-check">
            <input type="checkbox" :checked="hidden" :disabled="hiddenBusy || hidden === null" @change="toggleHidden($event.target.checked)" />
            Masquer mon pseudo dans les classements
          </label>
          <p class="tv-note">Masqué, tu apparais comme « Un membre d’Erebor » pour les autres, sans classe ni apparence. Ta ligne reste toujours visible pour toi.</p>
          <p v-if="hiddenError" class="tv-error" role="alert">{{ hiddenError }}</p>
        </FramePanel>
      </aside>
    </div>
  </div>
</template>

<script setup>
// Les classements (maquette N6) : Jeux, Entraide, Duels (10c), Records du mode libre ; périodes ;
// podium sur socles avec ornements ; liste de 50 et ma ligne ; masquer son pseudo. Tout vient du
// serveur, pseudos masqués compris. ?tab=, ?periode=, ?jeu=, ?niveau= gardent le choix.
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import LadderPodium from '@/components/taverne/LadderPodium.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import { appearance, taverne, taverneError } from '@/services/taverneApi';
import { GAMES, LEVEL_LABELS, daysLeftInSeason, fmt, fmtDuration, freeLevels, seasonLabel } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const TABS = [
  { key: 'jeux', label: 'Les jeux' },
  { key: 'entraide', label: 'L’entraide' },
  { key: 'duels', label: 'Duels · Elo' },
  { key: 'libre', label: 'Records du mode libre' },
];
// Un classement de records par jeu et par difficulté (mode libre de tous les jeux, 10b).
const FREE_GAMES = Object.entries(GAMES).map(([game, g]) => ({ game, slug: g.slug, label: g.label, levels: freeLevels(game) }));
const MEDALS = ['var(--er-medal-gold)', 'var(--er-medal-silver)', 'var(--er-medal-bronze)'];
const PERIOD_API = { jour: 'JOUR', saison: 'SAISON', toujours: 'TOUJOURS' };

const route = useRoute();
const router = useRouter();
const tab = computed(() => (TABS.some((t) => t.key === route.query.tab) ? route.query.tab : 'jeux'));
const periods = computed(() => {
  const month = season.value ? seasonLabel(season.value) : 'Ce mois';
  const list = [{ key: 'saison', label: month.charAt(0).toUpperCase() + month.slice(1) }, { key: 'toujours', label: 'Depuis toujours' }];
  return tab.value === 'libre' ? list : [{ key: 'jour', label: 'Aujourd’hui' }, ...list];
});
const period = computed(() => (periods.value.some((p) => p.key === route.query.periode) ? route.query.periode : 'saison'));
const freeGame = computed(() => FREE_GAMES.find((g) => g.slug === route.query.jeu) || FREE_GAMES[0]);
const freeLevel = computed(() => {
  const asked = String(route.query.niveau || '').toUpperCase();
  return freeGame.value.levels.includes(asked) ? asked : freeGame.value.levels[0];
});

const go = (q) => router.replace({ query: { ...route.query, ...q } });

const data = ref(null);
const loading = ref(true);
const error = ref('');
const today = ref(null);
// La saison affichée : celle du classement, sinon le mois du jour de Paris (période « Aujourd'hui »).
const season = computed(() => data.value?.season || (today.value ? today.value.slice(0, 7) : null));

async function load() {
  loading.value = true;
  error.value = '';
  const params = { period: PERIOD_API[period.value] };
  if (tab.value === 'libre') {
    params.game = freeGame.value.slug;
    params.difficulty = freeLevel.value;
  }
  try {
    data.value = await taverne.ladder(tab.value, params);
    if (data.value.day) today.value = data.value.day;
  } catch (e) {
    data.value = null;
    error.value = taverneError(e);
  } finally {
    loading.value = false;
  }
}
watch(() => [tab.value, period.value, freeGame.value, freeLevel.value], load, { immediate: true });

// Mode libre : les bonnes réponses, puis ce qui départage (le moins d'essais, puis la durée).
const pointsText = (r) => (tab.value === 'libre'
  ? `${fmt(r.points)} · ${r.tries != null ? `${r.tries} essai${r.tries > 1 ? 's' : ''} · ` : ''}${fmtDuration(r.durationMs)}`
  : fmt(r.points));
const rows = computed(() => {
  if (!data.value) return [];
  const items = data.value.items.map((r) => ({ ...r }));
  const me = data.value.me;
  if (me && !items.some((r) => r.me)) {
    const last = items[items.length - 1];
    items.push({ ...me, sep: true, gap: last ? `encore ${fmt(last.points - me.points + 1)} pour la ${last.rank}e place` : '' });
  }
  return items;
});
const captionText = computed(() => `${TABS.find((t) => t.key === tab.value).label}, ${periods.value.find((p) => p.key === period.value)?.label || ''}`);
const emptyText = computed(() => (tab.value === 'libre'
  ? 'Aucun record pour l’instant : lance une partie libre et inscris le premier.'
  : 'Personne n’est encore classé sur cette période.'));

// Jours avant la fin de la saison, d'après le jour de Paris donné par le serveur (classement du jour).
const daysLeft = computed(() => daysLeftInSeason(today.value));
onMounted(async () => {
  if (!today.value) {
    try { today.value = (await taverne.ladder('jeux', { period: 'JOUR' })).day; } catch { /* sans compte à rebours */ }
  }
});

// Masquer son pseudo : réglage de l'Apparence, vérifié par le serveur.
const hidden = ref(null);
const hiddenBusy = ref(false);
const hiddenError = ref('');
onMounted(async () => {
  try { hidden.value = (await appearance.get()).ladderHidden; } catch { hidden.value = false; }
});
async function toggleHidden(value) {
  hiddenBusy.value = true;
  hiddenError.value = '';
  try {
    hidden.value = (await appearance.update({ ladderHidden: value })).ladderHidden;
    load();
  } catch (e) {
    hiddenError.value = taverneError(e);
  } finally {
    hiddenBusy.value = false;
  }
}
</script>

<style scoped>
.lv-bar { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 14px; border-bottom: 1px solid var(--er-line-soft); }
.lv-tabs { display: flex; flex-wrap: wrap; gap: 4px; }
.lv-tab {
  min-height: 46px;
  padding: 0 16px;
  font-family: var(--er-font-display);
  font-size: 16px;
  color: var(--er-text-soft);
  background: none;
  border: 0;
  border-bottom: 2px solid transparent;
  cursor: pointer;
}
.lv-tab.is-active { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.lv-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.lv-free { display: flex; flex-wrap: wrap; gap: 12px; }
.lv-table-wrap { overflow-x: auto; }
.lv-table { width: 100%; border-collapse: collapse; }
.lv-table th { padding: 12px 14px; font-family: var(--er-font-display); font-size: 12px; font-weight: 500; letter-spacing: .18em; text-transform: uppercase; color: var(--er-gold-light); text-align: left; border-bottom: 1px solid var(--er-line); }
.lv-table td { padding: 8px 14px; border-bottom: 1px solid var(--er-line-soft); }
.lv-table tr.is-me td { background: color-mix(in srgb, var(--er-gold) 14%, transparent); }
.lv-table tr.is-sep td { border-top: 2px solid var(--er-line); }
.lv-rank { width: 64px; font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-light); }
.lv-num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
.lv-member { display: flex; align-items: center; gap: 12px; }
.lv-name { display: flex; flex-direction: column; min-width: 0; }
.lv-name strong { color: var(--er-text); }
.lv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.lv-medals, .lv-how { display: flex; flex-direction: column; gap: 6px; margin: 0 0 12px; padding: 0; list-style: none; font-size: 15px; color: var(--er-text); }
.lv-how { padding-left: 18px; list-style: disc; color: var(--er-text-soft); }
.lv-medal { display: inline-block; width: 10px; height: 10px; margin-right: 8px; border-radius: 50%; }
.lv-check { display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 15px; color: var(--er-text); cursor: pointer; }
.lv-check input { width: 20px; height: 20px; accent-color: var(--er-gold); }
@media (max-width: 640px) {
  .lv-tab { padding: 0 10px; font-size: 14px; }
  .lv-table td, .lv-table th { padding: 8px 8px; }
}
</style>
