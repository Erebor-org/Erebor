<template>
  <FramePanel as="section" variant="pierre" still class="mp-card ehc" aria-labelledby="ehc-title">
    <div class="ehc-head">
      <h2 id="ehc-title" class="ehc-h2">{{ mine ? 'Mes' : 'Ses' }} événements</h2>
      <RouterLink to="/evenements/classement" class="pf-btn pf-btn--sm">Le classement</RouterLink>
    </div>

    <p v-if="error" class="pf-callout pf-callout--error" role="alert">{{ error }}</p>
    <p v-else-if="!data" class="pf-note">Chargement des événements…</p>

    <template v-else>
      <!-- Le classement : la saison en cours, puis depuis toujours -->
      <div class="ehc-standings">
        <div class="ehc-standing" :class="{ 'is-empty': !data.standing }">
          <span class="ehc-kicker">Saison {{ data.season }}</span>
          <template v-if="data.standing">
            <strong class="ehc-rank">
              <span class="ehc-medal" :class="`ehc-medal--${medal(data.standing.rank)}`" aria-hidden="true" />
              {{ placeText(data.standing.rank) }} <small>sur {{ data.standing.of }}</small>
            </strong>
            <span class="ehc-figures">{{ figures(data.standing) }}</span>
          </template>
          <span v-else class="ehc-figures">Pas encore classé cette saison : un événement joué suffit.</span>
        </div>
        <div v-if="showAllTime" class="ehc-standing ehc-standing--all">
          <span class="ehc-kicker">Depuis toujours</span>
          <strong class="ehc-rank">{{ placeText(data.allTime.rank) }} <small>sur {{ data.allTime.of }}</small></strong>
          <span class="ehc-figures">{{ figures(data.allTime) }}</span>
        </div>
      </div>

      <!-- Inscrit à venir -->
      <div v-if="data.upcoming.length" class="ehc-block">
        <h3 class="ehc-h3">À venir</h3>
        <ul class="ehc-list">
          <li v-for="e in data.upcoming" :key="e.id" class="ehc-row">
            <EventIllustration class="ehc-thumb" :illustration="e.illustration" :type="e.type" :icon-size="22" />
            <span class="ehc-main">
              <RouterLink :to="`/evenements/${e.slug}`" class="ehc-title">{{ e.title }}</RouterLink>
              <span class="ehc-line">{{ e.typeLabel }} · {{ atText(e.startsAt) }}</span>
            </span>
            <span class="ehc-state" :class="{ 'is-wait': e.status === 'WAITLIST' }">{{ e.status === 'WAITLIST' ? 'Liste d’attente' : 'Inscrit' }}</span>
          </li>
        </ul>
      </div>

      <!-- Les participations passées -->
      <div class="ehc-block">
        <h3 class="ehc-h3">Participations <span v-if="data.history.length" class="ehc-count">{{ data.history.length }}</span></h3>
        <p v-if="!data.history.length" class="pf-note">
          Aucune participation pour l’instant.
          <RouterLink v-if="mine" to="/evenements" class="ehc-more">Voir les événements</RouterLink>
        </p>
        <ul v-else class="ehc-list">
          <li v-for="e in shown" :key="e.id" class="ehc-row" :class="{ 'is-absent': !e.present }">
            <EventIllustration class="ehc-thumb" :illustration="e.illustration" :type="e.type" :icon-size="22" />
            <span class="ehc-main">
              <RouterLink :to="`/evenements/${e.slug}`" class="ehc-title">{{ e.title }}</RouterLink>
              <span class="ehc-line">
                {{ e.typeLabel }} · {{ dateText(e.startsAt) }}<template v-if="!e.countsForSeason"> · hors saison</template>
              </span>
              <span v-if="e.team" class="ehc-line ehc-team">{{ withText(e.team) }}</span>
              <span v-if="e.kamasWon || e.itemsWon" class="ehc-won">
                <template v-if="e.kamasWon"><KamasIcon :size="13" /> {{ kamas(e.kamasWon) }}</template>
                <template v-if="e.kamasWon && e.itemsWon"> · </template>
                <template v-if="e.itemsWon">{{ e.itemsWon }}</template>
              </span>
            </span>
            <span class="ehc-result">
              <strong v-if="!e.present" class="ehc-place ehc-place--absent">Absent</strong>
              <strong v-else-if="e.place" class="ehc-place" :class="`ehc-place--${medal(e.place)}`">{{ placeText(e.place) }}<small v-if="e.participants"> / {{ e.participants }}</small></strong>
              <strong v-else class="ehc-place ehc-place--plain">Présent</strong>
              <span v-if="e.present" class="ehc-pts">{{ e.points }} pt{{ e.points > 1 ? 's' : '' }}</span>
            </span>
          </li>
        </ul>
        <button v-if="data.history.length > LIMIT" type="button" class="ehc-toggle" :aria-expanded="all ? 'true' : 'false'" @click="all = !all">
          {{ all ? 'Voir moins' : `Voir les ${data.history.length} participations` }}
        </button>
      </div>
    </template>
  </FramePanel>
