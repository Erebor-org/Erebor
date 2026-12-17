<template>
  <div class="tip">
    <label :for="`tip-${slug}`" class="rp-label">Inviter un membre</label>
    <input
      :id="`tip-${slug}`"
      v-model="q"
      type="search"
      class="tip-input"
      placeholder="Pseudo…"
      autocomplete="off"
      :aria-describedby="`tip-help-${slug}`"
      @input="search"
    />
    <p :id="`tip-help-${slug}`" class="rp-note">Un membre actif avec son personnage principal, pas déjà dans une équipe.</p>
    <p v-if="loading" class="rp-note" aria-live="polite">Recherche…</p>
    <ul v-else-if="items.length" class="tip-list" aria-label="Membres à inviter">
      <li v-for="m in items" :key="m.userId" class="tip-row">
        <PersonName :person="m" />
        <span v-if="m.invited" class="tip-done">invité</span>
        <button v-else type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="$emit('invite', m)">Inviter<span class="tv-sr-only"> {{ m.pseudo }}</span></button>
      </li>
    </ul>
    <p v-else-if="q.trim().length >= 2 && searched" class="rp-note" aria-live="polite">Personne à inviter sous ce nom.</p>
  </div>
</template>

<script setup>
// Le capitaine cherche un membre à inviter (lot 12.1, R2) : le serveur ne propose que les membres
// actifs, avec un personnage principal, pas déjà dans une équipe (20 au plus).
import { ref } from 'vue';
import PersonName from '../PersonName.vue';
import { teams } from '@/services/eventsApi';

const props = defineProps({
  slug: { type: String, required: true },
  busy: { type: Boolean, default: false },
});
defineEmits(['invite']);

const q = ref('');
const items = ref([]);
const loading = ref(false);
const searched = ref(false);
let timer = null;
let ticket = 0;

function search() {
  clearTimeout(timer);
  const term = q.value.trim();
  if (term.length < 2) {
    items.value = [];
    searched.value = false;
    return;
  }
  timer = setTimeout(async () => {
    const mine = ++ticket;
    loading.value = true;
    try {
      const res = await teams.invitable(props.slug, term);
      if (mine === ticket) items.value = res.items ?? [];
    } catch {
      if (mine === ticket) items.value = [];
    } finally {
      if (mine === ticket) {
        loading.value = false;
        searched.value = true;
      }
    }
  }, 250);
}

/** Après une invitation, la ligne passe « invité » sans relancer la recherche. */
function markInvited(userId) {
  items.value = items.value.map((m) => (m.userId === userId ? { ...m, invited: true } : m));
}
defineExpose({ markInvited });
</script>

<style scoped>
.tip { display: flex; flex-direction: column; gap: 6px; }
.tip-input { min-height: 44px; padding: 6px 10px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; }
.tip-input:focus { outline: 2px solid var(--er-gold); outline-offset: -1px; }
.tip-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.tip-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 6px 0; border-bottom: 1px solid var(--er-line-soft); }
.tip-done { font-size: 12px; color: var(--er-el-air); }
.rp-label { font-size: 12px; font-weight: 400; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.rp-note { margin: 0; font-size: 13px; color: var(--er-muted); }
</style>
