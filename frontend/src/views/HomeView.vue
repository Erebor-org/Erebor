<template>
  <div class="home-royaume">
    <main class="home-main">
      <!-- 1. Héros « Ascension » : texte et légende des paliers au-dessus, montagne sur toute la largeur -->
      <section class="home-hero" aria-labelledby="home-title">
        <div class="home-hero-copy">
          <div class="home-hero-head">
            <Kicker size="lg">Guilde Dofus · depuis 2019</Kicker>
            <h1 id="home-title" class="home-title">{{ heroTitle }}</h1>

            <p v-if="character" class="home-identity">
              <img :src="characterIcon" alt="" class="home-portrait" width="40" height="40" />
              <span>{{ characterSubtitle }}</span>
            </p>
          </div>

          <div class="home-hero-side">
            <template v-if="progress">
              <p class="home-lead">
                <template v-if="progress.nextRank">
                  Tu tiens le palier <strong>{{ progress.seniorityRank?.name || '—' }}</strong> :
                  encore {{ progress.nextRank.daysLeft }} jour{{ progress.nextRank.daysLeft > 1 ? 's' : '' }}
                  avant {{ progress.nextRank.name }}.
                </template>
                <template v-else>Tu as atteint le sommet : <strong>{{ progress.seniorityRank?.name || 'Légende' }}</strong>.</template>
              </p>
              <ProgressBar
                class="home-progress"
                :value="progress.progressPercent"
                :label="progress.nextRank ? `Progression vers ${progress.nextRank.name}` : 'Sommet atteint'"
                :value-text="progress.nextRank ? `${progress.progressPercent} % du chemin vers ${progress.nextRank.name}` : 'Sommet atteint'"
              />
              <p v-if="progress.storedRankIsSpecial" class="home-note">
                Ton rôle de <strong>{{ progress.storedRank }}</strong> passe avant, mais l'ancienneté continue de compter.
              </p>
            </template>
            <p v-else-if="!loading" class="home-lead">
              Relie ton personnage pour suivre ton ascension, de Néophyte à Légende.
            </p>

            <div class="home-actions">
              <ButtonRoyal v-if="progress || loading" to="/profil" size="lg">Voir mon ascension</ButtonRoyal>
              <ButtonRoyal v-else to="/profil" size="lg">Relie ton personnage</ButtonRoyal>
              <ButtonRoyal to="/membres" variant="secondary" size="lg">Ouvrir le registre</ButtonRoyal>
            </div>
          </div>

          <template v-if="ladder.length">
            <RankList
              class="home-ranks"
              layout="row"
              :ranks="ladder"
              :current-index="currentIndex"
              :active-index="hovered"
              :visited-index="visited"
              @hover="hovered = $event"
              @visit="visited = visited === $event ? -1 : $event"
            />
            <p class="home-hint">Survole un palier pour le situer, clique pour le visiter. Les jalons de la montagne se survolent aussi.</p>
          </template>
        </div>

        <div class="home-hero-scene">
          <Mountain3D
            v-if="ladder.length"
            v-model:hovered="hovered"
            v-model:visited="visited"
            :ranks="ladder"
            :current-index="currentIndex"
            :days="progress?.seniorityDays ?? null"
          />
          <div v-else class="home-scene-placeholder" :aria-busy="loading ? 'true' : 'false'"></div>
        </div>
      </section>

      <!-- Aujourd'hui dans la guilde (spec 10.1, § 9) : les sorties du jour et le podium du mois,
           côte à côte sur grand écran. Le podium est en fausse 3D : la montagne reste la seule
           scène Three.js de la page. -->
      <section class="home-today" aria-label="Aujourd’hui dans la guilde">
        <TodayOutings />
        <MonthPodium />
      </section>

      <p v-if="sealedHome" class="home-error" role="status">
        Scellé le temps de ta partie d’Erebordle : l’état de la guilde revient dès qu’elle se termine.
        <RouterLink to="/taverne/erebordle" class="home-retry">Reprendre ma partie</RouterLink>
      </p>
      <p v-else-if="loadError" class="home-error" role="alert">
        Impossible de charger l'état de la guilde.
        <button type="button" class="home-retry" @click="loadDashboard">Réessayer</button>
      </p>

      <!-- Profil d'entraide (lot 08) : en tête des blocs tant qu'il n'est pas à 100 % -->
      <ProfileJourneyCard v-if="showJourneyCard" :onboarding="onboarding" :busy="journeyBusy" @dismiss="dismissJourneyCard" />
      <p v-if="journeyError" class="home-error" role="alert">{{ journeyError }}</p>

      <!-- 2. Cette semaine au royaume -->
      <section class="home-section" aria-labelledby="week-title">
        <SectionTitle id="week-title">Cette semaine au royaume</SectionTitle>
        <div class="week-grid">
          <WeekCard icon="scroll" kicker="La gazette" title="Les mouvements">
            <FeedList
              :items="feeds.movements.items.slice(0, 5)"
              empty-text="Aucune arrivée ni départ récent."
              max-height="none"
            />
            <template #footer>
              <button
                type="button"
                class="week-more"
                :aria-expanded="openFeed === 'movements' ? 'true' : 'false'"
                aria-controls="home-feed-panel"
                @click="toggleFeed('movements')"
              >
                {{ openFeed === 'movements' ? 'Refermer' : 'Tout voir' }}
              </button>
            </template>
          </WeekCard>

          <WeekCard icon="stairs" kicker="Ça grimpe" title="Montées de rang">
            <h4 class="week-subtitle">Cette semaine</h4>
            <p v-if="!upcoming.length" class="week-empty">Aucune montée prévue ces 7 jours.</p>
            <ul v-else class="week-list">
              <li v-for="p in upcoming.slice(0, 4)" :key="`${p.characterId}-${p.rank}`" class="week-row">
                <MemberPortrait :character-id="p.characterId" :pseudo="p.pseudo"><img :src="getClassIcon(p.class, p)" alt="" class="week-icon" width="28" height="28" /></MemberPortrait>
                <span class="week-name">{{ p.pseudo }}</span>
                <span class="week-rank">→ {{ p.rank }}</span>
                <time class="week-when" :datetime="p.date">{{ upcomingDay(p.date) }}</time>
              </li>
            </ul>
            <h4 class="week-subtitle">Les dernières</h4>
            <FeedList
              :items="feeds.promotions.items.slice(0, 3)"
              empty-text="Aucune montée de rang récente."
              max-height="none"
            />
            <template #footer>
              <button
                type="button"
                class="week-more"
                :aria-expanded="openFeed === 'promotions' ? 'true' : 'false'"
                aria-controls="home-feed-panel"
                @click="toggleFeed('promotions')"
              >
                {{ openFeed === 'promotions' ? 'Refermer' : 'Tout voir' }}
              </button>
            </template>
          </WeekCard>

          <WeekCard icon="roundtable" kicker="La direction" title="La table ronde">
            <p v-if="!council.length" class="week-empty">{{ loading ? 'Chargement…' : 'Personne à la table ronde pour l’instant.' }}</p>
            <ul v-else class="council-list">
              <li v-for="group in council" :key="group.rank" class="council-group">
                <span class="council-rank"><RankBadge :rank="{ name: group.rank, lead: true }" size="sm" :show-label="false" />{{ group.rank }}</span>
                <span class="council-members">
                  <span v-for="m in group.members" :key="m.characterId" class="council-member">
                    <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo"><img :src="getClassIcon(m.class, m)" alt="" class="week-icon" width="28" height="28" /></MemberPortrait>
                    {{ m.pseudo }}
                  </span>
                </span>
              </li>
            </ul>
          </WeekCard>
        </div>

        <!-- Fil complet, paginé (même composant qu'avant, ouvert par « Tout voir ») -->
        <div id="home-feed-panel" class="home-feed-panel">
          <ActivityFeed
            v-if="openFeed === 'movements'"
            title="Entrées & sorties"
            :items="feeds.movements.items"
            :has-more="feeds.movements.hasMore"
            :loading="loading"
            :loading-more="feeds.movements.loadingMore"
            empty-text="Aucune arrivée ni départ récent."
            max-height="27rem"
            @load-more="loadMore('movements')"
          />
          <RankUpsCard
            v-else-if="openFeed === 'promotions'"
            :promotions="upcoming"
            :recent="feeds.promotions.items"
            :recruits="null"
            :has-more="feeds.promotions.hasMore"
            :loading="loading"
            :loading-more="feeds.promotions.loadingMore"
            @load-more="loadMore('promotions')"
          />
        </div>
      </section>

      <!-- 3. L'escalier des rangs -->
      <FramePanel v-if="ladder.length" as="section" variant="pierre" class="stairs-panel" aria-labelledby="stairs-title">
        <div class="stairs-copy">
          <Kicker>L'escalier des rangs</Kicker>
          <h2 id="stairs-title" class="stairs-title">Une marche à chaque étape de ta vie de guilde</h2>
          <p class="stairs-text">
            Ton ancienneté te fait monter toute seule. Le nombre sous chaque marche dit combien de membres s'y trouvent aujourd'hui.
          </p>
          <RouterLink to="/membres" class="stairs-link">Voir qui est sur chaque marche</RouterLink>
        </div>
        <div class="stairs-scene" tabindex="0" role="region" aria-label="Escalier des rangs (défile horizontalement sur petit écran)">
          <RankStaircase :ranks="ladder" :current-index="currentIndex" />
        </div>
      </FramePanel>

      <!-- 4. La guilde ce mois-ci -->
      <section class="home-section" aria-labelledby="month-title">
        <SectionTitle id="month-title" link-to="/statistiques" link-label="Toutes les statistiques">La guilde ce mois-ci</SectionTitle>
        <!-- Bandeau du mois en dalle de pierre (spec 02 § 6) -->
        <FramePanel variant="pierre" class="month-slab">
        <div class="counter-row" :class="{ 'counter-row--two': !showRecruitedByMe && !mySeniority }">
          <StatCounter
            label="Membres"
            :value="counters.active?.value"
            :sentence="compareCount(counters.active?.delta30, 'il y a un mois')"
            :tone="toneOf(counters.active?.delta30)"
            :loading="loading"
          />
          <StatCounter
            label="Restent plus de 2 mois"
            :value="retention?.n ? outOfTen(retention.retained, retention.n) : null"
            :unit="retention?.n ? ' sur 10' : ''"
            :sentence="trendLabel(retention?.deltaPoints)"
            :tone="toneOf(retention?.deltaPoints, 3)"
            :note="retention?.n ? `${retention.retained} des ${retention.n} dernières recrues` : 'Pas encore assez de recrues'"
            :title="retentionTitle"
            :loading="loading"
          >
            <PeopleDots v-if="retention?.n" :kept="retention.retained" :total="retention.n" />
          </StatCounter>
          <StatCounter
            v-if="showRecruitedByMe"
            label="Recrutés par vous"
            :value="counters.recruitedByMe?.value"
            :sentence="counters.recruitedByMe?.delta30 ? `dont ${counters.recruitedByMe.delta30} ce mois-ci` : 'aucun ce mois-ci'"
            :tone="counters.recruitedByMe?.delta30 ? 'good' : 'flat'"
            :loading="loading"
          />
          <StatCounter
            v-else-if="mySeniority"
            label="Votre ancienneté"
            :value="ordinalFr(mySeniority.position)"
            :unit="` sur ${mySeniority.total}`"
            :sentence="mySeniority.placesGained > 0 ? `${mySeniority.placesGained} place${mySeniority.placesGained > 1 ? 's' : ''} gagnée${mySeniority.placesGained > 1 ? 's' : ''} ce mois-ci` : ''"
            tone="good"
            :note="mySeniority.total - mySeniority.position > 0 ? `plus ancien que ${mySeniority.total - mySeniority.position} membres` : 'le plus récent de la guilde'"
            title="Votre place parmi les membres actuels, du plus ancien au plus récent"
            :loading="loading"
          />
        </div>
        </FramePanel>
        <FlowCard
          :flow="counters.flow30"
          :monthly="dashboard?.monthly || []"
          :undated-departures="counters.undatedDepartures || 0"
          :loading="loading"
        />
      </section>

      <!-- 5. L'entraide (lot 09) et ce qui arrive bientôt -->
      <section class="soon-grid" aria-label="Entraide, Taverne et bientôt sur le site">
        <ComingSoonCard icon="event" kicker="Événements" title="Les événements de guilde">
          Bientôt : les événements de guilde, avec inscription en un clic. En attendant, tout se passe dans le salon #évènements.
        </ComingSoonCard>
        <EntraideSummaryCard />
        <TaverneSummaryCard />
      </section>

      <!-- 6. Espace de gestion : renvoyé par le serveur aux seuls ROLE_ADMIN et plus (clé `admin`) -->
      <section v-if="isAdmin" class="home-section manage" aria-labelledby="manage-title">
        <SectionTitle id="manage-title">Espace de gestion</SectionTitle>
        <div class="manage-grid">
          <GhostVoteStatus :ghost="dashboard?.admin?.ghost" :loading="loading" />
          <DashCard :title="`Recrues du dernier mois · ${freshRecruits.length}`" :loading="loading">
            <FreshRecruits :recruits="freshRecruits" max-height="22rem" />
          </DashCard>
        </div>
      </section>

      <!-- 7. Outils : mêmes liens et mêmes conditions de rôle qu'avant -->
      <section class="home-section" aria-labelledby="tools-title">
        <SectionTitle id="tools-title">Outils</SectionTitle>
        <ul class="tools-grid">
          <li v-for="tool in tools" :key="tool.key">
            <RouterLink :to="tool.to" class="tool-link">
              <FramePanel variant="tool" class="tool-tile">
                <span class="tool-icon" :class="`tool-icon--${tool.tone}`" aria-hidden="true">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path :d="tool.icon" /></svg>
                </span>
                <span class="tool-text">
                  <span class="tool-name">{{ tool.name }}</span>
                  <span class="tool-desc">{{ tool.desc }}</span>
                </span>
              </FramePanel>
            </RouterLink>
          </li>
        </ul>
      </section>
    </main>

    <ProfileJourneyPrompt :open="showJourneyPrompt" :onboarding="onboarding" :busy="journeyBusy" @start="answerPrompt(true)" @later="answerPrompt(false)" />
  </div>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, defineAsyncComponent, onMounted, reactive, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { fetchActivity, fetchHomeDashboard } from '@/services/dashboardApi';
import { compareCount, ordinalFr, outOfTen, trendLabel } from '@/utils/plainLanguage';
import { upcomingDay } from '@/utils/dashboardFormat';
import { getClassIcon } from '@/config/classIcons';
import profile_icon from '@/assets/profile_icon.png';
import { useRouter } from 'vue-router';
import { me, errorMessage } from '@/services/profileApi';
import ActivityFeed from '@/components/home/ActivityFeed.vue';
import ProfileJourneyCard from '@/components/home/ProfileJourneyCard.vue';
import ProfileJourneyPrompt from '@/components/home/ProfileJourneyPrompt.vue';
import DashCard from '@/components/home/DashCard.vue';
import FeedList from '@/components/home/FeedList.vue';
import FlowCard from '@/components/home/FlowCard.vue';
import FreshRecruits from '@/components/home/FreshRecruits.vue';
import GhostVoteStatus from '@/components/home/GhostVoteStatus.vue';
import PeopleDots from '@/components/home/PeopleDots.vue';
import RankUpsCard from '@/components/home/RankUpsCard.vue';
import RankBadge from '@/components/RankBadge.vue';
import StatCounter from '@/components/home/StatCounter.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ComingSoonCard from '@/components/royaume/ComingSoonCard.vue';
import EntraideSummaryCard from '@/components/entraide/EntraideSummaryCard.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import RankList from '@/components/royaume/RankList.vue';
import RankStaircase from '@/components/royaume/RankStaircase.vue';
import SectionTitle from '@/components/royaume/SectionTitle.vue';
import WeekCard from '@/components/royaume/WeekCard.vue';
import { homeTilesFor } from '@/utils/navigation';
import { isSealedError } from '@/utils/taverneSeal';
import TaverneSummaryCard from '@/components/taverne/TaverneSummaryCard.vue';
import TodayOutings from '@/components/home/TodayOutings.vue';
import MonthPodium from '@/components/home/MonthPodium.vue';

// La montagne (Three.js) n'est chargée qu'à l'affichage de la page.
const Mountain3D = defineAsyncComponent(() => import('@/components/royaume/Mountain3D.vue'));

const authStore = useAuthStore();
const user = computed(() => authStore.user);
const character = computed(() => user.value?.character || null);
const router = useRouter();

// ── Profil d'entraide : proposition à la connexion (une fois) et carte « Complète ton profil » ──
// L'état vient de GET /user/profile (relu au chargement) : on attend cette relecture avant de
// proposer quoi que ce soit, la copie du localStorage pouvant être ancienne.
const onboarding = computed(() => user.value?.onboarding || null);
const profileSynced = ref(false);
const journeyBusy = ref(false);
const journeyError = ref('');
const showJourneyPrompt = computed(() => profileSynced.value && !!onboarding.value && !onboarding.value.prompted && !onboarding.value.completed);
const showJourneyCard = computed(() => profileSynced.value && !!onboarding.value && !onboarding.value.cardDismissed && onboarding.value.percent < 100);

async function answerPrompt(start) {
  if (journeyBusy.value) return;
  journeyBusy.value = true;
  // Fermée tout de suite : si l'enregistrement échoue, elle reviendra à la prochaine visite.
  authStore.patchUser({ onboarding: { ...onboarding.value, prompted: true } });
  try {
    authStore.patchUser({ onboarding: await me.markPrompted() });
  } catch (error) {
    console.error('Proposition du parcours non enregistrée :', error);
  } finally {
    journeyBusy.value = false;
  }
  if (start) router.push('/profil/parcours');
}

async function dismissJourneyCard() {
  if (journeyBusy.value) return;
  journeyBusy.value = true;
  journeyError.value = '';
  const before = onboarding.value;
  authStore.patchUser({ onboarding: { ...before, cardDismissed: true } });
  try {
    authStore.patchUser({ onboarding: await me.dismissCard() });
  } catch (error) {
    authStore.patchUser({ onboarding: before });
    journeyError.value = `La carte n'a pas pu être masquée. ${errorMessage(error)}`;
  } finally {
    journeyBusy.value = false;
  }
}

// État de la guilde : un seul appel, agrégé en SQL côté serveur.
const loading = ref(true);
const loadError = ref(false);
const sealedHome = ref(false);
const dashboard = ref(null);
// Deux fils paginés : entrées / sorties et montées de rang.
const feeds = reactive({
  movements: { items: [], hasMore: false, loadingMore: false, pageSize: 20 },
  promotions: { items: [], hasMore: false, loadingMore: false, pageSize: 30 },
});
// Fil complet ouvert sous « Cette semaine » : null, 'movements' ou 'promotions'.
const openFeed = ref(null);
// Palier survolé et palier visité, partagés par la liste et la montagne.
const hovered = ref(-1);
const visited = ref(-1);

// Blocs de gestion : une fois le tableau de bord chargé, c'est le serveur qui tranche (il n'envoie
// `admin` qu'aux ROLE_ADMIN et plus). Les rôles gardés en localStorage peuvent être périmés.
const isAdmin = computed(() => {
  if (dashboard.value) return !!dashboard.value.admin;
  if (loadError.value) return false;
  const roles = user.value?.roles || [];
  return roles.includes('ROLE_ADMIN') || roles.includes('ROLE_SUPER_ADMIN') || roles.includes('ROLE_OWNERS');
});

const progress = computed(() => dashboard.value?.myProgress || null);
const ladder = computed(() => dashboard.value?.ranksLadder || []);
const council = computed(() => dashboard.value?.council || []);
const upcoming = computed(() => dashboard.value?.upcomingPromotions || []);
const freshRecruits = computed(() => dashboard.value?.admin?.freshRecruits || []);
const currentIndex = computed(() => {
  const name = progress.value?.seniorityRank?.name;
  return name ? ladder.value.findIndex(r => r.name === name) : -1;
});

const heroTitle = computed(() => {
  const pseudo = progress.value?.pseudo || character.value?.pseudo;
  if (pseudo) return `La montagne t'attend, ${pseudo}.`;
  return user.value?.username ? `Bienvenue au royaume, ${user.value.username}.` : 'Bienvenue au royaume.';
});
const characterIcon = computed(() => (character.value?.class ? getClassIcon(character.value.class, character.value) : profile_icon));
const characterSubtitle = computed(() => {
  const c = character.value;
  if (!c) return '';
  const parts = [];
  if (c.class) parts.push(c.class.charAt(0).toUpperCase() + c.class.slice(1));
  const rank = progress.value?.storedRank || c.rank?.name;
  if (rank) parts.push(rank);
  return parts.join(' · ');
});

const counters = computed(() => dashboard.value?.counters || {});
const retention = computed(() => dashboard.value?.retention61 || null);
const mySeniority = computed(() => dashboard.value?.mySeniority || null);
const retentionTitle = computed(() => {
  const r = retention.value;
  if (!r?.n) return '';
  let text = `Parmi les ${r.n} recrues arrivées il y a 2 à ${r.cohortMonths + 2} mois, ${r.retained} sont restées au moins 2 mois.`;
  if (r.excluded) text += ` ${r.excluded} départ(s) sans date ne sont pas comptés.`;
  return text;
});
// Couleur d'une évolution : verte si ça monte, rouge si ça baisse (au-delà d'un seuil).
const toneOf = (delta, threshold = 1) => (delta == null || Math.abs(delta) < threshold ? 'flat' : delta > 0 ? 'good' : 'bad');
// « Recrutés par vous » n'a de sens que pour qui recrute.
const showRecruitedByMe = computed(() => isAdmin.value || (counters.value.recruitedByMe?.value || 0) > 0);

// Tuiles d'outils : mêmes liens, textes et conditions que l'ancienne page (admin / membre).
const ICONS = {
  wheel: 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 5z',
  classes: 'M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z',
  members: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
  blacklist: 'M6 18L18 6M6 6l12 12',
  warnings: 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z',
  stats: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
};
// Tuiles « Outils » : utils/navigation.js (spec 06), comme la barre. Le serveur tranche le statut
// d'enrôleur (isAdmin ci-dessus) ; sans lui, les tuiles d'un simple membre.
const tools = computed(() => homeTilesFor(isAdmin.value ? (user.value?.roles || []) : [])
  .map((t) => ({ ...t, name: t.label, icon: ICONS[t.icon] })));

function toggleFeed(kind) {
  openFeed.value = openFeed.value === kind ? null : kind;
}

async function loadDashboard() {
  loading.value = true;
  loadError.value = false;
  sealedHome.value = false;
  try {
    dashboard.value = await fetchHomeDashboard();
    feeds.movements.items = dashboard.value.movements || [];
    feeds.promotions.items = dashboard.value.recentPromotions || [];
    for (const feed of Object.values(feeds)) {
      feed.hasMore = feed.items.length === feed.pageSize;
    }
  } catch (error) {
    // Partie d'Erebordle en cours : le serveur scelle le tableau de bord (423, lot 10).
    if (isSealedError(error)) {
      sealedHome.value = true;
      return;
    }
    console.error('Erreur lors du chargement du tableau de bord :', error);
    loadError.value = true;
  } finally {
    loading.value = false;
  }
}

async function loadMore(kind) {
  const feed = feeds[kind];
  feed.loadingMore = true;
  try {
    const page = await fetchActivity(kind, feed.items.length, 20);
    feed.items = [...feed.items, ...page.items];
    feed.hasMore = page.hasMore;
  } catch (error) {
    console.error('Erreur lors du chargement du fil :', error);
  } finally {
    feed.loadingMore = false;
  }
}

onMounted(() => {
  loadDashboard();
  // Rafraîchit aussi les rôles gardés en localStorage (menu, autres pages) et l'état du parcours.
  authStore.syncRoles().then((ok) => { profileSynced.value = ok === true; });
});
</script>

<style scoped>
/* Page vitrine du thème Royaume. Couleurs et polices : uniquement les tokens (docs/design/tokens.md). */
.home-royaume {
  min-height: 100%;
  /* la montagne déborde du contenu jusqu'aux bords de la fenêtre : pas de défilement horizontal */
  overflow-x: clip;
  background: var(--er-bg-glow), var(--er-bg);
  color: var(--er-text);
  font-family: var(--er-font-body);
}
/* En Royaume, la page laisse voir le fond pierre et les montagnes posés par App.vue */
[data-theme='royaume'] .home-royaume {
  background: transparent;
}

.home-main {
  max-width: 1340px;
  margin: 0 auto;
  padding: 0 40px 72px;
  display: flex;
  flex-direction: column;
  gap: 40px;
}

/* ---------- Héros ---------- */
.home-hero {
  display: flex;
  flex-direction: column;
  gap: 18px;
  padding-top: 24px;
}

/* Texte sur 2 colonnes (titre | accroche et boutons), légende des paliers en dessous */
.home-hero-copy {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  align-items: end;
  gap: 14px 56px;
  position: relative;
  z-index: 2;
}

.home-hero-head,
.home-hero-side {
  min-width: 0;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 16px;
}

.home-ranks,
.home-hint {
  grid-column: 1 / -1;
}

.home-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: clamp(36px, 4.6vw, 62px);
  line-height: 1.06;
  text-wrap: balance;
  color: var(--er-text);
}

