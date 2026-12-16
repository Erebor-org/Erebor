<template>
  <EventPanel :id="`poll-${event.id}`" title="Quand es-tu là ?" :badge="poll.open ? closesBadge : 'Sondage clos'">
    <p class="pp-intro">
      Donne tes disponibilités pour chaque créneau : l’animateur choisit la date qui réunit le plus de monde, puis ouvre
      les inscriptions. Tu peux changer d’avis tant que le sondage est ouvert.
    </p>
    <ul class="pp-slots">
      <li v-for="slot in poll.slots" :key="slot.id" class="pp-slot">
        <div class="pp-when">
          <span class="pp-day">{{ dayCap(slot.startsAt) }}</span>
          <span class="pp-hour">{{ hourText(slot.startsAt) }}</span>
        </div>
        <div class="pp-answers" role="group" :aria-label="`Ma réponse pour ${dayCap(slot.startsAt)} à ${hourText(slot.startsAt)}`">
          <button
            v-for="a in ANSWERS"
            :key="a.key"
            type="button"
            class="pp-answer"
            :class="[`pp-answer--${a.key.toLowerCase()}`, { 'is-mine': slot.mine === a.key }]"
            :aria-pressed="String(slot.mine === a.key)"
            :disabled="!poll.open || busy"
            @click="answer(slot, a.key)"
          >
            {{ a.label }} <span class="pp-n">{{ slot.counts[a.key] ?? 0 }}</span>
          </button>
        </div>
      </li>
    </ul>
    <p class="pp-msg" :class="{ 'is-error': error }" aria-live="polite">{{ error }}</p>
  </EventPanel>
</template>

<script setup>
// Le sondage de date (spec 12, § 9.2 ; maquette Q6) : Oui, Peut-être ou Non pour chaque créneau,
// avec le total. Un clic sur ma réponse la retire. Les noms ne sont montrés qu'aux animateurs
// (page de gestion).
import { computed, ref } from 'vue';
import EventPanel from './EventPanel.vue';
import { events, eventsError } from '@/services/eventsApi';
import { atText, dayText, hourText } from '@/utils/events';

const ANSWERS = [
  { key: 'YES', label: 'Oui' },
  { key: 'MAYBE', label: 'Peut-être' },
  { key: 'NO', label: 'Non' },
];
const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});
const emit = defineEmits(['update:event']);

const busy = ref(false);
const error = ref('');
const poll = computed(() => props.event.poll);
const closesBadge = computed(() => (poll.value.closesAt ? `jusqu’au ${atText(poll.value.closesAt, props.now)}` : 'ouvert'));
const dayCap = (iso) => { const d = dayText(iso, props.now); return d.charAt(0).toUpperCase() + d.slice(1); };

async function answer(slot, key) {
  busy.value = true;
  error.value = '';
  try {
    emit('update:event', await events.answerPoll(props.event.slug, slot.id, slot.mine === key ? null : key));
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.pp-intro { margin: 0; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.pp-slots { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.pp-slot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px; padding: 10px 12px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.pp-when { display: flex; flex-direction: column; }
.pp-day { font-weight: 700; color: var(--er-text); }
.pp-hour { font-size: 13px; color: var(--er-gold-light); }
.pp-answers { display: flex; gap: 6px; }
.pp-answer {
  display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 0 12px;
  border: 1px solid var(--er-line); background: transparent; color: var(--er-text); font: inherit; font-size: 14px; cursor: pointer;
}
.pp-answer:hover:not(:disabled), .pp-answer:focus-visible { border-color: var(--er-gold); outline: none; }
.pp-answer:disabled { cursor: default; opacity: .7; }
.pp-n { font-size: 12px; color: var(--er-muted); font-variant-numeric: tabular-nums; }
.pp-answer--yes.is-mine { border-color: var(--er-el-air); background: color-mix(in srgb, var(--er-el-air) 22%, transparent); }
.pp-answer--maybe.is-mine { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 20%, transparent); }
.pp-answer--no.is-mine { border-color: var(--er-red-bright); background: color-mix(in srgb, var(--er-red) 35%, transparent); }
.pp-answer.is-mine .pp-n { color: var(--er-text); }
.pp-msg { margin: 0; font-size: 14px; }
.pp-msg:empty { display: none; }
.pp-msg.is-error { color: var(--er-red-bright); }
@media (max-width: 640px) {
  .pp-answers { width: 100%; }
  .pp-answer { flex: 1; justify-content: center; min-height: 44px; }
}
</style>
