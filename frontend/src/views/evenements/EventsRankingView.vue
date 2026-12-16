<template>
  <div class="en-page er-page">
    <RouterLink to="/evenements" class="tv-link er-back">← Les événements</RouterLink>

    <header class="er-header">
      <div>
        <Kicker size="lg">Le classement des événements</Kicker>
        <h1 class="tv-h1 er-carved">{{ heading }}</h1>
        <p class="tv-intro">
          Comme en F1 : chaque événement rapporte des points au top 10, et chaque participant présent gagne
          {{ ranking?.participation ?? 5 }} points. Ce classement est à part de celui des mini-jeux de la Taverne.
        </p>
      </div>
      <div v-if="tabs.length > 1" class="en-seg er-tabs" role="group" aria-label="Période">
        <button
          v-for="t in tabs"
          :key="t.key"
          type="button"
          :aria-pressed="String(t.key === period)"
          @click="setPeriod(t.key)"
        >
          {{ t.label }}
        </button>
      </div>
    </header>

    <p v-if="loading && !ranking" class="tv-state">Chargement du classement…</p>
    <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>

    <div v-else-if="ranking" class="tv-layout er-layout">
      <div class="er-main">
        <FramePanel as="section" variant="pierre" still class="er-panel" aria-labelledby="er-podium">
          <div class="er-panel-head">
            <h2 id="er-podium" class="er-panel-title">{{ period === 'all' ? 'En tête de tous les temps' : 'En tête de la saison' }}</h2>
            <span class="er-tag">{{ eventsTag }}</span>
          </div>
          <LadderPodium v-if="ranking.rows.length" :rows="podiumRows" :points-text="(r) => `${r.points} points`" :sub-text="(r) => seasonLine(r.source)" />
          <p v-else class="er-empty">Personne n’a encore marqué de points. Le premier événement clôturé ouvre le classement.</p>
        </FramePanel>

        <FramePanel as="section" variant="pierre" still class="er-panel" aria-labelledby="er-table">
          <div class="er-panel-head">
            <h2 id="er-table" class="er-panel-title">Le tableau des points</h2>
            <span class="er-tag">{{ ranking.rows.length }} membre{{ ranking.rows.length > 1 ? 's' : '' }} classé{{ ranking.rows.length > 1 ? 's' : '' }}</span>
          </div>
          <div v-if="ranking.rows.length" class="er-scroll" tabindex="0" aria-label="Le tableau des points, défilant">
            <table class="er-table">
              <caption class="tv-sr-only">Points de chaque membre, événement par événement</caption>
              <thead>
                <tr>
                  <th scope="col" class="er-c-rank">Rang</th>
                  <th scope="col" class="er-c-who">Membre</th>
                  <th v-for="e in ranking.events" :key="e.id" scope="col" class="er-c-ev">
                    <RouterLink :to="`/evenements/${e.slug}`" class="er-ev" :title="e.title">
                      <EventTypeIcon :type="e.type" :size="20" />
                      <span>{{ shortDay(e.startsAt) }}</span>
                      <span class="tv-sr-only">{{ e.title }}</span>
                    </RouterLink>
                  </th>
                  <th scope="col" class="er-c-num">Points</th>
                  <th scope="col" class="er-c-num"><abbr title="victoires et podiums">V · P</abbr></th>
                  <th scope="col" class="er-c-num">Gains</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in ranking.rows" :key="row.person.userId ?? row.rank" :class="{ 'is-me': row.me }">
                  <td class="er-c-rank"><span class="er-rank" :class="`er-rank--${medal(row.rank)}`">{{ row.rank }}</span></td>
                  <th scope="row" class="er-c-who"><PersonName :person="row.person" :laurels="laurels" /></th>
                  <td v-for="e in ranking.events" :key="e.id" class="er-c-ev">
                    <span class="er-cell" :class="`er-cell--${cell(row, e).kind}`" :title="cellTitle(row, e)">{{ cell(row, e).text }}</span>
                  </td>
                  <td class="er-c-num er-points">{{ row.points }}</td>
                  <td class="er-c-num er-vp">{{ row.wins }} · {{ row.podiums }}</td>
                  <td class="er-c-num er-gains">{{ row.kamas > 0 ? kamas(row.kamas) : '—' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
          <p class="er-legend">
            <span class="er-cell er-cell--gold">1</span> 1ᵉʳ
            <span class="er-cell er-cell--silver">2</span> 2ᵉ
            <span class="er-cell er-cell--bronze">3</span> 3ᵉ
            <span class="er-cell er-cell--absent">·</span> absent
            <span class="er-cell er-cell--upcoming" /> à venir
            · Les cases donnent les points de l’événement. V · P : victoires et podiums.
          </p>
        </FramePanel>
      </div>

      <aside class="er-aside" aria-label="Le barème et ma saison">
        <FramePanel as="section" variant="pierre" still class="er-panel" aria-labelledby="er-scale">
          <div class="er-panel-head">
            <h2 id="er-scale" class="er-panel-title er-panel-title--sm">Le barème</h2>
          </div>
          <ol class="er-scale">
            <li v-for="(pts, place) in ranking.scale" :key="place"><b>{{ pts }}</b><span>{{ placeText(Number(place)) }}</span></li>
            <li class="er-scale-part"><b>+{{ ranking.participation }}</b><span>présent</span></li>
          </ol>
          <ul class="er-notes">
            <li>Les {{ ranking.participation }} points de participation vont à chaque <b>présent</b>, classé ou non.</li>
            <li>Loto : seul le gagnant est classé.</li>
            <li>Ex æquo : même place et mêmes points. Au classement, on départage aux victoires, puis aux podiums, puis au nombre de 2ᵉ places, et ainsi de suite.</li>
            <li>Une saison = une année civile, en heure de Paris.</li>
          </ul>
        </FramePanel>

        <FramePanel v-if="period !== 'all'" as="section" variant="pierre" still class="er-panel" aria-labelledby="er-mine">
          <div class="er-panel-head">
            <h2 id="er-mine" class="er-panel-title er-panel-title--sm">Ma saison</h2>
            <span v-if="mine" class="er-tag">{{ placeText(mine.rank) }}</span>
          </div>
          <dl v-if="mine" class="er-mine">
            <dt>Points</dt><dd><b>{{ mine.points }}</b> · {{ mine.gap }}</dd>
            <dt>Événements</dt><dd>{{ mine.played }} sur {{ mine.closed }} clôturé{{ mine.closed > 1 ? 's' : '' }}</dd>
            <dt v-if="mine.best">Meilleur</dt><dd v-if="mine.best">{{ mine.best }}</dd>
            <dt>Gains</dt><dd>{{ mine.kamas }}</dd>
          </dl>
          <p v-else class="er-note">Tu n’as pas encore de points cette saison. Inscris-toi au prochain événement : être présent rapporte déjà {{ ranking.participation }} points.</p>
          <p v-if="upcoming" class="er-note">Encore {{ upcoming }} événement{{ upcoming > 1 ? 's' : '' }} à venir cette saison.</p>
        </FramePanel>

        <FramePanel as="section" variant="pierre" still class="er-panel" aria-labelledby="er-rewards">
          <div class="er-panel-head">
            <h2 id="er-rewards" class="er-panel-title er-panel-title--sm">Les récompenses</h2>
            <span class="er-tag">au 1ᵉʳ janvier</span>
          </div>
          <ul class="er-rewards">
            <li><span class="er-glyph" aria-hidden="true">♛</span><span><b>Champion des événements</b> titre et ornement, au 1ᵉʳ de la saison</span></li>
            <li><span class="er-glyph" aria-hidden="true">✦</span><span><b>Podium des événements</b> titre, aux 2ᵉ et 3ᵉ</span></li>
            <li><span class="er-glyph" aria-hidden="true">❖</span><span><b>Fidèle des événements</b> titre, à qui a participé à {{ FAITHFUL_MIN }} événements dans la saison</span></li>
            <li><span class="er-glyph" aria-hidden="true"><LaurelMark :size="20" /></span><span><b>Le laurier du vainqueur</b> à côté du pseudo pendant un mois, pour le gagnant d’un événement</span></li>
          </ul>
          <p class="er-note">Les titres et ornements se choisissent dans la page Apparence, catégorie « Événements ».</p>
        </FramePanel>
      </aside>
    </div>
  </div>
</template>

<script setup>
// Le classement des événements (spec 12, § 9.5, maquette Q4) : une saison ou tous les temps, le
// podium, le tableau des points événement par événement, le barème, ma saison et les récompenses.
// Les places, les points et le départage viennent du serveur ; ?saison= garde la période choisie.
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import LadderPodium from '@/components/taverne/LadderPodium.vue';
import EventTypeIcon from '@/components/evenements/EventTypeIcon.vue';
import LaurelMark from '@/components/evenements/LaurelMark.vue';
import PersonName from '@/components/evenements/PersonName.vue';
import { events, eventsError } from '@/services/eventsApi';
import { breedId } from '@/utils/classes';
import { FAITHFUL_MIN, kamas, mySeason, placeText, rankingCell, seasonLine, seasonTabs, shortDay } from '@/utils/events';
import '@/components/entraide/entraide.css';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();
const ranking = ref(null);
const loading = ref(false);
const error = ref('');

const period = computed(() => {
  const q = route.query.saison;
  return q === 'all' || /^20\d\d$/.test(String(q ?? '')) ? String(q) : String(ranking.value?.season ?? '');
});
const tabs = computed(() => seasonTabs(ranking.value?.seasons ?? []));
const heading = computed(() => (period.value === 'all' ? 'Tous les temps' : `Saison ${ranking.value?.season ?? ''}`));
const laurels = computed(() => ranking.value?.laurels ?? []);
const closed = computed(() => (ranking.value?.events ?? []).filter((e) => e.done).length);
const upcoming = computed(() => (ranking.value?.events ?? []).length - closed.value);
const eventsTag = computed(() => `${closed.value} événement${closed.value > 1 ? 's' : ''} clôturé${closed.value > 1 ? 's' : ''}${upcoming.value ? ` · ${upcoming.value} à venir` : ''}`);
const mine = computed(() => mySeason(ranking.value));

// Le podium de la Taverne attend un personnage : on lui passe le principal de chacun.
const podiumRows = computed(() => (ranking.value?.rows ?? []).slice(0, 3).map((r) => ({
  characterId: r.person.characterId,
  pseudo: r.person.pseudo,
  breedId: breedId(r.person.class),
  sex: r.person.sex ?? 0,
  points: r.points,
  source: r,
})));

const medal = (rank) => ({ 1: 'gold', 2: 'silver', 3: 'bronze' }[rank] ?? 'plain');
const cell = (row, e) => rankingCell(row, e);
function cellTitle(row, e) {
  const c = rankingCell(row, e);
  if (c.kind === 'upcoming') return `${e.title} : à venir`;
  if (c.kind === 'absent') return `${e.title} : absent`;
  return `${e.title} : ${c.place ? `${placeText(c.place)}, ` : ''}${c.text} points`;
}

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const q = route.query.saison;
    ranking.value = await events.ranking(q === 'all' || /^20\d\d$/.test(String(q ?? '')) ? q : undefined);
  } catch (e) {
    error.value = eventsError(e, 'Le classement n’a pas pu être lu.');
  } finally {
    loading.value = false;
  }
}

