<template>
  <div class="dr">
    <p v-if="state === 'loading'" class="en-note" role="status">Lecture du réglage…</p>
    <p v-else-if="state === 'error'" class="pf-callout pf-callout--error" role="alert">
      Le réglage du rappel n'a pas pu être lu. <button type="button" class="pf-link" @click="load">Réessayer</button>
    </p>
    <template v-else>
      <button
        type="button"
        class="en-toggle dr-toggle"
        :aria-pressed="setting.enabled && setting.discordLinked ? 'true' : 'false'"
        :disabled="!setting.discordLinked || saving"
        @click="save(!setting.enabled, setting.minutes)"
      >
        <StateIcon v-if="setting.enabled && setting.discordLinked" icon="check" :size="14" />
        Me rappeler mes sorties en message privé
      </button>
      <div class="dr-row">
        <span id="dr-minutes" class="dr-label">Combien de temps avant</span>
        <div class="en-seg" role="group" aria-labelledby="dr-minutes">
          <button
            v-for="m in setting.options"
            :key="m"
            type="button"
            :aria-pressed="setting.minutes === m"
            :disabled="!setting.enabled || !setting.discordLinked || saving"
            @click="save(true, m)"
          >{{ m >= 60 ? `${m / 60} h` : `${m} min` }}</button>
        </div>
      </div>
      <p v-if="!setting.discordLinked" class="en-note">
        Relie Discord pour recevoir le rappel en message privé.
        <RouterLink v-if="linkTo" :to="linkTo" class="pf-link">Relier Discord</RouterLink>
      </p>
      <p class="en-note">
        Il faut avoir relié Discord et accepter les messages privés des membres du serveur. Sinon, le rappel reste dans la cloche du site.
      </p>
      <p v-if="message" class="en-note dr-status" :class="{ 'is-error': failed }" role="status">{{ message }}</p>
    </template>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import { myEntraide, entraideError } from '@/services/entraideApi';
import './entraide.css';

// « Me rappeler mes sorties en message privé » et le délai (spec 09, § 6) : Mon profil et
// « Mes demandes ». Enregistré à chaque clic (PUT /me/dm-reminders). Sans Discord relié, le
// réglage est grisé. Le rappel de la cloche existe dans tous les cas.
defineProps({
  linkTo: { type: String, default: '/profil' }, // où relier Discord ; null : déjà sur la page
});

const state = ref('loading');
const setting = ref({ enabled: true, minutes: 30, options: [15, 30, 60], discordLinked: false });
const saving = ref(false);
const message = ref('');
const failed = ref(false);

async function load() {
  state.value = 'loading';
  try {
    setting.value = await myEntraide.reminders();
    state.value = 'ready';
  } catch {
    state.value = 'error';
  }
}
onMounted(load);

async function save(enabled, minutes) {
  saving.value = true;
  failed.value = false;
  message.value = '';
  try {
    setting.value = await myEntraide.updateReminders(enabled, minutes);
    message.value = enabled ? `Enregistré : rappel ${minutes >= 60 ? `${minutes / 60} h` : `${minutes} minutes`} avant.` : 'Enregistré : pas de rappel en message privé.';
  } catch (e) {
    failed.value = true;
    message.value = entraideError(e, 'Le réglage n’a pas pu être enregistré.');
  } finally {
    saving.value = false;
  }
}
</script>

<style scoped>
.dr { display: flex; flex-direction: column; gap: 12px; }
.dr-toggle { align-self: flex-start; text-align: left; }
.dr-toggle:disabled { opacity: .5; cursor: not-allowed; }
.dr-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
.dr-label { font-size: 15px; color: var(--er-text); }
.dr-status { color: var(--success); }
.dr-status.is-error { color: var(--er-red-bright); }
</style>
