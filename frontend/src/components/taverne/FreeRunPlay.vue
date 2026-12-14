<template>
  <div class="tv-layout">
    <div class="tv-main">
      <slot name="head" />

      <!-- Avant la partie -->
      <FramePanel v-if="!run" variant="pierre" still class="fr-start">
        <h2 class="tv-h2">Mode libre · 90 secondes</h2>
        <ul class="fr-rules">
          <li>Trouve le plus de {{ noun }} possible en 90 secondes, l’un après l’autre.</li>
          <li>À bonnes réponses égales, le moins d’essais l’emporte, puis le plus rapide.</li>
          <li>Un indice coûte 5 secondes. Pas de Renommée ici : des records à battre.</li>
        </ul>
        <div v-if="chooseDifficulty && difficulties.length > 1" class="en-seg" role="group" aria-label="Difficulté">
          <button v-for="d in difficulties" :key="d" type="button" :aria-pressed="difficulty === d ? 'true' : 'false'" @click="difficulty = d">
            {{ LEVELS[d].label }}
          </button>
        </div>
        <p v-if="chooseDifficulty" class="tv-note">{{ poolText }}</p>
        <div class="fr-actions">
          <ButtonRoyal class="fr-go" :disabled="busy" @click="start(difficulty)">Lancer le jeu</ButtonRoyal>
          <RouterLink :to="recordsLink" class="tv-link">Voir les records →</RouterLink>
        </div>
        <p v-if="message" class="tv-error" role="alert">{{ message }}</p>
      </FramePanel>

      <!-- Pendant la partie -->
      <template v-else-if="open">
        <div class="fr-bar">
          <div class="fr-clock" :class="{ 'is-low': remaining < 15000 }" role="timer" :aria-label="`Temps restant : ${seconds} secondes`">
            <svg viewBox="0 0 80 80" aria-hidden="true">
              <circle cx="40" cy="40" r="34" class="fr-clock-bg" />
              <circle cx="40" cy="40" r="34" class="fr-clock-fill" :style="{ strokeDashoffset: dash }" />
            </svg>
            <span class="fr-clock-text">{{ clockText }}</span>
          </div>
          <div class="tv-figures">
            <div class="tv-figure"><span class="tv-figure-label">Trouvés</span><span class="tv-figure-value">{{ run.score }}</span></div>
            <div class="tv-figure"><span class="tv-figure-label">Essais</span><span class="tv-figure-value">{{ run.tries ?? 0 }}</span></div>
          </div>
          <button type="button" class="pf-btn" :disabled="busy" @click="end">Arrêter le jeu</button>
        </div>

        <GuessInput ref="inputRef" :kind="kind" :level="run.difficulty" :placeholder="placeholder" :disabled="busy" :message="message" @submit="onGuess" />

        <FramePanel v-if="run.guesses.length" variant="gradient" flush class="fr-grid">
          <GuessGrid :game="game" :guesses="run.guesses" :animate="animate" />
        </FramePanel>
        <p v-if="lastSolved" class="fr-solved" role="status">Trouvé : <strong>{{ lastSolved }}</strong> · énigme suivante !</p>
      </template>

      <!-- Après la partie -->
      <FramePanel v-else variant="pierre" still class="fr-start" role="status">
        <Kicker size="sm">Partie terminée · {{ run.status === 'ABANDON' ? 'arrêtée' : 'temps écoulé' }}</Kicker>
        <p class="fr-final">{{ run.score }} <small>bonne{{ run.score > 1 ? 's' : '' }} réponse{{ run.score > 1 ? 's' : '' }}</small></p>
        <p class="tv-note">En {{ run.tries ?? 0 }} essai{{ (run.tries ?? 0) > 1 ? 's' : '' }}<template v-if="run.durationMs"> et {{ fmtDuration(run.durationMs) }}</template>.</p>
        <ul v-if="run.solved.length" class="fr-list">
          <li v-for="s in run.solved" :key="s.round">{{ s.round }}. {{ s.name }}</li>
        </ul>
        <div class="fr-actions">
          <ButtonRoyal :disabled="busy" @click="start(run.difficulty)">Relancer le jeu</ButtonRoyal>
          <button v-if="chooseDifficulty && difficulties.length > 1" type="button" class="pf-btn" @click="reset">Changer de niveau</button>
          <RouterLink :to="recordsLink" class="tv-link">Voir les records →</RouterLink>
        </div>
      </FramePanel>
    </div>

    <aside class="tv-side" aria-label="Indices et informations">
      <slot name="side-top" />
      <FramePanel v-if="open" variant="gradient">
        <h2 class="tv-h2 tv-h2--row">Indices <span class="tv-tag">−5 s chacun</span></h2>
        <HintBar :key="run.round" :labels="HINT_LABELS[game]" :hints="run.hints" cost="−5 s" :disabled="busy" @take="hint" />
        <p class="tv-note fr-note">Les indices se remettent à zéro à chaque nouvelle énigme.</p>
      </FramePanel>
      <FramePanel v-else variant="gradient">
        <h2 class="tv-h2 tv-h2--row">Indices <span class="tv-tag">−5 s chacun</span></h2>
        <ol class="fr-hints">
          <li v-for="(label, i) in HINT_LABELS[game]" :key="label"><span aria-hidden="true">{{ ['I', 'II', 'III', 'IV', 'V'][i] }}</span> {{ label }}</li>
        </ol>
        <p class="tv-note fr-note">À ouvrir pendant la partie, dans l’ordre, pour chaque énigme.</p>
      </FramePanel>
      <slot name="side" />
    </aside>
  </div>
