<template>
  <ol class="co-trail" :aria-label="`Les étapes : ${passedCount} passée${passedCount > 1 ? 's' : ''} sur ${nodes.length}`">
    <li v-for="n in nodes" :key="n.index" class="co-node" :class="`is-${n.state.toLowerCase()}`" :aria-current="n.state === 'CURRENT' ? 'step' : undefined">
      <span class="co-dot" aria-hidden="true">{{ n.state === 'PASSED' ? '✓' : n.index }}</span>
      <span class="co-node-name">{{ n.name || (n.last ? 'Arrivée' : `Étape ${n.index}`) }}</span>
      <span class="co-node-time">
        <template v-if="n.state === 'PASSED'">{{ n.time }}<template v-if="n.aid"> · {{ n.aid }}</template></template>
        <template v-else-if="n.state === 'CURRENT'">en cours</template>
        <template v-else-if="n.last">arrivée</template>
      </span>
      <span class="pf-sr-only">{{ n.state === 'PASSED' ? `passée à ${n.time}` : n.state === 'CURRENT' ? 'en cours' : 'à venir' }}</span>
    </li>
  </ol>
</template>

<script setup>
// La frise de « Ma course » (maquette Q7) : les étapes passées (vert, avec l'heure depuis le
// départ), l'étape en cours (or), celles à venir. Les noms à venir ne s'affichent que si l'ordre
// est public. Sur téléphone, la frise défile à l'horizontale.
import { computed } from 'vue';

const props = defineProps({
  nodes: { type: Array, required: true },
});
const passedCount = computed(() => props.nodes.filter((n) => n.state === 'PASSED').length);
</script>

<style scoped>
.co-trail { position: relative; display: grid; grid-auto-flow: column; grid-auto-columns: minmax(84px, 1fr); gap: 0; margin: 0; padding: 4px 0 0; list-style: none; overflow-x: auto; }
.co-node { position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; min-width: 0; padding: 0 4px; }
/* Le chemin entre deux étapes */
.co-node + .co-node::before { content: ''; position: absolute; top: 24px; right: 50%; width: 100%; height: 2px; background: var(--er-line-soft); z-index: 0; }
.co-node.is-passed + .co-node::before { background: var(--er-gold); }
.co-dot {
  position: relative; z-index: 1; display: grid; place-items: center; width: 48px; height: 48px; border-radius: 50%;
  border: 2px solid var(--er-line); background: var(--er-bg); font-family: var(--er-font-display); font-size: 18px; font-weight: 700; color: var(--er-text-soft);
}
.is-passed .co-dot { border-color: var(--success); background: color-mix(in srgb, var(--success) 22%, var(--er-bg)); color: var(--er-text); }
.is-current .co-dot { border-color: var(--er-gold-pale); background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); color: var(--er-on-gold); box-shadow: 0 0 0 4px color-mix(in srgb, var(--er-gold) 25%, transparent); }
.co-node-name { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 14px; font-weight: 700; color: var(--er-text); }
.is-next .co-node-name { color: var(--er-text-soft); font-weight: 500; }
.co-node-time { min-height: 1.2em; font-size: 12px; color: var(--er-muted); font-variant-numeric: tabular-nums; }
.is-passed .co-node-time { color: var(--success); }
/* Téléphone : la frise tient sur une ligne, sans les noms (l'indice dit qui trouver). */
@media (max-width: 640px) {
  .co-trail { grid-auto-columns: minmax(34px, 1fr); overflow: visible; }
  .co-node { padding: 0 2px; }
  .co-dot { width: 32px; height: 32px; font-size: 14px; }
  .is-current .co-dot { box-shadow: 0 0 0 3px color-mix(in srgb, var(--er-gold) 25%, transparent); }
  .co-node + .co-node::before { top: 15px; }
  .co-node-name, .co-node-time { display: none; }
}
</style>
