<template>
  <div class="pj">
    <header class="pj-hero">
      <div class="pj-hero-text">
        <Kicker size="lg">{{ memberMode ? 'Profil d’un membre · parcours guidé' : 'Mon profil · parcours guidé' }}</Kicker>
        <h1 v-if="memberMode" class="pj-title er-carved">Le profil d'entraide de {{ profile?.pseudo || '…' }}</h1>
        <h1 v-else class="pj-title er-carved">Complète ton profil d'entraide</h1>
        <p v-if="memberMode" class="pj-intro">
          Les mêmes étapes que lui, enregistrées à son nom. Les textes s'adressent au membre.
        </p>
        <p v-else class="pj-intro">
          Environ trois minutes. Chaque étape est enregistrée dès que tu passes à la suivante : tu peux t'arrêter et reprendre plus tard.
        </p>
      </div>
      <div v-if="profile" class="pj-progress">
        <ProgressRing :percent="profile.onboarding.percent" />
        <div class="pj-progress-text">
          <span>{{ doneCount }} étape{{ doneCount > 1 ? 's' : '' }} sur {{ steps.length }} complétée{{ doneCount > 1 ? 's' : '' }}</span>
          <span v-if="missing.length" class="pj-progress-left">Encore {{ missing.length }} étape{{ missing.length > 1 ? 's' : '' }} obligatoire{{ missing.length > 1 ? 's' : '' }}</span>
          <span v-else class="pj-progress-left">Les étapes obligatoires sont faites.</span>
          <button type="button" class="pf-link" @click="later">{{ memberMode ? 'Revenir à son profil' : 'Plus tard : revenir à l\'accueil' }}</button>
        </div>
      </div>
    </header>

    <MemberEditBanner v-if="memberMode" :pseudo="profile?.pseudo" :character-id="memberId" />

    <p v-if="loadError" class="pf-callout pf-callout--error pj-load" role="alert">{{ loadError }}</p>
    <p v-else-if="!profile" class="pf-note pj-load">{{ memberMode ? 'Chargement de son profil…' : 'Chargement de ton profil…' }}</p>

    <div v-else class="pj-layout">
      <FramePanel as="nav" variant="pierre" still class="pj-nav" aria-label="Étapes du parcours">
        <ol>
          <li v-for="s in screens" :key="s.slug">
            <button
              type="button"
              class="pj-step"
              :class="{ 'pj-step--done': s.done }"
              :aria-current="s.slug === screen.slug ? 'step' : undefined"
              @click="go(s.slug)"
            >
              <span class="pj-step-mark" aria-hidden="true">{{ s.mark }}</span>
              <span class="pj-step-text">
                {{ s.label }}
                <small v-if="s.key && s.slug !== 'termine'">{{ s.required ? 'obligatoire' : 'facultative' }}<template v-if="s.done"> · faite</template></small>
              </span>
            </button>
          </li>
        </ol>
        <p class="pf-note pj-nav-note">
          {{ requiredSteps.length > 1 ? `Les ${requiredSteps.length === 3 ? 'trois' : requiredSteps.length} étapes obligatoires terminent` : 'L\'étape obligatoire termine' }}
          le parcours. Le reste se complète quand tu veux, depuis ton profil.
        </p>
      </FramePanel>

      <FramePanel as="section" variant="pierre" still class="pj-panel" :aria-labelledby="titleId">
        <div class="pj-mobile-progress">
          <Kicker size="sm">{{ screenKicker }}</Kicker>
          <span>{{ profile.onboarding.percent }} %</span>
        </div>
        <Kicker size="sm" class="pj-kicker">{{ screenKicker }}</Kicker>
        <h2 :id="titleId" class="pj-h2">{{ screen.title }}</h2>
        <p v-if="screen.intro" class="pj-lead">{{ screen.intro }}</p>

        <div class="pj-body">
          <div v-if="screen.slug === 'bienvenue'" class="pj-welcome">
            <div class="pf-well">
              <span class="pf-label">À quoi ça sert</span>
              <p>Savoir qui peut crafter quoi, qui peut te faire passer un donjon, qui joue le soir. Bientôt, une recherche d'entraide s'appuiera dessus.</p>
            </div>
            <div class="pf-well">
              <span class="pf-label">Qui le voit</span>
              <p>Les membres de la guilde connectés au site, ton pseudo et ton avatar Discord compris. Ton identifiant Discord n'est visible que de la table ronde.</p>
            </div>
            <div class="pf-well">
              <span class="pf-label">Combien de temps</span>
              <p v-if="profile.characters.length">Trois étapes obligatoires : personnages, métiers, contact. Les donjons, envies et besoins d'aide peuvent attendre.</p>
              <p v-else>Une étape obligatoire : le contact. Les envies et les besoins d'aide peuvent attendre.</p>
            </div>
          </div>
          <StepCharacters v-else-if="screen.key === 'characters'" />
          <StepJobs v-else-if="screen.key === 'jobs'" v-model:no-jobs="noJobs" :jobs="jobs" @update:has-jobs="hasJobs = $event" />
          <StepContact v-else-if="screen.key === 'contact'" />
          <DungeonPicker v-else-if="screen.key === 'dungeons'" :scroll="!isMobile" />
          <InterestFields v-else-if="screen.key === 'interests'" />
          <HelpFields v-else-if="screen.key === 'help'" />
          <StepDone v-else-if="screen.slug === 'termine'" />
        </div>

        <p v-if="saver.error.value" class="pf-callout pf-callout--error pj-error" role="alert">{{ saver.error.value }}</p>

        <div class="pj-actions">
          <button v-if="index > 0" type="button" class="pf-btn pj-prev" @click="go(screens[index - 1].slug)">
            <span aria-hidden="true">←</span><span class="pj-prev-text">Précédent</span>
          </button>
          <span class="pj-actions-gap"></span>
          <span v-if="screen.key" class="pj-saving"><SaveStatus :status="saver.status.value" /></span>
          <button v-if="screen.key && !screen.required" type="button" class="pf-btn pj-skip" @click="skip">Passer cette étape</button>
          <ButtonRoyal v-if="screen.slug === 'bienvenue'" @click="go(screens[1].slug)">Commencer</ButtonRoyal>
          <ButtonRoyal v-else-if="screen.key" :disabled="busy || !canContinue" @click="next">
            <template v-if="busy">Enregistrement…</template>
            <template v-else><span class="pj-long">Enregistrer et </span>{{ isLastStep ? 'terminer' : 'continuer →' }}</template>
          </ButtonRoyal>
        </div>
        <p v-if="screen.key === 'jobs' && !canContinue" class="pf-note pj-block-note">
          Ajoute au moins un métier avec son niveau, ou coche « Je n'ai aucun métier pour l'instant ».
        </p>
      </FramePanel>
    </div>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ProgressRing from '@/components/profil/ProgressRing.vue';
