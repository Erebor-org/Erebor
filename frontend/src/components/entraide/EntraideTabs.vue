<template>
  <div class="en-tabs-row">
    <nav class="en-tabs" aria-label="Entraide">
      <RouterLink v-for="tab in tabs" :key="tab.to" :to="tab.to" class="en-tab" :class="{ 'is-active': isActive(tab) }" :aria-current="isActive(tab) ? 'page' : undefined">
        {{ tab.label }}
        <span v-if="tab.badge" class="en-tab-badge" :aria-label="`${tab.badge} en attente`">{{ tab.badge }}</span>
      </RouterLink>
    </nav>
    <ButtonRoyal to="/entraide/poster" class="en-post-btn">+ Poster une demande</ButtonRoyal>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { myEntraide } from '@/services/entraideApi';

// La sous-navigation de l'entraide. Le badge de « Mes demandes » compte les inscriptions à
// valider et les invitations reçues. Sur mobile, les onglets défilent et « Poster une demande »
// reste collé en bas de l'écran.
const route = useRoute();
const summary = ref(null);

onMounted(async () => {
  try {
    summary.value = await myEntraide.summary();
  } catch {
    summary.value = null; // le badge n'est qu'un repère : la page reste utilisable
  }
});

const tabs = computed(() => [
  { label: 'Tableau', to: '/entraide', exact: true },
  { label: 'Annuaire', to: '/entraide/annuaire' },
  { label: 'Je peux aider', to: '/entraide/je-peux-aider' },
  { label: 'Mes demandes', to: '/entraide/mes-demandes', badge: summary.value ? summary.value.toValidate + summary.value.invitations : 0 },
]);

const isActive = (tab) => (tab.exact ? route.path === tab.to : route.path.startsWith(tab.to));
</script>

<style scoped>
.en-tabs-row { display: flex; align-items: flex-end; justify-content: space-between; gap: 16px; border-bottom: 1px solid var(--er-line); }
.en-tabs { display: flex; gap: 6px; min-width: 0; overflow-x: auto; scrollbar-width: none; }
.en-tabs::-webkit-scrollbar { display: none; }
.en-tab {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 46px;
  padding: 0 20px;
  font-family: var(--er-font-display);
  font-size: 14px;
  letter-spacing: .14em;
  text-transform: uppercase;
  white-space: nowrap;
  color: var(--er-text-soft);
  text-decoration: none;
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line-soft);
  border-bottom: 0;
}
.en-tab:hover { color: var(--er-gold-pale); border-color: var(--er-line); }
.en-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.en-tab.is-active { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 14%, var(--er-panel)); border-color: var(--er-line); box-shadow: inset 0 2px 0 var(--er-gold); }
.en-tab-badge {
  min-width: 20px;
  padding: 1px 6px;
  font-family: var(--er-font-body);
  font-size: 12px;
  font-weight: 700;
  letter-spacing: 0;
  text-align: center;
  color: var(--er-on-red);
  background: var(--er-red-bright);
}
.en-post-btn { margin-bottom: 8px; }

@media (max-width: 760px) {
  .en-tabs-row { border-bottom: 0; }
  .en-tabs { flex: 1; border-bottom: 1px solid var(--er-line); }
  .en-tab { min-height: 44px; padding: 0 14px; font-size: 13px; }
  /* « Poster » collé en bas, au-dessus du contenu (cible de 48 px). */
  .en-post-btn {
    position: fixed;
    right: 16px;
    bottom: calc(16px + env(safe-area-inset-bottom));
    left: 16px;
    z-index: 30;
    margin: 0;
    box-shadow: 0 8px 24px color-mix(in srgb, var(--er-bg) 80%, transparent);
  }
}
</style>
