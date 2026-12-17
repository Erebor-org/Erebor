<template>
  <div class="en-page evd-page">
    <RouterLink to="/evenements" class="tv-link evd-back">← Tous les événements</RouterLink>

    <p v-if="loading && !event" class="tv-state">Chargement de l’événement…</p>
    <div v-else-if="error && !event" class="evd-missing">
      <p class="tv-error" role="alert">{{ error }}</p>
      <ButtonRoyal to="/evenements" variant="secondary">Voir les événements</ButtonRoyal>
    </div>

    <template v-else-if="event">
      <EventBanner :event="event" :now="now" />

      <p v-if="cancelled" class="evd-cancelled" role="status">
        <strong>Événement annulé.</strong> {{ event.cancelReason || 'L’animateur a annulé cet événement.' }}
      </p>

      <div class="evd-layout" :class="{ 'is-racing': myCourse && !courseDone }">
        <div class="evd-main">
          <!-- La course d'orientation (lot 12.2) : « Ma course » d'abord, même sur téléphone. -->
          <MyCourse v-if="myCourse && !courseDone" :mine="myCourse" :course="courseActions" :names="courseView.names" :names-ordered="courseView.namesOrdered" :now-ms="courseNow" />

          <ResultsPanel v-if="event.results?.length" :event="event" :laurels="laurels" />

          <template v-if="courseView && !cancelled">
            <CourseBefore v-if="courseView.state === 'PREP' && event.moment !== 'DONE'" :event="event" :view="courseView" :now="now" />
            <CourseLiveRanking v-else-if="!myCourse && courseView.live && courseView.state !== 'PREP' && !courseDone" :view="courseView" />
            <CourseRevealed v-if="courseView.route?.length" :route="courseView.route" />
          </template>

          <LotoDraw v-if="showDraw" :event="event" :laurels="laurels" @won="load" />

          <template v-if="event.type === 'SKIN' && !cancelled && event.moment !== 'POLL'">
            <SkinTimeline :event="event" :now="now" />
            <SkinGallery ref="galleryRef" :event="event" :laurels="laurels" />
          </template>

          <EventPanel :id="`about-${event.id}`" title="Le principe" collapsible>
            <SimpleMarkdown v-if="event.description" :text="event.description" />
            <p v-else class="evd-soft">L’animateur n’a pas encore écrit le déroulé : il arrive bientôt.</p>
            <p v-if="event.type === 'LOTO' && isTeam(event)" class="evd-rule">
              Seuls les <strong>présents</strong>, pointés par l’animateur après le donjon, peuvent gagner. Si le numéro est
              la prospection d’un membre, <strong>toute son équipe gagne</strong> ; deux équipes touchées se partagent la cagnotte.
            </p>
            <p v-else-if="event.type === 'LOTO'" class="evd-rule">
              Seuls les <strong>présents</strong>, pointés par l’animateur après le donjon, peuvent gagner. Deux membres à la
              même prospection gagnent ensemble et se partagent la cagnotte.
            </p>
          </EventPanel>

          <TeamsPanel v-if="showTeams" :event="event" :laurels="laurels" />
          <ParticipantsPanel v-else-if="showParticipants" :event="event" :laurels="laurels" />
        </div>

        <aside class="evd-aside" aria-label="Participer">
          <div id="evd-act" class="evd-act">
            <PollPanel v-if="event.poll && event.moment === 'POLL'" :event="event" :now="now" @update:event="replace" />
            <TeamRegistrationPanel v-else-if="showTeamRegistration && !racing" :event="event" :now="now" :laurels="laurels" @update:event="replace" />
            <RegistrationPanel v-else-if="showRegistration && !racing" :event="event" :now="now" :laurels="laurels" @update:event="replace" />
            <SkinUpload v-if="event.type === 'SKIN' && !cancelled && (event.skin?.depositOpen || event.skin?.myEntry)" :event="event" @changed="onSkinChanged" />
          </div>
          <template v-if="event.type === 'SKIN' && !cancelled">
            <EventPanel :id="`rules-${event.id}`" title="Les règles">
              <ul class="evd-rules">
                <li>Une capture <strong>en jeu</strong>, sur ton <strong>personnage principal</strong>.</li>
                <li>Le décor doit aller avec le skin.</li>
                <li>Un skin <strong>inédit</strong> : jamais présenté à un concours précédent.</li>
                <li>{{ event.skin?.votesPerMember ?? 3 }} votes par membre, jamais pour ton propre skin.</li>
                <li>Les votes restent secrets jusqu’aux résultats.</li>
              </ul>
            </EventPanel>
          </template>
          <CourseAside v-if="courseView && !cancelled" :event="event" :view="courseView" :mine="myCourse" :course="courseActions" />
          <PotPanel v-if="showPot" :event="event" :now="now" />
          <BriefPanel :event="event" :now="now" />
          <FramePanel v-if="event.canManage" as="section" variant="pierre" still class="evd-manage">
            <p class="evd-soft">Tu gères cet événement : inscrits, cagnotte et résultats se règlent dans la gestion.</p>
            <ButtonRoyal :to="`/evenements/gestion?evenement=${event.id}`" variant="secondary" size="sm">Ouvrir la gestion</ButtonRoyal>
          </FramePanel>
        </aside>
      </div>

      <!-- Mobile : l'action principale reste à portée de pouce (spec 12, § 9.8). -->
      <div v-if="stickyAction" class="evd-sticky">
        <span class="evd-sticky-text">{{ stickyAction.text }}</span>
        <ButtonRoyal size="sm" @click="goToAction">{{ stickyAction.cta }}</ButtonRoyal>
      </div>
    </template>
  </div>
