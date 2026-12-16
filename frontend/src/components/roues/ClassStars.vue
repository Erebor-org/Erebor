<template>
  <span class="cs" role="img" :aria-label="`Complexité : ${starsLabel(stars)}`">
    <span v-for="i in 5" :key="i" class="cs-s" :class="{ 'is-on': i <= stars }" aria-hidden="true">★</span>
  </span>
</template>

<script setup>
// La complexité d'une classe, de 1 à 5 étoiles (spec 11, § 5.1).
import { starsLabel } from '@/utils/classRoles';

defineProps({ stars: { type: Number, required: true } });
</script>

<style scoped>
.cs { display: inline-flex; gap: 1px; font-size: 15px; line-height: 1; letter-spacing: 0; }
.cs-s { color: color-mix(in srgb, var(--er-gold) 28%, transparent); }
.cs-s.is-on { color: var(--er-gold-light); }
</style>
