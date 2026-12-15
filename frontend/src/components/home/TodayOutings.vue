<template>
  <FramePanel variant="gradient" class="to" aria-labelledby="to-title">
    <div class="to-head">
      <h2 id="to-title" class="to-title">Les sorties du jour</h2>
      <span v-if="items.length" class="tv-tag">{{ items.length }} aujourd’hui</span>
    </div>

    <div class="en-seg to-filters" role="group" aria-label="Filtrer les sorties">
      <button v-for="f in FILTERS" :key="f.key" type="button" :aria-pressed="filter === f.key ? 'true' : 'false'" @click="filter = f.key">{{ f.label }}</button>
    </div>

    <p v-if="sealed" class="to-state" role="status">Scellé le temps de ta partie d’Erebordle : les sorties reviennent dès qu’elle se termine.</p>
    <p v-else-if="loading" class="to-state">Chargement des sorties…</p>
    <p v-else-if="error" class="to-state" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>
    <div v-else-if="!shown.length" class="to-empty">
      <p class="to-state">{{ items.length ? 'Aucune sortie ne correspond à ce filtre.' : 'Personne n’a encore prévu de sortie aujourd’hui.' }}</p>
      <ButtonRoyal v-if="!items.length" to="/entraide/poster" size="sm">Poster une demande</ButtonRoyal>
    </div>

    <ul v-else class="to-list">
      <li v-for="r in shown" :key="r.id" class="to-row" :class="{ 'is-mine': r.mine }">
        <span class="to-time">
          <strong>{{ r.when.time }}</strong>
          <small>aujourd’hui</small>
        </span>
        <span class="to-visual" :class="{ 'is-icon': !r.image }">
          <img v-if="r.image" :src="r.image" alt="" loading="lazy" width="48" height="48" />
          <TypeIcon v-else :icon="typeOf(r.type)?.icon || 'other'" :size="24" />
        </span>
        <span class="to-body">
          <span class="to-kicker">{{ r.typeLabel }}</span>
          <strong class="to-name">{{ r.title }}</strong>
          <span class="to-meta">{{ meta(r) }}</span>
          <span class="to-slots">
            <PlacesBar :accepted="r.slots.accepted" :total="r.slots.total" />
            <small>{{ r.slots.accepted }} / {{ places(r.slots.total) }}</small>
          </span>
        </span>
        <span class="to-side">
          <span v-if="r.match" class="to-match"><StateIcon icon="check" :size="12" /> {{ r.match }}</span>
          <RouterLink v-if="r.mine" :to="link(r)" class="to-btn to-btn--mine">Ma demande</RouterLink>
          <RouterLink v-else-if="r.joined" :to="link(r)" class="to-btn to-btn--quiet">Inscrit</RouterLink>
          <span v-else-if="r.status === 'COMPLETE'" class="to-btn to-btn--full">Complète</span>
          <RouterLink v-else :to="link(r)" class="to-btn to-btn--go">Je viens</RouterLink>
        </span>
      </li>
    </ul>

    <div class="to-foot">
      <RouterLink to="/entraide" class="tv-link">Voir tout le tableau d’entraide →</RouterLink>
      <RouterLink to="/entraide/poster" class="to-btn to-btn--quiet">+ Poster une demande</RouterLink>
    </div>
  </FramePanel>
</template>

