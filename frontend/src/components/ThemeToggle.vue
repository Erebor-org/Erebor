<template>
  <!-- Bouton unique : passe au thème suivant (Royaume → Sombre → Clair). -->
  <button
    type="button"
    class="theme-toggle"
    :aria-label="`Thème : ${current.label}. Passer au thème ${next.label}`"
    :title="`Thème ${current.label} (cliquer pour ${next.label})`"
    @click="themeStore.toggleTheme"
  >
    <!-- Royaume : montagne et couronne -->
    <svg v-if="current.id === 'royaume'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
      <path d="M2.5 20 L9 9.5 L12 13.5 L15 9 L21.5 20 Z" />
      <path d="M8.5 6 L9.6 3.8 L11 5.4 L12 3 L13 5.4 L14.4 3.8 L15.5 6 Z" />
    </svg>
    <!-- Sombre : lune -->
    <svg v-else-if="current.id === 'dark'" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
      <path d="M17.293 13.293A8 8 0 016.707 2.707a8.001 8.001 0 1010.586 10.586z" />
    </svg>
    <!-- Clair : soleil -->
    <svg v-else viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
      <path
        fill-rule="evenodd"
        clip-rule="evenodd"
        d="M10 2a1 1 0 011 1v1a1 1 0 11-2 0V3a1 1 0 011-1zm4 8a4 4 0 11-8 0 4 4 0 018 0zm-.464 4.95l.707.707a1 1 0 001.414-1.414l-.707-.707a1 1 0 00-1.414 1.414zm2.12-10.607a1 1 0 010 1.414l-.706.707a1 1 0 11-1.414-1.414l.707-.707a1 1 0 011.414 0zM17 11a1 1 0 100-2h-1a1 1 0 100 2h1zm-7 4a1 1 0 011 1v1a1 1 0 11-2 0v-1a1 1 0 011-1zM5.05 6.464A1 1 0 106.465 5.05l-.708-.707a1 1 0 00-1.414 1.414l.707.707zm1.414 8.486l-.707.707a1 1 0 01-1.414-1.414l.707-.707a1 1 0 011.414 1.414zM4 11a1 1 0 100-2H3a1 1 0 000 2h1z"
      />
    </svg>
  </button>
</template>

<script setup>
import { computed } from 'vue'
import { useThemeStore } from '@/stores/themeStore'

const themeStore = useThemeStore()
const index = computed(() => Math.max(0, themeStore.themes.findIndex(t => t.id === themeStore.currentTheme)))
const current = computed(() => themeStore.themes[index.value])
const next = computed(() => themeStore.themes[(index.value + 1) % themeStore.themes.length])
</script>

<style scoped>
.theme-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.75rem;
  height: 2.75rem;
  color: var(--er-gold-light);
  background: transparent;
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.theme-toggle:hover {
  border-color: var(--er-gold);
  color: var(--er-gold-pale);
}
.theme-toggle:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.theme-toggle svg {
  width: 1.25rem;
  height: 1.25rem;
}
</style>
