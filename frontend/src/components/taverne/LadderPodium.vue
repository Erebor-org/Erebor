<template>
  <ol class="lp" aria-label="Le podium">
    <li v-for="slot in slots" :key="slot.place" class="lp-slot" :class="`lp-slot--${slot.place}`">
      <template v-if="slot.row">
        <MemberPortrait :character-id="slot.row.characterId" :pseudo="slot.row.pseudo" :list="ids" :round="false">
          <StandingFigure
            :pseudo="slot.row.pseudo"
            :title="slot.row.title || ''"
            :ornament="slot.row.ornament"
            :skin="slot.row.skin"
            :breed-id="slot.row.breedId"
            :sex="slot.row.sex"
            :show-plate="true"
            :width="figureWidth"
            :ornament-width="ornamentWidth"
            :figure-height="slot.place === 1 ? figureHeight : Math.round(figureHeight * .9)"
            compact
          />
        </MemberPortrait>
        <div class="lp-step" :style="{ height: `${STEP[slot.place]}px` }">
          <span class="lp-place">{{ slot.place }}</span>
        </div>
        <p class="lp-points">{{ pointsText(slot.row) }}<ChampionCrown v-if="slot.row.crown" :rank="slot.row.crown.rank" :season="slot.row.crown.season" :size="20" /></p>
        <p v-if="subText" class="lp-sub">{{ subText(slot.row) }}</p>
      </template>
      <div v-else class="lp-empty">
        <div class="lp-step" :style="{ height: `${STEP[slot.place]}px` }"><span class="lp-place">{{ slot.place }}</span></div>
        <p class="tv-note">Place libre</p>
      </div>
    </li>
  </ol>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
// Le podium d'un classement (maquette N6) : les trois premiers debout sur leurs socles, la plaque
// et l'ornement au-dessus de la tête, sur des marches en fausse 3D (2e, 1er, 3e). Un membre
// masqué reste « Un membre d'Erebor », sans classe ni apparence.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import StandingFigure from './StandingFigure.vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';

const props = defineProps({
  rows: { type: Array, default: () => [] },
  pointsText: { type: Function, required: true },
  /** Une ligne sous la valeur (« 180 énigmes jouées »). */
  subText: { type: Function, default: null },
});

const STEP = { 1: 110, 2: 80, 3: 62 };
// Un clic sur un personnage ouvre sa fiche (spec 10.1, § 10).
const ids = computed(() => props.rows.map((r) => r.characterId).filter(Boolean));
const slots = computed(() => [2, 1, 3].map((place) => ({ place, row: props.rows[place - 1] || null })));

// Des ornements plus petits sur téléphone (les trois tiennent côte à côte).
const narrow = ref(false);
let mq = null;
const onChange = () => { narrow.value = mq.matches; };
onMounted(() => {
  mq = window.matchMedia('(max-width: 640px)');
  onChange();
  mq.addEventListener('change', onChange);
});
onBeforeUnmount(() => mq?.removeEventListener('change', onChange));
const figureWidth = computed(() => (narrow.value ? 110 : 300));
const ornamentWidth = computed(() => (narrow.value ? 120 : 280));
const figureHeight = computed(() => (narrow.value ? 130 : 230));
</script>

<style scoped>
.lp { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); align-items: end; gap: 18px; margin: 0; padding: 0; list-style: none; }
.lp-slot { display: flex; flex-direction: column; align-items: center; min-width: 0; }
.lp-step {
  position: relative;
  width: 100%;
  margin-top: -8px;
  display: grid;
  place-items: center;
  background: linear-gradient(180deg, var(--er-gold-pale), var(--er-gold) 60%, color-mix(in srgb, var(--er-gold) 70%, var(--er-bg)));
  box-shadow: inset 0 -6px 12px color-mix(in srgb, var(--er-bg) 35%, transparent), 0 12px 24px rgba(0, 0, 0, .4);
}
.lp-slot--1 .lp-step { background: linear-gradient(180deg, var(--er-medal-gold), var(--er-gold)); }
.lp-place { font-family: var(--er-font-display); font-size: 34px; font-weight: 700; color: var(--er-on-gold); }
.lp-points { margin: 10px 0 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.lp-sub { margin: 2px 0 0; font-size: 13px; color: var(--er-faint); text-align: center; }
.lp-empty { display: flex; flex-direction: column; align-items: center; width: 100%; }
@media (max-width: 640px) {
  .lp { gap: 8px; }
  .lp-place { font-size: 24px; }
  .lp-points { font-size: 16px; }
}
</style>
