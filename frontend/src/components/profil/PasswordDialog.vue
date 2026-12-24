<template>
  <RegistreDialog :open="open" labelledby="mp-pw-title" variant="pierre" @close="$emit('close')">
    <form class="pwd" @submit.prevent="save">
      <h2 id="mp-pw-title" class="pwd-title">{{ hasPassword ? 'Changer le mot de passe' : 'Définir un mot de passe' }}</h2>
      <p v-if="!hasPassword" class="pf-note">Avec un mot de passe, tu pourras aussi te connecter avec ton identifiant « {{ auth.user?.username }} ».</p>
      <p v-else-if="skipCurrent" class="pf-note">Tu viens de te connecter avec Discord : pas besoin de l'ancien mot de passe.</p>
      <template v-if="hasPassword && !skipCurrent">
        <label class="pf-label" for="mp-pw-current">Mot de passe actuel</label>
        <input id="mp-pw-current" v-model="pw.current" class="pf-input" type="password" autocomplete="current-password" />
      </template>
      <label class="pf-label" for="mp-pw-new">Nouveau mot de passe</label>
      <input id="mp-pw-new" v-model="pw.next" class="pf-input" type="password" autocomplete="new-password" aria-describedby="mp-pw-rule" />
      <p id="mp-pw-rule" class="pf-note">Au moins 6 caractères.</p>
      <label class="pf-label" for="mp-pw-confirm">Confirme le mot de passe</label>
      <input id="mp-pw-confirm" v-model="pw.confirm" class="pf-input" type="password" autocomplete="new-password" />
      <p v-if="error" class="pf-callout pf-callout--error" role="alert">{{ error }}</p>
      <div class="pwd-foot">
        <button type="button" class="pf-btn" @click="$emit('close')">Annuler</button>
        <ButtonRoyal type="submit" size="sm" :disabled="busy">{{ busy ? 'Enregistrement…' : 'Enregistrer' }}</ButtonRoyal>
      </div>
    </form>
  </RegistreDialog>
</template>

<script setup>
import { reactive, ref, watch } from 'vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { discordLogin, errorCode, errorMessage, me } from '@/services/profileApi';
import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';

// Définir ou changer son mot de passe, depuis « Mon profil » (membre, ami ou voyageur).
const props = defineProps({
  open: { type: Boolean, default: false },
  hasPassword: { type: Boolean, default: false },
  discordLinked: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'saved']);
const auth = useAuthStore();
const { toast } = useToasts();
const pw = reactive({ current: '', next: '', confirm: '' });
const error = ref('');
const busy = ref(false);
// Mot de passe oublié (étape 6d) : juste après une connexion par Discord, le serveur n'exige pas
// l'ancien. Le serveur reste juge : s'il le réclame quand même, le champ réapparaît.
const skipCurrent = ref(false);

watch(() => props.open, (open) => {
  if (!open) return;
  skipCurrent.value = props.discordLinked && discordLogin.isFresh();
  Object.assign(pw, { current: '', next: '', confirm: '' });
  error.value = '';
}, { immediate: true });

async function save() {
  error.value = '';
  if (pw.next.length < 6) { error.value = 'Le mot de passe doit faire au moins 6 caractères.'; return; }
  if (pw.next !== pw.confirm) { error.value = 'Les deux mots de passe ne sont pas identiques.'; return; }
  busy.value = true;
  try {
    const had = props.hasPassword;
    await me.setPassword(pw.next, had && !skipCurrent.value ? pw.current : undefined);
    auth.patchUser({ hasPassword: true });
    emit('saved');
    emit('close');
    toast(had ? 'Mot de passe changé.' : 'Mot de passe défini : tu peux aussi te connecter avec ton identifiant.');
  } catch (e) {
    if (errorCode(e) === 'current_password' && skipCurrent.value) {
      skipCurrent.value = false;
      error.value = 'Le délai après la connexion Discord est passé : indique ton mot de passe actuel.';
      return;
    }
    error.value = errorCode(e) === 'current_password'
      ? 'Le mot de passe actuel n\'est pas le bon.'
      : errorMessage(e, 'Le mot de passe n\'a pas pu être enregistré.');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.pwd { display: flex; flex-direction: column; gap: 10px; }
.pwd-title { margin: 0 40px 6px 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.pwd-foot { display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px; flex-wrap: wrap; }
@media (max-width: 640px) { .pwd-foot > * { flex: 1; } }
</style>
