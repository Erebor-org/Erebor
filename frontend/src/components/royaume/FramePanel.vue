<template>
  <component
    :is="as"
    class="frame-panel"
    :class="[`frame-panel--${variant}`, { 'frame-panel--lift': lift, 'frame-panel--flush': flush, 'frame-panel--still': still }]"
  >
    <slot />
  </component>
</template>

<script setup>
// Panneau encadré du thème Royaume : fond panneau, filet or et coins dorés (signature du thème).
// variant : 'gradient' (cartes vitrines), 'plain' (fond uni), 'tool' (pages outils, sans relief),
//   'pierre' (dalle de pierre : texture, biseau, coins dorés aux 4 angles ; en thème Royaume
//   seulement, les autres thèmes l'affichent comme 'gradient').
// still : dalle sans lueur au survol (pages outils, spec 05).
// lift : bascule légère au survol, réservée aux pages vitrines.
defineProps({
  as: { type: String, default: 'div' },
  variant: { type: String, default: 'gradient', validator: v => ['gradient', 'plain', 'tool', 'pierre'].includes(v) },
  lift: { type: Boolean, default: false },
  flush: { type: Boolean, default: false },
  still: { type: Boolean, default: false },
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
.frame-panel--pierre {
  background-image: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
}

/* Dalle de pierre (thème Royaume) : texture sous un voile bordeaux, biseau en ombres
   internes, double équerre dorée aux 4 angles. */
[data-theme='royaume'] .frame-panel--pierre {
  background:
    var(--er-slab-tint),
    url('@/assets/textures/pierre.webp') 0 0 / 380px;
  border-color: var(--er-slab-line);
  box-shadow: var(--er-slab-shadow);
  transition: border-color 0.25s, box-shadow 0.25s, transform 0.25s;
}
[data-theme='royaume'] .frame-panel--pierre:hover,
[data-theme='royaume'] .frame-panel--pierre:focus-within {
  border-color: var(--er-slab-line-hover);
  box-shadow: var(--er-slab-shadow-hover);
}
[data-theme='royaume'] .frame-panel--pierre.frame-panel--still:hover,
[data-theme='royaume'] .frame-panel--pierre.frame-panel--still:focus-within {
  border-color: var(--er-slab-line);
  box-shadow: var(--er-slab-shadow);
}
[data-theme='royaume'] .frame-panel--pierre::after {
  display: none;
}
[data-theme='royaume'] .frame-panel--pierre::before {
  inset: 4px;
  width: auto;
  height: auto;
  border: 0;
  opacity: 0.85;
  --c: var(--er-gold);
  background:
    linear-gradient(var(--c), var(--c)) 0 0 / 16px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 0 / 2px 16px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 0 / 16px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 0 / 2px 16px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 100% / 16px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 0 100% / 2px 16px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 100% / 16px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 100% 100% / 2px 16px no-repeat,
    linear-gradient(var(--c), var(--c)) 5px 5px / 7px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 5px 5px / 2px 7px no-repeat,
    linear-gradient(var(--c), var(--c)) calc(100% - 5px) 5px / 7px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) calc(100% - 5px) 5px / 2px 7px no-repeat,
    linear-gradient(var(--c), var(--c)) 5px calc(100% - 5px) / 7px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) 5px calc(100% - 5px) / 2px 7px no-repeat,
    linear-gradient(var(--c), var(--c)) calc(100% - 5px) calc(100% - 5px) / 7px 2px no-repeat,
    linear-gradient(var(--c), var(--c)) calc(100% - 5px) calc(100% - 5px) / 2px 7px no-repeat;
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