.home-identity {
  display: flex;
  align-items: center;
  gap: 12px;
  margin: 0;
  font-size: 17px;
  color: var(--er-text-soft);
}

.home-portrait {
  width: 40px;
  height: 40px;
  border-radius: 9999px;
  object-fit: cover;
  border: 1px solid var(--er-gold);
}

.home-lead {
  margin: 0;
  max-width: 460px;
  font-size: 20px;
  color: var(--er-text-soft);
}

.home-lead strong {
  color: var(--er-gold-light);
}

.home-progress {
  width: 100%;
  max-width: 440px;
}

.home-note {
  margin: 0;
  max-width: 460px;
  font-size: 15px;
  color: var(--er-muted);
}

.home-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 14px;
}

.home-hint {
  margin: 0;
  font-size: 14px;
  color: var(--er-muted);
}

/* La scène sort du max-width du contenu : bord à bord de la fenêtre. Les panneaux de la
   montagne s'alignent sur la colonne de contenu (1340 px, marges de 40 px). */
.home-hero-scene {
  width: 100vw;
  margin-inline: calc(50% - 50vw);
  --m3d-inset: max(16px, calc((100vw - 1340px) / 2 + 40px));
}

.home-scene-placeholder {
  width: 100%;
  height: 900px;
}

.home-error {
  margin: 0;
  padding: 12px 16px;
  border: 1px solid var(--er-line);
  color: var(--er-text);
  background-color: var(--er-panel);
}

