<template>
  <FramePanel
    variant="gradient"
    class="mp"
    role="region"
    aria-labelledby="mp-title"
    @pointerenter="onPointer(true, $event)"
    @pointerleave="onPointer(false, $event)"
    @focusin="cycle.setFocus(true)"
    @focusout="onFocusOut"
  >
    <div class="mp-head">
      <h2 id="mp-title" class="mp-title">Le podium de {{ seasonLabel(data?.season) || 'ce mois' }}</h2>
      <span class="tv-tag">change le 1ᵉʳ de chaque mois</span>
    </div>

    <p v-if="sealed" class="mp-state" role="status">Scellé le temps de ta partie d’Erebordle : le podium revient dès qu’elle se termine.</p>
    <p v-else-if="loading && !data" class="mp-state">Chargement du podium…</p>
    <p v-else-if="error" class="mp-state" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>

    <template v-else-if="data">
      <div class="mp-bar">
        <div class="en-seg" role="group" aria-label="Classement affiché">
          <button
            v-for="l in [LADDERS.ascension, LADDERS.precision]"
            :key="l.key"
            type="button"
            :aria-pressed="cycle.current.value === l.key ? 'true' : 'false'"
            @click="cycle.choose(l.key)"
          >{{ l.name }}</button>
        </div>
        <button v-if="cycle.canCycle.value" type="button" class="mp-pause" @click="cycle.togglePause()">
          <template v-if="cycle.paused.value"><span aria-hidden="true">▶</span> Faire défiler</template>
          <template v-else><span aria-hidden="true">⏸</span> Pause</template>
        </button>
      </div>

      <div class="mp-banner">
        <span class="mp-kicker">
          {{ ladder.kicker }}
          <InfoBubble :label="ladder.bubbleLabel" align="center">{{ ladder.bubble }}</InfoBubble>
        </span>
        <span class="mp-line">{{ ladder.homeLine }}</span>
        <span v-if="cycle.canCycle.value" class="mp-progress" aria-hidden="true"><span :style="{ transform: `scaleX(${cycle.progress.value})` }" /></span>
      </div>

      <div class="mp-stage" :aria-live="cycle.ariaLive.value">
        <Transition name="mp-fade" mode="out-in">
          <div :key="cycle.current.value" class="mp-show">
            <p v-if="shown.fallback && shown.top3.length" class="mp-fallback">Les champions de {{ seasonLabel(shown.season) }}</p>
            <div v-if="!shown.top3.length" class="mp-empty">
              <p class="mp-state">Le podium se remplit : joue les énigmes du jour.</p>
              <RouterLink to="/taverne" class="tv-link">Aller à la Taverne →</RouterLink>
            </div>
            <ol v-else class="mp-podium" :aria-label="`${ladder.name} de ${seasonLabel(shown.season)}`">
              <li v-for="slot in slots" :key="slot.place" class="mp-slot" :class="`mp-slot--${slot.place}`">
                <template v-if="slot.row">
                  <span class="mp-embers" aria-hidden="true"><i /><i /><i /><i /></span>
                  <MemberPortrait :character-id="slot.row.characterId" :pseudo="slot.row.pseudo" :list="shown.top3.map((x) => x.characterId)" :round="false">
                    <StandingFigure
                      class="mp-figure"
                      :pseudo="slot.row.pseudo"
                      :title="slot.row.title || ''"
                      :ornament="slot.row.ornament"
                      :skin="slot.row.skin"
                      :breed-id="slot.row.breedId"
                      :sex="slot.row.sex"
                      :show-plate="true"
                      :width="figureWidth"
                      :ornament-width="ornamentWidth"
                      :figure-height="slot.place === 1 ? figureHeight : Math.round(figureHeight * .88)"
                      compact
                    />
                  </MemberPortrait>
                  <span class="mp-step"><span class="mp-place">{{ slot.place }}</span> {{ value(slot.row) }}<ChampionCrown v-if="slot.row.crown" :rank="slot.row.crown.rank" :season="slot.row.crown.season" /></span>
                  <small class="mp-sub">{{ sub(slot.row) }}</small>
                </template>
                <span v-else class="mp-step mp-step--free"><span class="mp-place">{{ slot.place }}</span> place libre</span>
              </li>
            </ol>
          </div>
        </Transition>
      </div>

      <!-- Les champions du mois d'avant : une seule ligne, rien ne bouge (spec 10.1, § 11). -->
      <div v-if="data.champions.top3.length" class="mp-champions">
        <RouterLink :to="{ path: '/classements', query: { tab: 'libre' } }" class="mp-champions-link">Champions de {{ seasonLabel(data.champions.season) }} ›</RouterLink>
        <ul class="mp-champions-list">
          <li v-for="c in data.champions.top3" :key="c.userId">
            <MemberPortrait :character-id="c.characterId" :pseudo="c.pseudo" :list="data.champions.top3.map((x) => x.characterId)"><TaverneHead :breed-id="c.breedId" :sex="c.sex" :cls="c.class" :pseudo="c.hidden ? '' : c.pseudo" /></MemberPortrait>
            <strong>{{ c.pseudo }}</strong><ChampionCrown v-if="c.crown" :rank="c.crown.rank" :season="c.crown.season" />
          </li>
        </ul>
      </div>

      <div class="mp-foot">
        <p class="mp-me">Toi : {{ meText }}</p>
        <RouterLink :to="{ path: '/classements', query: cycle.current.value === PRECISION ? { classement: PRECISION } : {} }" class="mp-btn">Voir les classements</RouterLink>
      </div>
    </template>
  </FramePanel>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
