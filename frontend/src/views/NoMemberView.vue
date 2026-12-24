<template>
  <div class="nm">
    <!-- Une demande attend un enrôleur -->
    <EntryPending v-if="request?.state === 'EN_ATTENTE'" :request="request" :open="authStore.isGuest">
      <ButtonRoyal v-if="authStore.isGuest" to="/accueil">Voir le site</ButtonRoyal>
      <ButtonRoyal variant="secondary" @click="authStore.logout()">Se déconnecter</ButtonRoyal>
    </EntryPending>

    <!-- Pas encore de fiche, ou un voyageur qui rejoint la guilde -->
    <EntryFlow v-else-if="!hasCharacter || joining" :key="joining ? 'join' : 'enter'" :start="joining ? 'MEMBRE' : 'choice'" :friend="status === 'AMI'" @leave="leaveJoining">
      <template #notice><p v-if="refused" class="pf-callout">{{ refused }}</p></template>
      <template #more><p class="nm-out"><button type="button" class="pf-link" @click="authStore.logout()">Se déconnecter</button></p></template>
    </EntryFlow>

    <!-- Un personnage d'ami ou de voyageur, en attendant l'ouverture du site -->
    <FramePanel v-else-if="outsider" as="section" variant="pierre" still class="nm-card" aria-labelledby="nm-title">
      <h1 id="nm-title" class="nm-title">Ton personnage est prêt</h1>
      <p class="nm-text">Le site n'est pas encore ouvert aux joueurs hors de la guilde. Dès qu'il le sera, tu entreras avec ce personnage, sans rien refaire.</p>
      <CharacterPreview class="nm-sheet" :character="user.character" :status="status" />
      <p v-if="refused" class="pf-callout">{{ refused }}</p>
      <div class="en-actions">
        <button type="button" class="pf-btn" @click="joining = true">Je suis dans la guilde</button>
        <ButtonRoyal variant="secondary" @click="authStore.logout()">Se déconnecter</ButtonRoyal>
      </div>
    </FramePanel>

    <!-- Une fiche archivée du registre -->
    <FramePanel v-else as="section" variant="pierre" still class="nm-card" aria-labelledby="nm-title">
      <h1 id="nm-title" class="nm-title">Ton compte n'est relié à aucun membre actif d'Erebor</h1>
      <p class="nm-text">
        Si tu viens de revenir en guilde, demande à un enrôleur de réactiver ta fiche. Tout s'ouvrira de nouveau, sans autre démarche.
      </p>
      <ButtonRoyal variant="secondary" @click="authStore.logout()">Se déconnecter</ButtonRoyal>
    </FramePanel>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EntryFlow from '@/components/entree/EntryFlow.vue';
import EntryPending from '@/components/entree/EntryPending.vue';
import CharacterPreview from '@/components/entree/CharacterPreview.vue';
import '@/components/profil/profil.css';
import '@/components/entree/entree.css';
import { useAuthStore } from '@/stores/authStore';

// Le correctif des accès (maquette V8) : la seule page d'un compte connecté sans membre actif
// (sans personnage, ou personnage archivé). Le serveur refuse tout le reste (403 `not_member`).
// Lot 16 : c'est aussi là qu'on entre quand on a un compte sans fiche, qu'on attend la réponse d'un
// enrôleur, et qu'un ami ou un voyageur patiente tant que le site ne leur est pas ouvert.
// Le compte est relu à l'ouverture, au retour sur l'onglet et chaque minute : une fiche réactivée
// rouvre le site sans se reconnecter.
const CHECK_MS = 60_000;
const authStore = useAuthStore();
const router = useRouter();
const route = useRoute();
let timer = null;

const user = computed(() => authStore.user ?? {});
const status = computed(() => user.value.status?.key ?? 'VOYAGEUR');
const request = computed(() => user.value.request);
const hasCharacter = computed(() => Boolean(user.value.characterId));
const outsider = computed(() => user.value.character?.circle === 'EXTERIEUR');
// ?rejoindre=1 : depuis l'accueil d'un voyageur à qui le site est ouvert.
const joining = ref(Boolean(route.query.rejoindre));
function leaveJoining() {
  joining.value = false;
  if (authStore.isGuest) router.replace('/accueil');
}
const refused = computed(() => (request.value?.state === 'REFUSEE'
  ? `Un enrôleur n'a pas reconnu « ${request.value.pseudo} » comme ton personnage. Si c'est une erreur, écris à la table ronde.` : ''));

async function check() {
  if (document.hidden) return;
  await authStore.syncRoles({ force: true });
  // Membre, ou le site vient de s'ouvrir à lui (sa page d'attente garde « Voir le site »).
  const opened = authStore.isGuest && hasCharacter.value && !joining.value && request.value?.state !== 'EN_ATTENTE';
  if (authStore.token && (authStore.isMember || opened)) router.replace('/accueil');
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
.nm-sheet { width: 100%; max-width: 420px; }
.nm-out { margin: 0; }
.nm-text { margin: 0; font-size: 17px; line-height: 1.55; color: var(--er-text-soft); }
@media (max-width: 640px) {
  .nm { padding: 24px 12px 48px; }
  .nm-card { padding: 24px 18px; }
}
</style>
