<template>
  <FramePanel as="section" variant="pierre" still class="cp" :aria-labelledby="headingId">
    <header class="cp-head">
      <h2 :id="headingId" class="cp-title">{{ title }}</h2>
      <div class="cp-aside">
        <slot name="aside">
          <span v-if="hint" class="cp-note">{{ hint }}</span>
        </slot>
        <button
          v-if="table"
          type="button"
          class="cp-toggle"
          :aria-expanded="showTable ? 'true' : 'false'"
          :aria-controls="tableId"
          @click="showTable = !showTable"
        >
          {{ showTable ? 'Voir le graphique' : 'Voir en tableau' }}
        </button>
      </div>
    </header>

    <div v-show="!showTable" class="cp-body">
      <slot />
    </div>
    <ChartTable
      v-if="table"
      :id="tableId"
      :caption="table.caption"
      :columns="table.columns"
      :rows="table.rows"
      :visible="showTable"
    />

    <slot name="footer" />
  </FramePanel>
</template>

<script setup>
// Le cadre commun des blocs de la page Statistiques et du tableau du recrutement : dalle de pierre
// sans lueur au survol, titre Cinzel, note ou légende à droite, et la vue tableau du graphique
// (spec 07 : chaque graphique a sa vue tableau, masquée visuellement tant qu'on ne la demande pas).
import { ref, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ChartTable from './ChartTable.vue';

defineProps({
  title: { type: String, required: true },
  hint: { type: String, default: '' },
  /** { caption, columns, rows } : la vue tableau du graphique, ou null s'il n'y en a pas. */
  table: { type: Object, default: null },
});

const uid = useId();
const headingId = `cp-h-${uid}`;
const tableId = `cp-t-${uid}`;
const showTable = ref(false);
</script>

<style scoped>
.cp {
  display: flex;
  flex-direction: column;
  gap: 14px;
  padding: 20px 22px;
  min-width: 0;
}
.cp-head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 8px 16px;
}
.cp-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 24px;
  color: var(--er-text);
}
.cp-aside {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 14px;
}
.cp-note { font-size: 14px; color: var(--er-faint); }
.cp-toggle {
  min-height: 32px;
  padding: 0 10px;
  border: 1px solid var(--er-line);
  background: transparent;
  color: var(--er-text-soft);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.cp-toggle:hover { border-color: var(--er-gold); color: var(--er-text); }
.cp-toggle:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.cp-body { min-width: 0; }
@media (max-width: 640px) {
  .cp { padding: 16px 14px; }
  .cp-title { font-size: 21px; }
}
</style>
