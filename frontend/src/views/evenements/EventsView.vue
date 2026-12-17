<template>
  <div class="en-page ev-page">
    <header class="ev-header">
      <div>
        <Kicker size="lg">La vie de la guilde</Kicker>
        <h1 class="tv-h1 er-carved">Les événements d’Erebor</h1>
        <p class="tv-intro">
          Un événement par mois environ : quiz, concours de skin, tournois, Loto Skeunk, courses d’orientation… Inscris-toi avec ton
          personnage principal, suis la cagnotte et grimpe au classement de la saison.
        </p>
      </div>
      <div class="en-seg ev-filters" role="group" aria-label="Afficher">
        <button
          v-for="f in FILTERS"
          :key="f.key"
          type="button"
          :aria-pressed="String(filter.key === f.key)"
          @click="setFilter(f.key)"
        >
          {{ f.label }} <span class="ev-filter-count">{{ countOf(f) }}</span>
        </button>
      </div>
    </header>

    <div class="tv-layout ev-layout">
      <div class="ev-main">
        <p v-if="loading && !overview" class="tv-state">Chargement des événements…</p>
        <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>

        <template v-else-if="overview">
          <p v-if="totalCount === 0" class="ev-empty">
            Aucun événement pour l’instant. Le premier sera annoncé ici et dans le salon #évènements de Discord.
          </p>

          <NextEventHero v-if="hero && showsHero" :event="hero" :now="now" />

          <section v-if="shows('live') && live.length" class="ev-section" aria-labelledby="ev-live">
            <h2 id="ev-live" class="ev-section-title"><span class="ev-dot ev-dot--gold" aria-hidden="true" />En cours <span class="ev-count">{{ live.length }}</span></h2>
            <div class="ev-grid">
              <EventCard v-for="e in live" :key="e.id" :event="e" :now="now" :laurels="laurels" />
            </div>
          </section>

          <section v-if="shows('upcoming') && upcomingRest.length" class="ev-section" aria-labelledby="ev-upcoming">
            <h2 id="ev-upcoming" class="ev-section-title"><span class="ev-dot ev-dot--green" aria-hidden="true" />À venir <span class="ev-count">{{ overview.counts.upcoming }}</span></h2>
            <div class="ev-grid">
              <EventCard v-for="e in upcomingRest" :key="e.id" :event="e" :now="now" :laurels="laurels" />
            </div>
          </section>
          <p v-else-if="filter.key === 'a-venir' && !hero" class="ev-empty">Rien de prévu pour l’instant. Vote pour le prochain type d’événement, à droite.</p>
          <p v-if="filter.key === 'en-cours' && !live.length" class="ev-empty">Aucun événement en cours.</p>

          <section v-if="shows('done') && doneList.length" class="ev-section" aria-labelledby="ev-done">
            <h2 id="ev-done" class="ev-section-title"><span class="ev-dot ev-dot--muted" aria-hidden="true" />Terminés <span class="ev-count">{{ overview.counts.done }}</span></h2>
            <div class="ev-grid">
              <EventCard v-for="e in doneList" :key="e.id" :event="e" :now="now" :laurels="laurels" />
            </div>
            <button v-if="filter.key === 'tous' && overview.counts.done > doneList.length" type="button" class="tv-link ev-more" @click="setFilter('termines')">
              Voir les {{ overview.counts.done }} événements terminés →
            </button>
            <nav v-if="filter.key === 'termines' && archive && archive.pages > 1" class="ev-pages" aria-label="Pages des événements terminés">
              <ButtonRoyal variant="secondary" size="sm" :disabled="archive.page <= 1 || archiveLoading" @click="loadArchive(archive.page - 1)">← Plus récents</ButtonRoyal>
              <span class="ev-page-num">Page {{ archive.page }} sur {{ archive.pages }}</span>
              <ButtonRoyal variant="secondary" size="sm" :disabled="archive.page >= archive.pages || archiveLoading" @click="loadArchive(archive.page + 1)">Plus anciens →</ButtonRoyal>
            </nav>
          </section>
          <p v-else-if="filter.key === 'termines' && !archiveLoading" class="ev-empty">Aucun événement terminé pour l’instant.</p>
        </template>
      </div>

      <aside class="ev-aside" aria-label="La saison et la suite">
        <SeasonAside v-if="ranking" :ranking="ranking" :laurels="laurels" />
        <TypePollCard v-if="typePollLoaded" v-model:poll="typePoll" />
        <FramePanel v-if="manager" as="section" variant="pierre" still class="ev-manage" aria-labelledby="ev-manage-title">
          <div class="ev-manage-head">
            <h2 id="ev-manage-title" class="ev-manage-title">Tu animes ?</h2>
            <span class="ev-manage-role">{{ roleLabel }}</span>
          </div>
          <p class="ev-manage-text">Crée un événement, ouvre un sondage de date, suis la cagnotte et publie les résultats.</p>
          <ButtonRoyal to="/evenements/gestion">Gérer les événements</ButtonRoyal>
        </FramePanel>
      </aside>
    </div>
  </div>
</template>

