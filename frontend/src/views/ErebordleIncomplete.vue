<template>
  <RegistreToolsLayout
    tool="erebordle"
    :counts="loading || error ? {} : { erebordle: members.length }"
    title="Fiches à compléter"
    intro="Erebordle ne fait deviner que des membres dont la fiche est complète. Ceux-ci n'entrent pas dans le jeu tant qu'il leur manque un champ : compléter la fiche les y remet dès le tirage suivant."
  >
    <ToolTable
      label="Fiches à compléter pour Erebordle"
      :columns="columns"
      :rows="members"
      :loading="loading"
      :error="error"
      loading-text="Chargement des fiches…"
      empty-text="Toutes les fiches sont complètes : tous les membres actifs sont dans Erebordle."
      @retry="load"
    >
      <template #cell-member="{ row }">
        <MemberCell :pseudo="row.pseudo" :cls="row.class" :who="row">
          <span v-if="row.rank" class="tool-muted">{{ row.rank }}</span>
        </MemberCell>
      </template>
      <template #cell-missing="{ row }">
        <span class="ei-missing">
          <span v-for="m in row.missing" :key="m" class="tool-tag tool-tag--red">{{ missingLabel(m) }}</span>
        </span>
      </template>
      <template #cell-actions="{ row }">
        <RouterLink :to="{ path: '/membres', query: { fiche: row.id } }" class="tool-btn tool-btn--sm">Ouvrir la fiche</RouterLink>
      </template>
    </ToolTable>
  </RegistreToolsLayout>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolTable from '@/components/registre/tools/ToolTable.vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';
import { apiError, fetchErebordleIncomplete } from '@/services/registreApi';

// Outil « Fiches à compléter » (spec 10.1, § 1) : les membres actifs qu'Erebordle laisse de côté
// parce qu'il manque un champ à leur fiche, et lequel. Lecture seule ; le serveur décide (leads
// seulement, scellé pendant une partie d'Erebordle).
const columns = [
  { key: 'member', label: 'Membre', width: 'minmax(0, 1.4fr)' },
  { key: 'missing', label: 'Il manque', width: 'minmax(0, 1fr)' },
  { key: 'actions', label: '', width: 'auto', align: 'right' },
];
const LABELS = { recruteur: 'Le recruteur', classe: 'La classe', rang: 'Le rang', "mois d'arrivée": "Le mois d'arrivée", nom: 'Le pseudo' };
const missingLabel = (m) => LABELS[m] || m;

const members = ref([]);
const loading = ref(true);
const error = ref('');

async function load() {
  loading.value = true;
  error.value = '';
  try {
    members.value = (await fetchErebordleIncomplete()).members;
  } catch (e) {
    error.value = apiError(e, 'Impossible de charger les fiches.');
  } finally {
    loading.value = false;
  }
}

onMounted(load);
</script>

<style scoped>
.ei-missing { display: inline-flex; flex-wrap: wrap; gap: 6px; }
</style>
