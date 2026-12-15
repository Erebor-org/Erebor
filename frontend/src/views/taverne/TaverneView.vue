<template>
  <div class="en-page tv-page">
    <div class="tv-layout">
      <div class="tv-main">
        <header>
          <Kicker size="lg">La Taverne<template v-if="today"> · {{ dayLabel(today.day) }}</template></Kicker>
          <h1 class="tv-h1 er-carved">Les jeux du jour</h1>
          <p class="tv-intro">
            Des énigmes, les mêmes pour toute la guilde, renouvelées à minuit. Chacune rapporte jusqu’à 50 de
            Renommée<template v-if="x2Game"> ; aujourd’hui, <strong>{{ x2Game.label }} compte double</strong></template>.
          </p>
        </header>
        <div class="tv-figure tv-countdown">
          <span class="tv-figure-label">Nouveaux jeux dans</span>
          <span class="tv-figure-value" role="timer" aria-live="off">{{ countdown }}</span>
        </div>

        <p v-if="loading && !today" class="tv-state">Chargement de la Taverne…</p>
        <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>

        <template v-if="today">
          <section class="tv-grid" aria-label="Les jeux du jour">
            <DailyGameCard v-for="g in orderedGames" :key="g.game" :game="g" />
            <FramePanel as="aside" variant="gradient" class="tv-how" aria-labelledby="tv-how-title">
              <Kicker id="tv-how-title" size="sm">Comment on gagne</Kicker>
              <p class="tv-note tv-how-text">
                50 au premier essai, −5 par essai de plus, 10 au minimum si tu trouves : moins tu fais d’essais, plus tu marques.
                Le jeu ×2 double tout. En Dofusdle Expert, tout compte ×1,5.
              </p>
              <p class="tv-note tv-how-text">Un indice gratuit s’ouvre après 4, 8 puis 12 essais ratés (15 essais au plus).</p>
              <p class="tv-note tv-how-text">Le mode libre ne rapporte pas de Renommée : il a ses propres records, départagés au moins d’essais.</p>
              <p class="tv-note tv-how-text">
                Pour être prévenu à minuit sur Discord, prends le rôle <strong>@Joueurs</strong> en réagissant au message épinglé du salon #taverne.
              </p>
              <RouterLink to="/classements" class="tv-link">Voir les classements →</RouterLink>
            </FramePanel>
          </section>

          <section class="tv-duels" aria-labelledby="tv-duels-title">
            <div class="tv-section-head">
              <h2 id="tv-duels-title" class="tv-section-title">Les duels</h2>
              <p class="tv-note">En direct contre un membre · cote Elo · 10 de Renommée par victoire, 5 victoires comptées par jour</p>
            </div>
            <div class="tv-duel-grid">
              <FramePanel v-for="d in DUELS" :key="d.title" as="article" variant="gradient" class="tv-duel">
                <span class="dg-duel-art" aria-hidden="true"><DofusImage :src="duelArt()" alt="" width="48" height="48" placeholder /></span>
                <div>
                  <h3 class="tv-duel-title">{{ d.title }}</h3>
                  <p class="tv-note">{{ d.text }}</p>
                </div>
                <span class="tv-tag">Bientôt</span>
              </FramePanel>
            </div>
          </section>
        </template>
      </div>

      <aside v-if="today" class="tv-side" aria-label="Ma journée et les classements">
        <FramePanel variant="gradient">
          <h2 class="tv-h2 tv-h2--row">Ma journée <span class="tv-tag">{{ doneCount }} / {{ playable.length }}</span></h2>
          <!-- Récap du jour (14 déc. 2026) : la Renommée gagnée sur la Renommée possible, énigme par énigme -->
          <div class="tv-day">
            <span class="tv-day-figure">{{ fmt(earned) }}<small class="tv-day-of"> / {{ fmt(possibleToday) }}</small></span>
            <p class="tv-day-text">
              de Renommée gagnée aujourd’hui
              <span v-if="remaining > 0" class="tv-note">Encore {{ fmt(remaining) }} à gagner<template v-if="x2Possible"> dont {{ fmt(x2Possible) }} grâce au ×2</template>.</span>
              <span v-else-if="possibleToday" class="tv-note">Tout est joué pour aujourd’hui.</span>
            </p>
          </div>
          <ProgressBar
            v-if="possibleToday"
            class="tv-day-bar"
            :value="(earned / possibleToday) * 100"
            label="Renommée gagnée aujourd’hui"
            :value-text="`${fmt(earned)} sur ${fmt(possibleToday)}`"
          />
          <ul class="tv-day-list">
            <li v-for="p in dayPuzzles" :key="p.key">
              <RouterLink :to="p.to" class="tv-day-row">
                <span class="tv-day-what">
                  <span class="tv-day-name">{{ p.name }}<em v-if="p.x2" class="tv-day-x2">×2</em></span>
                  <span class="tv-day-pts">{{ p.points }}</span>
                </span>
                <span class="tv-status" :class="`is-${p.tone}`">{{ p.state }}</span>
              </RouterLink>
            </li>
          </ul>
          <div class="tv-streak">
            <strong>{{ today.streak > 0 ? `Série de ${today.streak} jour${today.streak > 1 ? 's' : ''}` : 'Pas encore de série' }}</strong>
            <span class="tv-note">Joue au moins un jeu par jour pour la garder<template v-if="today.bestStreak > today.streak"> · ta meilleure : {{ today.bestStreak }} jours</template>.</span>
          </div>
          <template v-if="today.nextReward">
            <p class="tv-next">
              <span>Prochain ornement : <strong>{{ today.nextReward.title }}</strong></span>
              <span v-if="today.nextReward.progress" class="tv-note">{{ fmt(today.nextReward.progress.value) }} / {{ fmt(today.nextReward.progress.target) }}</span>
            </p>
            <ProgressBar
              v-if="today.nextReward.progress"
              :value="(today.nextReward.progress.value / today.nextReward.progress.target) * 100"
              :label="`Progression vers ${today.nextReward.title}`"
              :value-text="`${fmt(today.nextReward.progress.value)} sur ${fmt(today.nextReward.progress.target)}`"
            />
          </template>
          <RouterLink to="/taverne/apparence" class="tv-link">Voir mon apparence →</RouterLink>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2 tv-h2--row">Classement du jour <RouterLink :to="{ path: '/classements', query: { periode: 'jour' } }" class="tv-link">Tout voir</RouterLink></h2>
          <p v-if="!dayRows.length" class="tv-note">Personne n’a encore fini d’énigme aujourd’hui. À toi de lancer la journée !</p>
          <ol v-else class="tv-rows">
            <li v-for="r in dayRows" :key="`${r.rank}-${r.pseudo}-${r.me}`" class="tv-row" :class="{ 'is-me': r.me }">
              <span class="tv-row-rank">{{ r.rank }}</span>
              <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo" :list="dayRows.map((x) => x.characterId)"><TaverneHead :breed-id="r.breedId" :sex="r.sex" :cls="r.class" :pseudo="r.hidden ? '' : r.pseudo" /></MemberPortrait>
              <span class="tv-row-name">{{ r.pseudo }}<ChampionCrown v-if="r.crown" :rank="r.crown.rank" :season="r.crown.season" /><template v-if="r.me"> (toi)</template></span>
              <span class="tv-row-points">{{ fmt(r.points) }}</span>
            </li>
          </ol>
          <p class="tv-note tv-gap">À égalité, le premier arrivé à ce total passe devant.</p>
        </FramePanel>

        <FramePanel variant="gradient">
          <h2 class="tv-h2">Les réponses d’hier</h2>
          <p v-if="!today.yesterday.length" class="tv-note">Pas d’énigme hier : les premières réponses arriveront demain.</p>
          <template v-else>
            <button type="button" class="pf-btn tv-block" :aria-expanded="showYesterday ? 'true' : 'false'" aria-controls="tv-yesterday" @click="showYesterday = !showYesterday">
              {{ showYesterday ? 'Masquer les réponses' : 'Afficher les réponses' }}
            </button>
            <ul v-show="showYesterday" id="tv-yesterday" class="tv-answers">
              <li v-for="a in today.yesterday" :key="`${a.game}-${a.level}`">
                <span class="tv-note">{{ a.label }}<template v-if="a.game === 'DOFUSDLE'"> {{ a.level === 'EXPERT' ? 'Expert' : 'Normal' }}</template></span>
                <strong>{{ a.answer.name }}</strong>
              </li>
            </ul>
          </template>
        </FramePanel>
      </aside>
    </div>
  </div>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