import SaveStatus from '@/components/profil/SaveStatus.vue';
import DungeonPicker from '@/components/profil/DungeonPicker.vue';
import InterestFields from '@/components/profil/InterestFields.vue';
import HelpFields from '@/components/profil/HelpFields.vue';
import StepCharacters from '@/components/profil/steps/StepCharacters.vue';
import StepJobs from '@/components/profil/steps/StepJobs.vue';
import StepContact from '@/components/profil/steps/StepContact.vue';
import StepDone from '@/components/profil/steps/StepDone.vue';
import '@/components/profil/profil.css';
import { useSaver } from '@/composables/useSaver';
import { provideProfileEditor } from '@/composables/useProfileEditor';
import { me, referentials, errorMessage } from '@/services/profileApi';
import MemberEditBanner from '@/components/profil/MemberEditBanner.vue';
import { journeySteps, missingRequired, EMPTY_TAGS } from '@/utils/helpVocabulary';
import { useAuthStore } from '@/stores/authStore';

// Le parcours guidé (lot 08, maquette L3) : Bienvenue, les étapes du compte (6, ou 3 sans
// personnage relié), Terminé. Les saisies s'enregistrent au fil de l'eau ; « Enregistrer et
// continuer » envoie ce qui attend, valide l'étape côté serveur, puis passe à la suivante.
// L'étape affichée est dans l'adresse (?etape=metiers), pour y revenir depuis Mon profil.

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
// Étape 6 : ?membre={id}, la table ronde remplit le parcours d'un autre membre (le routeur règle
// l'API sur ce membre ; le serveur vérifie le droit).
const memberId = computed(() => {
  const id = Number(route.query.membre);
  return id > 0 && id !== authStore.user?.characterId ? id : null;
});
const memberMode = computed(() => memberId.value !== null);
const saver = useSaver();
const profile = ref(null);
provideProfileEditor(profile, saver);

