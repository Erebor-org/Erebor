<template>
  <div class="cc">
    <label class="pf-sr-only" :for="searchId">{{ searchLabel }}</label>
    <input
      :id="searchId"
      v-model="query"
      class="pf-input"
      type="search"
      autocomplete="off"
      :placeholder="`${searchLabel}…`"
    />
    <p v-if="loading" class="pf-note">Chargement des personnages…</p>
    <p v-else-if="!characters.length" class="pf-note">Aucun personnage n'attend de compte pour l'instant.</p>
    <p v-else-if="!filtered.length" class="pf-note">Aucun personnage ne correspond à « {{ query }} ».</p>
    <ul v-else class="cc-list" role="list" :aria-label="label">
      <li v-for="c in filtered" :key="c.id">
        <button
          type="button"
          class="cc-item"
          :aria-pressed="c.id === modelValue ? 'true' : 'false'"
          @click="$emit('update:modelValue', c.id)"
        >
          <span class="pf-portrait pf-portrait--sm"><img :src="classIcon(c.class, c)" alt="" /></span>
          <span class="cc-text">
            <strong>{{ c.pseudo }}</strong>
            <span>{{ classLabel(c.class) }}</span>
          </span>
          <span v-if="c.id === modelValue" class="cc-check" aria-hidden="true">✓</span>
        </button>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { classIcon, classLabel } from '@/utils/classes';
import { normalize } from '@/utils/helpVocabulary';

// Choix du personnage principal à l'inscription (classique ou par Discord) : seuls les
// personnages actifs pas encore reliés à un compte sont proposés (GET /register/characters).
const props = defineProps({
  characters: { type: Array, default: () => [] },
  modelValue: { type: Number, default: null },
  loading: { type: Boolean, default: false },
  label: { type: String, default: 'Personnages du registre' },
  searchLabel: { type: String, default: 'Chercher mon personnage' },
});
defineEmits(['update:modelValue']);

const searchId = `cc-${Math.random().toString(36).slice(2, 8)}`;
const query = ref('');
const filtered = computed(() => {
  const q = normalize(query.value);
  const list = q ? props.characters.filter((c) => normalize(c.pseudo).includes(q)) : props.characters;
  return list.slice(0, 60);
});
</script>

<style scoped>
.cc { display: flex; flex-direction: column; gap: 10px; }
.cc-list { display: flex; flex-direction: column; gap: 6px; max-height: 260px; margin: 0; padding: 0 4px 0 0; overflow-y: auto; list-style: none; }
.cc-item {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 50px;
  padding: 6px 10px;
  font: inherit;
  color: var(--er-text);
  text-align: left;
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.cc-item:hover { border-color: var(--er-gold); }
.cc-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.cc-item[aria-pressed='true'] { background: color-mix(in srgb, var(--er-gold) 16%, transparent); border-color: var(--er-gold); }
.cc-text { display: flex; flex-direction: column; flex: 1; min-width: 0; }
.cc-text strong { font-size: 16px; }
.cc-text span { font-size: 14px; color: var(--er-text-soft); }
.cc-check { font-size: 18px; color: var(--er-gold-light); }
</style>