// La Taverne (maquette N1) : les jeux du jour, ma journée, le classement du jour, les réponses
// d'hier. Les jeux de la 10b et les duels (10c) sont annoncés « bientôt ».
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyGameCard from '@/components/taverne/DailyGameCard.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import { taverne, taverneError } from '@/services/taverneApi';
import { GAMES, LEVELS, dailyLink, dailyState, dayLabel, duelArt, fmt, isFinished, untilParisMidnight } from '@/utils/taverne';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { setSealed } from '@/utils/taverneSeal';
import '@/components/taverne/taverne.css';

const DUELS = [
  { title: 'Mêlée de sorts', text: 'Retrouve les 4 sorts d’une classe parmi 20 icônes. En 2 manches gagnantes.' },
  { title: 'Chaîne de zone', text: 'Chacun son tour, nomme un monstre de la même zone que le précédent. 15 s par tour.' },
];
// Partagé avec la colonne des jeux : ouvrir un jeu depuis la Taverne ne recharge rien.
const { today, setToday, puzzles, earned, possible: possibleToday } = useTaverneToday();
const loading = ref(true);
const error = ref('');
const showYesterday = ref(false);

async function load() {
  loading.value = true;
  error.value = '';
  try {
    setToday(await taverne.today());
    setSealed(today.value.sealed);
  } catch (e) {
    error.value = taverneError(e);
  } finally {
    loading.value = false;
  }
}