const jobs = ref([]);
const noJobs = ref(false);
const hasJobs = ref(false);
const busy = ref(false);
const loadError = ref('');
const titleId = 'pj-title';

const INTROS = {
  characters: { title: 'Tes personnages', intro: 'Le niveau et les éléments de ton personnage principal et de tes mules. Le lien Dofusbook aide ceux qui veulent voir ton équipement.' },
  jobs: { title: 'Tes métiers', intro: 'Chaque personnage a ses propres métiers. Choisis le personnage, coche ses métiers, puis règle leur niveau.' },
  contact: { title: 'Comment te joindre, et quand', intro: 'Ton Discord pour être mentionné, et tes créneaux habituels pour trouver des partenaires.' },
  dungeons: { title: 'Les donjons', intro: 'Dis où tu peux emmener, accompagner ou te faire aider, et les succès que tu vises. Filtre par niveau ou par zone : inutile de tout parcourir.' },
  interests: { title: 'Tes envies, ton rôle', intro: 'Ce que tu aimes faire en jeu, et la place que tu prends dans un groupe.' },
  help: { title: 'L\'entraide', intro: 'Ce que tu peux apporter aux autres, et ce que tu cherches. C\'est ce qui fera vivre l\'annuaire d\'entraide.' },
};

const steps = computed(() => (profile.value ? journeySteps(profile.value.onboarding) : []));
const requiredSteps = computed(() => steps.value.filter((s) => s.required));
const missing = computed(() => (profile.value ? missingRequired(profile.value.onboarding) : []));
const doneCount = computed(() => steps.value.filter((s) => s.done).length);

const screens = computed(() => [
  { slug: 'bienvenue', label: 'Bienvenue', title: 'Ton profil d\'entraide', intro: 'Quelques infos sur ton jeu, pour que la guilde sache qui peut aider qui. Rien n\'est figé : tout se modifie ensuite depuis ton profil.', mark: '·' },
  ...steps.value.map((s, i) => ({ ...s, ...INTROS[s.key], mark: s.done ? '✓' : String(i + 1) })),
  {
    slug: 'termine',
    label: 'Terminé',
    title: missing.value.length ? 'Ton profil avance' : 'Ton profil est prêt',
    intro: missing.value.length
      ? 'Merci ! Ce que tu as rempli est enregistré et visible sur ta fiche.'
      : 'Merci ! Ta fiche publique est à jour. Tu peux compléter les étapes facultatives quand tu veux.',
    mark: '★',
  },
]);

const index = computed(() => Math.max(0, screens.value.findIndex((s) => s.slug === route.query.etape)));
const screen = computed(() => screens.value[index.value]);
const isLastStep = computed(() => screens.value[index.value + 1]?.slug === 'termine');
const screenKicker = computed(() => {
  const s = screen.value;
  if (s.slug === 'bienvenue') return 'Bienvenue';
  if (s.slug === 'termine') return 'C\'est fait';
  return `Étape ${steps.value.indexOf(steps.value.find((x) => x.key === s.key)) + 1} sur ${steps.value.length} · ${s.required ? 'obligatoire' : 'facultative'}`;
});
const canContinue = computed(() => screen.value.key !== 'jobs' || hasJobs.value || noJobs.value);

