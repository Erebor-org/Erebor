<template>
  <div class="en-page tv-page">
    <div class="tv-layout">
      <div class="tv-main">
        <header>
          <Kicker size="lg">Classements<template v-if="season"> · saison de {{ seasonLabel(season) }}</template></Kicker>
          <h1 class="tv-h1 er-carved">Le tableau d’honneur</h1>
          <p class="tv-intro">
            Les jeux ont deux classements : <strong>l’Ascension</strong>, qui grimpe le plus haut ce mois-ci et fait les champions,
            et <strong>la Précision</strong>, qui vise le plus juste même en jouant peu. L’entraide a le sien.
          </p>
        </header>

        <div class="lv-bar">
          <div class="lv-tabs-wrap">
          <div class="lv-tabs" role="tablist" aria-label="Classement">
            <button
              v-for="t in TABS"
              :key="t.key"
              type="button"
              role="tab"
              class="lv-tab"
              :class="{ 'is-active': tab === t.key }"
              :aria-selected="tab === t.key ? 'true' : 'false'"
              @click="go({ tab: t.key === 'jeux' ? undefined : t.key })"
            >
              {{ t.label }}<span v-if="t.soon" class="lv-soon">bientôt</span>
            </button>
          </div>
          <!-- Le classement des événements (lot 12) a sa propre page : un lien, pas un onglet. -->
          <RouterLink to="/evenements/classement" class="lv-tab lv-tab--out">Événements <span aria-hidden="true">→</span></RouterLink>
          </div>
          <div v-if="tab !== 'duels'" class="en-seg" role="group" aria-label="Période">
            <button v-for="p in periods" :key="p.key" type="button" :aria-pressed="period === p.key ? 'true' : 'false'" @click="go({ periode: p.key })">
              {{ p.label }}
            </button>
          </div>
        </div>

        <!-- Les jeux : deux classements, deux cartes (spec 10.1, § 8). -->
        <div v-if="tab === 'jeux'" class="lv-cards">
          <div
            v-for="l in [LADDERS.ascension, LADDERS.precision]"
            :key="l.key"
            class="lv-card"
            :class="{ 'is-active': mode === l.key, 'is-off': l.key === PRECISION && period === 'jour' }"
          >
            <button
              type="button"
              class="lv-card-btn"
              :aria-pressed="mode === l.key ? 'true' : 'false'"
              :aria-describedby="`lv-card-text-${l.key}`"
              @click="go({ classement: l.key === ASCENSION ? undefined : l.key })"
            >
              <LadderIcon :kind="l.icon" />
              <span class="lv-card-body">
                <span class="lv-card-kicker">{{ l.kicker }}</span>
                <span class="lv-card-title">{{ l.title }}</span>
                <span :id="`lv-card-text-${l.key}`" class="lv-card-text">
                  {{ l.key === PRECISION && period === 'jour' ? 'Sur le mois ou depuis toujours : sur un seul jour, il y a trop peu d’énigmes.' : l.text }}
                </span>
              </span>
            </button>
            <InfoBubble class="lv-card-help" :label="l.bubbleLabel">{{ l.bubble }}</InfoBubble>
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

        <!-- Records : le Panthéon des champions du mois (spec 10.1, § 11), puis les records du mode libre. -->
        <FramePanel v-if="tab === 'libre' && pantheon" variant="gradient" class="lv-pantheon" aria-labelledby="lv-pantheon-title">
          <h2 id="lv-pantheon-title" class="tv-h2">Le Panthéon</h2>
          <p class="tv-note lv-text">Les champions de chaque mois : les 3 premiers de l’Ascension. C’est une archive : elle ne bouge plus.</p>
          <ol class="lv-pantheon-list">
            <li class="lv-pantheon-row lv-pantheon-row--current">
              <strong class="lv-pantheon-month">{{ capitalize(seasonLabel(pantheon.current.season, true)) }}</strong>
              <span class="tv-note">En cours · se décide le 1ᵉʳ {{ seasonLabel(pantheon.current.decidesOn.slice(0, 7)) }}</span>
              <button type="button" class="tv-link" @click="go({ tab: undefined, classement: undefined, periode: undefined })">Voir l’Ascension →</button>
            </li>
            <li v-for="s in pantheon.seasons" :key="s.season" class="lv-pantheon-row">
              <strong class="lv-pantheon-month">{{ capitalize(seasonLabel(s.season, true)) }}</strong>
              <ul class="lv-pantheon-champions">
                <li v-for="c in s.champions" :key="c.rank" class="lv-pantheon-champion">
                  <MemberPortrait :character-id="c.characterId" :pseudo="c.pseudo" :list="s.champions.map((x) => x.characterId)"><TaverneHead :breed-id="c.breedId" :sex="c.sex" :cls="c.class" :pseudo="c.hidden ? '' : c.pseudo" /></MemberPortrait>
                  <span class="lv-pantheon-name"><strong>{{ c.pseudo }}</strong><ChampionCrown :rank="c.crown.rank" :season="c.crown.season" /></span>
                  <span class="tv-note">{{ fmt(c.renown) }}</span>
                </li>
              </ul>
            </li>
          </ol>
          <p v-if="pantheon.mostCrowned" class="tv-note lv-pantheon-foot">
            Le plus couronné : <strong>{{ pantheon.mostCrowned.pseudo }}</strong> ({{ pantheon.mostCrowned.count }} fois) · {{ pantheon.distinct }} champion{{ pantheon.distinct > 1 ? 's' : '' }} différent{{ pantheon.distinct > 1 ? 's' : '' }}
          </p>
          <p v-else class="tv-note lv-pantheon-foot">Aucun mois n’est encore clos : le premier podium s’inscrira ici le 1ᵉʳ du mois.</p>
        </FramePanel>

        <p v-if="loading && !data" class="tv-state">Chargement du classement…</p>
        <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>
        <FramePanel v-else-if="data?.comingSoon" variant="gradient">
          <h2 class="tv-h2">Duels · Elo</h2>
          <p class="tv-note">Les duels arrivent bientôt : Mêlée de sorts et Chaîne de zone, en direct contre un membre, avec une cote Elo par saison.</p>
        </FramePanel>

        <!-- Les jeux -->
        <template v-else-if="data && tab === 'jeux'">
          <p v-if="mode === PRECISION && !data.precisionAvailable" class="tv-state">
            La Précision se lit sur le mois ou depuis toujours.
            <button type="button" class="tv-link" @click="go({ periode: undefined })">Voir le mois</button>
          </p>
          <p v-else-if="!data.items.length" class="tv-state">Personne n’est encore classé sur cette période.</p>
          <template v-else>
            <LadderPodium :rows="data.podium" :points-text="podiumValue" :sub-text="podiumSub" />

            <FramePanel variant="gradient" flush class="lv-table-wrap">
              <table class="lv-table">
                <caption class="tv-sr-only">{{ LADDERS[mode].name }}, {{ periodLabel }}</caption>
                <thead>
                  <tr>
                    <th scope="col" class="lv-rank">Rang</th>
                    <th scope="col">Membre</th>
                    <th v-for="c in LADDERS[mode].columns" :key="c" scope="col" class="lv-num">{{ c }}</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="r in gameRows" :key="`${r.rank}-${r.characterId ?? 'x'}-${r.me}-${r.played}`" :class="{ 'is-me': r.me, 'is-sep': r.sep, 'is-unranked': !r.rank }">
                    <td class="lv-rank">
                      <span>{{ r.rank ?? '—' }}</span>
                      <small class="lv-other" :title="bothRanksText(r, mode)">{{ r.rank || mode === ASCENSION ? otherRankText(r, mode) : 'non classé' }}</small>
                    </td>
                    <td>
                      <span class="lv-member">
                        <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo" :list="rowIds"><TaverneHead :breed-id="r.breedId" :sex="r.sex" :cls="r.class" :pseudo="r.hidden ? '' : r.pseudo" /></MemberPortrait>
                        <span class="lv-name">
                          <strong>{{ r.pseudo }}<ChampionCrown v-if="r.crown" :rank="r.crown.rank" :season="r.crown.season" /><template v-if="r.me"> · toi</template></strong>
                          <span v-if="r.title" class="tv-row-title">« {{ r.title }} »</span>
                        </span>
                      </span>
                    </td>
                    <template v-if="mode === ASCENSION">
                      <td class="lv-num"><strong>{{ fmt(r.renown) }}</strong></td>
                      <td class="lv-num">{{ r.played }}</td>
                      <td class="lv-num">{{ percent(success(r)) }}</td>
                      <td class="lv-num">{{ average(r) ?? '–' }}</td>
                    </template>
                    <template v-else>
                      <td class="lv-num"><strong>{{ r.ranked ? percent(r.precision) : `${r.played} / ${data.precisionMin}` }}</strong></td>
                      <td class="lv-num">{{ percent(success(r)) }}</td>
                      <td class="lv-num">{{ r.played }}</td>
                      <td class="lv-num">{{ fmt(r.renown) }}</td>
                    </template>
                  </tr>
                </tbody>
              </table>
              <p class="lv-foot">
                <template v-if="mode === ASCENSION">Renommée de la période, ×2 compris.</template>
                <template v-else>Précision équitable : {{ data.precisionPrior }} énigmes à la moyenne de la guilde ajoutées à chacun. Moins de {{ data.precisionMin }} énigmes : non classé, ligne grisée.</template>
                Sous le rang : la place dans l’autre classement.
              </p>
            </FramePanel>
          </template>
        </template>

        <!-- L'entraide et les records du mode libre -->
        <template v-else-if="data">
          <p v-if="!data.items.length" class="tv-state">{{ emptyText }}</p>
          <template v-else>
            <LadderPodium :rows="data.podium" :points-text="pointsText" />

            <FramePanel variant="gradient" flush class="lv-table-wrap">
              <table class="lv-table">
                <caption class="tv-sr-only">{{ TABS.find((t) => t.key === tab).label }}, {{ periodLabel }}</caption>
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
                        <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo" :list="rowIds"><TaverneHead :breed-id="r.breedId" :sex="r.sex" :cls="r.class" :pseudo="r.hidden ? '' : r.pseudo" /></MemberPortrait>
                        <span class="lv-name">
                          <strong>{{ r.pseudo }}<ChampionCrown v-if="r.crown" :rank="r.crown.rank" :season="r.crown.season" /><template v-if="r.me"> · toi</template></strong>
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

      <aside class="tv-side" aria-label="Les classements, les champions et mon classement">
        <FramePanel variant="gradient">
          <h2 class="tv-h2">Deux classements</h2>
          <p class="tv-note lv-text">
            Comme les points de ligue et le taux de victoire d’un jeu classé : <strong>l’Ascension</strong> récompense ceux qui jouent
            souvent, <strong>la Précision</strong> ceux qui jouent juste.
          </p>
          <dl class="lv-defs">
            <div v-for="d in DEFINITIONS" :key="d.term" class="lv-def">
              <dt>{{ d.term }}</dt>
              <dd>{{ d.text }}</dd>
            </div>
          </dl>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2 tv-h2--row">Les champions du mois <span v-if="daysLeft" class="tv-tag">dans {{ daysLeft }} jour{{ daysLeft > 1 ? 's' : '' }}</span></h2>
          <p class="tv-note lv-text">
            Le 1ᵉʳ {{ nextSeasonLabel }}, les 3 premiers de <strong>l’Ascension</strong> deviennent les champions de {{ seasonLabel(currentSeason) }} :
          </p>
          <ul class="lv-medals">
            <li v-for="n in [1, 2, 3]" :key="n"><span class="lv-medal-crown" aria-hidden="true"><ChampionCrown :rank="n" :season="currentSeason || ''" /></span>À l’échelle de Gargandyas #{{ n }}</li>
          </ul>
          <p class="tv-note">En plus de l’ornement : la couronne à côté du pseudo pendant tout le mois suivant et une ligne dans le palmarès de la fiche. La Précision ne fait pas de champion : elle met en avant ceux qui jouent peu mais juste.</p>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2">Mon classement</h2>
          <div v-if="mine" class="lv-mine">
            <div class="lv-mine-box">
              <span class="lv-mine-kicker">Ascension</span>
              <strong class="lv-mine-rank">{{ mine.ascension ? ordinal(mine.ascension) : '—' }}</strong>
              <span class="tv-note">{{ fmt(mine.renown) }} de Renommée</span>
            </div>
            <div class="lv-mine-box">
              <span class="lv-mine-kicker">Précision</span>
              <strong class="lv-mine-rank">{{ mine.precisionRank ? ordinal(mine.precisionRank) : '—' }}</strong>
              <span class="tv-note">
                <template v-if="!data.precisionAvailable">sur le mois</template>
                <template v-else-if="mine.precisionRank">{{ percent(mine.precision) }} de précision</template>
                <template v-else>non classé · {{ mine.played }} / {{ data.precisionMin }}</template>
              </span>
            </div>
          </div>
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
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
// Les classements (spec 10.1, § 8 ; maquettes retours-classements-*) : une page à part,
// /classements. Les jeux ont deux classements, l'Ascension (la Renommée du mois : les champions)
// et la Précision (points ÷ points possibles, lissés : pour l'honneur) ; puis l'entraide, les duels
// (bientôt) et les records du mode libre. Tout vient du serveur, la saison comprise.
// ?tab=, ?classement=, ?periode=, ?jeu=, ?niveau= gardent le choix.
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import InfoBubble from '@/components/royaume/InfoBubble.vue';
import LadderIcon from '@/components/taverne/LadderIcon.vue';
import LadderPodium from '@/components/taverne/LadderPodium.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import { appearance, taverne, taverneError } from '@/services/taverneApi';
import { GAMES, LEVEL_LABELS, daysLeftInSeason, fmt, fmtDuration, freeLevels, seasonLabel } from '@/utils/taverne';
import { ASCENSION, DEFINITIONS, LADDERS, PRECISION, average, bothRanksText, ordinal, otherRankText, percent, success } from '@/utils/ladders';
import '@/components/taverne/taverne.css';