</template>

<script setup>
// La page d'un événement (spec 12, §§ 9.2 à 9.4 ; maquettes Q2 et Q3). Page vitrine sobre : la
// bannière, puis à gauche les résultats, le tirage du loto ou la galerie du concours, le principe
// et les participants ; à droite le sondage ou l'inscription (le dépôt pour un skin), la
// cagnotte, « En bref » et le fichier agenda.
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import BriefPanel from '@/components/evenements/BriefPanel.vue';
import EventBanner from '@/components/evenements/EventBanner.vue';
import EventPanel from '@/components/evenements/EventPanel.vue';
import LotoDraw from '@/components/evenements/LotoDraw.vue';
import ParticipantsPanel from '@/components/evenements/ParticipantsPanel.vue';
import PollPanel from '@/components/evenements/PollPanel.vue';
import PotPanel from '@/components/evenements/PotPanel.vue';
import RegistrationPanel from '@/components/evenements/RegistrationPanel.vue';
import ResultsPanel from '@/components/evenements/ResultsPanel.vue';
import SimpleMarkdown from '@/components/evenements/SimpleMarkdown.vue';
import SkinGallery from '@/components/evenements/SkinGallery.vue';
import SkinTimeline from '@/components/evenements/SkinTimeline.vue';
import SkinUpload from '@/components/evenements/SkinUpload.vue';
import TeamRegistrationPanel from '@/components/evenements/equipes/TeamRegistrationPanel.vue';
import TeamsPanel from '@/components/evenements/equipes/TeamsPanel.vue';
import CourseAside from '@/components/evenements/course/CourseAside.vue';
import CourseBefore from '@/components/evenements/course/CourseBefore.vue';
import CourseLiveRanking from '@/components/evenements/course/CourseLiveRanking.vue';
import CourseRevealed from '@/components/evenements/course/CourseRevealed.vue';
import MyCourse from '@/components/evenements/course/MyCourse.vue';
import { isFreeTeams, isTeam } from '@/utils/eventsTeams';
import { useCourse } from '@/composables/useCourse';
import { useNow } from '@/composables/useNow';
import { events, eventsError } from '@/services/eventsApi';
import '@/components/entraide/entraide.css';
import '@/components/taverne/taverne.css';

const route = useRoute();
const now = useNow();
const event = ref(null);
const laurels = ref([]);
const loading = ref(false);
const error = ref('');
const galleryRef = ref(null);

// La course d'orientation (lot 12.2) : sa vue publique et « Ma course », suivies en direct.
const courseActions = useCourse(() => event.value);
const courseView = computed(() => (courseActions.enabled.value ? courseActions.public.value : null));
const myCourse = computed(() => (courseView.value && courseView.value.state !== 'PREP' ? courseActions.mine.value : null));
const courseNow = computed(() => courseActions.nowMs.value);
// Résultats publiés : les résultats, le parcours dévoilé et « Ta course » remplacent le direct.
const courseDone = computed(() => event.value?.moment === 'DONE');