</template>

<script setup>
// Le mode libre (spec 10, § 4 ; maquette N5) : 90 s chronométrées par le serveur, une énigme à
// la fois, aucune Renommée ; à bonnes réponses égales, le moins d'essais l'emporte. Le compte à
// rebours affiché part du temps restant donné par le serveur. Le niveau se choisit ici, ou en haut
// de la page (GameModeBar) quand `chooseDifficulty` est faux.
import { computed, onMounted, ref, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import GuessInput from './GuessInput.vue';
import GuessGrid from './GuessGrid.vue';
import HintBar from './HintBar.vue';
import { useFreeRun } from '@/composables/useTaverneGame';
import { HINT_LABELS, LEVELS, fmtDuration } from '@/utils/taverne';
import './taverne.css';

const props = defineProps({
  game: { type: String, required: true },
  slug: { type: String, required: true },
  kind: { type: String, required: true },
  difficulties: { type: Array, default: () => ['NORMAL'] },
  initialDifficulty: { type: String, default: 'NORMAL' },
  placeholder: { type: String, default: '' },
  /** « monstres », « membres » : ce qu'on enchaîne. */
  noun: { type: String, default: 'bonnes réponses' },
  chooseDifficulty: { type: Boolean, default: true },
});
const emit = defineEmits(['running']);

const { run, message, busy, remaining, animate, open, start, guess, hint, end, resume, reset } = useFreeRun(props.slug);
const difficulty = ref(props.initialDifficulty);
const inputRef = ref(null);
const lastSolved = ref('');

onMounted(resume);
watch(open, (v) => emit('running', v), { immediate: true });
// Le niveau choisi en haut de la page : hors partie en cours, il remplace le précédent (et une
// partie finie laisse place à l'écran de départ).
watch(() => props.initialDifficulty, (d) => {
  if (open.value) return;
  difficulty.value = d;
  if (run.value) reset();
});

const poolText = computed(() => (props.game === 'DOFUSDLE'
  ? `${LEVELS[difficulty.value].label} : ${LEVELS[difficulty.value].pool.toLowerCase()}. Jamais l’énigme du jour.`
  : 'Les membres actifs, par leur personnage principal. Jamais l’énigme du jour.'));
const recordsLink = computed(() => ({ path: '/taverne/classements', query: { tab: 'libre', jeu: props.slug, niveau: (run.value?.difficulty || difficulty.value).toLowerCase() } }));

const seconds = computed(() => Math.ceil(remaining.value / 1000));
const clockText = computed(() => `${Math.floor(seconds.value / 60)}:${String(seconds.value % 60).padStart(2, '0')}`);
const CIRC = 2 * Math.PI * 34;
const dash = computed(() => CIRC * (1 - Math.min(1, remaining.value / 90000)));

async function onGuess(value) {
  const before = run.value?.score ?? 0;
  const data = await guess(value);
  if (!data) return;
  inputRef.value?.reset();
  lastSolved.value = data.score > before ? data.solved[data.solved.length - 1]?.name || '' : '';
}
</script>

<style scoped>
.fr-start { display: flex; flex-direction: column; gap: 14px; }
.fr-rules { display: flex; flex-direction: column; gap: 6px; margin: 0; padding-left: 20px; font-size: 17px; color: var(--er-text-soft); }
.fr-go { min-width: 220px; }
.fr-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
.fr-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 18px; }
.fr-clock { position: relative; width: 84px; height: 84px; }
.fr-clock svg { width: 100%; height: 100%; transform: rotate(-90deg); }
.fr-clock-bg { fill: color-mix(in srgb, var(--er-bg) 70%, transparent); stroke: var(--er-line-soft); stroke-width: 6; }
.fr-clock-fill { fill: none; stroke: var(--er-gold); stroke-width: 6; stroke-dasharray: 213.6; transition: stroke-dashoffset .2s linear; }
.fr-clock.is-low .fr-clock-fill { stroke: var(--er-red-bright); }
.fr-clock-text { position: absolute; inset: 0; display: grid; place-items: center; font-family: var(--er-font-display); font-size: 20px; font-weight: 700; color: var(--er-text); font-variant-numeric: tabular-nums; }
.fr-grid { padding: 8px 10px 10px; }
.fr-solved { margin: 0; font-size: 16px; color: var(--er-gold-pale); }
.fr-final { margin: 0; font-family: var(--er-font-display); font-size: 48px; font-weight: 700; color: var(--er-gold-pale); }
.fr-final small { font-size: 18px; color: var(--er-text-soft); }
.fr-list { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 0; padding: 0; list-style: none; font-size: 15px; color: var(--er-text-soft); }
.fr-note { margin-top: 12px; }
.fr-hints { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; font-size: 16px; color: var(--er-text-soft); }
.fr-hints span { display: inline-block; width: 28px; font-family: var(--er-font-display); color: var(--er-gold-light); }
@media (prefers-reduced-motion: reduce) {
  .fr-clock-fill { transition: none; }
}
@media (max-width: 640px) {
  .fr-go { flex: 1 1 100%; }
}
</style>