function setPeriod(key) {
  router.replace({ query: { ...route.query, saison: key } });
}

onMounted(load);
watch(() => route.query.saison, load);
</script>

<style scoped>
.er-page { max-width: 1440px; }
.er-back { display: inline-block; margin-bottom: 14px; font-size: 15px; }
.er-header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 18px 32px; margin-bottom: 26px; }
.er-tabs { flex: none; margin-top: 8px; }
.er-layout { grid-template-columns: minmax(0, 1fr) 340px; }
.er-main, .er-aside { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
.er-panel { display: flex; flex-direction: column; gap: 16px; padding: 22px 24px; }
.er-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.er-panel-title { margin: 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 600; color: var(--er-gold-pale); }
.er-panel-title--sm { font-size: 22px; }
.er-tag { padding: 2px 8px; border: 1px solid var(--er-line); font-size: 12px; color: var(--er-gold-light); }
.er-empty, .er-note { margin: 0; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }

/* Le tableau : défile en largeur, la colonne du membre reste visible. */
.er-scroll { overflow-x: auto; }
.er-scroll:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.er-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.er-table th, .er-table td { padding: 8px 6px; border-bottom: 1px solid var(--er-line); text-align: left; vertical-align: middle; }
.er-table thead th { font-size: 11px; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--er-faint); white-space: nowrap; }
.er-c-rank { width: 40px; }
.er-c-who { min-width: 150px; font-weight: 400; }
.er-c-ev { width: 58px; text-align: center !important; }
.er-c-num { text-align: right !important; white-space: nowrap; }
.er-ev { display: inline-flex; flex-direction: column; align-items: center; gap: 4px; color: var(--er-faint); text-decoration: none; }
.er-ev:hover, .er-ev:focus-visible { color: var(--er-gold-light); }
.er-rank { display: inline-grid; place-items: center; width: 24px; height: 24px; border-radius: 50%; font-size: 12px; font-weight: 700; background: var(--er-panel-2); color: var(--er-text-soft); }
.er-rank--gold { background: var(--er-medal-gold); color: var(--er-on-gold); }
.er-rank--silver { background: var(--er-medal-silver); color: var(--er-on-gold); }
.er-rank--bronze { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.er-cell { display: inline-grid; place-items: center; min-width: 44px; height: 30px; padding: 0 6px; border: 1px solid var(--er-line); font-size: 13px; font-weight: 700; color: var(--er-text); font-variant-numeric: tabular-nums; }
.er-cell--gold { background: var(--er-medal-gold); border-color: var(--er-medal-gold); color: var(--er-on-gold); }
.er-cell--silver { background: var(--er-medal-silver); border-color: var(--er-medal-silver); color: var(--er-on-gold); }
.er-cell--bronze { background: var(--er-medal-bronze); border-color: var(--er-medal-bronze); color: var(--er-on-gold); }
.er-cell--absent { color: var(--er-faint); font-weight: 400; }
.er-cell--upcoming { border-style: dashed; border-color: color-mix(in srgb, var(--er-line) 70%, transparent); }
.er-points { font-family: var(--er-font-display); font-size: 20px; font-weight: 700; color: var(--er-gold-pale); }
.er-vp, .er-gains { color: var(--er-text-soft); }
.er-table tbody tr.is-me td, .er-table tbody tr.is-me th { background: color-mix(in srgb, var(--er-gold) 12%, var(--er-panel)); }
.er-table tbody tr.is-me { outline: 1px solid color-mix(in srgb, var(--er-gold) 60%, transparent); outline-offset: -1px; }
.er-legend { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin: 0; font-size: 12px; color: var(--er-faint); }
.er-legend .er-cell { min-width: 28px; height: 20px; font-size: 11px; }

/* Le barème */
.er-scale { display: grid; grid-template-columns: repeat(6, 1fr); gap: 6px; margin: 0; padding: 0; list-style: none; }
.er-scale li { display: flex; flex-direction: column; align-items: center; padding: 8px 2px; border: 1px solid var(--er-line); }
.er-scale b { font-family: var(--er-font-display); font-size: 20px; color: var(--er-gold-pale); }
.er-scale span { font-size: 11px; color: var(--er-faint); }
.er-notes { display: grid; gap: 6px; margin: 0; padding-left: 18px; list-style: disc; font-size: 13px; line-height: 1.5; color: var(--er-text-soft); }
.er-notes b { color: var(--er-text); }

/* Ma saison */
.er-mine { display: grid; grid-template-columns: auto 1fr; gap: 8px 16px; margin: 0; font-size: 14px; }
.er-mine dt { font-size: 11px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-faint); padding-top: 2px; }
.er-mine dd { margin: 0; color: var(--er-text); }
.er-mine b { color: var(--er-gold-pale); }

/* Les récompenses */
.er-rewards { display: grid; gap: 0; margin: 0; padding: 0; list-style: none; }
.er-rewards li { display: flex; align-items: center; gap: 14px; padding: 12px 0; border-top: 1px solid var(--er-line); font-size: 13px; line-height: 1.4; color: var(--er-text-soft); }
.er-rewards b { display: block; font-size: 15px; color: var(--er-text); }
.er-glyph { flex: none; display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid var(--er-line); font-size: 20px; color: var(--er-gold); }

@media (max-width: 1100px) {
  .er-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 900px) {
  /* Le tableau défile : le membre reste visible à gauche. */
  .er-c-who { position: sticky; left: 0; z-index: 1; background: var(--er-panel); }
  .er-table tbody tr.is-me th { background: color-mix(in srgb, var(--er-gold) 12%, var(--er-panel)); }
}
@media (max-width: 640px) {
  .er-tabs { width: 100%; }
  .er-tabs button { flex: 1; }
  .er-panel { padding: 18px 14px; }
  .er-c-who { min-width: 120px; }
}
</style>