const cancelled = computed(() => event.value?.moment === 'CANCELLED');
const showDraw = computed(() => {
  const e = event.value;
  if (e?.type !== 'LOTO' || !e.loto) return false;
  return ['LIVE', 'RESULTS_PENDING'].includes(e.moment) || (e.moment === 'DONE' && e.loto.draws.length > 0);
});
const showParticipants = computed(() => event.value.type !== 'SKIN' && !['POLL', 'DRAFT'].includes(event.value.moment));
const showRegistration = computed(() => event.value.type !== 'SKIN' && !['DONE', 'CANCELLED', 'DRAFT'].includes(event.value.moment));
// Par équipes (lot 12.1) : « Les équipes » à la place des participants, dès qu'il y en a à montrer
// (en tirage, après l'annonce) ; en équipes libres, « Je participe » crée, rejoint ou accepte.
const showTeams = computed(() => isTeam(event.value) && !['POLL', 'DRAFT'].includes(event.value.moment)
  && (isFreeTeams(event.value) || (event.value.teams?.length ?? 0) > 0));
const showTeamRegistration = computed(() => isFreeTeams(event.value) && !['DONE', 'CANCELLED', 'DRAFT'].includes(event.value.moment));
// Pendant la course (lot 12.2), « Ma course » et « Ton équipe » remplacent l'inscription d'un coureur.
const racing = computed(() => Boolean(myCourse.value) && event.value.moment !== 'DONE');
const showPot = computed(() => {
  const p = event.value.pot;
  return Boolean(p.kamas || p.items || p.goal) || event.value.moment !== 'DONE';
});

/** La barre du bas sur mobile : ce que le membre peut faire maintenant. */
const stickyAction = computed(() => {
  const e = event.value;
  if (!e || cancelled.value) return null;
  if (myCourse.value?.current && myCourse.value.runner.state === 'RUNNING') {
    return { text: `Étape ${myCourse.value.current.index} sur ${myCourse.value.stepCount}`, cta: 'Mon indice', target: 'ma-course' };
  }
  if (e.moment === 'POLL' && e.poll?.open) return { text: 'Quand es-tu là ?', cta: 'Répondre' };
  if (e.type === 'SKIN' && e.skin?.depositOpen && !e.skin.myEntry) return { text: 'Le dépôt est ouvert', cta: 'Déposer mon skin' };
  if (e.type === 'SKIN' && e.skin?.voteOpen) return { text: `${e.skin.myVotes.length} vote${e.skin.myVotes.length > 1 ? 's' : ''} sur ${e.skin.votesPerMember}`, cta: 'Voter' };
  if (isFreeTeams(e) && e.moment === 'OPEN' && !e.myTeam && !e.me?.registration) {
    if (e.myInvites?.length) return { text: `${e.myInvites.length > 1 ? 'Des équipes t’invitent' : 'Une équipe t’invite'}`, cta: 'Voir' };
    if (e.me?.canCreateTeam || e.teams?.some((t) => t.open && t.state !== 'complete')) return { text: 'Inscriptions par équipes', cta: 'Créer ou rejoindre' };
  }
  if (isFreeTeams(e) && e.myTeam && e.moment === 'OPEN') return { text: `✓ ${e.myTeam.name}`, cta: 'Voir' };
  if (e.me?.canRegister) return { text: e.registrationClosesAt ? 'Inscriptions ouvertes' : 'Inscris-toi', cta: 'Je m’inscris' };
  if (e.me?.registration && e.moment === 'OPEN') return { text: e.me.registration.status === 'WAITLIST' ? 'Tu es sur la liste d’attente' : '✓ Tu es inscrit', cta: 'Voir' };
  return null;
});

function goToAction() {
  const target = stickyAction.value?.target ? document.getElementById(stickyAction.value.target)
    : event.value.type === 'SKIN' && event.value.skin?.voteOpen
    ? document.getElementById(`skins-${event.value.id}`)
    : document.getElementById('evd-act');
  target?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
  target?.querySelector('input:not([type=file]), button:not(:disabled)')?.focus({ preventScroll: true });
}