// Le compte à rebours jusqu'à minuit (heure de Paris) ; à minuit, la page se recharge.
const countdown = ref(untilParisMidnight());
let timer = null;
onMounted(() => {
  load();
  timer = setInterval(() => {
    const next = untilParisMidnight();
    if (next > countdown.value && today.value) load();
    countdown.value = next;
  }, 1000);
});
onBeforeUnmount(() => clearInterval(timer));

// Les jeux jouables d'abord (le ×2 en tête), puis ceux qui arrivent, dans l'ordre de la maquette.
const ORDER = Object.keys(GAMES);
const orderedGames = computed(() => [...(today.value?.games || [])].sort((a, b) => {
  const ready = (g) => (GAMES[g.game]?.ready && g.available !== false ? 0 : 1);
  return ready(a) - ready(b) || (b.x2 ? 1 : 0) - (a.x2 ? 1 : 0) || ORDER.indexOf(a.game) - ORDER.indexOf(b.game);
}));
const playable = computed(() => (today.value?.games || []).filter((g) => GAMES[g.game]?.ready && g.available !== false));
const x2Game = computed(() => {
  const g = playable.value.find((x) => x.x2);
  return g ? GAMES[g.game] : null;
});
const doneCount = computed(() => playable.value.filter((g) => g.puzzles.length && g.puzzles.every((p) => p.status && p.status !== 'EN_COURS')).length);

// Ce qui reste à gagner aujourd'hui (au mieux), et la part du ×2 (le supplément qu'il apporte).
const open = computed(() => puzzles.value.filter((p) => !isFinished(p.status)));
const remaining = computed(() => open.value.reduce((t, p) => t + (p.maxRenown || 0), 0));
const x2Possible = computed(() => open.value.filter((p) => p.x2).reduce((t, p) => t + (p.maxRenown || 0) / 2, 0));

