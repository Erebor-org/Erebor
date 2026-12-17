<template>
  <EventPanel :id="`draw-${event.id}`" title="Le tirage" :badge="badge">
    <p class="ld-intro">
      La roue tire un nombre entre la plus petite et la plus grande prospection des présents. Si c’est la tienne, tu
      gagnes. Personne ? On relance, sans les nombres déjà sortis. Chaque tirage est enregistré et visible de tous.
    </p>

    <div class="ld-grid" :class="{ 'ld-grid--list': !showWheel }">
      <div v-if="showWheel" class="ld-wheel">
        <p v-if="!state.range" class="ld-wait">
          La roue apparaîtra dès que l’animateur aura pointé les présents. Seuls eux peuvent gagner.
        </p>
        <template v-else>
          <WheelStage3D
            :segments="segments"
            :highlight="highlight"
            :spin-request="spinRequest"
            :size="460"
            @done="onDone"
            @vue:mounted="onWheelMounted"
          />
          <div v-if="animator" class="ld-controls">
            <template v-if="spinning === 'animator'">
              <ButtonRoyal size="lg" disabled>La roue tourne…</ButtonRoyal>
              <p class="ld-note">Le numéro apparaît à l’arrêt de la roue.</p>
            </template>
            <template v-else-if="pending === null">
              <ButtonRoyal size="lg" :disabled="!canSpin" @click="spin">Lancer le tirage n° {{ state.draws.length + 1 }}</ButtonRoyal>
              <p class="ld-note">Visible de l’animateur seulement. Les membres voient la roue tourner en direct.</p>
            </template>
            <template v-else>
              <ButtonRoyal ref="recordRef" size="lg" :disabled="busy" @click="record(pending)">Enregistrer le n° {{ pending }}</ButtonRoyal>
              <p class="ld-note">Le numéro enregistré fait foi : il désigne les gagnants parmi les présents.</p>
            </template>
            <details v-if="pending === null && !spinning" class="ld-manual">
              <summary>Saisir un numéro tiré ailleurs</summary>
              <form class="ld-manual-form" @submit.prevent="record(manual)">
                <label :for="`ld-manual-${event.id}`" class="tv-sr-only">Numéro tiré</label>
                <input :id="`ld-manual-${event.id}`" v-model.number="manual" type="number" inputmode="numeric" :min="state.range.min" :max="state.range.max" class="ld-input" required />
                <ButtonRoyal type="submit" variant="secondary" size="sm" :disabled="busy || manual === null || manual === ''">Enregistrer</ButtonRoyal>
              </form>
            </details>
          </div>
        </template>
      </div>

      <div class="ld-side">
        <p class="ld-status" :class="{ 'is-won': state.won }" aria-live="polite">{{ status }}</p>
        <p v-if="error" class="ld-error" role="alert">{{ error }}</p>
        <h3 class="ld-h3">Les tirages</h3>
        <ol v-if="state.draws.length" class="ld-draws" reversed>
          <li v-for="d in recentFirst" :key="d.id" class="ld-draw" :class="{ 'is-won': d.winners.length }">
            <span class="ld-num">{{ d.number }}</span>
            <span class="ld-who">
              <template v-if="d.winners.length">
                <PersonName v-for="w in d.winners" :key="w.userId" :person="w" :laurels="laurels" />
                <span v-if="teamNames(d)" class="ld-team">{{ teamNames(d) }} gagne</span>
              </template>
              <template v-else>Personne : on relance</template>
            </span>
            <time class="ld-time" :datetime="d.drawnAt">{{ hourText(d.drawnAt) }}</time>
          </li>
        </ol>
        <p v-else class="ld-note">Aucun tirage pour l’instant.</p>
      </div>
    </div>
  </EventPanel>
</template>

