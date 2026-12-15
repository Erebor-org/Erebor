<template>
  <FramePanel v-if="guesses.length" variant="gradient" class="gl">
    <h2 class="tv-h2 tv-h2--row">Tes essais <span class="tv-tag">{{ guesses.length }}</span></h2>
    <ol class="gl-list" reversed>
      <li v-for="(g, i) in ordered" :key="`${g.guess.id}-${i}`" class="gl-item" :class="[right(g) ? 'is-good' : 'is-bad', { 'is-partial': g.guess.where === 'A_ONLY' || g.guess.where === 'B_ONLY' }]">
        <DofusImage v-if="g.guess.image" :src="serverImg(g.guess.image)" alt="" width="40" height="40" class="gl-img" placeholder />
        <span v-else class="gl-img gl-img--none" aria-hidden="true" />
        <span class="gl-name">
          {{ g.guess.name }}
          <small v-if="stepLabels[g.guess.step] || g.guess.type" class="gl-step">{{ stepLabels[g.guess.step] || g.guess.type }}</small>
          <small v-if="g.guess.typed" class="gl-typed">« {{ g.guess.typed }} » · {{ typedNote(g) }}</small>
          <small v-if="g.guess.where" class="gl-typed">{{ whereText(g.guess) }}</small>
        </span>
        <span class="gl-mark">
          <span aria-hidden="true">{{ right(g) ? '✓' : '×' }}</span>
          <span class="sr-only">{{ right(g) ? 'trouvé' : 'raté' }}</span>
        </span>
      </li>
    </ol>
  </FramePanel>
</template>

<script setup>
// Les essais d'un jeu « juste ou non » (Avis de recherche, Fragment, Sortdle, Panoplie) : le plus récent en
// haut. Chaque essai dit trouvé ou raté par un symbole, jamais par la couleur seule. Un jeu en
// étapes (Sortdle) dit si l'essai est juste par `guess.right` et nomme l'étape (stepLabels).
import { computed } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { serverImg } from '@/utils/taverne';

const props = defineProps({
  guesses: { type: Array, default: () => [] },
  /** Le nom de chaque étape, affiché sous l'essai (Sortdle : classe, sort). */
  stepLabels: { type: Object, default: () => ({}) },
});
const right = (g) => g.guess.right ?? g.correct;
// Chaîne d'artisan (spec 10.1, § 5) : dans quelle recette est la ressource proposée.
function whereText(guess) {
  const [a, b] = guess.between || [];
  return {
    BOTH: 'dans les deux recettes : maillon fermé',
    A_ONLY: `dans la recette de ${a} seulement`,
    B_ONLY: `dans la recette de ${b} seulement`,
    NONE: 'dans aucune des deux recettes',
  }[guess.where] || '';
}
// Panoplie (saisie libre) : ce qui a été écrit, et ce que le serveur en a compris.
function typedNote(g) {
  if (!right(g)) return 'objet reconnu, pas dans la panoplie';
  const n = g.guess.fixes || 0;
  return n === 0 ? 'reconnu' : `reconnu malgré ${n === 1 ? 'une faute' : `${n} fautes`}`;
}
const ordered = computed(() => [...props.guesses].reverse());
</script>

<style scoped>
.gl-list { display: flex; flex-direction: column; gap: 6px; margin: 10px 0 0; padding: 0; list-style: none; }
.gl-item { display: grid; grid-template-columns: 40px 1fr auto; align-items: center; gap: 12px; padding: 6px 10px; border-left: 3px solid var(--er-guess-bad); background: color-mix(in srgb, var(--er-guess-bad) 10%, transparent); }
.gl-item.is-good { border-left-color: var(--er-guess-good); background: color-mix(in srgb, var(--er-guess-good) 14%, transparent); }
.gl-item.is-partial { border-left-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.gl-img { width: 40px; height: 40px; object-fit: contain; }
.gl-img--none { display: block; }
.gl-name { display: flex; flex-direction: column; font-size: 16px; font-weight: 600; color: var(--er-text); }
.gl-step { font-size: 12px; font-weight: 400; color: var(--er-muted); }
.gl-typed { font-size: 13px; font-weight: 400; color: var(--er-faint); overflow-wrap: anywhere; }
.gl-mark { font-size: 18px; font-weight: 700; color: var(--er-gold-pale); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>