const TABS = [
  { key: 'jeux', label: 'Les jeux' },
  { key: 'entraide', label: 'L’entraide' },
  { key: 'duels', label: 'Duels', soon: true },
  // Les records du mode libre (et, à l'étape 7, le Panthéon des champions).
  { key: 'libre', label: 'Records' },
];
// Un classement de records par jeu et par difficulté (mode libre de tous les jeux, 10b).
const FREE_GAMES = Object.entries(GAMES).map(([game, g]) => ({ game, slug: g.slug, label: g.label, levels: freeLevels(game) }));
const PERIOD_API = { jour: 'JOUR', saison: 'SAISON', toujours: 'TOUJOURS' };

const route = useRoute();
const router = useRouter();
const tab = computed(() => (TABS.some((t) => t.key === route.query.tab) ? route.query.tab : 'jeux'));
const mode = computed(() => (route.query.classement === PRECISION ? PRECISION : ASCENSION));
const periods = computed(() => {
  const month = season.value ? seasonLabel(season.value) : 'Ce mois';
  const list = [{ key: 'saison', label: month.charAt(0).toUpperCase() + month.slice(1) }, { key: 'toujours', label: 'Depuis toujours' }];
  return tab.value === 'libre' ? list : [{ key: 'jour', label: 'Aujourd’hui' }, ...list];
});
const period = computed(() => (periods.value.some((p) => p.key === route.query.periode) ? route.query.periode : 'saison'));
const periodLabel = computed(() => periods.value.find((p) => p.key === period.value)?.label || '');
const freeGame = computed(() => FREE_GAMES.find((g) => g.slug === route.query.jeu) || FREE_GAMES[0]);
const freeLevel = computed(() => {
  const asked = String(route.query.niveau || '').toUpperCase();
  return freeGame.value.levels.includes(asked) ? asked : freeGame.value.levels[0];
});

