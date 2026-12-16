<template>
  <EventPanel :id="`people-${event.id}`" title="Les participants" :badge="badge">
    <p v-if="!event.participants.length" class="pa-empty">Personne n’est encore inscrit. Sois le premier !</p>
    <ul v-else class="pa-list">
      <li v-for="p in event.participants" :key="p.userId ?? p.characterId" class="pa-row" :class="{ 'is-me': p.userId === myId }">
        <span class="pa-who">
          <PersonName :person="p" :laurels="laurels" />
          <span class="pa-class">{{ p.class ? classLabel(p.class) : '' }}</span>
        </span>
        <span v-if="loto" class="pa-prosp" :title="`Prospection déclarée : ${p.prospection}`">{{ p.prospection ?? '—' }}</span>
      </li>
    </ul>
    <p v-if="loto && event.participants.length" class="pa-note">Le nombre à droite est la prospection déclarée. La liste est publique.</p>

    <template v-if="event.waitlistMembers.length">
      <h3 class="pa-h3">Liste d’attente</h3>
      <ol class="pa-list pa-list--wait">
        <li v-for="p in event.waitlistMembers" :key="p.userId ?? p.characterId" class="pa-row" :class="{ 'is-me': p.userId === myId }">
          <span class="pa-who"><PersonName :person="p" :laurels="laurels" /></span>
        </li>
      </ol>
    </template>
  </EventPanel>
</template>

<script setup>
// Les participants (spec 12, § 9.2) : les inscrits sur deux colonnes, leur classe et, pour le
// loto, la prospection déclarée (publique) ; puis la liste d'attente, dans l'ordre.
import { computed } from 'vue';
import EventPanel from './EventPanel.vue';
import PersonName from './PersonName.vue';
import { classLabel } from '@/utils/classes';

const props = defineProps({
  event: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});
const loto = computed(() => props.event.type === 'LOTO');
const myId = computed(() => props.event.me?.character?.userId ?? null);
const badge = computed(() => (props.event.capacity ? `${props.event.registered} / ${props.event.capacity}` : String(props.event.registered)));
</script>

<style scoped>
.pa-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 24px; margin: 0; padding: 0; list-style: none; }
.pa-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 8px 6px; border-bottom: 1px solid var(--er-line-soft); }
.pa-row.is-me { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.pa-who { display: flex; flex-direction: column; min-width: 0; font-weight: 700; color: var(--er-text); }
.pa-class { padding-left: 44px; font-size: 12px; font-weight: 400; color: var(--er-muted); }
.pa-prosp { font-family: var(--er-font-display); font-size: 19px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.pa-note, .pa-empty { margin: 0; font-size: 13px; color: var(--er-muted); }
.pa-empty { font-size: 15px; color: var(--er-text-soft); }
.pa-h3 { margin: 6px 0 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold); }
.pa-list--wait .pa-who { font-weight: 400; }
@media (max-width: 640px) {
  .pa-list { grid-template-columns: 1fr; }
}
</style>
