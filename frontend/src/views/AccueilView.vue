<template>
  <HomeView v-if="auth.isMember" />
  <GuestHomeView v-else />
</template>

<script setup>
import { defineAsyncComponent } from 'vue';
import HomeView from './HomeView.vue';
import { useAuthStore } from '@/stores/authStore';

// Lot 16 : l'accueil des membres, ou l'accueil court d'un ami ou d'un voyageur. Si un enrôleur valide
// sa demande pendant qu'il se promène, la page change toute seule.
const GuestHomeView = defineAsyncComponent(() => import('./GuestHomeView.vue'));
const auth = useAuthStore();
</script>