const go = (q) => router.replace({ query: { ...route.query, ...q } });

const data = ref(null);
const loading = ref(true);
const error = ref('');
// Le jour et la saison de Paris, donnés par le serveur (jamais l'horloge du navigateur).
const today = ref(null);
const currentSeason = ref(null);
const season = computed(() => data.value?.season || currentSeason.value);

// Les classements déjà vus pendant la visite (audit des lenteurs) : revenir sur un onglet ou une
// période le montre tout de suite, puis le relit en fond. Seule la dernière lecture lancée compte.
const seen = new Map();
let loadSeq = 0;
async function load() {
  const seq = ++loadSeq;
  loading.value = true;
  error.value = '';
  const params = { period: PERIOD_API[period.value] };
  if (tab.value === 'jeux') params.mode = mode.value;
  if (tab.value === 'libre') {
    params.game = freeGame.value.slug;
    params.difficulty = freeLevel.value;
  }
  const key = JSON.stringify([tab.value, params]);
  if (seen.has(key)) data.value = seen.get(key);
  try {
    const d = await taverne.ladder(tab.value, params);
    if (seq !== loadSeq) return;
    seen.set(key, d);
    data.value = d;
    if (d.today) today.value = d.today;
    if (d.currentSeason) currentSeason.value = d.currentSeason;
  } catch (e) {
    if (seq !== loadSeq) return;
    data.value = null;
    error.value = taverneError(e);
  } finally {
    if (seq === loadSeq) loading.value = false;
  }
}
watch(() => [tab.value, mode.value, period.value, freeGame.value, freeLevel.value], load);
const firstLoad = load();

