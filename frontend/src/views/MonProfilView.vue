<template>
  <ProfileView v-if="auth.isMember" />
  <GuestProfileView v-else />
</template>

<script setup>
import { defineAsyncComponent } from 'vue';
import { useAuthStore } from '@/stores/authStore';

// Lot 16 : « Mon profil » d'un membre, ou celui d'un ami ou d'un voyageur (son personnage, son compte).
const ProfileView = defineAsyncComponent(() => import('./ProfileView.vue'));
const GuestProfileView = defineAsyncComponent(() => import('./GuestProfileView.vue'));
const auth = useAuthStore();
</script>
