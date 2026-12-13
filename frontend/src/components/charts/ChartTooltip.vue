<template>
  <div
    v-if="visible"
    :id="id"
    class="ct-tip"
    :class="`ct-tip--${placement}`"
    role="tooltip"
    :style="{ left, top }"
  >
    <strong v-if="title" class="ct-tip-title">{{ title }}</strong>
    <span v-for="(line, i) in lines" :key="i" class="ct-tip-line" :class="{ 'is-accent': line.accent }">{{ line.text ?? line }}</span>
  </div>
</template>

<script setup>
// La bulle des graphiques (spec 07) : au survol ET au focus clavier. Positionnée en absolu dans
// le conteneur relatif du graphique (jamais en position fixe sous un backdrop-filter).
// lines : chaînes, ou { text, accent } pour la ligne mise en avant (solde, total…).
defineProps({
  id: { type: String, default: undefined },
  visible: { type: Boolean, default: false },
  title: { type: String, default: '' },
  lines: { type: Array, default: () => [] },
  left: { type: String, default: '0px' },
  top: { type: String, default: '0px' },
  placement: { type: String, default: 'above', validator: (v) => ['above', 'below'].includes(v) },
});
</script>

<style scoped>
.ct-tip {
  position: absolute;
  z-index: 5;
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 150px;
  max-width: 240px;
  padding: 10px 12px;
  border: 1px solid var(--er-line);
  background: var(--er-panel);
  box-shadow: 0 12px 24px rgba(0, 0, 0, .55);
  color: var(--er-text-soft);
  font-size: 14px;
  line-height: 1.35;
  pointer-events: none;
}
.ct-tip--above { transform: translate(-50%, calc(-100% - 10px)); }
.ct-tip--below { transform: translate(-50%, 10px); }
.ct-tip-title {
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 15px;
  color: var(--er-text);
}
.ct-tip-line.is-accent { color: var(--er-gold-pale); }
</style>