// Téléphone : liste des donjons sans cadre défilant (la page défile), barre d'action collée.
const isMobile = ref(false);
let mq = null;
const onMq = () => { isMobile.value = mq.matches; };

onMounted(async () => {
  mq = window.matchMedia('(max-width: 640px)');
  onMq();
  mq.addEventListener('change', onMq);
  try {
    // Les métiers arrivent à part : un référentiel lent ne retient pas le profil.
    referentials.jobs().then((list) => { jobs.value = list; }).catch(() => {});
    const data = await me.profile();
    data.tags = { ...EMPTY_TAGS(), ...data.tags };
    profile.value = data;
    noJobs.value = Boolean(data.noJobs);
    if (!screens.value.some((s) => s.slug === route.query.etape)) {
      router.replace({ query: { ...route.query, etape: firstScreen() } });
    }
  } catch (e) {
    loadError.value = errorMessage(e, 'Impossible de charger ton profil. Recharge la page.');
  }
});
onBeforeUnmount(() => mq?.removeEventListener('change', onMq));

// Première visite : Bienvenue. Sinon, la première étape pas encore faite, ou Terminé.
function firstScreen() {
  if (!steps.value.some((s) => s.done)) return 'bienvenue';
  return steps.value.find((s) => !s.done)?.slug ?? 'termine';
}

async function go(slug) {
  await saver.flush();
  saver.clearError();
  router.replace({ query: { ...route.query, etape: slug } });
  document.querySelector('.app-scroll')?.scrollTo({ top: 0 });
}

// En arrivant sur Terminé, on relit le profil : les compteurs reflètent ce qui est enregistré.
watch(() => screen.value?.slug, async (slug) => {
  if (slug !== 'termine' || !profile.value) return;
  try {
    const data = await me.profile();
    data.tags = { ...EMPTY_TAGS(), ...data.tags };
    profile.value = data;
  } catch { /* les compteurs restent ceux de la page */ }
});

async function next() {
  busy.value = true;
  try {
    if (!(await saver.flush())) return;
    const key = screen.value.key;
    const onboarding = await me.validateStep(key, key === 'jobs' ? { noJobs: noJobs.value && !hasJobs.value } : undefined);
    profile.value.onboarding = onboarding;
    if (!memberMode.value) authStore.patchUser({ onboarding });
    await go(screens.value[index.value + 1].slug);
  } catch (e) {
    saver.fail(errorMessage(e, 'Cette étape n\'a pas pu être validée.'));
  } finally {
    busy.value = false;
  }
}

const skip = () => go(screens.value[index.value + 1].slug);

async function later() {
  await saver.flush();
  router.push(memberMode.value ? { path: '/profil', query: { membre: memberId.value } } : '/accueil');
}
</script>

<style scoped>
.pj { max-width: 1340px; margin: 0 auto; padding: 32px 40px 48px; }
.pj-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 20px 40px; margin-bottom: 26px; }
.pj-hero-text { max-width: 760px; }
.pj-title { margin: 10px 0 12px; font-family: var(--er-font-display); font-size: clamp(34px, 4.2vw, 54px); font-weight: 600; line-height: 1.06; text-wrap: balance; }
.pj-intro { margin: 0; font-size: 18px; line-height: 1.55; color: var(--er-text-soft); }
.pj-progress { display: flex; align-items: center; gap: 18px; }
.pj-progress-text { display: flex; flex-direction: column; gap: 6px; font-size: 15px; color: var(--er-text-soft); }
.pj-progress-left { color: var(--er-gold-light); }
.pj-progress .pf-link { align-self: flex-start; font-size: 15px; }
.pj-load { margin-top: 20px; }

