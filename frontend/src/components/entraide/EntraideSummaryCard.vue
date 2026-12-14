<template>
  <FramePanel as="article" variant="pierre" still class="es" aria-labelledby="es-title">
    <span class="es-badge">Entraide</span>
    <h3 id="es-title" class="es-title">{{ title }}</h3>
    <p v-if="failed" class="en-note">Les chiffres de l'entraide n'ont pas pu être lus.</p>
    <dl v-else class="es-lines">
      <div v-for="line in lines" :key="line.label" class="es-line">
        <dt>{{ line.label }}</dt>
        <dd>{{ summary ? line.value : '…' }}</dd>
      </div>
    </dl>
    <div class="es-actions">
      <ButtonRoyal to="/entraide" size="sm">Voir le tableau</ButtonRoyal>
      <RouterLink to="/entraide/poster" class="pf-btn">Poster</RouterLink>
    </div>
  </FramePanel>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { entraideSummary as summary, loadEntraideSummary } from './entraideSummary';
import './entraide.css';

// La carte Entraide (accueil, « Mes demandes ») : le titre suit la priorité de la spec 09 —
// les inscriptions à valider, sinon les invitations reçues, sinon les demandes qui me
// correspondent — puis les trois chiffres de GET /me/help-summary.
const failed = ref(false);
onMounted(() => {
  loadEntraideSummary().catch(() => { failed.value = !summary.value; });
});

const title = computed(() => {
  const s = summary.value;
  if (!s) return 'L’entraide de la guilde';
  if (s.toValidate > 0) return s.toValidate > 1 ? `${s.toValidate} inscriptions attendent ta réponse` : '1 inscription attend ta réponse';
  if (s.invitations > 0) return s.invitations > 1 ? `${s.invitations} invitations à une sortie` : '1 invitation à une sortie';
  if (s.matching > 0) return s.matching > 1 ? `${s.matching} demandes te correspondent` : '1 demande te correspond';
  return 'Un donjon, un craft, un succès ? Demande à la guilde';
});

const lines = computed(() => [
  { label: 'Demandes qui te correspondent', value: summary.value?.matching ?? 0 },
  { label: 'Inscriptions à valider', value: summary.value?.toValidate ?? 0 },
  { label: 'Invitations reçues', value: summary.value?.invitations ?? 0 },
]);
</script>

<style scoped>
.es { display: flex; flex-direction: column; gap: 12px; padding: 22px 24px; }
.es-badge {
  align-self: flex-start;
  padding: 2px 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .2em;
  text-transform: uppercase;
  color: var(--er-gold-light);
  border: 1px solid var(--er-line);
}
.es-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; line-height: 1.25; color: var(--er-gold-pale); }
.es-lines { display: flex; flex-direction: column; gap: 6px; margin: 0; }
.es-line { display: flex; justify-content: space-between; gap: 12px; font-size: 16px; }
.es-line dt { color: var(--er-text); }
.es-line dd { margin: 0; font-weight: 700; color: var(--er-gold-light); }
.es-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 6px; }
</style>
