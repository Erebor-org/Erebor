import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import { useThemeStore } from './stores/themeStore'
import router, { reloadOnce } from './router'
// Polices du thème Royaume, auto-hébergées (sous-ensemble latin, qui couvre le français)
import '@fontsource/cinzel/latin-500.css'
import '@fontsource/cinzel/latin-600.css'
import '@fontsource/cinzel/latin-700.css'
import '@fontsource/alegreya-sans/latin-400.css'
import '@fontsource/alegreya-sans/latin-400-italic.css'
import '@fontsource/alegreya-sans/latin-500.css'
import '@fontsource/alegreya-sans/latin-700.css'
import './index.css'
import './config/axios' // ✅ Import axios configuration to add JWT token to requests
import { probeDofusAssets } from './utils/dofusAssets'


// Un morceau de page préchargé introuvable (nouvelle version déployée) : rechargement, une fois.
window.addEventListener('vite:preloadError', (event) => {
  if (reloadOnce(window.location.pathname + window.location.search)) event.preventDefault()
})

const app = createApp(App)

app.use(createPinia())
useThemeStore().initializeTheme()
app.use(router)

// Les visuels du jeu sont-ils servis ? Vérifié en même temps que le montage (la page ne
// l'attend plus) ; une réponse « absent » bascule les images sur leur secours.
app.mount('#app')
probeDofusAssets()