<script setup>
// Les événements de guilde (spec 12, § 9.1 ; maquette Q1). Page vitrine : le prochain événement en
// grand, puis En cours, À venir et Terminés ; à droite, la saison, le vote du prochain type et,
// pour les animateurs, l'accès à la gestion. ?filtre= garde le filtre choisi.
import { computed, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import EventCard from '@/components/evenements/EventCard.vue';
import NextEventHero from '@/components/evenements/NextEventHero.vue';
import SeasonAside from '@/components/evenements/SeasonAside.vue';
import TypePollCard from '@/components/evenements/TypePollCard.vue';
import { useNow } from '@/composables/useNow';
import { events, eventsError, typePolls } from '@/services/eventsApi';
import { useAuthStore } from '@/stores/authStore';
import { FILTERS } from '@/utils/events';
import { canManageEvents } from '@/utils/navigation';
import '@/components/entraide/entraide.css';
import '@/components/taverne/taverne.css';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const now = useNow();

const overview = ref(null);
const archive = ref(null);
const ranking = ref(null);
const typePoll = ref(null);
const typePollLoaded = ref(false);
const loading = ref(false);
const archiveLoading = ref(false);
const error = ref('');

const filter = computed(() => FILTERS.find((f) => f.key === route.query.filtre) ?? FILTERS[0]);
const manager = computed(() => canManageEvents(auth.roles));
const roleLabel = computed(() => (auth.roles.includes('ROLE_ANIMATEUR') ? 'Animateur' : 'Table ronde'));
const laurels = computed(() => overview.value?.laurels ?? []);

const live = computed(() => overview.value?.live ?? []);
/** Le prochain événement en grand : le premier à venir qui n'est pas annulé. */
const hero = computed(() => (overview.value?.upcoming ?? []).find((e) => e.moment !== 'CANCELLED') ?? null);
const upcomingRest = computed(() => (overview.value?.upcoming ?? []).filter((e) => e.id !== hero.value?.id));
const doneList = computed(() => (filter.value.key === 'termines' ? archive.value?.items ?? [] : overview.value?.done ?? []));
const showsHero = computed(() => ['tous', 'a-venir'].includes(filter.value.key));
const shows = (group) => filter.value.group === null || filter.value.group === group;
const totalCount = computed(() => {
  const c = overview.value?.counts ?? {};
  return (c.upcoming ?? 0) + (c.live ?? 0) + (c.done ?? 0);
});
const countOf = (f) => (f.group ? overview.value?.counts?.[f.group] ?? '' : (overview.value ? totalCount.value : ''));

function setFilter(key) {
  router.replace({ query: { ...route.query, filtre: key === 'tous' ? undefined : key } });
}

async function load() {
  loading.value = true;
  error.value = '';
  try {
    overview.value = await events.overview();
  } catch (e) {
    error.value = eventsError(e, 'Les événements ne répondent pas. Réessaie dans un instant.');
  } finally {
    loading.value = false;
  }
  if (filter.value.key === 'termines') loadArchive(1);
}

async function loadArchive(page) {
  archiveLoading.value = true;
  try {
    archive.value = await events.group('done', page);
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    archiveLoading.value = false;
  }
}

// La colonne de droite se charge à part : une erreur n'y bloque pas la page.
async function loadAside() {
  const [r, p] = await Promise.allSettled([events.ranking(), typePolls.current()]);
  if (r.status === 'fulfilled') ranking.value = r.value;
  if (p.status === 'fulfilled') typePoll.value = p.value.poll;
  typePollLoaded.value = true;
}

watch(() => filter.value.key, (key) => {
  if (key === 'termines' && overview.value && !archive.value) loadArchive(1);
});

onMounted(() => {
  load();
  loadAside();
});
</script>

<style scoped>
.ev-page { max-width: 1440px; }
.ev-header { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 18px 32px; margin-bottom: 26px; }
.ev-filters { flex: none; margin-top: 8px; }
.ev-filter-count { margin-left: 4px; font-size: 12px; opacity: .8; }
.ev-layout { grid-template-columns: minmax(0, 1fr) 340px; }
.ev-main { display: flex; flex-direction: column; gap: 30px; min-width: 0; }
.ev-aside { display: flex; flex-direction: column; gap: 22px; }
.ev-section { display: flex; flex-direction: column; gap: 14px; }
.ev-section-title { display: flex; align-items: center; gap: 10px; margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-gold-pale); }
.ev-dot { width: 10px; height: 10px; border-radius: 50%; }
.ev-dot--gold { background: var(--er-gold); box-shadow: 0 0 8px var(--er-gold); }
.ev-dot--green { background: var(--er-el-air); }
.ev-dot--muted { background: var(--er-muted); }
.ev-count { padding: 0 7px; border: 1px solid var(--er-line); font-family: var(--er-font-body); font-size: 14px; font-weight: 700; color: var(--er-text-soft); }
.ev-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 18px; }
.ev-more { align-self: flex-start; font-size: 15px; }
.ev-pages { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
.ev-page-num { font-size: 14px; color: var(--er-text-soft); }
.ev-empty { margin: 0; padding: 18px 20px; border: 1px dashed var(--er-line); color: var(--er-text-soft); }
.ev-manage { display: flex; flex-direction: column; align-items: flex-start; gap: 12px; }
.ev-manage-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%; }
.ev-manage-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.ev-manage-role { padding: 2px 8px; border: 1px solid var(--er-line); font-size: 12px; color: var(--er-gold-light); }
.ev-manage-text { margin: 0; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
@media (max-width: 1100px) {
  .ev-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .ev-filters { width: 100%; }
  .ev-filters button { flex: 1; min-height: 44px; }
  .ev-grid { grid-template-columns: 1fr; }
  .ev-section-title { font-size: 21px; }
}
</style>
