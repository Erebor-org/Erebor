<script setup>
import { RouterView } from 'vue-router'
import NavigationBar from './components/NavigationBar.vue'
import AppFooter from './components/royaume/AppFooter.vue'
import { useAuthStore } from './stores/authStore'
import { onMounted, onBeforeUnmount } from 'vue'
import { startDisconnectPolling, stopDisconnectPolling } from './config/axios'

const authStore = useAuthStore()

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
    <!-- Conteneur défilant de la page : PrintMembers le retrouve par cette classe de hauteur. -->
    <div class="h-[calc(100vh-128px)] overflow-auto app-scroll">
      <RouterView class="app-page" />
      <AppFooter />
    </div>
  </div>
</template>

<style scoped>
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
