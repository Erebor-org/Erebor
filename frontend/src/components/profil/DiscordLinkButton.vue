<template>
  <div class="dlb">
    <button type="button" class="pf-discord" :disabled="busy" @click="start">
      <DiscordMark :size="20" />
      {{ busy ? 'Ouverture de Discord…' : label }}
    </button>
    <p v-if="error" class="pf-callout pf-callout--error dlb-error" role="alert">{{ error }}</p>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import DiscordMark from './DiscordMark.vue';
import { me, errorMessage } from '@/services/profileApi';

// « Lier mon Discord » : le serveur donne l'adresse de départ (valable 60 s), le navigateur
// part chez Discord puis revient sur /profil?discord=…
const props = defineProps({
  label: { type: String, default: 'Lier mon Discord' },
  // Appelée avant de quitter la page (par exemple pour envoyer les saisies en attente).
  beforeLeave: { type: Function, default: null },
});
const busy = ref(false);
const error = ref('');

async function start() {
  busy.value = true;
  error.value = '';
  try {
    const { url } = await me.discordLinkStart();
    if (props.beforeLeave) await props.beforeLeave();
    window.location.assign(url);
  } catch (e) {
    busy.value = false;
    error.value = errorMessage(e, 'Impossible de joindre Discord pour l\'instant.');
  }
}
</script>

<style scoped>
.dlb-error { margin-top: 10px; }
</style>
