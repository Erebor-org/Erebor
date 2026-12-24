<script setup>
import { RouterView } from 'vue-router'
import NavigationBar from './components/NavigationBar.vue'
import AppFooter from './components/royaume/AppFooter.vue'
import SealedNotice from './components/taverne/SealedNotice.vue'
import MemberSheetHost from './components/registre/MemberSheetHost.vue'
import ConfirmHost from './components/royaume/ConfirmHost.vue'
import { useAuthStore } from './stores/authStore'
import { computed, onMounted, onBeforeUnmount, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { onNotMember, onSealed, startDisconnectPolling, stopDisconnectPolling } from './config/axios'
import { setSealed } from './utils/taverneSeal'

const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()

// Verrou d'Erebordle (lot 10) : un 423 « sealed » du serveur grise Membres et, sur les pages qui
// montrent des membres (meta.sealed du routeur), l'avis remplace la page le temps de la partie.
onSealed(setSealed)
const sealedHere = computed(() => Boolean(authStore.user?.sealed && route.meta.sealed))

// Correctif des accès : sans membre actif, une seule page. Dès que le serveur le dit (un refus, ou la
// lecture du compte), on y va, même si une autre page était ouverte ou en train de s'ouvrir.
onNotMember(() => {
  authStore.patchUser({ member: false })
  // Lot 16 : un Meneur a peut-être refermé le site aux amis ou aux voyageurs.
  authStore.syncRoles({ force: true })
})
watch(() => Boolean(authStore.token && !authStore.isMember && route.meta.requiresAuth && !(authStore.isGuest && route.meta.guests)), (closed) => {
  if (closed) router.replace({ name: 'NoMember' })
})

onMounted(async () => {
  // Disable profile fetch on mount - it's causing logout issues
  // The user is already authenticated with the token from localStorage
  
  // Refresh roles from the backend so the navigation only shows what the user can access
  authStore.syncRoles()

  // Start polling to check for forced disconnects
  startDisconnectPolling()
})

onBeforeUnmount(() => {
  // Stop polling when component is destroyed
  stopDisconnectPolling()
})
</script>

<template>
  <div class="h-screen">
    <header class="w-full">
        <NavigationBar />
    </header>
    <!-- Conteneur défilant de la page : le registre (/membres) le retrouve par cette classe. -->
    <div class="h-[calc(100vh-128px)] overflow-auto app-scroll">
      <div class="app-realm">
        <SealedNotice v-if="sealedHere" page class="app-page">
          <template v-if="route.name === 'Wheel'" #actions>
            <RouterLink :to="{ name: 'WheelClasses' }">Construire une équipe</RouterLink>
          </template>
        </SealedNotice>
        <RouterView v-else class="app-page" />
        <AppFooter />
        <!-- Montagnes en illustration au bas de la page (thème Royaume, index.css) -->
        <div class="er-peaks-bottom" aria-hidden="true"></div>
      </div>
    </div>
    <!-- La fiche de membre, une seule pour tout le site : un clic sur un portrait l'ouvre (spec 10.1, § 10). -->
    <MemberSheetHost v-if="authStore.user && authStore.isMember" />
    <!-- Les confirmations du site (useConfirm), à la place de window.confirm. -->
    <ConfirmHost />
  </div>
</template>

<style scoped>
/* Le contenu passe au-dessus de l'illustration des montagnes */
.app-realm {
  position: relative;
  min-height: 100%;
  display: flex;
  flex-direction: column;
}
.app-realm > :not(.er-peaks-bottom) {
  position: relative;
  z-index: 1;
}
.app-realm > .app-page {
  flex: 1 0 auto;
}
/*header {
  line-height: 1.5;
  max-height: 100vh;
}

.logo {
  display: block;
  margin: 0 auto 2rem;
}

nav {
  width: 100%;
  font-size: 12px;
  text-align: center;
  margin-top: 2rem;
}

nav a.router-link-exact-active {
  color: var(--color-text);
}

nav a.router-link-exact-active:hover {
  background-color: transparent;
}

nav a {
  display: inline-block;
  padding: 0 1rem;
  border-left: 1px solid var(--color-border);
}

nav a:first-of-type {
  border: 0;
}

@media (min-width: 1024px) {
  header {
    display: flex;
    place-items: center;
    padding-right: calc(var(--section-gap) / 2);
  }

  .logo {
    margin: 0 2rem 0 0;
  }

  header .wrapper {
    display: flex;
    place-items: flex-start;
    flex-wrap: wrap;
  }

  nav {
    text-align: left;
    margin-left: -1rem;
    font-size: 1rem;

    padding: 1rem 0;
    margin-top: 1rem;
  }
}*/
</style>
