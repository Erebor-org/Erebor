<template>
  <div class="mt" role="table" :aria-label="label">
    <div class="mt-row mt-row--head" role="row" :style="grid">
      <span v-for="c in columns" :key="c.key" role="columnheader">{{ c.label }}</span>
    </div>
    <div
      v-for="m in members"
      :key="m.id"
      class="mt-row"
      :class="{ 'mt-row--archived': m.isArchived }"
      role="row"
      tabindex="0"
      :style="grid"
      :aria-label="`${m.pseudo} : ouvrir la fiche`"
      @click="$emit('open', m)"
      @keydown.enter.prevent="$emit('open', m)"
      @keydown.space.prevent="$emit('open', m)"
    >
      <span role="cell" class="mt-who">
        <img :src="m.icon" alt="" width="32" height="32" class="mt-portrait" loading="lazy" />
        <strong>{{ m.pseudo }}<ChampionCrown v-if="m.crown" :rank="m.crown.rank" :season="m.crown.season" /></strong>
      </span>
      <span role="cell" class="mt-soft">{{ m.classLabel }}</span>
      <span role="cell" class="mt-rank">
        <RankBadge v-if="m.rank" :rank="m.rank" size="sm" :show-label="false" />{{ m.rank?.name || '—' }}
      </span>
      <span role="cell" class="mt-gold">{{ m.tierName || '—' }}</span>
      <span role="cell" class="mt-soft">{{ m.createdAt ? shortDate(m.createdAt) : '—' }}<template v-if="m.days && !m.isArchived"> · {{ formatDuration(m.days) }}</template></span>
      <span role="cell" class="mt-soft">{{ m.recruiter?.pseudo || '—' }}</span>
      <span role="cell" class="mt-soft">{{ m.activeMules.length }}</span>
      <span v-if="showWarnings" role="cell" :class="m.warnings ? 'mt-warn' : 'mt-soft'">{{ m.warnings ?? '—' }}</span>
      <span v-if="showGhosts" role="cell" class="mt-soft">{{ m.ghosts ?? '—' }}</span>
      <span v-if="actionLabel" role="cell">
        <button type="button" class="mt-action" :aria-label="`${actionLabel} ${m.pseudo}`" @click.stop="$emit('action', m)" @keydown.stop>{{ actionLabel }}</button>
      </span>
    </div>
  </div>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import { computed } from 'vue';
import RankBadge from '@/components/RankBadge.vue';
import { formatDuration } from '@/utils/seniority';
import { parseLocalDate } from '@/utils/dashboardFormat';

// Mode tableau du registre (style outil) : les colonnes de l'ancien tableau (personnage,
// rang, recruteur, arrivée, mules, avertissements) plus la classe, le palier et les
// signalements. Une ligne ouvre la fiche (clic, Entrée ou Espace).
const props = defineProps({
  members: { type: Array, required: true },
  showWarnings: { type: Boolean, default: false },
  showGhosts: { type: Boolean, default: false },
  label: { type: String, default: 'Membres' },
  /** Bouton en bout de ligne (ex. « Réintégrer » pour les archivés, gestion seulement). */
  actionLabel: { type: String, default: '' },
});
defineEmits(['open', 'action']);

const dateFormat = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
const shortDate = (iso) => { const d = parseLocalDate(iso); return d ? dateFormat.format(d) : iso; };
const columns = computed(() => [
  { key: 'pseudo', label: 'Personnage' }, { key: 'class', label: 'Classe' }, { key: 'rank', label: 'Rang' },
  { key: 'tier', label: 'Palier' }, { key: 'since', label: 'Arrivée' }, { key: 'rec', label: 'Recruteur' },
  { key: 'mules', label: 'Mules' },
  ...(props.showWarnings ? [{ key: 'warn', label: 'Avert.' }] : []),
  ...(props.showGhosts ? [{ key: 'ghost', label: 'Veille' }] : []),
  ...(props.actionLabel ? [{ key: 'action', label: 'Action' }] : []),
]);
const grid = computed(() => ({
  gridTemplateColumns: `minmax(180px, 2fr) 1fr 1.3fr 1fr 1.6fr 1.1fr .6fr${props.showWarnings ? ' .6fr' : ''}${props.showGhosts ? ' .7fr' : ''}${props.actionLabel ? ' 1fr' : ''}`,
}));
</script>

<style scoped>
.mt {
  overflow-x: auto;
  border: 1px solid var(--er-line);
  background: var(--er-panel);
}
[data-theme='royaume'] .mt {
  background: linear-gradient(180deg, rgba(26, 12, 14, .85), rgba(14, 8, 9, .92)), url('@/assets/textures/pierre-sombre.webp') 0 0 / 400px;
  box-shadow: inset 0 2px 10px rgba(0, 0, 0, .6);
}
.mt-row {
  display: grid;
  gap: 12px;
  align-items: center;
  min-width: 900px;
  padding: 8px 16px;
  border-bottom: 1px solid var(--er-line-soft);
  color: var(--er-text);
  font-size: 15px;
  cursor: pointer;
}
.mt-row:hover { background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.mt-row:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.mt-row--head {
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .1em;
  text-transform: uppercase;
  color: var(--er-gold-light);
  border-bottom-color: var(--er-line);
  cursor: default;
}
.mt-row--head:hover { background: transparent; }
.mt-who { display: flex; align-items: center; gap: 10px; min-width: 0; }
.mt-who strong { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mt-portrait { flex: none; width: 32px; height: 32px; border-radius: 50%; border: 1px solid var(--er-gold); object-fit: cover; }
.mt-row--archived .mt-portrait { filter: grayscale(.8); }
.mt-rank { display: flex; align-items: center; gap: 6px; }
.mt-soft { color: var(--er-muted); }
.mt-gold { color: var(--er-gold-light); }
.mt-warn { color: var(--er-red-bright); font-weight: 700; }
.mt-action {
  padding: 4px 10px;
  border: 1px solid var(--er-gold);
  background: transparent;
  color: var(--er-gold-light);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.mt-action:hover { background: color-mix(in srgb, var(--er-gold) 15%, transparent); }
.mt-action:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
</style>
