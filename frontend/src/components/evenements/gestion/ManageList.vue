<template>
  <FramePanel as="nav" variant="pierre" still class="ml" aria-labelledby="ml-title">
    <div class="ml-head">
      <h2 id="ml-title" class="ml-title">Les événements</h2>
      <span class="eg-badge">{{ items.length }}</span>
    </div>
    <p v-if="!items.length" class="eg-empty">Aucun événement pour l’instant : crée le premier.</p>
    <ul v-else class="ml-list">
      <li v-for="item in items" :key="item.id">
        <button
          type="button"
          class="ml-item"
          :class="{ 'is-current': item.id === selectedId, 'is-cancelled': item.moment === 'CANCELLED' }"
          :aria-current="item.id === selectedId ? 'true' : undefined"
          @click="$emit('select', item.id)"
        >
          <EventIllustration class="ml-img" :illustration="item.illustration" :type="item.type" :icon-size="22" />
          <span class="ml-text">
            <span class="ml-name">{{ item.title }}</span>
            <span class="ml-line" :class="`ml-line--${tone(item)}`">{{ listLine(item, now) }}</span>
          </span>
          <span class="ml-badges">
            <TeamChip :event="item" short />
            <span v-if="pendingBadge(item)" class="eg-badge" :class="`eg-badge--${pendingBadge(item).tone}`">{{ pendingBadge(item).label }}</span>
          </span>
        </button>
      </li>
    </ul>
    <p class="eg-help">Les gestionnaires voient tout. Un brouillon n’est visible que d’eux. « Par équipes » marque les événements en équipes, ici et sur les cartes publiques.</p>
  </FramePanel>
</template>

<script setup>
// La liste de gauche de la gestion (maquette Q5) : tous les événements, brouillons compris, avec
// leur moment et ce qui attend (« Résultats », « Sondage »).
import FramePanel from '@/components/royaume/FramePanel.vue';
import EventIllustration from '../EventIllustration.vue';
import TeamChip from '../equipes/TeamChip.vue';
import { momentPill } from '@/utils/events';
import { listLine, pendingBadge } from '@/utils/eventsManage';
import './gestion.css';

defineProps({
  items: { type: Array, required: true },
  selectedId: { type: Number, default: null },
  now: { type: Date, required: true },
});
defineEmits(['select']);

const tone = (item) => (item.moment === 'RESULTS_PENDING' ? 'red' : momentPill(item).tone);
</script>

<style scoped>
.ml { display: flex; flex-direction: column; gap: 12px; padding: 20px; }
.ml-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.ml-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.ml-list { display: flex; flex-direction: column; gap: 6px; max-height: 60vh; margin: 0; padding: 0; overflow-y: auto; list-style: none; }
.ml-item {
  display: flex; align-items: center; gap: 10px; width: 100%; padding: 8px; text-align: left;
  font: inherit; color: var(--er-text); background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line); cursor: pointer;
}
.ml-item:hover { border-color: color-mix(in srgb, var(--er-gold) 60%, transparent); }
.ml-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ml-item.is-current { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.ml-item.is-cancelled .ml-name { text-decoration: line-through; color: var(--er-muted); }
.ml-img { flex: none; width: 56px; aspect-ratio: 16 / 10; }
.ml-text { display: flex; flex-direction: column; gap: 2px; flex: 1; min-width: 0; }
.ml-name { font-size: 15px; font-weight: 700; line-height: 1.25; overflow-wrap: anywhere; }
.ml-line { font-size: 12px; color: var(--er-faint); }
.ml-line--green { color: var(--er-el-air); }
.ml-line--blue { color: var(--er-el-eau); }
.ml-line--gold { color: var(--er-gold-light); }
.ml-line--red { color: var(--er-red-bright); }
.ml-badges { display: flex; flex-direction: column; align-items: flex-end; gap: 4px; flex: none; }
.ml-badges:empty { display: none; }
</style>
