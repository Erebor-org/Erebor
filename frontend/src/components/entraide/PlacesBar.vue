<template>
  <div class="en-places" role="img" :aria-label="`${accepted} sur ${total} ${total > 1 ? 'places pourvues' : 'place pourvue'}`">
    <span v-for="i in total" :key="i" class="en-places-seg" :class="{ 'is-on': i <= accepted }" />
  </div>
</template>

<script setup>
// La jauge des places : un segment par place, doré une fois pourvu.
defineProps({
  accepted: { type: Number, default: 0 },
  total: { type: Number, required: true },
});
</script>

<style scoped>
.en-places { display: flex; gap: 4px; }
.en-places-seg { flex: 1; height: 6px; background: color-mix(in srgb, var(--er-gold) 18%, transparent); }
.en-places-seg.is-on { background: var(--er-gold); }
</style>