// « Le podium du mois » de l'accueil (spec 10.1, § 9 ; maquettes retours-accueil-*) : les trois
// premiers de l'Ascension et de la Précision, en fausse 3D (socles CSS, halo, braises ; la
// montagne reste la seule scène Three.js de la page). La saison vient du serveur ; chaque
// classement se replie seul sur le podium du mois précédent en début de mois. Ils se succèdent
// toutes les 10 s (usePodiumCycle) ; un choix arrête le défilement ; rien ne bouge avec
// prefers-reduced-motion. Quand l'onglet redevient visible, on recharge : si le mois a changé,
// le podium suit.
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import InfoBubble from '@/components/royaume/InfoBubble.vue';
import StandingFigure from '@/components/taverne/StandingFigure.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import { taverne, taverneError } from '@/services/taverneApi';
import { usePodiumCycle } from '@/composables/usePodiumCycle';
import { prefersReducedMotion } from '@/composables/useMountain';
import { fmt, seasonLabel } from '@/utils/taverne';
import { ASCENSION, LADDERS, PRECISION, ordinal, percent } from '@/utils/ladders';
import { isSealedError } from '@/utils/taverneSeal';
import '@/components/taverne/taverne.css';

const reduced = ref(prefersReducedMotion());
const hidden = ref(typeof document !== 'undefined' && document.hidden);
const cycle = usePodiumCycle({ reduced, hidden });

const data = ref(null);
const loading = ref(true);
const error = ref('');
const sealed = ref(false);

async function load() {
  loading.value = true;
  error.value = '';
  sealed.value = false;
  try {
    data.value = await taverne.podium();
  } catch (e) {
    if (isSealedError(e)) sealed.value = true;
    else error.value = taverneError(e);
  } finally {
    loading.value = false;
  }
}

function onVisibility() {
  hidden.value = document.hidden;
  // Revenu sur l'onglet : la saison a peut-être changé (minuit le 1er) ; le serveur tranche.
  if (!document.hidden) load();
}
function onPointer(inside, e) {
  if (e.pointerType !== 'touch') cycle.setHover(inside);
}
function onFocusOut(e) {
  if (!e.currentTarget.contains(e.relatedTarget)) cycle.setFocus(false);
}
onMounted(() => {
  load();
  cycle.start();
  document.addEventListener('visibilitychange', onVisibility);
});
onBeforeUnmount(() => {
  cycle.stop();
  document.removeEventListener('visibilitychange', onVisibility);
});

const ladder = computed(() => LADDERS[cycle.current.value]);
const shown = computed(() => data.value[cycle.current.value]);
const slots = computed(() => [2, 1, 3].map((place) => ({ place, row: shown.value.top3[place - 1] || null })));
const value = (r) => (cycle.current.value === ASCENSION ? fmt(r.renown) : percent(r.precision));
const sub = (r) => (cycle.current.value === ASCENSION
  ? `${r.played} énigme${r.played > 1 ? 's' : ''} jouée${r.played > 1 ? 's' : ''}`
  : `${r.played} énigmes · ${percent(r.played ? r.found / r.played : null)} trouvées`);
const meText = computed(() => {
  const m = data.value?.me || {};
  const asc = m.ascension ? `${ordinal(m.ascension)} en Ascension` : 'pas encore dans l’Ascension';
  const pre = m.precision ? `${ordinal(m.precision)} en Précision` : 'non classé en Précision';
  return `${asc} · ${pre}`;
});

// Trois personnages côte à côte : plus petits sur téléphone.
const narrow = ref(typeof window !== 'undefined' && window.matchMedia?.('(max-width: 640px)').matches);
const figureWidth = computed(() => (narrow.value ? 104 : 200));
const ornamentWidth = computed(() => (narrow.value ? 112 : 190));
const figureHeight = computed(() => (narrow.value ? 120 : 190));
</script>

