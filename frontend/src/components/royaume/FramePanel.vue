<template>
  <component
    :is="as"
    class="frame-panel"
    :class="[`frame-panel--${variant}`, { 'frame-panel--lift': lift, 'frame-panel--flush': flush }]"
  >
    <slot />
  </component>
</template>

<script setup>
// Panneau encadré du thème Royaume : fond panneau, filet or et coins dorés (signature du thème).
// variant : 'gradient' (cartes vitrines), 'plain' (fond uni), 'tool' (pages outils, sans relief).
// lift : bascule légère au survol, réservée aux pages vitrines.
defineProps({
  as: { type: String, default: 'div' },
  variant: { type: String, default: 'gradient', validator: v => ['gradient', 'plain', 'tool'].includes(v) },
  lift: { type: Boolean, default: false },
  flush: { type: Boolean, default: false },
});
</script>

<style scoped>
.frame-panel {
  position: relative;
  padding: 24px;
  color: var(--er-text);
  background-color: var(--er-panel);
  border: 1px solid var(--er-line);
}
.frame-panel--flush {
  padding: 0;
}
.frame-panel--gradient {
  background-image: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
}
.frame-panel--tool {
  background-image: none;
}

/* Coins dorés : équerres 18 × 18, trait de 2 px, en haut à gauche et en bas à droite */
.frame-panel::before,
.frame-panel::after {
  content: '';
  position: absolute;
  width: 18px;
  height: 18px;
  border-color: var(--er-gold);
  border-style: solid;
  pointer-events: none;
}
.frame-panel::before {
  top: -1px;
  left: -1px;
  border-width: 2px 0 0 2px;
}
.frame-panel::after {
  right: -1px;
  bottom: -1px;
  border-width: 0 2px 2px 0;
}

.frame-panel--lift {
  transition: transform 0.25s, box-shadow 0.25s;
}
.frame-panel--lift:hover,
.frame-panel--lift:focus-within {
  transform: perspective(900px) rotateX(5deg) translateY(-6px);
  box-shadow: var(--er-shadow-hover);
}

@media (prefers-reduced-motion: reduce) {
  .frame-panel--lift,
  .frame-panel--lift:hover,
  .frame-panel--lift:focus-within {
    transition: box-shadow 0.15s;
    transform: none;
  }
}
</style>