// Le Panthéon (onglet Records) : chargé une fois, à la première visite de l'onglet.
const pantheon = ref(null);
watch(tab, async (t) => {
  if (t !== 'libre' || pantheon.value) return;
  try { pantheon.value = await taverne.pantheon(); } catch { /* le Panthéon reste caché */ }
}, { immediate: true });
const capitalize = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : '');

// Les jeux : les lignes, et la mienne en dessous si elle n'y est pas.
const gameRows = computed(() => {
  if (!data.value?.items) return [];
  const items = data.value.items.map((r) => ({ ...r }));
  const me = data.value.me;
  if (me && (me.rank || me.played) && !items.some((r) => r.me)) items.push({ ...me, sep: true });
  return items;
});
// Les fiches ouvertes depuis un tableau gardent précédent / suivant sur ses lignes (spec 10.1, § 10).
const rowIds = computed(() => (tab.value === 'jeux' ? gameRows.value : rows.value).map((r) => r.characterId).filter(Boolean));
// Mon classement : mes deux rangs (celui du classement affiché, et l'autre).
const mine = computed(() => {
  const me = data.value?.me;
  if (!me || tab.value !== 'jeux') return null;
  const asc = mode.value === ASCENSION;
  return { ...me, ascension: asc ? me.rank : me.otherRank, precisionRank: asc ? me.otherRank : me.rank };
});
const podiumValue = (r) => (mode.value === ASCENSION ? fmt(r.renown) : percent(r.precision));
const podiumSub = (r) => (mode.value === ASCENSION
  ? `${r.played} énigme${r.played > 1 ? 's' : ''} jouée${r.played > 1 ? 's' : ''}`
  : `${r.played} énigmes · ${percent(success(r))} trouvées`);

