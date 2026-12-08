import { defineStore } from 'pinia'
import { ref, computed } from 'vue'

// Trois palettes, définies entièrement en CSS (index.css, [data-theme="…"]).
// « royaume » est le thème par défaut de qui n'a pas enregistré de choix.
// La personnalisation des couleurs (/theme-customizer) a été retirée : l'ancienne
// clé localStorage est nettoyée au démarrage.
export const THEMES = [
  { id: 'royaume', label: 'Royaume', dark: true },
  { id: 'dark', label: 'Sombre', dark: true },
  { id: 'light', label: 'Clair', dark: false },
]
export const DEFAULT_THEME = 'royaume'
// Clé « theme-v2 » (8 décembre 2026) : tout le monde repasse une fois au thème Royaume.
// L'ancienne clé « theme » est ignorée puis effacée ; un nouveau choix est retenu comme avant.
// Si la clé change encore, mettre à jour le script de index.html.
export const STORAGE_KEY = 'theme-v2'
const LEGACY_THEME_KEY = 'theme'
const LEGACY_CUSTOM_COLORS_KEY = 'erebor-custom-colors'

const isKnown = (id) => THEMES.some(t => t.id === id)

const readSaved = () => {
  try {
    const saved = localStorage.getItem(STORAGE_KEY)
    return isKnown(saved) ? saved : null
  } catch {
    return null
  }
}

export const useThemeStore = defineStore('theme', () => {
  const currentTheme = ref(readSaved() || DEFAULT_THEME)
  const isDark = computed(() => THEMES.find(t => t.id === currentTheme.value)?.dark ?? true)

  // Pose data-theme (palette) et data-mode (clair / sombre) sur <html>.
  // Les styles qui distinguent seulement clair et sombre ciblent [data-mode="dark"].
  const applyTheme = () => {
    const root = document.documentElement
    root.setAttribute('data-theme', currentTheme.value)
    root.setAttribute('data-mode', isDark.value ? 'dark' : 'light')
  }

  const initializeTheme = () => {
    try {
      localStorage.removeItem(LEGACY_CUSTOM_COLORS_KEY)
      localStorage.removeItem(LEGACY_THEME_KEY)
    } catch { /* stockage indisponible : rien à nettoyer */ }
    // Anciennes versions : les couleurs personnalisées étaient posées en style inline.
    const style = document.documentElement.style
    for (const prop of Array.from(style)) {
      if (prop.startsWith('--')) style.removeProperty(prop)
    }
    currentTheme.value = readSaved() || DEFAULT_THEME
    applyTheme()
  }

  const setTheme = (theme) => {
    if (!isKnown(theme)) return
    currentTheme.value = theme
    try {
      localStorage.setItem(STORAGE_KEY, theme)
    } catch { /* stockage indisponible : le choix vaut pour la session */ }
    applyTheme()
  }

  // Passe au thème suivant (royaume → sombre → clair → royaume).
  const toggleTheme = () => {
    const i = THEMES.findIndex(t => t.id === currentTheme.value)
    setTheme(THEMES[(i + 1) % THEMES.length].id)
  }

  // Oublie le choix enregistré : retour au thème par défaut.
  const resetToDefaultTheme = () => {
    try {
      localStorage.removeItem(STORAGE_KEY)
    } catch { /* rien */ }
    currentTheme.value = DEFAULT_THEME
    applyTheme()
  }

  return {
    themes: THEMES,
    currentTheme,
    isDark,
    initializeTheme,
    setTheme,
    toggleTheme,
    resetToDefaultTheme,
  }
})
