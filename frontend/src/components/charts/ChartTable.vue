<template>
  <div class="ctab" :class="{ 'er-sr-only': !visible }">
    <table class="ctab-table">
      <caption class="ctab-caption">{{ caption }}</caption>
      <thead>
        <tr>
          <th v-for="(col, i) in columns" :key="i" scope="col" :class="{ 'is-num': i > 0 }">{{ col }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(row, r) in rows" :key="r">
          <template v-for="(cell, c) in row" :key="c">
            <th v-if="c === 0" scope="row">{{ cell }}</th>
            <td v-else class="is-num">{{ cell }}</td>
          </template>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<script setup>
// La vue tableau d'un graphique : les mêmes chiffres dans un vrai <table>. Masquée visuellement
// par défaut (toujours lue par les lecteurs d'écran), affichée par « Voir en tableau ».
defineProps({
  caption: { type: String, required: true },
  columns: { type: Array, required: true },
  rows: { type: Array, required: true },
  visible: { type: Boolean, default: false },
});
</script>

<style scoped>
.ctab { overflow-x: auto; }
.ctab-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 15px;
  font-variant-numeric: tabular-nums;
}
.ctab-caption {
  padding-bottom: 8px;
  text-align: left;
  font-size: 14px;
  color: var(--er-faint);
}
.ctab-table th,
.ctab-table td {
  padding: 6px 10px;
  border-bottom: 1px solid var(--er-line-soft);
  text-align: left;
  color: var(--er-text);
  font-weight: 400;
}
.ctab-table thead th {
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .14em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.ctab-table .is-num { text-align: right; }
</style>