.home-retry {
  margin-left: 8px;
  color: var(--er-gold-light);
  text-decoration: underline;
}

/* ---------- Sections ---------- */
.home-section {
  display: flex;
  flex-direction: column;
  gap: 22px;
}

.week-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(340px, 100%), 1fr));
  gap: 24px;
}

.week-subtitle {
  margin: 4px 0 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: 0.16em;
  text-transform: uppercase;
  color: var(--er-muted);
}

.week-empty {
  margin: 0 0 6px;
  color: var(--er-muted);
}

.week-list,
.council-list {
  list-style: none;
  margin: 0 0 6px;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.week-row {
  display: flex;
  align-items: center;
  gap: 10px;
  min-width: 0;
}

.week-icon {
  width: 28px;
  height: 28px;
  border-radius: 9999px;
  object-fit: cover;
  flex-shrink: 0;
  border: 1px solid var(--er-line);
}

.week-name {
  font-weight: 700;
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.week-rank {
  color: var(--er-gold-light);
  white-space: nowrap;
}

.week-when {
  margin-left: auto;
  font-size: 13px;
  color: var(--er-muted);
  white-space: nowrap;
}

.week-more {
  padding: 0;
  font-size: 15px;
  color: var(--er-gold-light);
  background: none;
  border: 0;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
}

.week-more:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

.council-group {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.council-rank {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: 0.1em;
  color: var(--er-gold-light);
}

.council-members {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
}

.council-member {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-weight: 700;
}

.home-feed-panel:empty {
  display: none;
}

/* ---------- Escalier ---------- */
.stairs-panel {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 24px;
  padding: 32px;
}

.stairs-copy {
  flex: 1 1 280px;
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 12px;
}

.stairs-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: clamp(24px, 2.4vw, 30px);
  line-height: 1.15;
}

.stairs-text {
  margin: 0;
  color: var(--er-text-soft);
}

.stairs-link,
.tool-link {
  color: var(--er-gold-light);
}

.stairs-scene {
  flex: 2 1 640px;
  min-width: 0;
  overflow-x: auto;
}

.stairs-scene:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

/* ---------- La guilde ce mois-ci ---------- */
/* Dans la dalle du mois, les compteurs s'effacent derrière la pierre (Royaume) */
[data-theme='royaume'] .month-slab :deep(.stat-counter) {
  background: transparent;
  border-color: transparent;
}
.counter-row {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 24px;
}

.counter-row--two {
  grid-template-columns: repeat(2, minmax(0, 1fr));
}

/* Les cartes historiques (DashCard, StatCounter) prennent l'habit Royaume sur cette page seulement :
   DashCard sert aussi à la page Recrutement, qui garde son style. */
.home-royaume :deep(.dash-card),
.home-royaume :deep(.stat-counter) {
  border-radius: 0;
  background-color: var(--er-panel);
  background-image: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
  border: 1px solid var(--er-line);
  box-shadow: var(--er-shadow-panel);
  backdrop-filter: none;
}

.home-royaume :deep(.dash-card)::before,
.home-royaume :deep(.dash-card)::after,
.home-royaume :deep(.stat-counter)::before {
  display: none;
}

.home-royaume :deep(.dash-card-title) {
  font-family: var(--er-font-display);
  color: var(--er-gold-light);
}

.home-royaume :deep(.stat-counter-value) {
  font-family: var(--er-font-display);
}

/* ---------- Bientôt ---------- */
.soon-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(360px, 100%), 1fr));
  gap: 24px;
}