// Entraide et mode libre : les bonnes réponses, puis ce qui départage (le moins d'essais, puis la durée).
const pointsText = (r) => (tab.value === 'libre'
  ? `${fmt(r.points)} · ${r.tries != null ? `${r.tries} essai${r.tries > 1 ? 's' : ''} · ` : ''}${fmtDuration(r.durationMs)}`
  : fmt(r.points));
const rows = computed(() => {
  if (!data.value?.items) return [];
  const items = data.value.items.map((r) => ({ ...r }));
  const me = data.value.me;
  if (me && !items.some((r) => r.me)) {
    const last = items[items.length - 1];
    items.push({ ...me, sep: true, gap: last ? `encore ${fmt(last.points - me.points + 1)} pour la ${last.rank}e place` : '' });
  }
  return items;
});
const emptyText = computed(() => (tab.value === 'libre'
  ? 'Aucun record pour l’instant : lance une partie libre et inscris le premier.'
  : 'Personne n’est encore classé sur cette période.'));

// La saison et le compte à rebours, d'après le jour de Paris donné par le serveur.
const daysLeft = computed(() => daysLeftInSeason(today.value));
const nextSeasonLabel = computed(() => {
  if (!currentSeason.value) return '';
  const [y, m] = currentSeason.value.split('-').map(Number);
  return seasonLabel(m === 12 ? `${y + 1}-01` : `${y}-${String(m + 1).padStart(2, '0')}`);
});
onMounted(async () => {
  // Le premier classement donne déjà le jour et la saison : on ne le redemande que s'il ne les a pas.
  await firstLoad;
  if (!today.value) {
    try {
      const d = await taverne.ladder('jeux', { period: 'JOUR', mode: ASCENSION });
      today.value = d.today;
      currentSeason.value = d.currentSeason;
    } catch { /* sans compte à rebours */ }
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
    seen.clear();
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
.lv-tabs-wrap { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 4px; }
.lv-tab--out { display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.lv-tab {
  display: inline-flex;
  align-items: center;
  gap: 6px;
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
.lv-soon { padding: 0 6px; border: 1px solid var(--er-line); font-family: var(--er-font-body, inherit); font-size: 11px; color: var(--er-faint); }

.lv-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
.lv-card { position: relative; border: 1px solid var(--er-line); background: linear-gradient(160deg, var(--er-panel-2), var(--er-panel)); }
.lv-card.is-active { border-color: var(--er-gold); box-shadow: 0 0 0 1px var(--er-gold), 0 0 24px color-mix(in srgb, var(--er-gold) 18%, transparent); }
.lv-card.is-off { opacity: .6; }
.lv-card-btn { display: flex; gap: 14px; width: 100%; height: 100%; padding: 16px 56px 16px 16px; text-align: left; background: none; border: 0; color: inherit; cursor: pointer; }
.lv-card-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.lv-card-body { display: flex; flex-direction: column; gap: 4px; }
.lv-card-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.lv-card-title { font-family: var(--er-font-display); font-size: 22px; font-weight: 700; color: var(--er-gold-pale); }
.lv-card-text { font-size: 15px; line-height: 1.45; color: var(--er-text-soft); }
.lv-card-help { position: absolute; top: 12px; right: 12px; }

.lv-free { display: flex; flex-wrap: wrap; gap: 12px; }
.lv-table-wrap { overflow-x: auto; }
.lv-table { width: 100%; border-collapse: collapse; }
.lv-table th { padding: 12px 14px; font-family: var(--er-font-display); font-size: 12px; font-weight: 500; letter-spacing: .18em; text-transform: uppercase; color: var(--er-gold-light); text-align: left; border-bottom: 1px solid var(--er-line); }
.lv-table td { padding: 8px 14px; border-bottom: 1px solid var(--er-line-soft); }
.lv-table tr.is-me td { background: color-mix(in srgb, var(--er-gold) 14%, transparent); }
.lv-table tr.is-sep td { border-top: 2px solid var(--er-line); }
.lv-table tr.is-unranked td { color: var(--er-faint); }
.lv-table tr.is-unranked .lv-name strong { color: var(--er-muted); }
.lv-rank { width: 120px; font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-light); }
.lv-rank span { display: block; }
.lv-other { display: block; font-family: var(--er-font-body, inherit); font-size: 12px; color: var(--er-faint); white-space: nowrap; cursor: help; }
.lv-num { text-align: right !important; font-variant-numeric: tabular-nums; white-space: nowrap; }
.lv-member { display: flex; align-items: center; gap: 12px; }
.lv-name { display: flex; flex-direction: column; min-width: 0; }
.lv-name strong { color: var(--er-text); white-space: nowrap; }
.lv-foot { margin: 0; padding: 10px 14px; font-size: 13px; color: var(--er-faint); }

.lv-text { margin-bottom: 10px; color: var(--er-text-soft); }
.lv-defs { display: flex; flex-direction: column; gap: 8px; margin: 0; }
.lv-def { padding: 8px 10px; border: 1px solid var(--er-line-soft); font-size: 14px; line-height: 1.45; color: var(--er-text-soft); }
.lv-def dt { display: inline; font-weight: 700; color: var(--er-text); }
.lv-def dt::after { content: ' = '; font-weight: 400; color: var(--er-faint); }
.lv-def dd { display: inline; margin: 0; }
.lv-medals { display: flex; flex-direction: column; gap: 6px; margin: 0 0 12px; padding: 0; list-style: none; font-size: 15px; color: var(--er-text); }
.lv-medal-crown { display: inline-flex; margin-right: 6px; pointer-events: none; }
.lv-pantheon { display: flex; flex-direction: column; gap: 10px; }
.lv-pantheon-list { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.lv-pantheon-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; padding: 10px 12px; border: 1px solid var(--er-line-soft); }
.lv-pantheon-row--current { border-style: dashed; border-color: var(--er-line); }
.lv-pantheon-month { min-width: 150px; font-family: var(--er-font-display); color: var(--er-gold-pale); }
.lv-pantheon-champions { display: flex; flex-wrap: wrap; gap: 14px; margin: 0; padding: 0; list-style: none; }
.lv-pantheon-champion { display: inline-flex; align-items: center; gap: 8px; }
.lv-pantheon-name { display: inline-flex; align-items: center; color: var(--er-text); }
.lv-pantheon-foot { margin: 0; }
.lv-mine { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px; }
.lv-mine-box { display: flex; flex-direction: column; align-items: center; gap: 2px; padding: 10px; border: 1px solid var(--er-line-soft); text-align: center; }
.lv-mine-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.lv-mine-rank { font-family: var(--er-font-display); font-size: 28px; color: var(--er-gold-pale); }
.lv-check { display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 15px; color: var(--er-text); cursor: pointer; }
.lv-check input { width: 20px; height: 20px; accent-color: var(--er-gold); }
@media (max-width: 900px) {
  .lv-cards { grid-template-columns: 1fr; }
}
@media (max-width: 640px) {
  .lv-tab { padding: 0 10px; font-size: 14px; }
  .lv-table td, .lv-table th { padding: 8px 8px; }
  .lv-rank { width: 92px; }
}
</style>
