<template>
  <FramePanel variant="pierre" still flush class="tt">
    <div class="tt-table" role="table" :aria-label="label">
      <div class="tt-head" role="row" :style="gridStyle">
        <span v-for="c in columns" :key="c.key" role="columnheader" :class="{ 'tt-right': c.align === 'right' }">{{ c.label }}</span>
      </div>

      <p v-if="error" class="tt-state tt-state--error" role="alert">
        {{ error }}
        <button type="button" class="tool-btn tool-btn--sm" @click="$emit('retry')">Réessayer</button>
      </p>
      <p v-else-if="loading" class="tt-state" role="status">{{ loadingText }}</p>
      <p v-else-if="!rows.length" class="tt-state">{{ emptyText }}</p>

      <template v-else>
      <div v-for="row in rows" :key="row[rowKey]" role="rowgroup" class="tt-group" :class="{ 'is-open': isOpen(row) }">
        <div class="tt-row" role="row" :style="gridStyle">
          <div
            v-for="c in columns"
            :key="c.key"
            role="cell"
            class="tt-cell"
            :class="[`tt-cell--${c.key}`, { 'tt-right': c.align === 'right', 'tt-half': c.half }]"
            :data-label="c.key === 'actions' ? null : c.label"
          >
            <slot :name="`cell-${c.key}`" :row="row" :open="isOpen(row)" :toggle="() => toggle(row)">{{ row[c.key] }}</slot>
          </div>
        </div>
        <div v-if="isOpen(row)" :id="detailId(row)" class="tt-detail" role="row">
          <div role="cell"><slot name="detail" :row="row" /></div>
        </div>
      </div>
      </template>
    </div>
  </FramePanel>
</template>

<script setup>
import { computed } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';

// Tableau des outils du registre : en-tête Cinzel doré, filets or, lignes dépliables (plusieurs
// à la fois). Sous 720 px, chaque ligne devient une carte empilée, le libellé de la colonne
// devant chaque valeur. Les cellules se remplissent par les slots `cell-<clé>`, le détail par
// le slot `detail`. `expanded` (v-model) liste les clés des lignes ouvertes.
const props = defineProps({
  label: { type: String, required: true },
  columns: { type: Array, required: true }, // [{ key, label, width, align, half }] ; half : demi-largeur en carte
  rows: { type: Array, default: () => [] },
  rowKey: { type: String, default: 'id' },
  expanded: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  loadingText: { type: String, default: 'Chargement…' },
  emptyText: { type: String, default: 'Rien à afficher.' },
});
const emit = defineEmits(['update:expanded', 'retry']);

const gridStyle = computed(() => ({ gridTemplateColumns: props.columns.map((c) => c.width || 'minmax(0, 1fr)').join(' ') }));
const isOpen = (row) => props.expanded.includes(row[props.rowKey]);
const detailId = (row) => `tt-detail-${props.label.replace(/\W+/g, '-')}-${row[props.rowKey]}`;
function toggle(row) {
  const key = row[props.rowKey];
  emit('update:expanded', isOpen(row) ? props.expanded.filter((k) => k !== key) : [...props.expanded, key]);
}

defineExpose({ detailId });
</script>

<style scoped>
.tt { padding: 6px 0; }
.tt-head, .tt-row { display: grid; gap: 14px; align-items: center; }
.tt-head {
  padding: 12px 18px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .16em;
  text-transform: uppercase;
  color: var(--er-gold-light);
  border-bottom: 1px solid var(--er-slab-line);
}
.tt-row { padding: 10px 18px; }
.tt-group { border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent); }
.tt-group:last-child { border-bottom: 0; }
.tt-group:hover > .tt-row, .tt-group.is-open > .tt-row { background: color-mix(in srgb, var(--er-gold) 6%, transparent); }
.tt-cell { min-width: 0; }
.tt-right { text-align: right; justify-content: flex-end; }
.tt-detail { margin: 0 18px 14px; padding: 16px; background: rgba(0, 0, 0, .25); border: 1px solid var(--er-line-soft); }
.tt-state { margin: 0; padding: 28px; text-align: center; color: var(--er-faint); }
.tt-state--error { color: var(--er-text); display: flex; gap: 12px; justify-content: center; align-items: center; flex-wrap: wrap; }

/* Cartes empilées sous 720 px. */
@media (max-width: 720px) {
  .tt-head { display: none; }
  .tt-row { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) !important; gap: 8px 12px; padding: 14px 16px; }
  .tt-cell { grid-column: 1 / -1; }
  .tt-cell.tt-half { grid-column: auto; }
  .tt-cell[data-label]::before {
    content: attr(data-label);
    display: block;
    font-family: var(--er-font-display);
    font-size: 11px;
    letter-spacing: .16em;
    text-transform: uppercase;
    color: var(--er-gold-light);
  }
  .tt-right { text-align: left; justify-content: flex-start; }
  .tt-detail { margin: 0 12px 12px; padding: 12px; }
}
</style>
