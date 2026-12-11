<template>
  <ul class="jl" :aria-label="label">
    <li v-for="row in rows" :key="row.jobId" class="jl-row">
      <div class="jl-head">
        <img :src="row.icon" alt="" width="30" height="30" />
        <span class="jl-name">{{ row.name }}</span>
        <input
          class="pf-input pf-level"
          type="text"
          inputmode="numeric"
          maxlength="3"
          :value="drafts[row.jobId] ?? row.level ?? ''"
          :aria-invalid="drafts[row.jobId] !== undefined && parseLevel(drafts[row.jobId]) === null"
          :aria-label="`Niveau de ${row.name}, de 1 à 200`"
          placeholder="niv."
          @input="onInput(row, $event.target.value)"
          @blur="onBlur(row)"
        />
      </div>
      <div class="jl-tools">
        <div v-if="shortcuts" class="jl-shortcuts" role="group" :aria-label="`Niveaux rapides pour ${row.name}`">
          <button
            v-for="n in LEVEL_SHORTCUTS"
            :key="n"
            type="button"
            :aria-pressed="row.level === n"
            @click="setLevel(row, n)"
          >{{ n }}</button>
        </div>
        <button type="button" class="jl-remove" :aria-label="`Retirer ${row.name}`" @click="remove(row)">×</button>
      </div>
      <p v-if="row.level === null" class="pf-note jl-hint">Indique le niveau pour enregistrer ce métier.</p>
    </li>
  </ul>
</template>

<script setup>
import { computed, reactive } from 'vue';
import { LEVEL_SHORTCUTS, parseLevel } from '@/utils/helpVocabulary';

// La liste des métiers d'un personnage : niveau en saisie (1 à 200), niveaux rapides, ×.
// Un métier sans niveau reste affiché mais ne part pas au serveur tant qu'il n'en a pas.
const props = defineProps({
  modelValue: { type: Array, default: () => [] },
  jobs: { type: Array, default: () => [] },
  label: { type: String, default: 'Métiers' },
  shortcuts: { type: Boolean, default: true },
});
const emit = defineEmits(['update:modelValue']);
const drafts = reactive({});

const byId = computed(() => new Map(props.jobs.map((j) => [j.id, j])));
const rows = computed(() =>
  props.modelValue.map((r) => {
    const job = byId.value.get(r.jobId);
    return { ...r, name: job?.name ?? r.name ?? `Métier ${r.jobId}`, icon: job?.icon ?? `/img/metiers/${r.jobId}.png` };
  }),
);

function update(jobId, level) {
  emit('update:modelValue', props.modelValue.map((r) => (r.jobId === jobId ? { ...r, level } : r)));
}
function onInput(row, value) {
  drafts[row.jobId] = value;
  const level = parseLevel(value);
  if (level !== null && level !== row.level) update(row.jobId, level);
}
function onBlur(row) {
  if (drafts[row.jobId] !== undefined && parseLevel(drafts[row.jobId]) !== null) delete drafts[row.jobId];
}
function setLevel(row, n) {
  delete drafts[row.jobId];
  update(row.jobId, n);
}
function remove(row) {
  delete drafts[row.jobId];
  emit('update:modelValue', props.modelValue.filter((r) => r.jobId !== row.jobId));
}
</script>

<style scoped>
.jl { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.jl-row { padding: 12px 0; border-bottom: 1px solid var(--er-line-soft); }
.jl-row:first-child { padding-top: 4px; }
.jl-head { display: flex; align-items: center; gap: 10px; }
.jl-head img { flex: none; width: 30px; height: 30px; object-fit: contain; }
.jl-name { flex: 1; min-width: 0; font-size: 17px; font-weight: 700; color: var(--er-text); }
.jl-tools { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-top: 8px; }
.jl-shortcuts { display: inline-flex; border: 1px solid var(--er-line-soft); }
.jl-shortcuts button {
  min-width: 42px;
  min-height: 36px;
  font: inherit;
  font-size: 14px;
  color: var(--er-text-soft);
  background: transparent;
  border: 0;
  border-right: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.jl-shortcuts button:last-child { border-right: 0; }
.jl-shortcuts button:hover { color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.jl-shortcuts button:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.jl-shortcuts button[aria-pressed='true'] { font-weight: 700; color: var(--er-on-gold); background: var(--er-gold); }
.jl-remove {
  min-width: 40px;
  min-height: 36px;
  font-size: 20px;
  line-height: 1;
  color: var(--er-gold-light);
  background: none;
  border: 1px solid transparent;
  cursor: pointer;
}
.jl-remove:hover { border-color: var(--er-line); color: var(--er-gold-pale); }
.jl-remove:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.jl-hint { margin-top: 6px; }
</style>