<script setup>
// « Les sorties du jour » de l'accueil (spec 10.1, § 9 ; maquette retours-accueil) : les demandes
// d'entraide datées d'aujourd'hui (heure de Paris), ouvertes ou complètes, les miennes comprises,
// triées par heure ; « dès que possible » n'y figure pas. Le serveur donne l'heure de Paris et
// « ce soir » (18 h et après). « Je viens » ouvre la demande pour choisir son personnage
// (décision 3 du 15 décembre). Quand les événements de guilde existeront, ils s'ajouteront ici.
import { computed, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import PlacesBar from '@/components/entraide/PlacesBar.vue';
import { entraideError, helpRequests } from '@/services/entraideApi';
import { places, typeOf } from '@/utils/entraide';
import { isSealedError } from '@/utils/taverneSeal';
import '@/components/entraide/entraide.css';
import '@/components/taverne/taverne.css';

const FILTERS = [
  { key: 'all', label: 'Tout' },
  { key: 'match', label: 'Me correspond' },
  { key: 'evening', label: 'Ce soir' },
];

const items = ref([]);
const loading = ref(true);
const error = ref('');
const sealed = ref(false);
const filter = ref('all');

const shown = computed(() => items.value.filter((r) => {
  if (filter.value === 'match') return !!r.match;
  if (filter.value === 'evening') return r.when.evening;
  return true;
}));

const link = (r) => `/entraide/demandes/${r.id}`;
function meta(r) {
  const author = r.author?.character?.pseudo || r.author?.pseudo;
  return [...r.tags.map((t) => t.label), author].filter(Boolean).join(' · ');
}

async function load() {
  loading.value = true;
  error.value = '';
  sealed.value = false;
  try {
    items.value = (await helpRequests.board({ when: 'TODAY', includeMine: 1 })).items.filter((r) => r.when?.time);
  } catch (e) {
    if (isSealedError(e)) sealed.value = true;
    else error.value = entraideError(e, 'Impossible de charger les sorties du jour.');
  } finally {
    loading.value = false;
  }
}
onMounted(load);
defineExpose({ load });
</script>

<style scoped>
.to { display: flex; flex-direction: column; gap: 14px; padding: 20px; }
.to-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.to-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; color: var(--er-gold-pale); }
.to-filters { align-self: flex-start; }
.to-state { margin: 0; color: var(--er-text-soft); }
.to-empty { display: flex; flex-direction: column; align-items: flex-start; gap: 12px; }
.to-list { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.to-row { display: grid; grid-template-columns: 64px 48px minmax(0, 1fr) auto; align-items: center; gap: 14px; padding: 12px 14px; border: 1px solid var(--er-line-soft); background: color-mix(in srgb, var(--er-bg) 45%, transparent); }
.to-row.is-mine { border-color: var(--er-gold); }
.to-time { display: flex; flex-direction: column; align-items: center; }
.to-time strong { font-family: var(--er-font-display); font-size: 20px; color: var(--er-gold-pale); }
.to-time small { font-size: 12px; color: var(--er-faint); }
.to-visual { display: grid; place-items: center; width: 48px; height: 48px; border: 1px solid var(--er-line-soft); background: var(--er-panel-2); }
.to-visual img { width: 44px; height: 44px; object-fit: contain; }
.to-body { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.to-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.to-name { font-size: 16px; color: var(--er-text); }
.to-meta { font-size: 14px; color: var(--er-muted); }
.to-slots { display: flex; align-items: center; gap: 8px; max-width: 220px; font-size: 13px; color: var(--er-faint); }
.to-slots :deep(.places-bar), .to-slots > :first-child { flex: 1; }
.to-side { display: flex; flex-direction: column; align-items: flex-end; gap: 8px; }
.to-match { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border: 1px solid var(--er-gold); font-size: 12px; color: var(--er-gold-pale); white-space: nowrap; }
.to-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 0 16px; border: 1px solid var(--er-line); font-weight: 700; font-size: 15px; color: var(--er-text); text-decoration: none; white-space: nowrap; }
.to-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.to-btn--go { border-color: var(--er-gold); background: var(--er-gold); color: var(--er-on-gold); }
.to-btn--mine { border-color: var(--er-gold); color: var(--er-gold-pale); }
.to-btn--full { color: var(--er-faint); }
.to-btn--quiet { font-weight: 500; }
.to-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }

@media (max-width: 640px) {
  .to { padding: 16px; }
  .to-row { grid-template-columns: 52px minmax(0, 1fr); grid-template-areas: 'time body' 'side side'; gap: 10px; }
  .to-time { grid-area: time; }
  .to-visual { display: none; }
  .to-body { grid-area: body; }
  .to-side { grid-area: side; flex-direction: row; justify-content: space-between; align-items: center; }
}
</style>
