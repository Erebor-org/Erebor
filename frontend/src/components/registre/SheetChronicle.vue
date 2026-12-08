<template>
  <section class="sc" aria-label="Chronique">
    <button type="button" class="sc-toggle" :aria-expanded="open ? 'true' : 'false'" @click="toggle">
      {{ open ? 'Masquer la chronique' : 'Voir la chronique' }}
    </button>
    <div v-if="open" class="sc-body">
      <p v-if="state === 'loading'" class="sc-note" role="status">Lecture de la chronique…</p>
      <p v-else-if="state === 'error'" class="sc-note sc-note--error" role="alert">
        La chronique n’a pas pu être lue.
        <button type="button" class="sc-retry" @click="load">Réessayer</button>
      </p>
      <p v-else-if="!entries.length" class="sc-note">Rien d’inscrit pour l’instant.</p>
      <template v-else>
        <ol class="sc-list">
          <li v-for="(e, i) in visible" :key="i" :class="`sc-${kind(e.type)}`">
            <time :datetime="e.date">{{ day(e.date) }}</time>
            <span class="sc-text">
              {{ e.text }}
              <span v-if="e.actor && showActor(e.type)" class="sc-actor">· par {{ e.actor }}</span>
            </span>
          </li>
        </ol>
        <button v-if="entries.length > visible.length" type="button" class="sc-more" @click="limit += 20">
          Voir {{ Math.min(20, entries.length - visible.length) }} ligne(s) de plus
        </button>
      </template>
    </div>
  </section>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import { fetchChronicle } from '@/services/registreApi';

// Chronique d'un membre (GET /characters/{id}/chronicle) : arrivée, paliers, journal, et pour
// la table ronde les avertissements et signalements (le serveur filtre selon le rôle).
// Lue à la demande, relue quand la fiche change de membre ou après une action (version).
const props = defineProps({
  memberId: { type: Number, required: true },
  version: { type: Number, default: 0 },
});

const open = ref(false);
const state = ref('idle');
const entries = ref([]);
const limit = ref(8);
const visible = computed(() => entries.value.slice(0, limit.value));
let loadedFor = null;

const fmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
const day = (iso) => fmt.format(new Date(iso));
const kind = (type) => ({ joined: 'join', returned: 'join', promoted: 'rank', rank_changed: 'rank', warning: 'warn', ghost_vote: 'warn', left: 'warn' }[type] || 'edit');
// L'arrivée nomme déjà le recruteur ; un palier n'a pas d'auteur.
const showActor = (type) => !['joined', 'promoted'].includes(type);

async function load() {
  state.value = 'loading';
  const id = props.memberId;
  try {
    const data = await fetchChronicle(id);
    if (id !== props.memberId) return;
    entries.value = data || [];
    loadedFor = `${id}:${props.version}`;
    state.value = 'ready';
  } catch {
    state.value = 'error';
  }
}
function toggle() {
  open.value = !open.value;
  if (open.value && loadedFor !== `${props.memberId}:${props.version}`) load();
}
watch(() => props.memberId, () => { open.value = false; entries.value = []; limit.value = 8; loadedFor = null; state.value = 'idle'; });
watch(() => props.version, () => { if (open.value) load(); });
</script>

<style scoped>
.sc-toggle, .sc-more, .sc-retry {
  padding: 0;
  border: 0;
  background: none;
  color: var(--er-ink-red);
  font: inherit;
  font-size: 15px;
  text-decoration: underline;
  cursor: pointer;
}
.sc-body { margin-top: 10px; }
.sc-note { margin: 0; font-style: italic; color: var(--er-ink-muted); }
.sc-note--error { color: var(--er-ink-red); font-style: normal; }
.sc-list { list-style: none; margin: 0 0 8px; padding: 0 0 0 14px; border-left: 2px solid var(--er-parchment-line); display: flex; flex-direction: column; gap: 8px; }
.sc-list li { position: relative; display: grid; grid-template-columns: 110px 1fr; gap: 10px; font-size: 15px; }
.sc-list li::before {
  content: '';
  position: absolute;
  left: -20px;
  top: 6px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--er-ink-soft);
}
.sc-list .sc-join::before { background: var(--er-ink-gold); }
.sc-list .sc-rank::before { background: var(--er-ink-gold); box-shadow: 0 0 0 2px var(--er-parchment), 0 0 0 3px var(--er-ink-gold); }
.sc-list .sc-warn::before { background: var(--er-ink-red); }
.sc-list time { color: var(--er-ink-muted); font-size: 14px; }
.sc-actor { color: var(--er-ink-muted); }
.sc-toggle:focus-visible, .sc-more:focus-visible, .sc-retry:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
@media (max-width: 560px) {
  .sc-list li { grid-template-columns: 1fr; gap: 0; }
}
</style>
