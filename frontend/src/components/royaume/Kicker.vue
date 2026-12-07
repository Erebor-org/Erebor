<template>
  <component :is="as" class="kicker" :class="`kicker--${size}`"><slot /></component>
</template>

<script setup>
// Sur-titre en majuscules dorées (Cinzel 500, interlettrage large).
defineProps({
  as: { type: String, default: 'span' },
  size: { type: String, default: 'md', validator: v => ['sm', 'md', 'lg'].includes(v) },
});
</script>

<style scoped>
.kicker {
  display: block;
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 500;
  text-transform: uppercase;
  letter-spacing: 0.2em;
  color: var(--er-gold-light);
}
.kicker--sm { font-size: 11px; }
.kicker--md { font-size: 12px; }
.kicker--lg { font-size: 14px; letter-spacing: 0.3em; }
</style>
