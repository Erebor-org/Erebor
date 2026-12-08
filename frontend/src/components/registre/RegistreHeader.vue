<template>
  <header class="rg-head">
    <div class="rg-head-title">
      <Kicker size="lg">Le registre · {{ activeCount }} membre{{ activeCount > 1 ? 's' : '' }} actif{{ activeCount > 1 ? 's' : '' }}</Kicker>
      <h1 class="rg-title er-carved">L’armée de la montagne</h1>
    </div>
    <p class="rg-lead">{{ lead }}</p>

    <ol class="rg-tiers" aria-label="Filtrer par palier">
      <li v-for="(t, i) in tiers" :key="t.name">
        <button
          type="button"
          class="rg-tier"
          :class="{ 'is-on': activeTier === t.name, 'is-hot': hovered === i }"
          :aria-pressed="activeTier === t.name ? 'true' : 'false'"
          @click="$emit('toggle-tier', t.name)"
          @mouseenter="$emit('hover-tier', i)"
          @mouseleave="$emit('hover-tier', -1)"
          @focus="$emit('hover-tier', i)"
          @blur="$emit('hover-tier', -1)"
        >
          <img :src="rankLogo(t, i)" alt="" width="24" height="24" class="rg-tier-icon" />
          <span class="rg-tier-name">{{ t.name }}</span>
          <span class="rg-tier-count">{{ counts[t.name] || 0 }}</span>
        </button>
      </li>
    </ol>
    <p class="rg-hint">{{ hint }}</p>
  </header>
</template>

<script setup>
import { computed } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import { rankLogo } from '@/utils/rankTiers';

// En-tête du registre : kicker, titre gravé, accroche et légende des 8 paliers (icône, nom,
// effectif). Un clic filtre le palier, un second clic retire le filtre ; le survol éclaire
// le bataillon dans la salle 3D (étape 2b).
const props = defineProps({
  tiers: { type: Array, required: true },
  counts: { type: Object, required: true },
  activeCount: { type: Number, default: 0 },
  activeTier: { type: String, default: '' },
  hovered: { type: Number, default: -1 },
  hint: { type: String, default: 'Clique sur un palier pour filtrer ses membres, un second clic retire le filtre. Une carte ouvre la fiche du membre.' },
});
defineEmits(['toggle-tier', 'hover-tier']);

const lead = computed(() => {
  const n = props.activeCount;
  if (!n) return 'Les aventuriers de la guilde montent la garde le long du sentier, chacun sous la bannière de son palier.';
  return `${n} aventurier${n > 1 ? 's' : ''} montent la garde le long du sentier, chacun avec son bataillon d’ancienneté, sous la bannière de son palier.`;
});
</script>

<style scoped>
.rg-head {
  display: grid;
  grid-template-columns: minmax(0, 1.1fr) minmax(0, 1fr);
  gap: 10px 48px;
  align-items: end;
}
.rg-head-title { display: flex; flex-direction: column; gap: 12px; }
.rg-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: clamp(36px, 4.4vw, 54px);
  line-height: 1.04;
  text-wrap: balance;
  color: var(--er-gold-light);
}
.rg-lead { margin: 0; font-size: 19px; color: var(--er-text-soft); }
.rg-tiers {
  grid-column: 1 / -1;
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.rg-tier {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 0 12px;
  background: transparent;
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
  color: var(--er-text);
  font-family: var(--er-font-body);
  font-size: 15px;
  cursor: pointer;
  transition: background-color .2s, border-color .2s;
}
.rg-tier:hover, .rg-tier.is-hot { background: color-mix(in srgb, var(--er-gold) 14%, transparent); }
.rg-tier.is-on { background: color-mix(in srgb, var(--er-red) 55%, transparent); border-color: var(--er-gold); }
.rg-tier:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.rg-tier-icon { flex: none; width: 24px; height: 24px; }
.rg-tier-count { color: var(--er-faint); font-size: 14px; }
.rg-hint { grid-column: 1 / -1; margin: 0; font-size: 14px; color: var(--er-faint); }

@media (max-width: 900px) {
  .rg-head { grid-template-columns: minmax(0, 1fr); }
}
</style>
