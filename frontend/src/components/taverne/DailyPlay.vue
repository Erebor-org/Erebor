<template>
  <div class="tv-layout">
    <div class="tv-main">
      <slot name="head" :view="view" />

      <p v-if="loading && !view" class="tv-state">Chargement de l’énigme…</p>
      <p v-else-if="error" class="tv-error" role="alert">
        {{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button>
      </p>

      <template v-else-if="view">
        <div class="tv-figures">
          <div class="tv-figure">
            <span class="tv-figure-label">Essais</span>
            <span class="tv-figure-value">{{ view.guesses.length }}<small class="dp-of">/{{ view.maxGuesses }}</small></span>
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
            <DofusImage v-if="game === 'DOFUSDLE' && view.answer?.image" :src="serverImg(view.answer.image)" alt="" width="96" height="96" class="dp-end-img" />
            <TaverneHead v-else-if="game === 'EREBORDLE' && view.answer" class="dp-end-head" :breed-id="view.answer.breedId" :sex="view.answer.sex" :cls="view.answer.class" :pseudo="view.answer.name" />
            <div>
              <Kicker size="sm">{{ endKicker }}</Kicker>
              <p class="dp-end-name">{{ view.answer?.name }}</p>
              <p v-if="game === 'DOFUSDLE' && view.answer" class="tv-note">{{ view.answer.type }} · niveau {{ view.answer.level }}</p>
            </div>
          </div>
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
          <strong>Écris {{ kind === 'members' ? 'le pseudo d’un membre' : 'un monstre' }} pour commencer</strong> : la partie démarre à ton premier essai.
          Moins tu fais d’essais, plus tu marques.
        </p>

        <GuessInput
          v-if="!finished"
          ref="inputRef"
          :kind="kind"
          :level="level"
          :placeholder="placeholder"
          :disabled="busy"
          :message="message"
          @submit="onGuess"
        >
          <template #after>
            <button v-if="playing && !confirming" type="button" class="pf-btn dp-giveup" :disabled="busy" @click="confirming = true">Abandonner</button>
            <span v-else-if="playing" class="dp-confirm" role="group" aria-label="Confirmer l’abandon">
              <button type="button" class="pf-btn dp-giveup" :disabled="busy" @click="doGiveUp">Oui, abandonner</button>
              <button type="button" class="pf-btn dp-giveup" @click="confirming = false">Non</button>
            </span>
          </template>
        </GuessInput>

        <FramePanel v-if="view.guesses.length" class="dp-grid" variant="gradient" flush>
          <GuessGrid :game="game" :guesses="view.guesses" :animate="animate" />
        </FramePanel>
        <p class="tv-note">
          Les symboles doublent les couleurs : ✓ identique, ≈ proche, × différent ; ↑ ↓ disent de quel côté est la réponse.
          <slot name="legend" />
        </p>
      </template>
    </div>

    <aside class="tv-side" aria-label="Indices et informations">
      <slot name="side-top" :view="view" />
      <FramePanel v-if="view" variant="gradient">
        <h2 class="tv-h2 tv-h2--row">Indices <span class="tv-tag">Gratuits</span></h2>
        <HintBar :labels="HINT_LABELS[game]" :hints="view.hints" :unlocks="view.hintUnlocks || []" :misses="view.guesses.length" :disabled="busy" :finished="finished" @take="hint" />
        <p class="tv-note dp-hint-note">{{ hintRule }}</p>
      </FramePanel>
      <slot name="side" :view="view" />
    </aside>
  </div>
</template>

<script setup>
// Une partie du jour (maquettes N2, N3) : chiffres, saisie, grille des essais, indices, fin de
// partie avec la réponse. Le serveur décide de tout ; la réponse n'arrive qu'à la fin.
import { computed, ref, toRef, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import GuessInput from './GuessInput.vue';
import GuessGrid from './GuessGrid.vue';
import HintBar from './HintBar.vue';
import TaverneHead from './TaverneHead.vue';
import { useDailyGame } from '@/composables/useTaverneGame';
import { HINT_LABELS, fmt, serverImg } from '@/utils/taverne';
import './taverne.css';

const props = defineProps({
  game: { type: String, required: true },
  slug: { type: String, required: true },
  kind: { type: String, required: true },
  level: { type: String, default: 'NORMAL' },
  placeholder: { type: String, default: '' },
});
const emit = defineEmits(['update']);

const { view, loading, error, message, busy, animate, rewards, finished, playing, ifFound, load, guess, hint, giveUp } = useDailyGame(props.slug, toRef(props, 'level'));
const inputRef = ref(null);

watch(() => props.level, () => {
  rewards.value = [];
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

defineExpose({ reload: load });
</script>

<style scoped>
.dp-of { font-size: 16px; color: var(--er-muted); }
.dp-grid { padding: 8px 10px 10px; }
.dp-giveup { min-height: 52px; }
.dp-confirm { display: inline-flex; gap: 8px; }
.dp-hint-note { margin-top: 12px; }
.dp-start { margin: 0; padding: 12px 14px; font-size: 16px; color: var(--er-text-soft); border-left: 3px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.dp-start strong { color: var(--er-gold-pale); }
.dp-end { display: flex; flex-direction: column; gap: 12px; }
.dp-end-answer { display: flex; align-items: center; gap: 16px; }
.dp-end-img { width: 96px; height: 96px; object-fit: contain; }
.dp-end-head { width: 72px; height: 72px; }
.dp-end-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
.dp-end-score { margin: 0; font-size: 17px; color: var(--er-text-soft); }
.dp-end-score strong { color: var(--er-gold-pale); }
.dp-rewards { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; font-size: 16px; }
.dp-dot { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 50%; }
.dp-end-actions { display: flex; flex-wrap: wrap; gap: 10px; }
@media (max-width: 640px) {
  .dp-giveup { flex: 1; min-height: 46px; }
}
</style>
