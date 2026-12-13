<template>
  <div class="im">
    <button
      type="button"
      class="pf-btn pf-btn--sm im-btn"
      :class="{ 'im--parchment': parchment }"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="panelId"
      @click="toggle"
    >
      {{ label }} <span aria-hidden="true">▾</span>
    </button>
    <div v-if="open" :id="panelId" :class="['im-panel', { 'im--parchment': parchment }]" role="group" :aria-label="`Inviter ${member.pseudo} à une demande`" @keydown.esc.stop="close">
      <p class="im-title">Inviter {{ member.pseudo }} à</p>
      <p v-if="requests === null && !error" class="en-note" role="status">Lecture de tes demandes…</p>
      <ul v-else-if="requests?.length" class="im-list">
        <li v-for="r in requests" :key="r.id">
          <button type="button" class="im-item" :disabled="busy !== null || Boolean(invited[r.id])" @click="invite(r)">
            <span class="im-item-text">{{ r.title }} · {{ r.when.label }}</span>
            <span v-if="invited[r.id]" class="im-ok"><StateIcon icon="check" :size="12" /> Invité</span>
            <span v-else-if="busy === r.id" class="en-note">Invitation…</span>
          </button>
        </li>
      </ul>
      <p v-else-if="requests" class="en-note">Tu n'as aucune demande ouverte : crée-en une, {{ member.pseudo }} y sera invité.</p>
      <p v-if="error" class="pf-callout pf-callout--error im-error" role="alert">{{ error }}</p>
      <RouterLink :to="newLink" class="pf-link im-new">+ Nouvelle demande avec {{ member.pseudo }}</RouterLink>
    </div>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import { helpRequests, entraideError } from '@/services/entraideApi';
import { newRequestLink } from '@/utils/entraide';
import { loadMyOpenRequests } from './myOpenRequests';
import './entraide.css';

// « Inviter ▾ » (annuaire, fiche publique) : mes demandes ouvertes, ou une nouvelle demande
// préremplie avec ce membre. Le panneau s'ouvre en place, sous le bouton (pas de fenêtre).
// Le serveur vérifie que la demande est à moi, ouverte, et que le membre n'y est pas déjà.
const props = defineProps({
  member: { type: Object, required: true }, // { userId, pseudo }
  context: { type: Object, default: () => ({}) }, // { dungeonId, achievementId, jobId, jobLevel }
  label: { type: String, default: 'Inviter' },
  parchment: { type: Boolean, default: false }, // sur la fiche publique (fond parchemin)
});

const panelId = `im-${Math.random().toString(36).slice(2, 9)}`;
const open = ref(false);
const requests = ref(null);
const error = ref('');
const busy = ref(null);
const invited = ref({});

const newLink = computed(() => newRequestLink({ userId: props.member.userId, ...props.context }));

async function toggle() {
  open.value = !open.value;
  if (!open.value || requests.value) return;
  error.value = '';
  try {
    requests.value = await loadMyOpenRequests();
  } catch (e) {
    requests.value = [];
    error.value = entraideError(e, 'Tes demandes n’ont pas pu être lues.');
  }
}
function close() {
  open.value = false;
}

async function invite(request) {
  busy.value = request.id;
  error.value = '';
  try {
    await helpRequests.invite(request.id, props.member.userId);
    invited.value = { ...invited.value, [request.id]: true };
  } catch (e) {
    error.value = entraideError(e, 'L’invitation n’a pas pu être envoyée.');
  } finally {
    busy.value = null;
  }
}
</script>

<style scoped>
.im { display: contents; }
.im-btn { white-space: nowrap; }
.im-panel {
  grid-column: 1 / -1;
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 4px;
  padding: 12px 0 4px var(--im-indent, 62px);
}
.im-title { margin: 0; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .22em; text-transform: uppercase; color: var(--er-gold-light); }
.im-list { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.im-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  width: 100%;
  min-height: 44px;
  padding: 8px 12px;
  font: inherit;
  font-size: 15px;
  color: var(--er-text);
  text-align: left;
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.im-item:hover:not(:disabled) { border-color: var(--er-gold); }
.im-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.im-item:disabled { cursor: default; }
.im-item-text { min-width: 0; overflow-wrap: anywhere; }
.im-ok { display: inline-flex; align-items: center; gap: 4px; flex: none; font-size: 14px; color: var(--success); }
.im-new { align-self: flex-start; min-height: 40px; display: inline-flex; align-items: center; }
.im-error { margin: 0; }

/* Sur le parchemin de la fiche : l'encre au lieu de l'or. */
.im-btn.im--parchment { color: var(--er-ink); background: transparent; border-color: var(--er-parchment-line); }
.im-btn.im--parchment:hover { background: color-mix(in srgb, var(--er-ink-gold) 15%, transparent); }
.im-panel.im--parchment .im-title { color: var(--er-ink-soft); }
.im-panel.im--parchment .im-item { color: var(--er-ink); background: color-mix(in srgb, var(--er-ink-gold) 8%, transparent); border-color: var(--er-parchment-line); }
.im-panel.im--parchment .im-item:hover:not(:disabled) { border-color: var(--er-ink-gold); }
.im-panel.im--parchment .im-ok { color: var(--er-ink); }
.im-panel.im--parchment :is(.en-note, .im-new) { color: var(--er-ink-soft); }

@media (max-width: 640px) {
  .im-panel { padding-left: 0; }
}
</style>
