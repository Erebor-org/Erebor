import './assets/main.css'

import { createApp } from 'vue'
import { createPinia } from 'pinia'

import App from './App.vue'
import { useThemeStore } from './stores/themeStore'
import router from './router'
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


const app = createApp(App)

app.use(createPinia())
useThemeStore().initializeTheme()
app.use(router)

// Les visuels du jeu sont-ils servis ? (une requête, 1,5 s au plus ; sinon images de secours)
probeDofusAssets().finally(() => app.mount('#app'))
