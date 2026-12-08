<template>
  <div ref="root" class="rt" @keydown.esc="close(true)" @focusout="onFocusOut">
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

// Menu « Outils du registre » (spec 04 § 2) : les pages de gestion existantes, filtrées par
// rôle (le routeur et le serveur gardent leurs propres contrôles). Le journal de guilde n'a
// pas encore de page : son entrée reste masquée jusqu'au lot 2.7.
const auth = useAuthStore();
const roles = computed(() => auth.user?.roles || []);
const has = (...list) => list.some((r) => roles.value.includes(r));

const tools = computed(() => [
  { to: '/blacklist', label: 'Liste noire', hint: 'Pseudos et comptes refusés', show: has('ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS') },
  { to: '/fantomes', label: 'Membres fantômes', hint: 'Manche du mois et signalements', show: has('ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS') },
  { to: '/archivage-log', label: 'Archivage depuis le log', hint: 'Archiver les départs du jeu', show: has('ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS') },
  { to: '/warnings-management', label: 'Avertissements', hint: 'Tous les avertissements', show: has('ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS') },
  { to: '/rangs-fonction', label: 'Rangs de fonction', hint: 'Table ronde, enrôleurs, troubadours', show: has('ROLE_OWNERS', 'ROLE_DAMS') },
  { to: '/membres/gestion', label: 'Ancienne page des membres', hint: 'Gardée jusqu’à validation du registre', show: true },
].filter((t) => t.show));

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
