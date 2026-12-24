<template>
  <RegistreDialog :open="!!who" :labelledby="titleId" variant="pierre" @close="$emit('close')">
    <h2 :id="titleId" class="os-title">{{ who?.pseudo }}</h2>
    <p v-if="error" class="tool-error" role="alert">{{ error }}</p>
    <p v-else-if="!sheet" class="tool-note" role="status">Lecture de la fiche…</p>
    <template v-else>
      <CharacterPreview :character="sheet" :status="sheet.status">
        <template #facts>
          <div><dt>Rang</dt><dd>aucun</dd></div>
          <div v-if="sheet.ankamaPseudo"><dt>Pseudo Ankama</dt><dd>{{ sheet.ankamaPseudo }}</dd></div>
          <div v-if="sheet.discord?.username"><dt>Discord</dt><dd>{{ sheet.discord.username }}</dd></div>
        </template>
      </CharacterPreview>
      <div class="os-foot">
        <RouterLink v-if="sheet.inRegistry" :to="{ path: '/membres', query: { fiche: sheet.id } }" class="tool-btn">Ouvrir sa fiche du registre</RouterLink>
        <button type="button" class="tool-btn" @click="$emit('close')">Fermer</button>
      </div>
    </template>
  </RegistreDialog>
</template>

<script setup>
import { ref, useId, watch } from 'vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import CharacterPreview from '@/components/entree/CharacterPreview.vue';
import { doorsApi } from '@/services/doorsApi';
import { apiError } from '@/services/registreApi';

// « Voir la fiche » d'un ami ou d'un voyageur (maquette V2). Le serveur décide de ce qu'on y lit.
const props = defineProps({ who: { type: Object, default: null } }); // { id, pseudo }
defineEmits(['close']);
const titleId = `os-${useId()}`;
const sheet = ref(null);
const error = ref('');

watch(() => props.who?.id, async (id) => {
  sheet.value = null;
  error.value = '';
  if (!id) return;
  try {
    const data = await doorsApi.sheet(id);
    if (props.who?.id === id) sheet.value = data;
  } catch (e) {
    if (props.who?.id === id) error.value = apiError(e, 'La fiche n\'a pas pu être lue.');
  }
}, { immediate: true });
</script>

<style scoped>
.os-title { margin: 0 40px 14px 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.os-foot { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 10px; margin-top: 16px; }
</style>
