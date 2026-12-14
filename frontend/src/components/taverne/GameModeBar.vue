<template>
  <div class="gm">
    <div class="en-seg gm-seg" role="group" aria-label="Mode de jeu">
      <button
        v-for="m in MODES"
        :key="m.value"
        type="button"
        :aria-pressed="mode === m.value ? 'true' : 'false'"
        :disabled="locked && mode !== m.value"
        @click="$emit('mode', m.value)"
      >
        {{ m.label }}
      </button>
    </div>
    <div v-if="levels.length" class="en-seg gm-seg" role="group" aria-label="Niveau">
      <button
        v-for="l in levels"
        :key="l.value"
        type="button"
        :aria-pressed="level === l.value ? 'true' : 'false'"
        :disabled="locked && level !== l.value"
        @click="$emit('level', l.value)"
      >
        {{ l.label }}
      </button>
    </div>
    <p v-if="locked" class="tv-note gm-note">Partie libre en cours : arrête-la pour changer de mode ou de niveau.</p>
  </div>
</template>

<script setup>
// En haut des pages de jeu (Dofusdle, Erebordle) : le mode (du jour ou libre) et, s'il y en a, le
// niveau, au même endroit pour les deux modes. Pendant une partie libre, le choix est figé.
import './taverne.css';

const MODES = [
  { value: 'jour', label: 'Du jour' },
  { value: 'libre', label: 'Libre · 90 s' },
];

defineProps({
  mode: { type: String, default: 'jour' },
  /** [{ value, label }] ; vide : pas de choix de niveau. */
  levels: { type: Array, default: () => [] },
  level: { type: String, default: '' },
  locked: { type: Boolean, default: false },
});
defineEmits(['mode', 'level']);
</script>

<style scoped>
.gm { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 16px; }
.gm-seg { display: inline-flex; flex-wrap: wrap; }
.gm-seg button:disabled { opacity: .45; cursor: not-allowed; }
.gm-note { flex-basis: 100%; margin: 0; }
@media (max-width: 640px) {
  .gm-seg { display: flex; width: 100%; }
  .gm-seg button { flex: 1; }
}
</style>
