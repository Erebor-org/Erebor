<template>
  <nav v-if="tabs.length > 1" class="st" aria-label="Statistiques">
    <RouterLink
      v-for="t in tabs"
      :key="t.key"
      :to="t.to"
      class="st-tab"
      :class="{ 'is-current': t.key === current }"
      :aria-current="t.key === current ? 'page' : undefined"
    >
      {{ t.label }}
    </RouterLink>
  </nav>
</template>

<script setup>
// Les onglets du groupe « Statistiques » (spec 07) : Vue d'ensemble · Recrutement. L'onglet
// Recrutement n'apparaît qu'à qui y a accès selon le réglage des Meneurs (recruitmentAccess,
// calculé par le serveur). D'autres onglets (espace recruteur) pourront s'ajouter ici.
import { computed } from 'vue';

const props = defineProps({
  current: { type: String, required: true },
  /** 'all' | 'own' | null, tel que renvoyé par le serveur. */
  recruitmentAccess: { type: String, default: null },
});

const tabs = computed(() => [
  { key: 'overview', label: 'Vue d’ensemble', to: '/statistiques' },
  ...(props.recruitmentAccess ? [{ key: 'recruitment', label: 'Recrutement', to: '/recrutement' }] : []),
]);
</script>

<style scoped>
.st {
  display: inline-flex;
  max-width: 100%;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  background: color-mix(in srgb, var(--er-bg) 50%, transparent);
}
.st-tab {
  display: flex;
  align-items: center;
  min-height: 42px;
  padding: 0 18px;
  font-family: var(--er-font-display);
  font-size: 14px;
  letter-spacing: .06em;
  color: var(--er-text-soft);
  text-decoration: none;
  white-space: nowrap;
}
.st-tab:hover { background: color-mix(in srgb, var(--er-gold) 12%, transparent); color: var(--er-text); }
.st-tab.is-current { background: color-mix(in srgb, var(--er-gold) 25%, transparent); color: var(--er-gold-pale); box-shadow: inset 0 -2px 0 var(--er-gold); }
.st-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
</style>
