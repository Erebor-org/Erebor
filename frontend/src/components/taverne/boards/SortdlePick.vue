<template>
  <FramePanel variant="gradient" class="sv-pick">
    <template v-if="stepOf(view) === 'class'">
      <h2 class="tv-h2">Quelle classe ?</h2>
      <ul class="sv-classes">
        <li v-for="c in view.boardData?.classes || []" :key="c.id">
          <button
            type="button"
            class="sv-class"
            :class="{ 'is-tried': tried(view, 'class').has(c.id) }"
            :disabled="busy || tried(view, 'class').has(c.id)"
            :aria-label="tried(view, 'class').has(c.id) ? `${c.name} (déjà proposée)` : c.name"
            @click="emit('submit', c.id)"
          >
            <DofusImage :src="serverImg(c.image)" alt="" width="54" height="56" class="sv-head-img" placeholder />
            <span class="sv-class-name">{{ c.name }}</span>
            <span v-if="tried(view, 'class').has(c.id)" class="sv-x" aria-hidden="true">×</span>
          </button>
        </li>
      </ul>
    </template>
    <template v-else>
      <h2 class="tv-h2">Bonus : quel est ce sort ?</h2>
      <p class="tv-note sv-bonus-note">
        <strong>{{ foundClass(view) }}</strong> : trouvé, ta partie est gagnée.
        Nomme le sort pour <strong>+{{ view.boardData?.bonus }}</strong> :
        encore <strong>{{ view.boardData?.bonusLeft }}</strong> essai{{ view.boardData?.bonusLeft > 1 ? 's' : '' }}, jamais comptés comme ratés.
      </p>
      <ul class="sv-spells">
        <li v-for="s in view.boardData?.spells || []" :key="s.id">
          <button
            type="button"
            class="sv-spell"
            :class="{ 'is-tried': tried(view, 'spell').has(s.id) }"
            :disabled="busy || tried(view, 'spell').has(s.id)"
            :aria-label="tried(view, 'spell').has(s.id) ? `${s.name} (déjà proposé)` : s.name"
            @click="emit('submit', s.id)"
          >
            {{ s.name }}<span v-if="tried(view, 'spell').has(s.id)" aria-hidden="true"> ×</span>
          </button>
        </li>
      </ul>
    </template>
    <p v-if="message" class="tv-error" role="alert">{{ message }}</p>
  </FramePanel>
</template>

<script setup>
// La saisie de Sortdle (partie du jour et mode libre) : la grille des classes, puis (classe
// trouvée, partie du jour) les noms des sorts de la classe pour le bonus. Le serveur dit l'étape
// (boardData.step) et juge chaque essai.
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { serverImg } from '@/utils/taverne';

defineProps({
  view: { type: Object, required: true },
  busy: { type: Boolean, default: false },
  message: { type: String, default: '' },
});
const emit = defineEmits(['submit']);

const stepOf = (v) => v?.boardData?.step || 'class';
const tried = (v, step) => new Set((v?.guesses || []).filter((g) => g.guess.step === step).map((g) => g.guess.id));
const foundClass = (v) => (v?.guesses || []).find((g) => g.guess.step === 'class' && g.guess.right)?.guess.name || '';
</script>

<style scoped>
.sv-pick { display: flex; flex-direction: column; gap: 12px; padding: 16px; }
.sv-pick .tv-h2 { margin: 0; }
.sv-classes { display: grid; grid-template-columns: repeat(auto-fill, minmax(74px, 1fr)); gap: 8px; margin: 0; padding: 0; list-style: none; }
.sv-class {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; width: 100%;
  min-height: 86px; padding: 8px 2px; border: 1px solid var(--er-line); background: var(--er-panel-2); color: var(--er-text);
  cursor: pointer;
}
.sv-class:hover:not(:disabled), .sv-class:focus-visible { border-color: var(--er-gold); color: var(--er-gold-pale); }
.sv-class:disabled { cursor: default; }
.sv-class.is-tried { opacity: 0.45; border-color: var(--er-guess-bad); }
.sv-head-img { width: 54px; height: 56px; object-fit: contain; }
.sv-class-name { font-size: 13px; font-weight: 600; text-align: center; }
.sv-x { position: absolute; top: 4px; right: 6px; font-size: 16px; font-weight: 700; color: var(--er-gold-pale); }
.sv-bonus-note { margin: 0; color: var(--er-text-soft); }
.sv-spells { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; padding: 0; list-style: none; }
.sv-spell {
  min-height: 44px; padding: 8px 14px; border: 1px solid var(--er-line); background: var(--er-panel-2);
  color: var(--er-text); font-size: 15px; font-weight: 600; cursor: pointer;
}
.sv-spell:hover:not(:disabled), .sv-spell:focus-visible { border-color: var(--er-gold); color: var(--er-gold-pale); }
.sv-spell.is-tried { opacity: 0.45; border-color: var(--er-guess-bad); text-decoration: line-through; cursor: default; }
</style>