<script setup>
// Le tirage du Loto Skeunk (spec 12, § 9.3 ; décision du 16 décembre 2026) : l'animateur fait
// tourner la roue des nombres sur la page puis enregistre le numéro sorti, qui fait foi. Les
// membres suivent en direct (useLotoDraws, toutes les 3 s) : leur roue tourne jusqu'au numéro
// enregistré. La roue (Three.js, chargée à la demande) est la seule scène 3D de la page, sans
// caméra liée à la souris ; sans WebGL, sa version à plat. Les tirages restent listés après les
// résultats.
import { computed, defineAsyncComponent, nextTick, ref, toRef, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventPanel from './EventPanel.vue';
import PersonName from './PersonName.vue';
import { useLotoDraws } from '@/composables/useLotoDraws';
import { adminDraws, eventsError } from '@/services/eventsApi';
import { drawLine, hourText, lotoNumbers, winnersText } from '@/utils/events';
import { pickIndex } from '@/utils/wheelMath';

const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const props = defineProps({
  event: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});
const emit = defineEmits(['won']);

const { state, set } = useLotoDraws(toRef(() => props.event.slug), props.event.loto);

const busy = ref(false);
const error = ref('');
const manual = ref(null);
const recordRef = ref(null);
/** Le numéro sorti de la roue de l'animateur, pas encore enregistré. */
const pending = ref(null);
/** Qui fait tourner la roue : l'animateur (son tirage) ou un membre (le tirage enregistré). */
const spinning = ref(null);
const spinRequest = ref(null);
let spinCount = 0;
const seen = new Set((props.event.loto?.draws ?? []).map((d) => d.id));

const live = computed(() => ['LIVE', 'RESULTS_PENDING'].includes(state.value.moment));
const showWheel = computed(() => live.value);
const animator = computed(() => props.event.canManage && live.value && !state.value.won);
const latest = computed(() => state.value.draws.at(-1) ?? null);

/**
 * Les parts de la roue : la plage sans les nombres déjà sortis. Le dernier sorti reste affiché
 * (en or) tant que l'animateur ne relance pas.
 */
const segments = computed(() => {
  const draws = state.value.draws;
  const keepLatest = spinning.value !== 'animator' && pending.value === null;
  return lotoNumbers(state.value.range, keepLatest ? draws.slice(0, -1) : draws).map((n) => ({ key: n, label: String(n) }));
});
const indexOf = (n) => segments.value.findIndex((s) => s.key === n);
const highlight = computed(() => {
  if (spinning.value) return -1;
  if (pending.value !== null) return indexOf(pending.value);
  return latest.value ? indexOf(latest.value.number) : -1;
});
const canSpin = computed(() => !busy.value && !spinning.value && lotoNumbers(state.value.range, state.value.draws).length >= 2);

/** Par équipes (lot 12.1) : l'équipe (ou les équipes) du gagnant. */
function teamNames(draw) {
  const names = (draw.winnerTeamIds ?? []).map((id) => props.event.teams?.find((t) => t.id === id)?.name).filter(Boolean);
  return names.join(' et ');
}
const recentFirst = computed(() => [...state.value.draws].reverse());
const badge = computed(() => {
  const r = state.value.range;
  if (!r) return '';
  const left = lotoNumbers(r, state.value.draws).length;
  return `de ${r.min} à ${r.max} · ${left} nombre${left > 1 ? 's' : ''} encore en jeu`;
});
const status = computed(() => {
  if (spinning.value) return 'La roue tourne…';
  if (pending.value !== null) return `Sorti : ${pending.value}. Enregistre-le pour désigner les gagnants.`;
  if (state.value.won && latest.value) return `${drawLine(latest.value)} Bravo ! L’animateur publie les résultats.`;
  if (latest.value) return `${drawLine(latest.value)} ${animator.value ? 'Relance la roue.' : 'On relance.'}`;
  if (!live.value) return 'Le tirage a lieu le soir de l’événement, après le donjon.';
  return state.value.range ? 'La roue attend le premier tirage.' : 'Les présents sont en cours de pointage.';
});

/** L'animateur lance la roue : le numéro est choisi avant l'animation, la roue le montre. */
async function spin() {
  if (!canSpin.value) return;
  error.value = '';
  spinning.value = 'animator';
  await nextTick();
  const k = pickIndex(segments.value.length);
  pending.value = segments.value[k].key;
  spinRequest.value = { id: ++spinCount, index: k };
}

async function onDone() {
  const who = spinning.value;
  spinning.value = null;
  if (who === 'animator') {
    await nextTick();
    recordRef.value?.$el?.focus?.();
  }
}

async function record(number) {
  busy.value = true;
  error.value = '';
  try {
    const next = await adminDraws.record(props.event.id, Number(number));
    next.draws.forEach((d) => seen.add(d.id));
    pending.value = null;
    manual.value = null;
    set(next);
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}

/** La roue vient d'être montée : elle tourne jusqu'au dernier numéro sorti, s'il y en a un. */
async function onWheelMounted() {
  await nextTick();
  const k = latest.value ? indexOf(latest.value.number) : -1;
  if (k < 0 || spinning.value) return;
  spinning.value = 'member';
  spinRequest.value = { id: ++spinCount, index: k };
}

// Un membre voit chaque nouveau tirage : sa roue tourne jusqu'au numéro enregistré.
watch(() => state.value.draws, async (draws) => {
  const fresh = draws.filter((d) => !seen.has(d.id));
  fresh.forEach((d) => seen.add(d.id));
  const last = fresh.at(-1);
  if (!last || spinning.value) return;
  await nextTick();
  const k = indexOf(last.number);
  if (k < 0) return;
  spinning.value = 'member';
  spinRequest.value = { id: ++spinCount, index: k };
});

watch(() => state.value.won, (won, was) => {
  if (won && !was) emit('won', winnersText(latest.value?.winners ?? []));
});
</script>

<style scoped>
.ld-intro { margin: 0; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.ld-grid { display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 24px; align-items: start; }
.ld-grid--list { grid-template-columns: 1fr; }
.ld-wheel { display: flex; flex-direction: column; align-items: center; gap: 14px; min-width: 0; }
.ld-wait { margin: 0; padding: 40px 20px; border: 1px dashed var(--er-line); color: var(--er-text-soft); text-align: center; }
.ld-controls { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.ld-note { margin: 0; font-size: 13px; color: var(--er-muted); text-align: center; }
.ld-manual { font-size: 13px; color: var(--er-text-soft); }
.ld-manual summary { cursor: pointer; text-align: center; }
.ld-manual-form { display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 8px; }
.ld-input { width: 110px; min-height: 40px; padding: 4px 8px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; }
.ld-side { display: flex; flex-direction: column; gap: 10px; min-width: 0; }
.ld-status { margin: 0; padding: 12px 14px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); color: var(--er-text); }
.ld-status.is-won { border-color: var(--er-el-air); color: var(--er-el-air); font-weight: 700; }
.ld-error { margin: 0; font-size: 14px; color: var(--er-red-bright); }
.ld-h3 { margin: 6px 0 0; padding-bottom: 6px; border-bottom: 1px solid var(--er-line-soft); font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold); }
.ld-draws { display: grid; margin: 0; padding: 0; list-style: none; }
.ld-draw { display: grid; grid-template-columns: 64px 1fr auto; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
.ld-draw.is-won { background: color-mix(in srgb, var(--er-el-air) 12%, transparent); }
.ld-num { font-family: var(--er-font-display); font-size: 24px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.ld-who { display: flex; flex-wrap: wrap; gap: 6px 12px; font-size: 14px; color: var(--er-text-soft); }
.ld-team { flex-basis: 100%; font-size: 13px; font-weight: 700; color: var(--er-el-air); }
.ld-draw.is-won .ld-who { color: var(--er-text); font-weight: 700; }
.ld-time { font-size: 12px; color: var(--er-muted); }
@media (max-width: 900px) {
  .ld-grid { grid-template-columns: 1fr; }
}
</style>
