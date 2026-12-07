<template>
  <div class="section-title">
    <component :is="`h${level}`" :id="id" class="section-title-text"><slot /></component>
    <RouterLink v-if="linkTo" :to="linkTo" class="section-title-link">{{ linkLabel }}</RouterLink>
    <slot name="action" />
  </div>
</template>

<script setup>
// Titre de section (h2 Cinzel par défaut), avec un lien optionnel à droite (« Voir tout »).
defineProps({
  level: { type: Number, default: 2 },
  id: { type: String, default: undefined },
  linkTo: { type: [String, Object], default: null },
  linkLabel: { type: String, default: 'Voir tout' },
});
</script>

<style scoped>
.section-title {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  justify-content: space-between;
  gap: 0.5rem 1.5rem;
}
.section-title-text {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: clamp(24px, 2.4vw, 30px);
  line-height: 1.15;
  color: var(--er-text);
  text-wrap: balance;
}
.section-title-link {
  font-size: 15px;
  color: var(--er-gold-light);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.section-title-link:hover {
  color: var(--er-gold-pale);
}
</style>