<style scoped>
.mp { display: flex; flex-direction: column; gap: 14px; padding: 20px; }
.mp-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mp-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; color: var(--er-gold-pale); }
.mp-state { margin: 0; color: var(--er-text-soft); }
.mp-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mp-pause { min-height: 44px; padding: 0 14px; border: 1px solid var(--er-line); background: none; color: var(--er-text); font-size: 14px; cursor: pointer; }
.mp-pause:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.mp-banner { display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; }
.mp-kicker { display: inline-flex; align-items: center; gap: 10px; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.mp-line { font-size: 15px; color: var(--er-text-soft); }
.mp-progress { display: block; width: 140px; height: 3px; background: var(--er-line-soft); overflow: hidden; }
.mp-progress span { display: block; height: 100%; background: var(--er-gold); transform-origin: left; transition: transform .1s linear; }

.mp-stage { position: relative; min-height: 300px; }
.mp-show { display: flex; flex-direction: column; gap: 6px; }
.mp-fallback { margin: 0; text-align: center; font-family: var(--er-font-display); font-size: 15px; letter-spacing: .12em; text-transform: uppercase; color: var(--er-gold-light); }
.mp-empty { display: flex; flex-direction: column; align-items: center; gap: 8px; padding: 40px 0; }
.mp-podium {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  align-items: end;
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
  background: radial-gradient(ellipse 60% 50% at 50% 70%, color-mix(in srgb, var(--er-red) 35%, transparent), transparent 70%);
}
.mp-slot { position: relative; display: flex; flex-direction: column; align-items: center; min-width: 0; }
.mp-slot--1 { padding-bottom: 18px; }
.mp-slot--3 { padding-bottom: 0; }
.mp-slot--2 { padding-bottom: 8px; }
.mp-step { display: inline-flex; align-items: baseline; gap: 8px; margin-top: 4px; padding: 2px 10px; border: 1px solid var(--er-gold); background: var(--er-bg); font-family: var(--er-font-display); font-size: 18px; font-weight: 700; color: var(--er-gold-pale); white-space: nowrap; }
.mp-step--free { font-size: 14px; font-weight: 500; color: var(--er-faint); border-color: var(--er-line); }
.mp-place { font-size: 15px; color: var(--er-gold-light); }
.mp-sub { margin-top: 2px; font-size: 12px; color: var(--er-faint); text-align: center; }

/* Le personnage respire ; les braises montent. Rien ne bouge avec prefers-reduced-motion. */
.mp-figure :deep(.sf-figure) { animation: mp-breathe 4.2s ease-in-out infinite; transform-origin: 50% 100%; }
.mp-slot--2 .mp-figure :deep(.sf-figure) { animation-delay: -1.4s; }
.mp-slot--3 .mp-figure :deep(.sf-figure) { animation-delay: -2.8s; }
@keyframes mp-breathe { 50% { transform: scale(1.015, 1.025); } }
.mp-embers { position: absolute; inset: auto 15% 40px; height: 120px; pointer-events: none; }
.mp-embers i { position: absolute; bottom: 0; width: 3px; height: 3px; border-radius: 50%; background: var(--er-ember); box-shadow: 0 0 6px var(--er-ember); opacity: 0; animation: mp-ember 5s linear infinite; }
.mp-embers i:nth-child(1) { left: 10%; animation-delay: 0s; }
.mp-embers i:nth-child(2) { left: 40%; animation-delay: 1.3s; }
.mp-embers i:nth-child(3) { left: 70%; animation-delay: 2.6s; }
.mp-embers i:nth-child(4) { left: 90%; animation-delay: 3.9s; }
@keyframes mp-ember { 0% { transform: translateY(0); opacity: 0; } 20% { opacity: .9; } 100% { transform: translateY(-110px); opacity: 0; } }
.mp-fade-enter-active, .mp-fade-leave-active { transition: opacity .6s ease; }
.mp-fade-enter-from, .mp-fade-leave-to { opacity: 0; }
@media (prefers-reduced-motion: reduce) {
  .mp-figure :deep(.sf-figure), .mp-embers i { animation: none !important; }
  .mp-embers { display: none; }
  .mp-fade-enter-active, .mp-fade-leave-active { transition: none; }
}

.mp-champions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 10px 12px; border: 1px solid var(--er-line-soft); }
.mp-champions-link { font-family: var(--er-font-display); font-size: 13px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); text-decoration: none; }
.mp-champions-list { display: flex; flex-wrap: wrap; gap: 14px; margin: 0; padding: 0; list-style: none; }
.mp-champions-list li { display: inline-flex; align-items: center; gap: 8px; color: var(--er-text); }
.mp-champions-list :deep(.tv-head) { width: 34px; height: 34px; }
.mp-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mp-me { margin: 0; font-size: 14px; color: var(--er-text-soft); }
.mp-btn { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border: 1px solid var(--er-line); color: var(--er-text); text-decoration: none; }
.mp-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

@media (max-width: 640px) {
  .mp { padding: 16px; }
  .mp-stage { min-height: 240px; }
  .mp-step { font-size: 15px; padding: 2px 6px; }
}
</style>
