<template>
  <!-- Téléporté dans <body> : un parent en verre dépoli (backdrop-filter) casserait le position: fixed. -->
  <Teleport to="body">
    <div v-if="show" class="vr-backdrop" @click.self="$emit('cancel')">
      <form class="vr-modal" role="dialog" aria-modal="true" :aria-labelledby="titleId" @submit.prevent="submit">
        <h2 :id="titleId" class="vr-title">{{ editing ? 'Modifier mon signalement' : `Signaler ${pseudo} comme inactif` }}</h2>
        <p class="vr-help">
          Dites aux autres leads ce que vous avez constaté. Ils pourront vous répondre ou indiquer
          l'avoir vu actif.
        </p>
        <label :for="fieldId" class="vr-label">Pourquoi ?</label>
        <textarea
          :id="fieldId"
          ref="field"
          v-model="reason"
          class="vr-field"
          rows="4"
          :maxlength="maxLength"
          placeholder="Ex. : absent des sorties de guilde depuis 3 semaines, ne répond plus sur Discord…"
        ></textarea>
        <div class="vr-meta">
          <span :class="{ 'vr-meta-warn': tooShort }">
            {{ tooShort ? `Encore ${minLength - trimmed.length} caractère(s) minimum` : 'Merci, c\'est suffisant' }}
          </span>
          <span>{{ reason.length }} / {{ maxLength }}</span>
        </div>
        <p v-if="error" class="vr-error" role="alert">{{ error }}</p>
        <div class="vr-actions">
          <button type="button" class="vr-btn" @click="$emit('cancel')">Annuler</button>
          <button type="submit" class="vr-btn vr-btn--primary" :disabled="tooShort || busy">
            {{ busy ? 'Envoi…' : editing ? 'Enregistrer' : 'Signaler' }}
          </button>
        </div>
      </form>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue';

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
const field = ref(null);
const reason = ref('');

const trimmed = computed(() => reason.value.trim());
const tooShort = computed(() => trimmed.value.length < minLength);
const editing = computed(() => props.initialReason !== '');

watch(() => props.show, async (open) => {
  if (!open) return;
  reason.value = props.initialReason;
  await nextTick();
  field.value?.focus();
});

function submit() {
  if (!tooShort.value) emit('submit', trimmed.value);
}
</script>

<style scoped>
.vr-backdrop {
  position: fixed;
  inset: 0;
  z-index: 2000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  background-color: rgba(0, 0, 0, 0.55);
}

.vr-modal {
  width: 100%;
  max-width: 32rem;
  padding: 1.5rem;
  border-radius: 1rem;
  background-color: var(--card);
  border: 1px solid rgba(var(--accent-rgb), 0.35);
  box-shadow: 0 30px 60px -20px rgba(0, 0, 0, 0.6);
}

.vr-title {
  margin: 0 0 0.4rem;
  font-family: ui-serif, Georgia, serif;
  font-weight: 700;
  font-size: 1.2rem;
  color: var(--text);
}

.vr-help {
  margin: 0 0 1rem;
  font-size: 0.85rem;
  color: var(--text-muted);
}

.vr-label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.85rem;
  font-weight: 600;
  color: var(--text);
}

.vr-field {
  width: 100%;
  padding: 0.6rem 0.75rem;
  border-radius: 0.6rem;
  font-size: 0.9rem;
  color: var(--text);
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
  resize: vertical;
}

.vr-field:focus {
  outline: none;
  border-color: var(--primary);
  box-shadow: 0 0 0 2px rgba(var(--primary-rgb), 0.2);
}

.vr-meta {
  display: flex;
  justify-content: space-between;
  margin-top: 0.3rem;
  font-size: 0.72rem;
  color: var(--text-muted);
}

.vr-meta-warn {
  color: var(--warning);
}

.vr-error {
  margin: 0.75rem 0 0;
  padding: 0.5rem 0.75rem;
  border-radius: 0.5rem;
  font-size: 0.82rem;
  color: var(--error);
  background-color: rgba(var(--primary-rgb), 0.08);
}

.vr-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.5rem;
  margin-top: 1.25rem;
}

.vr-btn {
  padding: 0.5rem 1rem;
  border-radius: 0.6rem;
  font-size: 0.88rem;
  font-weight: 600;
  color: var(--text);
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
  cursor: pointer;
}

.vr-btn--primary {
  color: #fff;
  background-color: var(--primary);
  border-color: var(--primary);
}

.vr-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}
</style>