function replace(detail) {
  event.value = detail;
  if (detail.laurels) laurels.value = detail.laurels;
}

async function load() {
  loading.value = true;
  error.value = '';
  try {
    replace(await events.detail(route.params.slug));
  } catch (e) {
    error.value = eventsError(e, 'Cet événement ne répond pas. Réessaie dans un instant.');
  } finally {
    loading.value = false;
  }
}

async function onSkinChanged() {
  await load();
  galleryRef.value?.load();
}

// Les boutons des messages Discord amènent au bon endroit : #participer (inscription, sondage,
// dépôt d'un skin), #vote (la galerie), #resultats, #equipes (lot 12.1), #course et #ma-course
// (lot 12.2). La page se charge d'abord.
const ANCHORS = {
  vote: (e) => `skins-${e.id}`,
  resultats: (e) => `results-${e.id}`,
  equipes: () => 'equipes',
  course: () => (myCourse.value && !courseDone.value ? 'ma-course' : 'course'),
  'ma-course': () => (myCourse.value && !courseDone.value ? 'ma-course' : 'course'),
};
async function goToAnchor() {
  const key = route.hash.replace(/^#/, '');
  if (!key || !event.value) return;
  await nextTick();
  if (key === 'participer') { goToAction(); return; }
  const id = ANCHORS[key]?.(event.value);
  const target = id ? document.getElementById(id) : null;
  target?.scrollIntoView({ behavior: 'auto', block: 'start' });
}

watch(() => route.params.slug, async (slug) => {
  if (!slug) return;
  await load();
  goToAnchor();
}, { immediate: true });
watch(() => route.hash, goToAnchor);
// La course arrive après l'événement : #course et #ma-course attendent qu'elle soit là.
watch(() => `${Boolean(courseView.value)}${Boolean(myCourse.value)}`, () => {
  if (['#course', '#ma-course'].includes(route.hash)) goToAnchor();
});
</script>

<style scoped>
.evd-page { max-width: 1440px; display: flex; flex-direction: column; gap: 20px; }
.evd-back { align-self: flex-start; font-size: 15px; }
.evd-missing { display: flex; flex-direction: column; align-items: flex-start; gap: 14px; }
.evd-cancelled { margin: 0; padding: 14px 18px; border: 1px solid var(--er-red-bright); background: color-mix(in srgb, var(--er-red) 40%, transparent); color: var(--er-text); }
.evd-cancelled strong { color: var(--er-on-red); }
.evd-layout { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 24px; align-items: start; }
.evd-act { display: flex; flex-direction: column; gap: 22px; }
.evd-act:empty { display: none; }
.evd-main, .evd-aside { display: flex; flex-direction: column; gap: 22px; min-width: 0; }
.evd-soft { margin: 0; color: var(--er-text-soft); }
.evd-rule { margin: 0; padding: 12px 14px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); font-size: 14px; color: var(--er-text-soft); }
.evd-rule strong, .evd-rules strong { color: var(--er-gold-pale); }
.evd-rules { display: grid; gap: 6px; margin: 0; padding-left: 18px; list-style: disc; font-size: 14px; color: var(--er-text); }
.evd-rules li::marker { color: var(--er-gold); }
.evd-manage { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; }
.evd-sticky { display: none; }
@media (max-width: 1100px) {
  .evd-layout { grid-template-columns: minmax(0, 1fr); }
  /* Une colonne : l'action d'abord, puis le reste ; pendant la course, « Ma course » d'abord. */
  .evd-aside { order: -1; }
  .is-racing .evd-aside { order: 0; }
}
@media (max-width: 640px) {
  .evd-page { gap: 14px; }
  .evd-sticky {
    position: sticky; bottom: 0; z-index: 20; display: flex; align-items: center; justify-content: space-between; gap: 12px;
    margin: 0 -16px -96px; padding: 10px 16px calc(10px + env(safe-area-inset-bottom));
    border-top: 1px solid var(--er-gold); background: var(--er-panel);
  }
  .evd-sticky-text { font-size: 14px; font-weight: 700; color: var(--er-text); }
}
</style>