.pj-layout { display: grid; grid-template-columns: 290px minmax(0, 1fr); gap: 22px; align-items: start; }
.pj-nav { padding: 14px 10px; }
.pj-nav ol { margin: 0; padding: 0; list-style: none; }
.pj-step {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 50px;
  padding: 6px 10px;
  font: inherit;
  color: var(--er-text-soft);
  text-align: left;
  background: transparent;
  border: 0;
  border-left: 3px solid transparent;
  cursor: pointer;
}
.pj-step:hover { color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.pj-step:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.pj-step[aria-current='step'] { color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 18%, transparent); border-left-color: var(--er-gold); }
.pj-step-mark {
  flex: none;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  font-family: var(--er-font-display);
  font-size: 14px;
  color: var(--er-gold-light);
  border: 1px solid var(--er-line);
  border-radius: 50%;
}
.pj-step--done .pj-step-mark { color: var(--er-on-gold); background: var(--er-gold); border-color: var(--er-gold); }
.pj-step-text { display: flex; flex-direction: column; font-size: 16px; line-height: 1.25; }
.pj-step-text small { font-size: 12px; color: var(--er-faint); }
.pj-nav-note { margin: 10px 10px 4px; padding-top: 12px; border-top: 1px solid var(--er-line-soft); }

.pj-panel { padding: 28px 30px; }
.pj-mobile-progress { display: none; }
.pj-h2 { margin: 8px 0 10px; font-family: var(--er-font-display); font-size: 30px; font-weight: 600; color: var(--er-gold-pale); }
.pj-lead { margin: 0 0 22px; max-width: 760px; font-size: 17px; line-height: 1.5; color: var(--er-text-soft); }
.pj-welcome { display: grid; grid-template-columns: repeat(3, 1fr); gap: 14px; }
.pj-welcome p { margin: 0; font-size: 16px; line-height: 1.5; color: var(--er-text-soft); }
.pj-error { margin-top: 18px; }

.pj-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 26px; padding-top: 18px; border-top: 1px solid var(--er-line-soft); }
.pj-actions-gap { flex: 1; }
.pj-prev { min-height: 46px; gap: 8px; }
.pj-skip { min-height: 46px; }
.pj-saving { min-width: 8em; text-align: right; }
.pj-block-note { margin-top: 10px; text-align: right; }

@media (max-width: 1100px) {
  .pj { padding: 24px 20px 40px; }
  .pj-layout { grid-template-columns: 230px minmax(0, 1fr); }
  .pj-welcome { grid-template-columns: 1fr; }
}
@media (max-width: 900px) {
  .pj-layout { grid-template-columns: minmax(0, 1fr); }
  .pj-nav { display: none; }
  .pj-hero { margin-bottom: 16px; }
  .pj-progress { display: none; }
  .pj-kicker { display: none; }
  .pj-mobile-progress { display: flex; justify-content: space-between; align-items: baseline; color: var(--er-gold-light); font-size: 14px; }
  .pj-panel { padding: 20px 16px 0; }
  /* Barre d'action collée en bas (maquette L6) */
  .pj-actions {
    position: sticky;
    bottom: 0;
    z-index: 2;
    margin: 22px -16px 0;
    padding: 12px 16px;
    background: var(--er-panel);
    border-top: 1px solid var(--er-line);
    box-shadow: 0 -10px 24px rgba(0, 0, 0, .35);
  }
  .pj-saving, .pj-actions-gap { display: none; }
  .pj-actions { flex-wrap: nowrap; }
  .pj-actions :deep(.btn-royal) { flex: 1; min-width: 0; padding-inline: 12px; font-size: 15px; }
}
@media (max-width: 640px) {
  .pj { padding: 16px 12px 32px; }
  .pj-title { font-size: 30px; }
  .pj-intro { font-size: 16px; }
  .pj-h2 { font-size: 24px; }
  .pj-prev-text { display: none; }
  .pj-skip { padding: 0 10px; }
  /* « Continuer → » : le libellé court suffit à côté de « Passer cette étape ». */
  .pj-long { display: none; }
  .pj-actions :deep(.btn-royal) { text-transform: capitalize; }
}
</style>
