<template>
  <RegistreDialog :open="show" :labelledby="titleId" variant="pierre" @close="cancel">
    <form class="vr" @submit.prevent="submit">
      <h2 :id="titleId" class="vr-title">{{ editing ? 'Modifier mon signalement' : `Mettre ${pseudo} sous veille` }}</h2>
      <p class="vr-help">
        Dis aux autres leads ce que tu as constaté. Ils pourront te répondre ou indiquer l'avoir vu jouer.
      </p>
      <label :for="fieldId" class="tool-field">Pourquoi ?</label>
      <textarea
        :id="fieldId"
        v-model="reason"
        class="er-stone-in tool-input"
        rows="4"
        :maxlength="maxLength"
        placeholder="Ex. : absent des sorties de guilde depuis 3 semaines, ne répond plus sur Discord…"
      />
      <div class="vr-meta">
        <span :class="{ 'vr-warn': tooShort }">
          {{ tooShort ? `Encore ${minLength - trimmed.length} caractère(s) minimum` : 'Merci, c’est suffisant' }}
        </span>
        <span>{{ reason.length }} / {{ maxLength }}</span>
      </div>
      <p v-if="error" class="tool-error" role="alert">{{ error }}</p>
      <div class="vr-actions">
        <button type="button" class="tool-btn" @click="cancel">Annuler</button>
        <ButtonRoyal type="submit" size="sm" :disabled="tooShort || busy">
          {{ busy ? 'Envoi…' : editing ? 'Enregistrer' : 'Mettre sous veille' }}
        </ButtonRoyal>
      </div>
    </form>
  </RegistreDialog>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';

// Motif d'une mise sous veille (10 à 1000 caractères). Dalle de pierre : focus piégé, Échap.
const props = defineProps({
  show: { type: Boolean, default: false },
  pseudo: { type: String, default: '' },
  initialReason: { type: String, default: '' },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
});
const emit = defineEmits(['submit', 'cancel']);

const minLength = 10;
const maxLength = 1000;
const uid = Math.random().toString(36).slice(2, 8);
const titleId = `vr-title-${uid}`;
const fieldId = `vr-field-${uid}`;
const reason = ref('');

const trimmed = computed(() => reason.value.trim());
const tooShort = computed(() => trimmed.value.length < minLength);
const editing = computed(() => props.initialReason !== '');

watch(() => props.show, (open) => { if (open) reason.value = props.initialReason; }, { immediate: true });

function cancel() {
  if (!props.busy) emit('cancel');
}
function submit() {
  if (!tooShort.value) emit('submit', trimmed.value);
}
</script>

<style scoped>
.vr { display: flex; flex-direction: column; gap: 10px; }
.vr-title { margin: 0 40px 0 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.vr-help { margin: 0; color: var(--er-text-soft); }
.vr-meta { display: flex; justify-content: space-between; gap: 12px; font-size: 13px; color: var(--er-faint); }
.vr-warn { color: var(--er-gold-light); }
.vr-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px; flex-wrap: wrap; }
@media (max-width: 600px) { .vr-actions > * { flex: 1; } }
</style>
