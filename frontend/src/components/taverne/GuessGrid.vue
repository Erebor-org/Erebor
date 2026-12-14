<template>
  <div class="gg" :style="{ '--cols': columns.length }">
    <table class="gg-table">
      <caption class="tv-sr-only">{{ caption }}</caption>
      <thead>
        <tr>
          <th scope="col" class="gg-th gg-th--who">{{ whoLabel }}</th>
          <th v-for="c in columns" :key="c.key" scope="col" class="gg-th">{{ c.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in rows" :key="row.key" class="gg-row" :class="{ 'is-new': row.isNew && animate }">
          <th scope="row" class="gg-who">
            <span class="gg-who-in">
              <DofusImage v-if="game === 'DOFUSDLE'" :src="serverImg(row.guess.image)" alt="" width="40" height="40" class="gg-monster" placeholder />
              <TaverneHead v-else :breed-id="row.guess.breedId" :sex="row.guess.sex" :cls="row.guess.class" :pseudo="row.guess.pseudo" />
              <span class="gg-name">{{ row.guess.name || row.guess.pseudo }}</span>
            </span>
          </th>
          <td
            v-for="(c, ci) in columns"
            :key="c.key"
            class="gg-cell"
            :class="`is-${(row.feedback[c.key]?.state || 'BAD').toLowerCase()}`"
            :style="{ '--i': ci }"
          >
            <span class="gg-face">
              <span class="gg-value">{{ cellText(c.key, row.feedback[c.key]?.value) }}</span>
              <span class="gg-mark" aria-hidden="true">
                {{ STATE_SYMBOLS[row.feedback[c.key]?.state] || '' }}
                <template v-if="arrowOf(c.key, row.feedback[c.key]?.arrow)">
                  {{ arrowOf(c.key, row.feedback[c.key].arrow).symbol }} {{ arrowOf(c.key, row.feedback[c.key].arrow).words }}
                </template>
              </span>
              <span class="tv-sr-only">
                {{ STATE_LABELS[row.feedback[c.key]?.state] || '' }}<template v-if="arrowOf(c.key, row.feedback[c.key]?.arrow)">, réponse {{ arrowOf(c.key, row.feedback[c.key].arrow).words }}</template>
              </span>
            </span>
          </td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
// La grille des essais (maquettes N2, N3) : le plus récent en haut. Vert = identique, or = proche,
// rouge = différent ; les symboles doublent les couleurs (✓ ≈ ×) et les flèches disent de quel
// côté est la réponse. Les cases du dernier essai se retournent une à une, sauf sous
// prefers-reduced-motion. Sur téléphone, la grille défile de côté, la première colonne reste.
import { computed } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import TaverneHead from './TaverneHead.vue';
import { COLUMNS, STATE_LABELS, STATE_SYMBOLS, arrowOf, cellText, serverImg } from '@/utils/taverne';

const props = defineProps({
  game: { type: String, required: true },
  guesses: { type: Array, default: () => [] },
  animate: { type: Boolean, default: false },
});

const columns = computed(() => COLUMNS[props.game] || []);
const whoLabel = computed(() => (props.game === 'DOFUSDLE' ? 'Monstre' : 'Membre'));
const caption = computed(() => `Tes essais, du plus récent au plus ancien (${props.guesses.length})`);
const rows = computed(() => props.guesses
  .map((g, i) => ({ ...g, key: `${i}-${g.guess?.id}`, isNew: i === props.guesses.length - 1 }))
  .reverse());
</script>

<style scoped>
.gg { overflow-x: auto; -webkit-overflow-scrolling: touch; }
.gg-table { width: 100%; min-width: calc(180px + var(--cols) * 112px); border-collapse: separate; border-spacing: 6px; table-layout: fixed; }
.gg-th { padding: 2px 4px 6px; font-family: var(--er-font-display); font-size: 12px; font-weight: 500; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); text-align: center; border-bottom: 1px solid var(--er-line-soft); }
.gg-th--who { width: 180px; text-align: left; }
.gg-who {
  position: sticky;
  left: 0;
  z-index: 1;
  padding: 0;
  font-weight: 400;
  text-align: left;
  background: var(--er-panel);
  border: 1px solid var(--er-line);
}
.gg-who-in { display: flex; align-items: center; gap: 10px; min-height: 68px; padding: 6px 10px; }
.gg-monster { width: 40px; height: 40px; object-fit: contain; flex: none; }
.gg-name { min-width: 0; font-size: 16px; font-weight: 700; line-height: 1.2; color: var(--er-text); overflow-wrap: anywhere; }
.gg-cell { padding: 0; height: 68px; perspective: 600px; }
.gg-face {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 2px;
  height: 100%;
  padding: 6px;
  text-align: center;
  color: var(--er-on-red);
  border: 1px solid var(--er-line-soft);
  box-shadow: inset 0 -6px 12px rgba(0, 0, 0, .25);
}
.gg-value { font-size: 15px; line-height: 1.2; overflow-wrap: anywhere; }
.gg-mark { font-size: 12px; line-height: 1.2; opacity: .9; }
.is-good .gg-face { background: linear-gradient(180deg, var(--er-guess-good), var(--er-guess-good-deep)); }
.is-partial .gg-face { color: var(--er-on-gold); background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); }
.is-bad .gg-face { background: linear-gradient(180deg, var(--er-guess-bad), var(--er-guess-bad-deep)); }

/* Le dernier essai : les cases se retournent l'une après l'autre */
.is-new .gg-face { animation: gg-flip .5s ease-out both; animation-delay: calc(var(--i) * 140ms); backface-visibility: hidden; }
@keyframes gg-flip {
  from { transform: rotateX(90deg); opacity: .2; }
  to { transform: rotateX(0); opacity: 1; }
}
@media (prefers-reduced-motion: reduce) {
  .is-new .gg-face { animation: none; }
}
@media (max-width: 640px) {
  .gg-table { min-width: calc(130px + var(--cols) * 96px); border-spacing: 4px; }
  .gg-th--who { width: 130px; }
  .gg-value { font-size: 14px; }
}
</style>
