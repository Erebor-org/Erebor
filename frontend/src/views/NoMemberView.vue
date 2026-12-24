<template>
  <div class="nm">
    <FramePanel as="section" variant="pierre" still class="nm-card" aria-labelledby="nm-title">
      <h1 id="nm-title" class="nm-title">Ton compte n'est relié à aucun membre actif d'Erebor</h1>
      <p class="nm-text">
        Si tu viens de revenir en guilde, demande à un enrôleur de réactiver ta fiche. Tout s'ouvrira de nouveau, sans autre démarche.
      </p>
      <ButtonRoyal variant="secondary" @click="authStore.logout()">Se déconnecter</ButtonRoyal>
    </FramePanel>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { useAuthStore } from '@/stores/authStore';

// Le correctif des accès (maquette V8) : la seule page d'un compte connecté sans membre actif
// (sans personnage, ou personnage archivé). Le serveur refuse tout le reste (403 `not_member`).
// Le compte est relu à l'ouverture, au retour sur l'onglet et chaque minute : une fiche réactivée
// rouvre le site sans se reconnecter.
const CHECK_MS = 60_000;
const authStore = useAuthStore();
const router = useRouter();
let timer = null;

async function check() {
  if (document.hidden) return;
  await authStore.syncRoles({ force: true });
  if (authStore.token && authStore.isMember) router.replace('/accueil');
}

onMounted(() => {
  check();
  timer = setInterval(check, CHECK_MS);
  document.addEventListener('visibilitychange', check);
});
onBeforeUnmount(() => {
  clearInterval(timer);
  document.removeEventListener('visibilitychange', check);
});
</script>

<style scoped>
.nm { display: flex; align-items: flex-start; justify-content: center; padding: 48px 20px 64px; }
.nm-card { display: flex; flex-direction: column; align-items: flex-start; gap: 16px; width: 100%; max-width: 640px; padding: 34px 38px; }
.nm-title { margin: 0; font-family: var(--er-font-display); font-size: clamp(24px, 3.4vw, 32px); font-weight: 600; line-height: 1.25; color: var(--er-gold-pale); text-wrap: balance; }
.nm-text { margin: 0; font-size: 17px; line-height: 1.55; color: var(--er-text-soft); }
@media (max-width: 640px) {
  .nm { padding: 24px 12px 48px; }
  .nm-card { padding: 24px 18px; }
}
</style>