/* ---------- Espace de gestion (style outil : sobre, sans relief) ---------- */
.manage-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(min(360px, 100%), 1fr));
  gap: 24px;
  align-items: start;
}

.manage :deep(.dash-card) {
  background-image: none;
  box-shadow: none;
}

/* ---------- Outils ---------- */
.tools-grid {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
  gap: 16px;
}

.tool-link {
  display: block;
  height: 100%;
  text-decoration: none;
}

.tool-link:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 3px;
}

.tool-tile {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  height: 100%;
  padding: 20px;
  transition: border-color 0.2s ease;
}

.tool-link:hover .tool-tile {
  border-color: var(--er-gold);
}

.tool-icon {
  flex-shrink: 0;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border: 1px solid var(--er-line);
  background-color: var(--er-panel-2);
}

.tool-icon svg {
  width: 22px;
  height: 22px;
}

.tool-icon--gold { color: var(--er-gold-light); }
.tool-icon--error { color: var(--error); }
.tool-icon--warning { color: var(--warning); }
.tool-icon--success { color: var(--success); }

.tool-text {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}

.tool-name {
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 18px;
  color: var(--er-text);
}

.tool-desc {
  font-size: 15px;
  color: var(--er-muted);
}

/* ---------- Mobile ---------- */
@media (max-width: 900px) {
  .home-hero-copy {
    grid-template-columns: minmax(0, 1fr);
  }

  .counter-row,
  .counter-row--two {
    grid-template-columns: minmax(0, 1fr);
  }
}

@media (max-width: 767px) {
  .home-scene-placeholder {
    height: 520px;
  }
}

@media (max-width: 640px) {
  .home-main {
    padding: 0 16px 48px;
    gap: 32px;
  }

  .home-lead {
    font-size: 18px;
  }

  .stairs-panel {
    padding: 20px;
  }

  .home-hero-scene {
    --m3d-inset: 8px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tool-tile {
    transition: none;
  }
}
.home-today { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; margin-top: 28px; }
@media (min-width: 1024px) {
  .home-today { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: start; }
}
</style>
