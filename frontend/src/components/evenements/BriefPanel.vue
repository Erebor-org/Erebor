<template>
  <EventPanel :id="`brief-${event.id}`" title="En bref">
    <dl class="bf">
      <div v-if="event.startsAt"><dt>Quand</dt><dd>{{ when }}</dd></div>
      <div v-if="event.registrationClosesAt && event.type !== 'SKIN'"><dt>Inscriptions</dt><dd>jusqu’au {{ atText(event.registrationClosesAt, now) }}</dd></div>
      <template v-if="event.type === 'SKIN'">
        <div v-if="event.registrationClosesAt"><dt>Dépôt</dt><dd>jusqu’au {{ atText(event.registrationClosesAt, now) }}</dd></div>
        <div v-if="event.skinVoteStartsAt"><dt>Vote</dt><dd>du {{ atText(event.skinVoteStartsAt, now) }} au {{ atText(event.skinVoteEndsAt, now) }}</dd></div>
      </template>
      <div v-if="event.type !== 'SKIN'"><dt>Places</dt><dd>{{ event.capacity ? `${event.capacity}, ` : 'Sans limite, ' }}personnages principaux seulement</dd></div>
      <div><dt>Points</dt><dd>{{ pointsText }}</dd></div>
      <div><dt>Discord</dt><dd>annonce, rappels et résultats dans #évènements</dd></div>
    </dl>
    <button v-if="event.startsAt && event.moment !== 'CANCELLED'" type="button" class="tv-link bf-ics" :disabled="busy" @click="download">
      Ajouter à mon agenda (.ics)
    </button>
    <p v-if="error" class="bf-error" role="alert">{{ error }}</p>
  </EventPanel>
</template>

<script setup>
// « En bref » (spec 12, § 9.2) : quand, inscriptions, places, points, Discord, et le fichier
// agenda. L'API demande le jeton : le fichier est lu puis proposé au téléchargement.
import { computed, ref } from 'vue';
import EventPanel from './EventPanel.vue';
import { events, eventsError } from '@/services/eventsApi';
import { atText, whenText } from '@/utils/events';
import '@/components/taverne/taverne.css';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});

const busy = ref(false);
const error = ref('');
const when = computed(() => {
  const e = props.event;
  const minutes = e.endsAt && e.startsAt ? Math.round((Date.parse(e.endsAt) - Date.parse(e.startsAt)) / 60000) : null;
  const duration = minutes && minutes < 24 * 60 && e.type !== 'SKIN' ? ` · environ ${minutes >= 60 ? `${Math.round(minutes / 60)} h` : `${minutes} min`}` : '';
  return `${whenText(e.startsAt, props.now)}${duration}`;
});
const pointsText = computed(() => {
  const s = props.event.scoring;
  if (!s) return 'Pour le plaisir : ne compte pas pour la saison';
  return `${s.scale[1] ?? s.scale['1']} au 1ᵉʳ, ${s.scale[2] ?? s.scale['2']} au 2ᵉ… et ${s.participation} par présent`;
});

async function download() {
  busy.value = true;
  error.value = '';
  try {
    const blob = await events.calendar(props.event.slug);
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${props.event.slug}.ics`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (e) {
    error.value = eventsError(e, 'Le fichier agenda n’a pas pu être créé.');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.bf { display: grid; gap: 8px; margin: 0; }
.bf div { display: grid; grid-template-columns: 110px 1fr; gap: 12px; align-items: baseline; }
.bf dt { font-size: 12px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.bf dd { margin: 0; font-size: 14px; color: var(--er-text); }
.bf-ics { align-self: flex-start; min-height: 40px; }
.bf-error { margin: 0; font-size: 13px; color: var(--er-red-bright); }
@media (max-width: 640px) {
  .bf div { grid-template-columns: 1fr; gap: 2px; }
}
</style>
