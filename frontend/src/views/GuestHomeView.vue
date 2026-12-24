<template>
  <div class="gh">
    <header class="gh-hero">
      <span v-if="character" class="gh-portrait" :class="`gh-portrait--${statusOf(status).tone}`"><img :src="classIcon(character.class, character)" alt="" /></span>
      <div class="gh-id">
        <Kicker size="lg">Bienvenue à la Montagne</Kicker>
        <h1 class="gh-title er-carved">{{ character?.pseudo || auth.user?.username }}</h1>
        <StatusPlate :status="status" />
      </div>
    </header>

    <p v-if="character?.pseudoTaken" class="pf-callout pf-callout--error">
      Un membre de la guilde s'appelle aussi « {{ character.pseudo }} » en jeu. Sur Tylezia, un pseudo n'appartient qu'à un joueur&nbsp;:
      <RouterLink to="/profil" class="gh-link">change le tien dans Mon profil</RouterLink>.
    </p>

    <div class="gh-grid">
      <FramePanel v-if="pending" as="section" variant="pierre" still class="gh-card" aria-labelledby="gh-pending">
        <h2 id="gh-pending" class="gh-h2">Un enrôleur va te répondre</h2>
        <p class="gh-text">Ta demande pour <strong>{{ pending.pseudo }}</strong> est partie {{ ago(pending.createdAt) }}. Dès qu'elle est validée, tout le site s'ouvre, sans te reconnecter.</p>
      </FramePanel>
      <section v-else-if="character" class="gh-sheet" aria-label="Ta fiche">
        <CharacterPreview :character="character" :status="status" />
        <RouterLink to="/profil" class="pf-btn">Ouvrir mon profil</RouterLink>
      </section>

      <div class="gh-side">
        <FramePanel as="section" variant="pierre" still class="gh-card" aria-labelledby="gh-tools">
          <h2 id="gh-tools" class="gh-h2">Les outils ouverts à tous</h2>
          <RouterLink v-for="t in TOOLS" :key="t.to" :to="t.to" class="gh-tool">
            <span class="gh-tool-text"><strong>{{ t.label }}</strong><span>{{ t.desc }}</span></span>
            <span class="gh-arrow" aria-hidden="true">→</span>
          </RouterLink>
        </FramePanel>

        <FramePanel v-if="!pending && status === 'VOYAGEUR'" as="section" variant="pierre" still class="gh-card" aria-labelledby="gh-join">
          <h2 id="gh-join" class="gh-h2">Tu cherches une guilde ?</h2>
          <template v-if="character?.seeksGuild">
            <p class="gh-text">Les enrôleurs d'Erebor voient ta fiche. L'un d'eux peut t'écrire sur Discord.</p>
          </template>
          <template v-else>
            <p class="gh-text">Erebor joue sur Tylezia. Coche « Je cherche une guilde » dans ton profil : les enrôleurs verront ta fiche.</p>
            <ButtonRoyal to="/profil">Rejoindre Erebor</ButtonRoyal>
          </template>
        </FramePanel>
        <p v-if="!pending && !former" class="gh-already">
          Tu es déjà dans la guilde ? <RouterLink :to="{ name: 'NoMember', query: { rejoindre: 1 } }" class="gh-link">Retrouve ton personnage du registre</RouterLink>
        </p>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StatusPlate from '@/components/royaume/StatusPlate.vue';
import CharacterPreview from '@/components/entree/CharacterPreview.vue';
import '@/components/profil/profil.css';
import { useAuthStore } from '@/stores/authStore';
import { classIcon } from '@/utils/classes';
import { ago } from '@/utils/entraide';
import { statusOf } from '@/utils/memberStatus';

// L'accueil court d'un ami ou d'un voyageur (lot 16, maquette V5) : sa fiche et les deux outils ouverts.
// Rien d'ici n'appelle les données de la guilde. Le compte est relu chaque minute : une demande
// validée ouvre tout le site.
const TOOLS = [
  { to: '/roue/classes', label: 'Construis ton équipe', desc: 'Du solo au B8 : la roue tire chaque personnage' },
  { to: '/roue/nombres', label: 'Roue des nombres', desc: 'Un tirage au sort entre deux nombres' },
];
const CHECK_MS = 60_000;
const auth = useAuthStore();
const character = computed(() => auth.user?.character ?? null);
const status = computed(() => auth.user?.status?.key ?? 'VOYAGEUR');
const pending = computed(() => (auth.user?.request?.state === 'EN_ATTENTE' ? auth.user.request : null));
const former = computed(() => character.value?.circle === 'GUILDE');

let timer = null;
const check = () => { if (!document.hidden) auth.syncRoles({ force: true }); };
onMounted(() => {
  auth.syncRoles();
  timer = setInterval(check, CHECK_MS);
  document.addEventListener('visibilitychange', check);
});
onBeforeUnmount(() => {
  clearInterval(timer);
  document.removeEventListener('visibilitychange', check);
});
</script>

<style scoped>
.gh { display: flex; flex-direction: column; gap: 24px; width: 100%; max-width: 1120px; margin: 0 auto; padding: 40px 24px 64px; }
.gh-hero { display: flex; align-items: center; gap: 20px; }
.gh-portrait { flex: none; width: 96px; height: 96px; border-radius: 50%; border: 3px solid var(--er-medal-bronze); overflow: hidden; background: var(--er-panel); }
.gh-portrait--silver { border-color: var(--er-medal-silver); }
.gh-portrait img { width: 100%; height: 100%; object-fit: cover; }
.gh-id { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; min-width: 0; }
.gh-title { margin: 0; font-family: var(--er-font-display); font-size: clamp(30px, 5vw, 48px); font-weight: 700; line-height: 1.1; overflow-wrap: anywhere; }
.gh-grid { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 24px; align-items: start; }
.gh-sheet, .gh-side { display: flex; flex-direction: column; gap: 18px; min-width: 0; }
.gh-sheet .pf-btn { align-self: flex-start; }
.gh-card.gh-card { display: flex; flex-direction: column; align-items: stretch; gap: 14px; padding: 24px; }
.gh-h2 { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.gh-text { margin: 0; font-size: 17px; line-height: 1.5; color: var(--er-text-soft); }
.gh-text strong { color: var(--er-text); }
.gh-tool { display: flex; align-items: center; gap: 12px; min-height: 56px; padding: 10px 0; border-top: 1px solid var(--er-line); text-decoration: none; }
.gh-tool-text { display: flex; flex: 1; flex-direction: column; min-width: 0; line-height: 1.35; }
.gh-tool-text strong { font-size: 18px; color: var(--er-text); }
.gh-tool-text span { font-size: 15px; color: var(--er-text-soft); }
.gh-tool:hover strong, .gh-arrow { color: var(--er-gold-light); }
.gh-arrow { font-size: 20px; }
.gh-link { color: var(--er-gold-light); text-decoration: underline; text-underline-offset: 3px; }
.gh-tool:focus-visible, .gh-link:focus-visible { outline: 2px solid var(--ring); outline-offset: 3px; }
.gh-already { margin: 0; font-size: 16px; color: var(--er-text-soft); }
@media (max-width: 860px) { .gh-grid { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) {
  .gh { padding: 24px 14px 48px; }
  .gh-portrait { width: 72px; height: 72px; }
  .gh-hero { gap: 14px; }
  .gh-card.gh-card { padding: 20px 16px; }
}
</style>
