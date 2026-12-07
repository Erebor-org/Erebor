<template>
  <span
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
defineProps({
  state: { type: String, default: 'upcoming', validator: v => ['done', 'current', 'upcoming'].includes(v) },
  size: { type: Number, default: 12 },
  label: { type: String, default: '' },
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
</style>