</template>

<script setup>
// Le profil (lot 12) : le classement des événements de la saison et depuis toujours, les
// inscriptions à venir et les participations passées (place, points, gains, absences). Les
// données viennent de GET /events/history, déjà publiques entre membres.
import { computed, ref, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import EventIllustration from '@/components/evenements/EventIllustration.vue';
import KamasIcon from '@/components/evenements/KamasIcon.vue';
import { events } from '@/services/eventsApi';
import { atText, kamas, placeText } from '@/utils/events';
import { withText } from '@/utils/eventsTeams';

const props = defineProps({
  /** Le personnage principal du membre dont on lit le profil ; null pour le mien. */
  characterId: { type: Number, default: null },
  /** La lecture des données (remplacée dans les tests). */
  fetcher: { type: Function, default: (who) => events.history(who) },
});

const LIMIT = 6;
const data = ref(null);
const error = ref('');
const all = ref(false);
const mine = computed(() => props.characterId === null);
// « Depuis toujours » ne répète pas la saison quand il n'y en a encore qu'une.
const showAllTime = computed(() => {
  const { standing, allTime } = data.value ?? {};
  if (!allTime) return false;
  return !standing || ['rank', 'of', 'points', 'participations'].some((k) => standing[k] !== allTime[k]);
});
const shown = computed(() => (all.value ? data.value.history : data.value.history.slice(0, LIMIT)));

const medal = (rank) => ({ 1: 'gold', 2: 'silver', 3: 'bronze' })[rank] ?? 'plain';
const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
function figures(s) {
  const parts = [plural(s.points, 'pt'), plural(s.participations, 'événement')];
  if (s.wins) parts.push(plural(s.wins, 'victoire'));
  if (s.podiums) parts.push(plural(s.podiums, 'podium'));
  if (s.kamas) parts.push(`${kamas(s.kamas)} kamas gagnés`);
  return parts.join(' · ');
}
const DATE = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', day: 'numeric', month: 'short', year: 'numeric' });
const dateText = (iso) => (iso ? DATE.format(new Date(iso)) : '');

async function load() {
  data.value = null;
  error.value = '';
  all.value = false;
  try {
    data.value = await props.fetcher(props.characterId ? { character: props.characterId } : {});
  } catch {
    error.value = 'Les événements n’ont pas pu être chargés. Recharge la page.';
  }
}
watch(() => props.characterId, load, { immediate: true });
</script>

<style scoped>
/* Les mêmes en-têtes que les autres cartes du profil (styles de ProfileView, non partagés). */
.ehc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; margin-bottom: 16px; }
.ehc-h2 { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.ehc-standings { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
.ehc-standing {
  display: flex; flex-direction: column; gap: 4px; padding: 12px 14px;
  border: 1px solid var(--er-line); background: rgba(0, 0, 0, .25);
}
.ehc-standing:first-child:not(.is-empty) { border-color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
.ehc-kicker { font-size: 12px; letter-spacing: .08em; text-transform: uppercase; color: var(--er-muted); }
.ehc-rank { display: flex; align-items: center; gap: 8px; font-family: var(--er-font-display); font-size: 26px; font-weight: 700; color: var(--er-gold-pale); line-height: 1.1; }
.ehc-rank small { font-family: var(--er-font-body); font-size: 14px; font-weight: 400; color: var(--er-text-soft); }
.ehc-standing--all .ehc-rank { font-size: 20px; color: var(--er-text); }
.ehc-figures { font-size: 14px; color: var(--er-text-soft); }
.ehc-medal { width: 12px; height: 12px; transform: rotate(45deg); border: 1px solid var(--er-line); }
.ehc-medal--gold { background: var(--er-medal-gold); border-color: transparent; }
.ehc-medal--silver { background: var(--er-medal-silver); border-color: transparent; }
.ehc-medal--bronze { background: var(--er-medal-bronze); border-color: transparent; }

.ehc-block { margin-top: 18px; }
.ehc-h3 { display: flex; align-items: center; gap: 8px; margin: 0 0 6px; font-family: var(--er-font-display); font-size: 16px; font-weight: 600; color: var(--er-gold-pale); }
.ehc-count { padding: 0 7px; border: 1px solid var(--er-line); font-family: var(--er-font-body); font-size: 12px; color: var(--er-muted); }
.ehc-list { margin: 0; padding: 0; list-style: none; }
.ehc-row { display: grid; grid-template-columns: 44px minmax(0, 1fr) auto; align-items: center; gap: 12px; padding: 9px 0; border-bottom: 1px solid var(--er-line-soft); }
.ehc-row:last-child { border-bottom: 0; }
.ehc-thumb { width: 44px; height: 44px; border: 1px solid var(--er-line); overflow: hidden; }
.ehc-thumb :deep(img) { width: 100%; height: 100%; object-fit: cover; }
.ehc-main { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.ehc-title { color: var(--er-text); font-weight: 600; text-decoration: none; overflow-wrap: anywhere; }
.ehc-title:hover { color: var(--er-gold-pale); text-decoration: underline; }
.ehc-line { font-size: 13px; color: var(--er-muted); }
.ehc-team { color: var(--er-text-soft); }
.ehc-won { display: inline-flex; align-items: center; gap: 4px; flex-wrap: wrap; font-size: 13px; color: var(--er-gold-light); }
.ehc-result { display: flex; flex-direction: column; align-items: flex-end; gap: 2px; text-align: right; }
.ehc-place { font-family: var(--er-font-display); font-size: 17px; color: var(--er-text); white-space: nowrap; }
.ehc-place small { font-family: var(--er-font-body); font-size: 12px; font-weight: 400; color: var(--er-muted); }
.ehc-place--gold { color: var(--er-medal-gold); }
.ehc-place--silver { color: var(--er-medal-silver); }
.ehc-place--bronze { color: var(--er-medal-bronze); }
.ehc-place--absent, .ehc-place--plain { font-family: var(--er-font-body); font-size: 14px; }
.ehc-place--absent { color: var(--er-red-bright); }
.ehc-pts { font-size: 13px; color: var(--er-text-soft); }
.ehc-row.is-absent .ehc-title { color: var(--er-text-soft); }
.ehc-state { padding: 3px 9px; border: 1px solid color-mix(in srgb, var(--er-gold) 50%, transparent); font-size: 13px; color: var(--er-gold-pale); white-space: nowrap; }
.ehc-state.is-wait { border-color: var(--er-line); color: var(--er-muted); }
.ehc-more { margin-left: 6px; color: var(--er-gold); }
.ehc-toggle {
  min-height: 40px; margin-top: 8px; padding: 0 12px; border: 1px solid var(--er-line); background: transparent;
  color: var(--er-gold-pale); font: inherit; font-size: 14px; cursor: pointer;
}
.ehc-toggle:hover { border-color: var(--er-gold); }
.ehc-title:focus-visible, .ehc-toggle:focus-visible, .ehc-more:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

@media (max-width: 480px) {
  .ehc-h2 { font-size: 20px; }
  .ehc-row { grid-template-columns: 36px minmax(0, 1fr) auto; gap: 10px; }
  .ehc-thumb { width: 36px; height: 36px; }
  .ehc-rank { font-size: 22px; }
}
</style>
