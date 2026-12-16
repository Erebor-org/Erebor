<template>
  <span class="mp" :class="`mp--${pill.tone}`"><span class="mp-dot" aria-hidden="true" />{{ pill.label }}</span>
</template>

<script setup>
// La pastille du moment d'un événement (« Inscriptions ouvertes », « Sondage de date »…). La
// couleur double toujours le texte, jamais seule.
import { computed } from 'vue';
import { momentPill } from '@/utils/events';

const props = defineProps({ event: { type: Object, required: true } });
const pill = computed(() => momentPill(props.event));
</script>

<style scoped>
.mp {
  display: inline-flex; align-items: center; gap: 7px; padding: 4px 10px;
  border: 1px solid var(--mp-color); background: color-mix(in srgb, var(--er-bg) 82%, transparent);
  color: var(--mp-color); font-size: 12px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap;
}
.mp-dot { width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
.mp--green { --mp-color: var(--er-el-air); }
.mp--blue { --mp-color: var(--er-state-partant); }
.mp--gold { --mp-color: var(--er-gold-light); }
.mp--soft { --mp-color: var(--er-text-soft); }
.mp--muted { --mp-color: var(--er-muted); }
.mp--red { --mp-color: var(--er-red-bright); }
</style>
