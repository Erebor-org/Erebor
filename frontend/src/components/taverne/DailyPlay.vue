<template>
  <div class="tv-layout">
    <div class="tv-main">
      <slot name="head" :view="view" />

      <!-- Énigme réinitialisée (par le Meneur, ou par le serveur pour une cible d'Avis qui n'est pas un recherché) : chacun le voit, sans jamais l'ancienne cible -->
      <p v-if="view?.resetAt" class="dp-reset-banner" role="status">
        <template v-if="view.resetAuto">L’énigme du jour a été remplacée à {{ resetTime }} : sa cible n’était pas un monstre recherché.</template>
        <template v-else>L’énigme du jour a été remplacée par le Meneur à {{ resetTime }}.</template>
        Les parties sur l’ancienne ont été effacées ; la Renommée déjà gagnée reste acquise.
      </p>

      <p v-if="loading && !view" class="tv-state">Chargement de l’énigme…</p>
      <p v-else-if="error" class="tv-error" role="alert">
        {{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button>
      </p>

      <!-- Écran de départ : tant que la partie n'est pas commencée, un seul geste, « Jouer » -->
      <FramePanel v-else-if="view && showIntro" class="dp-intro" variant="pierre" still>
        <Kicker size="sm">{{ introKicker }}</Kicker>
        <h2 class="dp-intro-title">{{ introTitle || (kind === 'members' ? 'Trouve le membre du jour' : 'Trouve le monstre du jour') }}</h2>
        <ul class="dp-intro-facts">
          <slot name="intro-facts" :view="view" />
          <li><strong>{{ view.maxGuesses }}</strong> essais ratés au plus</li>
          <li>
            Jusqu’à <strong>{{ fmt(view.maxScore) }}</strong> points sans essai raté, un peu moins à chaque essai raté
            <template v-if="view.x2"> (×2 aujourd’hui : jusqu’à <strong>{{ fmt(view.maxScore * 2) }}</strong> de Renommée)</template>
          </li>
          <li>Indices <strong>gratuits</strong>{{ unlockText }}</li>
        </ul>
        <div v-if="swatches" class="dp-intro-how">
          <span class="tv-note">Chaque essai colore ses traits :</span>
          <span class="dp-swatch dp-swatch--good">✓ identique</span>
          <span class="dp-swatch dp-swatch--near">≈ proche</span>
          <span class="dp-swatch dp-swatch--bad">× différent</span>
        </div>
        <div class="dp-intro-actions">
          <ButtonRoyal size="lg" class="dp-play" :disabled="busy" @click="play">Jouer</ButtonRoyal>
          <p class="tv-note">Une seule partie par jour. {{ startOnPlay ? 'Elle démarre dès que tu cliques : l’image apparaît.' : 'Elle ne démarre qu’à ton premier essai.' }}</p>
        </div>
      </FramePanel>

      <template v-else-if="view">
        <div class="tv-figures">
          <div class="tv-figure">
            <span class="tv-figure-label">Essais ratés</span>
            <span class="tv-figure-value">{{ misses }}<small class="dp-of">/{{ view.maxGuesses }}</small></span>
          </div>
          <div v-if="!finished" class="tv-figure">
            <span class="tv-figure-label">Si tu trouves</span>
            <span class="tv-figure-value">{{ view.x2 ? ifFound * 2 : ifFound }}</span>
            <span v-if="view.x2" class="tv-figure-sub">×2 compris</span>
          </div>
          <div v-else class="tv-figure">
            <span class="tv-figure-label">Renommée</span>
            <span class="tv-figure-value">+{{ fmt(view.renown) }}</span>
            <span v-if="view.x2" class="tv-figure-sub">×2 compris</span>
          </div>
        </div>

        <!-- Fin de partie : la réponse n'arrive qu'ici -->
        <FramePanel v-if="finished" class="dp-end" variant="pierre" still role="status" aria-live="polite">
          <div class="dp-end-answer">
            <slot name="answer" :answer="view.answer">
            <DofusImage v-if="game === 'DOFUSDLE' && view.answer?.image" :src="serverImg(view.answer.image)" alt="" width="96" height="96" class="dp-end-img" />
            <TaverneHead v-else-if="game === 'EREBORDLE' && view.answer" class="dp-end-head" :breed-id="view.answer.breedId" :sex="view.answer.sex" :cls="view.answer.class" :pseudo="view.answer.name" />
            <div>
              <Kicker size="sm">{{ endKicker }}</Kicker>
              <p class="dp-end-name">{{ view.answer?.name }}</p>
              <p v-if="game === 'DOFUSDLE' && view.answer" class="tv-note">{{ view.answer.type }} · niveau {{ view.answer.level }}</p>
            </div>
            </slot>
          </div>
          <p v-if="twinGuess" class="tv-note dp-end-twin">{{ twinGuess }} a exactement les mêmes colonnes : ton essai compte comme trouvé.</p>
          <p class="dp-end-done">{{ doneLine }} La prochaine arrive à minuit.</p>
          <p class="dp-end-score">
            Score : <strong>{{ view.score }}</strong> / {{ view.maxScore }}
            <template v-if="view.x2"> · Renommée ×2 : <strong>{{ view.renown }}</strong></template>
          </p>
          <ul v-if="rewards.length" class="dp-rewards">
            <li v-for="r in rewards" :key="r.code">
              <span class="dp-dot" :style="{ background: `var(--er-rarity-${r.rarity.toLowerCase()})` }" aria-hidden="true" />
              Nouvelle récompense : <strong>{{ r.title }}</strong> ({{ r.rarityLabel }})
            </li>
          </ul>
          <div class="dp-end-actions">
            <slot name="end" :view="view" />
            <RouterLink to="/taverne" class="pf-btn">Retour à la Taverne</RouterLink>
            <RouterLink v-if="rewards.length" to="/taverne/apparence" class="pf-btn">Voir mon apparence</RouterLink>
          </div>
        </FramePanel>

        <p v-if="!finished && !view.guesses.length" class="dp-start">
          <slot name="start" :view="view">
            <strong>Écris {{ kind === 'members' ? 'le pseudo d’un membre' : 'un monstre' }} pour commencer</strong> : la partie démarre à ton premier essai.
            Moins tu fais d’essais, plus tu marques.
          </slot>
        </p>

        <!-- Le plateau propre au jeu, au-dessus de la saisie : une image (Sortdle, Fragment), une affiche… -->
        <slot name="board-top" :view="view" />

        <!-- La saisie : par défaut l'autocomplétion ; un jeu peut la remplacer (portraits de classe…) -->
        <template v-if="!finished">
          <slot name="input" :view="view" :busy="busy" :message="message" :submit="onGuess">
            <GuessInput
              ref="inputRef"
              :kind="kind"
              :level="level"
              :placeholder="placeholder"
              :disabled="busy"
              :message="message"
              @submit="onGuess"
            >
              <template #after>
                <span class="dp-giveup-wrap">
                  <button v-if="playing && !confirming" type="button" class="pf-btn dp-giveup" :disabled="busy" @click="confirming = true">Abandonner</button>
                  <span v-else-if="playing" class="dp-confirm" role="group" aria-label="Confirmer l’abandon">
                    <button type="button" class="pf-btn dp-giveup" :disabled="busy" @click="doGiveUp">Oui, abandonner</button>
                    <button type="button" class="pf-btn dp-giveup" @click="confirming = false">Non</button>
                  </span>
                </span>
              </template>
            </GuessInput>
          </slot>
          <div v-if="$slots.input && playing" class="dp-giveup-row">
            <!-- Partie acquise (Sortdle, classe trouvée) : s'arrêter garde les points, sans confirmation -->
            <button v-if="stopLabel" type="button" class="pf-btn dp-giveup" :disabled="busy" @click="doGiveUp">{{ stopLabel }}</button>
            <button v-else-if="!confirming" type="button" class="pf-btn dp-giveup" :disabled="busy" @click="confirming = true">Abandonner</button>
            <span v-else class="dp-confirm" role="group" aria-label="Confirmer l’abandon">
              <button type="button" class="pf-btn dp-giveup" :disabled="busy" @click="doGiveUp">Oui, abandonner</button>
              <button type="button" class="pf-btn dp-giveup" @click="confirming = false">Non</button>
            </span>
          </div>
        </template>

        <!-- Les essais : par défaut la grille colorée de Dofusdle et Erebordle -->
        <slot name="board" :view="view" :animate="animate">
          <FramePanel v-if="view.guesses.length" class="dp-grid" variant="gradient" flush>
            <GuessGrid :game="game" :guesses="view.guesses" :animate="animate" />
          </FramePanel>
          <p class="tv-note">
            Les symboles doublent les couleurs : ✓ identique, ≈ proche, × différent ; ↑ ↓ disent de quel côté est la réponse.
            <slot name="legend" />
          </p>
        </slot>
      </template>
    </div>

    <aside class="tv-side" aria-label="Indices et informations">
      <slot name="side-top" :view="view" />
      <FramePanel v-if="view" variant="gradient">
        <h2 class="tv-h2 tv-h2--row">Indices <span class="tv-tag">Gratuits</span></h2>
        <HintBar :labels="HINT_LABELS[game]" :hints="view.hints" :unlocks="view.hintUnlocks || []" :misses="misses" :disabled="busy" :finished="finished" :current="view.boardData?.current ?? null" @take="hint" />
        <p class="tv-note dp-hint-note">{{ hintRule }}</p>
      </FramePanel>
      <slot name="side" :view="view" />

      <!-- Meneur seulement (le serveur le vérifie aussi) : tirer une nouvelle cible pour ce jeu -->
      <FramePanel v-if="view && isOwner" class="dp-reset" variant="gradient">
        <h2 class="tv-h2 tv-h2--row">Meneur <span class="tv-tag">{{ resetScope }}</span></h2>
        <p class="tv-note">Une nouvelle cible remplace celle du jour. Les parties de chacun sur l’énigme actuelle sont effacées (la Renommée gagnée reste acquise) et tout le monde rejoue.</p>
        <button v-if="!resetConfirming" type="button" class="pf-btn dp-reset-btn" :disabled="busy" @click="resetConfirming = true">Réinitialiser l’énigme</button>
        <span v-else class="dp-confirm" role="group" aria-label="Confirmer la réinitialisation">
          <button type="button" class="pf-btn dp-reset-btn" :disabled="busy" @click="doReset">Oui, réinitialiser</button>
          <button type="button" class="pf-btn dp-reset-btn" @click="resetConfirming = false">Non</button>
        </span>
        <p v-if="resetDone" class="tv-note dp-reset-done" role="status">{{ resetDone }}</p>
      </FramePanel>
    </aside>
  </div>
</template>

<script setup>
// Une partie du jour (maquettes N2, N3), le cadre commun des 7 jeux : carte « Jouer », chiffres,
// saisie, plateau, indices, fin de partie avec la réponse. Chaque jeu peut remplacer le plateau
// (slots board-top et board), la saisie (input) et la réponse (answer). Le serveur décide de
// tout ; la réponse n'arrive qu'à la fin.
import { computed, nextTick, ref, toRef, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import GuessInput from './GuessInput.vue';
import GuessGrid from './GuessGrid.vue';
import HintBar from './HintBar.vue';
import TaverneHead from './TaverneHead.vue';
import { useDailyGame } from '@/composables/useTaverneGame';
import { useAuthStore } from '@/stores/authStore';
import { HINT_LABELS, LEVELS, fmt, serverImg } from '@/utils/taverne';
import './taverne.css';

const props = defineProps({
  game: { type: String, required: true },
  slug: { type: String, required: true },
  kind: { type: String, required: true },
  level: { type: String, default: 'NORMAL' },
  placeholder: { type: String, default: '' },
  /** Le titre de la carte « Jouer » (par défaut : le monstre ou le membre du jour). */
  introTitle: { type: String, default: '' },
  /** Les pastilles ✓ ≈ × de la carte « Jouer » (jeux à grille seulement). */
  swatches: { type: Boolean, default: true },
  /** Jeux à image : « Jouer » démarre la partie côté serveur, pour afficher le plateau. */
  startOnPlay: { type: Boolean, default: false },
  /** Partie acquise : le bouton d'abandon devient ce libellé et termine la partie gagnée (Sortdle). */
  stopLabel: { type: String, default: '' },
});
const emit = defineEmits(['update']);

const { view, loading, error, message, busy, animate, rewards, finished, playing, misses, ifFound, load, guess, start, hint, giveUp, reset } = useDailyGame(props.slug, toRef(props, 'level'));
const inputRef = ref(null);
// Réinitialisation par le Meneur (plus bas) : déclarées ici, la montre du niveau les remet à zéro.
const resetConfirming = ref(false);
const resetDone = ref('');

// L'écran de départ : partie ni commencée ni finie, et « Jouer » pas encore cliqué. Pour un jeu à
// grille, cliquer ne commence rien côté serveur (la partie démarre au premier essai) ; pour un jeu
// à image (startOnPlay), la partie démarre au clic, pour montrer le plateau.
const ready = ref(false);
const showIntro = computed(() => !ready.value && !view.value?.started && !finished.value);
const introKicker = computed(() => (props.game === 'DOFUSDLE' ? `Énigme du jour · ${LEVELS[props.level]?.label || ''}` : 'Énigme du jour'));
const unlockText = computed(() => {
  const u = view.value?.hintUnlocks || [];
  if (!u.length) return '';
  return ` après ${u.length > 1 ? `${u.slice(0, -1).join(', ')} puis ${u[u.length - 1]}` : u[0]} essais ratés`;
});
async function play() {
  if (props.startOnPlay && !view.value?.started && !(await start())) return;
  ready.value = true;
  await nextTick();
  inputRef.value?.focus();
}

watch(() => props.level, () => {
  rewards.value = [];
  ready.value = false;
  resetConfirming.value = false;
  resetDone.value = '';
  load();
}, { immediate: true });
watch(view, (v) => emit('update', v));

// « Un indice s'ouvre après 4, 8 puis 12 essais ratés » : les paliers viennent du serveur.
const hintRule = computed(() => {
  const u = view.value?.hintUnlocks || [];
  if (!u.length) return 'Un indice ouvert reste acquis.';
  const list = u.length > 1 ? `${u.slice(0, -1).join(', ')} puis ${u[u.length - 1]}` : `${u[0]}`;
  return `Un indice s’ouvre après ${list} essais ratés. Il ne coûte rien et reste acquis.`;
});

const doneLine = computed(() => (props.game === 'DOFUSDLE' ? `Énigme ${LEVELS[props.level]?.label || ''} du jour terminée.` : 'Énigme du jour terminée.'));
// Dofusdle : un essai tout vert gagne même si ce n'est pas la réponse (jumeaux, 17 déc. 2026).
const twinGuess = computed(() => (view.value?.guesses || []).find((g) => g.guess?.twin)?.guess.name || '');
const endKicker = computed(() => ({ GAGNEE: 'Trouvé !', PERDUE: 'Perdu : c’était', ABANDON: 'Abandon : c’était' }[view.value?.status] || ''));

async function onGuess(value) {
  const data = await guess(value);
  if (data) inputRef.value?.reset();
}

// Abandon en deux temps : la partie compte 0 et ne se rejoue pas.
const confirming = ref(false);
async function doGiveUp() {
  await giveUp();
  confirming.value = false;
}

// Réinitialisation (Meneur) en deux temps, comme l'abandon : nouvelle cible, parties effacées.
const auth = useAuthStore();
const isOwner = computed(() => auth.isOwner);
const resetScope = computed(() => (props.game === 'DOFUSDLE' ? `Énigme ${LEVELS[props.level]?.label || ''}` : 'Énigme du jour'));
const resetTime = computed(() => {
  const at = view.value?.resetAt;
  return at ? new Date(at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit', timeZone: 'Europe/Paris' }) : '';
});
async function doReset() {
  const data = await reset();
  resetConfirming.value = false;
  if (!data) return;
  ready.value = false;
  confirming.value = false;
  const n = data.erased || 0;
  resetDone.value = `Énigme réinitialisée : ${n === 0 ? 'aucune partie à effacer' : n === 1 ? '1 partie effacée' : `${n} parties effacées`}.`;
}

defineExpose({ reload: load, guess: onGuess });
</script>

<style scoped>
.dp-of { font-size: 16px; color: var(--er-muted); }
.dp-grid { padding: 8px 10px 10px; }
.dp-giveup { min-height: 52px; }
.dp-giveup-wrap { display: contents; }
.dp-giveup-row { display: flex; justify-content: flex-end; gap: 8px; }
.dp-confirm { display: inline-flex; gap: 8px; }
.dp-hint-note { margin-top: 12px; }
.dp-reset { display: flex; flex-direction: column; gap: 12px; }
.dp-reset .tv-h2 { margin-bottom: 0; }
.dp-reset-btn { align-self: flex-start; }
.dp-reset-done { color: var(--er-text-soft); }
.dp-reset-banner { margin: 0; padding: 12px 14px; font-size: 16px; color: var(--er-text-soft); border-left: 3px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.dp-intro { display: flex; flex-direction: column; gap: 16px; }
.dp-intro-title { margin: 0; font-family: var(--er-font-display); font-size: 30px; font-weight: 700; color: var(--er-gold-pale); }
.dp-intro-facts { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; font-size: 17px; color: var(--er-text-soft); }
.dp-intro-facts strong { color: var(--er-gold-pale); }
.dp-intro-how { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.dp-swatch { padding: 4px 10px; font-size: 14px; font-weight: 600; }
.dp-swatch--good { color: var(--er-on-red); background: linear-gradient(180deg, var(--er-guess-good), var(--er-guess-good-deep)); }
.dp-swatch--near { color: var(--er-on-gold); background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); }
.dp-swatch--bad { color: var(--er-on-red); background: linear-gradient(180deg, var(--er-guess-bad), var(--er-guess-bad-deep)); }
.dp-intro-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px; }
.dp-intro-actions .tv-note { margin: 0; }
.dp-play { min-width: 240px; font-size: 18px; }
.dp-start { margin: 0; padding: 12px 14px; font-size: 16px; color: var(--er-text-soft); border-left: 3px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.dp-start strong { color: var(--er-gold-pale); }
.dp-end { display: flex; flex-direction: column; gap: 12px; }
.dp-end-answer { display: flex; align-items: center; gap: 16px; }
.dp-end-img { width: 96px; height: 96px; object-fit: contain; }
.dp-end-head { width: 72px; height: 72px; }
.dp-end-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
.dp-end-done { margin: 0; font-size: 17px; font-weight: 600; color: var(--er-gold-pale); }
.dp-end-score { margin: 0; font-size: 17px; color: var(--er-text-soft); }
.dp-end-score strong { color: var(--er-gold-pale); }
.dp-rewards { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; font-size: 16px; }
.dp-dot { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 50%; }
.dp-end-actions { display: flex; flex-wrap: wrap; gap: 10px; }
@media (max-width: 640px) {
  .dp-giveup { flex: 1; min-height: 46px; }
  .dp-intro-title { font-size: 24px; }
  .dp-play { flex: 1 1 100%; }
}
</style>
