<template>
  <img
    v-if="img"
    class="rank-diamond-logo"
    :class="`rank-diamond-logo--${state}`"
    :src="img"
    :style="{ '--size': `${logoSize || size * 2}px` }"
    :alt="label || ''"
    :aria-hidden="label ? undefined : 'true'"
    draggable="false"
  />
  <span
    v-else
    class="rank-diamond"
    :class="`rank-diamond--${state}`"
    :style="{ '--size': `${size}px` }"
    :role="label ? 'img' : undefined"
    :aria-label="label || undefined"
    :aria-hidden="label ? undefined : 'true'"
  ></span>
</template>

<script setup>
// Losange de rang : franchi (plein or), actuel (rouge vif sur or, halo), à venir (contour or).
// Avec `img` (logo du rang, via rankTiers.js), le logo remplace le losange, avec les mêmes 3 états.
defineProps({
  state: { type: String, default: 'upcoming', validator: v => ['done', 'current', 'upcoming'].includes(v) },
  size: { type: Number, default: 12 },
  label: { type: String, default: '' },
  img: { type: String, default: '' },
  logoSize: { type: Number, default: 0 },
});
</script>

<style scoped>
.rank-diamond {
  display: inline-block;
  flex: none;
  width: var(--size);
  height: var(--size);
  transform: rotate(45deg);
  border: 2px solid var(--er-gold);
  background-color: transparent;
}
.rank-diamond--done {
  background-color: var(--er-gold);
}
.rank-diamond--current {
  background-color: var(--er-red-bright);
  box-shadow: 0 0 0 2px rgba(var(--accent-rgb), 0.25), 0 0 12px rgba(var(--accent-rgb), 0.55);
}
.rank-diamond-logo {
  display: inline-block;
  flex: none;
  width: var(--size);
  height: var(--size);
  object-fit: contain;
  filter: drop-shadow(0 1px 1px rgba(0, 0, 0, 0.4));
}
.rank-diamond-logo--current {
  filter: drop-shadow(0 0 6px rgba(var(--accent-rgb), 0.75));
}
.rank-diamond-logo--upcoming {
  opacity: 0.5;
  filter: grayscale(0.7);
}
</style>