// Une ligne par énigme : état, points gagnés sur le maximum, ou « jusqu'à » s'il reste à jouer.
const dayPuzzles = computed(() => puzzles.value.map((p) => {
  const [word, tone] = dailyState(p.status);
  const done = isFinished(p.status);
  return {
    key: `${p.game}:${p.level}`,
    to: dailyLink(p.slug, p.level),
    name: p.game === 'DOFUSDLE' ? `${p.label} ${LEVELS[p.level]?.label}` : p.label,
    x2: p.x2,
    state: word,
    tone,
    points: done ? `${p.renown > 0 ? '+' : ''}${fmt(p.renown ?? 0)} / ${fmt(p.maxRenown)}` : `jusqu’à ${fmt(p.maxRenown)}`,
  };
}));

const dayRows = computed(() => {
  const l = today.value?.dayLadder;
  if (!l) return [];
  const rows = [...(l.items || [])];
  if (l.me && !rows.some((r) => r.me)) rows.push(l.me);
  return rows;
});
</script>

<style scoped>
.tv-countdown { align-self: flex-start; }
.tv-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); gap: 22px; padding-top: 10px; }
.tv-how { display: flex; flex-direction: column; gap: 10px; }
.tv-how-text { color: var(--er-text-soft); }
.tv-section-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px 20px; padding-bottom: 10px; margin-bottom: 16px; border-bottom: 1px solid var(--er-line-soft); }
.tv-section-title { margin: 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 600; color: var(--er-gold-pale); }
.tv-duel-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 22px; }
.tv-duel { display: grid; grid-template-columns: 56px minmax(0, 1fr) auto; align-items: start; gap: 14px; }
.dg-duel-art img { width: 48px; height: 48px; object-fit: contain; }
.tv-duel-title { margin: 0 0 4px; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-gold-pale); }
.tv-day { display: flex; align-items: center; gap: 14px; margin-bottom: 12px; }
.tv-day-figure { flex: none; font-family: var(--er-font-display); font-size: 46px; font-weight: 700; line-height: 1; color: var(--er-gold-pale); }
.tv-day-of { font-size: 22px; font-weight: 600; color: var(--er-text-soft); }
.tv-day-bar { margin-bottom: 12px; }
.tv-day-list { display: flex; flex-direction: column; gap: 4px; margin: 0 0 14px; padding: 0; list-style: none; }
.tv-day-row { display: flex; align-items: center; gap: 10px; padding: 8px 10px; border: 1px solid var(--er-line-soft); color: var(--er-text); text-decoration: none; }
.tv-day-row:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.tv-day-row:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.tv-day-what { flex: 1; display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.tv-day-name { font-size: 15px; font-weight: 600; }
.tv-day-x2 { margin-left: 6px; font-style: normal; font-weight: 700; color: var(--er-gold-light); }
.tv-day-pts { font-size: 13px; color: var(--er-faint); }
.tv-day-text { display: flex; flex-direction: column; margin: 0; font-size: 16px; color: var(--er-text); }
.tv-streak { display: flex; flex-direction: column; gap: 2px; margin-bottom: 14px; padding: 10px 12px; border: 1px solid var(--er-line); }
.tv-streak strong { color: var(--er-text); }
.tv-next { display: flex; justify-content: space-between; gap: 10px; margin: 0 0 6px; font-size: 15px; color: var(--er-text-soft); }
.tv-next strong { color: var(--er-gold-pale); }
.tv-gap { margin-top: 10px; }
.tv-block { width: 100%; min-height: 44px; }
.tv-answers { display: flex; flex-direction: column; gap: 8px; margin: 12px 0 0; padding: 0; list-style: none; }
.tv-answers li { display: flex; justify-content: space-between; gap: 10px; font-size: 15px; }
.tv-answers strong { color: var(--er-gold-pale); }
:deep(.progress-royal) { margin-bottom: 12px; }
@media (max-width: 640px) {
  .tv-grid { grid-template-columns: minmax(0, 1fr); gap: 14px; }
  .tv-duel { grid-template-columns: 48px minmax(0, 1fr); }
  .tv-duel .tv-tag { grid-column: 2; justify-self: start; }
}
</style>
