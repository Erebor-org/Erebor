<template>
  <div v-if="tools.length" ref="root" class="rt" @keydown.esc="close(true)" @focusout="onFocusOut">
    <button
      ref="trigger"
      type="button"
      class="rt-trigger"
      aria-haspopup="true"
      :aria-expanded="open ? 'true' : 'false'"
      aria-controls="rt-menu"
      @click="open = !open"
    >
      Outils du registre <span aria-hidden="true">▾</span>
    </button>
    <ul v-if="open" id="rt-menu" class="rt-menu" aria-label="Outils du registre">
      <li v-for="t in tools" :key="t.to">
        <RouterLink :to="t.to" class="rt-item" @click="close()">
          <strong>{{ t.label }}</strong>
          <span>{{ t.hint }}</span>
        </RouterLink>
      </li>
    </ul>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { toolsFor } from '@/utils/registreTools';

// Menu « Outils du registre » (spec 04 § 2, spec 05) : les pages de gestion, filtrées par rôle
// (le routeur et le serveur gardent leurs propres contrôles). La liste est partagée avec la
// colonne des pages outils (`utils/registreTools.js`). Sans aucun outil permis (simple membre),
// le menu n'apparaît pas.
const auth = useAuthStore();
const tools = computed(() => toolsFor(auth.user?.roles || []));

const open = ref(false);
const root = ref(null);
const trigger = ref(null);
function close(refocus = false) {
  open.value = false;
  if (refocus) trigger.value?.focus();
}
function onFocusOut(e) {
  if (open.value && !root.value?.contains(e.relatedTarget)) open.value = false;
}
</script>

<style scoped>
.rt { position: relative; }
.rt-trigger {
  padding: 8px 14px;
  border: 1px solid var(--er-gold);
  background: transparent;
  color: var(--er-gold-light);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.rt-trigger:hover { background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.rt-menu {
  position: absolute;
  right: 0;
  top: calc(100% + 6px);
  z-index: 20;
  min-width: 280px;
  list-style: none;
  margin: 0;
  padding: 6px 0;
  border: 1px solid var(--er-line);
  background: var(--er-panel);
  box-shadow: var(--er-shadow-panel);
}
.rt-item {
  display: flex;
  flex-direction: column;
  gap: 1px;
  padding: 8px 16px;
  color: var(--er-text);
  text-decoration: none;
}
.rt-item strong { font-weight: 600; color: var(--er-gold-light); }
.rt-item span { font-size: 13px; color: var(--er-muted); }
.rt-item:hover { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.rt-trigger:focus-visible, .rt-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
</style>
