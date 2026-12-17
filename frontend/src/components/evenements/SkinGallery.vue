<template>
  <EventPanel :id="`skins-${event.id}`" :title="revealed ? 'Les résultats du concours' : 'La galerie'" :badge="badge">
    <template v-if="data && voteOpen" #head>
      <div class="sg-myvotes" :aria-label="`Mes votes : ${data.myVotes.length} sur ${data.votesPerMember}`">
        <span class="sg-myvotes-label">Mes votes</span>
        <span v-for="i in data.votesPerMember" :key="i" class="sg-box" :class="{ 'is-used': i <= data.myVotes.length }" aria-hidden="true">{{ i <= data.myVotes.length ? '✓' : '' }}</span>
      </div>
    </template>

    <p v-if="loading && !data" class="sg-note">Chargement de la galerie…</p>
    <p v-else-if="loadError" class="sg-error" role="alert">{{ loadError }}</p>
    <template v-else-if="data">
      <p v-if="!data.items.length" class="sg-note">Aucun skin déposé pour l’instant.</p>

      <!-- Le podium, une fois les résultats publiés. -->
      <!-- Par équipes (lot 12.1, R3) : le classement des équipes, avec le détail de leurs skins. -->
      <ol v-if="revealed && data.teamTally?.length" class="sg-teams" aria-label="Le classement des équipes">
        <li v-for="row in data.teamTally" :key="row.teamId" class="sg-team-row" :class="{ 'is-first': row.place === 1 }">
          <span v-if="row.place" class="sg-place sg-place--inline" :class="`sg-place--${row.place}`">{{ placeText(row.place) }}</span>
          <span class="sg-team-name">{{ row.name }}</span>
          <span class="sg-team-skins">
            <button v-for="item in entriesOf(row)" :key="item.id" type="button" class="sg-team-thumb" :aria-label="`Agrandir le skin de ${item.author.pseudo} (${item.net} vote${item.net > 1 ? 's' : ''})`" @click="openAt(item)">
              <img :src="mediaUrl(item.thumbUrl)" alt="" loading="lazy" />
              <span class="sg-team-net" aria-hidden="true">{{ item.net }}</span>
            </button>
          </span>
          <span class="sg-score sg-team-score">{{ row.net }} vote{{ row.net > 1 ? 's' : '' }}</span>
        </li>
      </ol>
      <p v-if="data.teamsPending" class="sg-note">Les équipes seront tirées au sort parmi les skins déposés : la galerie se regroupe une fois les équipes annoncées.</p>

      <ol v-if="revealed && podium.length && !teamMode" class="sg-podium" aria-label="Le podium du concours">
        <li v-for="item in podium" :key="item.id" class="sg-step" :class="`sg-step--${item.place}`">
          <button type="button" class="sg-step-img" :aria-label="`Agrandir le skin de ${item.author.pseudo}`" @click="openAt(item)">
            <img :src="mediaUrl(item.thumbUrl)" alt="" loading="lazy" />
          </button>
          <span class="sg-step-who"><PersonName :person="item.author" :laurels="laurels" :head="false" /></span>
          <span class="sg-step-votes">{{ item.net }} vote{{ item.net > 1 ? 's' : '' }}</span>
          <span class="sg-step-base" aria-hidden="true">{{ item.place }}</span>
        </li>
      </ol>

      <template v-for="g in groups" :key="g.team?.id ?? 'all'">
      <h3 v-if="teamMode" class="sg-group" :class="{ 'is-mine': g.mine }">{{ g.team ? g.team.name : 'Sans équipe' }}<span v-if="g.mine" class="sg-group-mine"> · ton équipe</span></h3>
      <ul v-if="g.items.length" class="sg-grid">
        <li v-for="item in g.items" :key="item.id" class="sg-item" :class="{ 'is-mine': item.mine, 'is-voted': item.myVote, 'is-out': item.disqualified }">
          <button type="button" class="sg-img" :aria-label="`Agrandir le skin de ${item.author.pseudo}`" @click="openAt(item)">
            <img :src="mediaUrl(item.thumbUrl)" alt="" loading="lazy" />
            <span v-if="revealed && item.place" class="sg-place" :class="`sg-place--${item.place}`">{{ placeText(item.place) }}</span>
          </button>
          <div class="sg-meta">
            <span class="sg-author"><PersonName :person="item.author" :laurels="laurels" :head="false" /></span>
            <span v-if="item.title" class="sg-title">{{ item.title }}</span>
            <template v-if="revealed">
              <span class="sg-score">{{ item.net }} vote{{ item.net > 1 ? 's' : '' }}<template v-if="item.penalty"> ({{ item.votes }} − {{ item.penalty }})</template></span>
              <span v-if="item.penalty && item.penaltyReason" class="sg-penalty">−{{ item.penalty }} : {{ item.penaltyReason }}</span>
            </template>
          </div>
          <span v-if="item.disqualified" class="sg-flag">Exclu</span>
          <span v-else-if="item.mine" class="sg-flag sg-flag--mine">Ton skin</span>
          <span v-else-if="item.teammate" class="sg-flag sg-flag--mine">Ton coéquipier</span>
          <button
            v-else-if="voteOpen"
            type="button"
            class="sg-vote"
            :class="{ 'is-on': item.myVote }"
            :aria-pressed="String(item.myVote)"
            :disabled="busy || (!item.myVote && full)"
            @click="toggle(item)"
          >
            {{ item.myVote ? '✓ Mon vote' : 'Voter' }}
          </button>
        </li>
      </ul>
      </template>
      <p v-if="teamMode && voteOpen" class="sg-note">On ne vote ni pour soi ni pour ses coéquipiers. Le score d’une équipe est la somme des votes de ses skins.</p>
      <p v-if="voteOpen && full" class="sg-note">Tu as donné tes {{ data.votesPerMember }} votes. Retire un vote pour en donner un autre.</p>
      <p v-if="!revealed && data.items.length" class="sg-note">Les votes restent secrets jusqu’aux résultats.</p>
      <p class="sg-error" aria-live="polite">{{ error }}</p>
    </template>

    <Teleport to="body">
      <div v-if="viewing" class="sg-lightbox" role="dialog" aria-modal="true" :aria-label="`Skin de ${viewing.author.pseudo}`" @click.self="close" @keydown="onKey">
        <figure class="sg-figure">
          <img :src="mediaUrl(viewing.url)" :alt="`Skin de ${viewing.author.pseudo}${viewing.title ? ` : ${viewing.title}` : ''}`" />
          <figcaption>{{ viewing.author.pseudo }}<template v-if="viewing.title"> · {{ viewing.title }}</template></figcaption>
        </figure>
        <button ref="closeRef" type="button" class="sg-lb-btn sg-lb-close" aria-label="Fermer" @click="close">✕</button>
        <button v-if="data.items.length > 1" type="button" class="sg-lb-btn sg-lb-prev" aria-label="Skin précédent" @click="step(-1)">‹</button>
        <button v-if="data.items.length > 1" type="button" class="sg-lb-btn sg-lb-next" aria-label="Skin suivant" @click="step(1)">›</button>
      </div>
    </Teleport>
  </EventPanel>
</template>

<script setup>
// La galerie du concours de skin (spec 12, § 9.4 ; maquette Q3) : les vignettes en 4:5, « Voter »
// et « ✓ Mon vote », « Ton skin » sur le sien, les cases « Mes votes ». Les compteurs ne sont
// envoyés par le serveur qu'après les résultats : alors, le podium et les votes nets (avec la
// pénalité et sa raison). Un clic agrandit le skin (visionneuse au clavier : flèches, Échap).
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import EventPanel from './EventPanel.vue';
import PersonName from './PersonName.vue';
import { eventsError, skins } from '@/services/eventsApi';
import { mediaUrl, placeText } from '@/utils/events';
import { skinsByTeam } from '@/utils/eventsTeams';

const props = defineProps({
  event: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});

const data = ref(null);
const loading = ref(false);
const loadError = ref('');
const error = ref('');
const busy = ref(false);
const viewing = ref(null);
const closeRef = ref(null);
let opener = null;

const voteOpen = computed(() => Boolean(data.value?.voteOpen));
const revealed = computed(() => Boolean(data.value?.revealed));
const full = computed(() => data.value && data.value.myVotes.length >= data.value.votesPerMember);
const badge = computed(() => (data.value ? `${data.value.items.length} skin${data.value.items.length > 1 ? 's' : ''} en lice` : ''));
const teamMode = computed(() => Boolean(data.value?.items.some((i) => i.team)));
const groups = computed(() => (teamMode.value ? skinsByTeam(data.value.items) : [{ team: null, items: data.value?.items ?? [], mine: false }]));
const entriesOf = (row) => row.entries.map((id) => data.value.items.find((i) => i.id === id)).filter(Boolean);
const podium = computed(() => {
  const byPlace = (p) => data.value.items.find((i) => i.place === p);
  return [2, 1, 3].map(byPlace).filter(Boolean);
});

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    data.value = await skins.list(props.event.slug);
  } catch (e) {
    loadError.value = eventsError(e, 'La galerie ne répond pas.');
  } finally {
    loading.value = false;
  }
}

async function toggle(item) {
  busy.value = true;
  error.value = '';
  try {
    data.value = item.myVote ? await skins.unvote(props.event.slug, item.id) : await skins.vote(props.event.slug, item.id);
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}

async function openAt(item) {
  opener = document.activeElement;
  viewing.value = item;
  await nextTick();
  closeRef.value?.focus();
}
function close() {
  viewing.value = null;
  opener?.focus?.();
}
function step(delta) {
  const list = data.value.items;
  const i = list.findIndex((x) => x.id === viewing.value.id);
  viewing.value = list[(i + delta + list.length) % list.length];
}
function onKey(e) {
  if (e.key === 'Escape') close();
  else if (e.key === 'ArrowLeft') step(-1);
  else if (e.key === 'ArrowRight') step(1);
}
const onDocKey = (e) => { if (viewing.value && !e.defaultPrevented && e.target === document.body) onKey(e); };

onMounted(() => {
  load();
  document.addEventListener('keydown', onDocKey);
});
onBeforeUnmount(() => document.removeEventListener('keydown', onDocKey));

defineExpose({ load });
</script>

<style scoped>
.sg-myvotes { display: inline-flex; align-items: center; gap: 6px; }
.sg-myvotes-label { font-size: 12px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.sg-box { display: grid; place-items: center; width: 22px; height: 22px; border: 1px solid var(--er-gold); font-size: 13px; color: var(--er-on-gold); }
.sg-box.is-used { background: var(--er-gold); }
.sg-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 18px; margin: 0; padding: 0; list-style: none; }
.sg-item { display: flex; flex-direction: column; gap: 10px; padding: 10px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.sg-item.is-voted { border-color: var(--er-gold); }
.sg-item.is-mine { border-color: var(--er-gold-light); border-style: dashed; }
.sg-item.is-out { opacity: .55; }
.sg-img { position: relative; display: block; aspect-ratio: 4 / 5; padding: 0; overflow: hidden; border: 0; background: var(--er-panel-2); cursor: zoom-in; }
.sg-img img { width: 100%; height: 100%; object-fit: cover; transition: transform .2s ease; }
.sg-img:hover img, .sg-img:focus-visible img { transform: scale(1.04); }
.sg-img:focus-visible { outline: 2px solid var(--er-gold); outline-offset: 2px; }
.sg-place { position: absolute; top: 6px; left: 6px; padding: 2px 8px; font-size: 13px; font-weight: 700; background: var(--er-panel-2); color: var(--er-text); }
.sg-place--1 { background: var(--er-medal-gold); color: var(--er-on-gold); }
.sg-place--2 { background: var(--er-medal-silver); color: var(--er-on-gold); }
.sg-place--3 { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.sg-meta { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.sg-author { font-size: 17px; font-weight: 700; color: var(--er-text); }
.sg-title { font-size: 14px; font-style: italic; color: var(--er-text-soft); }
.sg-score { font-size: 14px; font-weight: 700; color: var(--er-gold-pale); }
.sg-penalty { font-size: 12px; color: var(--er-red-bright); }
.sg-flag { align-self: flex-start; padding: 4px 10px; border: 1px solid var(--er-red-bright); font-size: 13px; color: var(--er-red-bright); }
.sg-flag--mine { border-color: var(--er-gold-light); color: var(--er-gold-light); }
.sg-vote { min-height: 40px; border: 1px solid var(--er-gold); background: transparent; color: var(--er-gold-pale); font: inherit; font-weight: 700; cursor: pointer; }
.sg-vote:hover:not(:disabled), .sg-vote:focus-visible { background: color-mix(in srgb, var(--er-gold) 15%, transparent); outline: none; }
.sg-vote.is-on { background: var(--er-gold); color: var(--er-on-gold); }
.sg-vote:disabled { opacity: .45; cursor: not-allowed; }
.sg-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.sg-teams { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.sg-team-row { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 10px 12px; border: 1px solid var(--er-line); }
.sg-team-row.is-first { border-color: var(--er-medal-gold); background: color-mix(in srgb, var(--er-medal-gold) 8%, transparent); }
.sg-place--inline { position: static; }
.sg-team-name { flex: 1; min-width: 140px; font-family: var(--er-font-display); font-size: 17px; font-weight: 700; color: var(--er-gold-pale); }
.sg-team-skins { display: flex; gap: 6px; }
.sg-team-thumb { position: relative; width: 48px; aspect-ratio: 4 / 5; padding: 0; border: 1px solid var(--er-line); background: none; cursor: pointer; }
.sg-team-thumb img { display: block; width: 100%; height: 100%; object-fit: cover; }
.sg-team-thumb:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.sg-team-net { position: absolute; right: 0; bottom: 0; padding: 0 4px; font-size: 11px; font-weight: 700; background: var(--er-bg); color: var(--er-gold-pale); }
.sg-team-score { white-space: nowrap; }
.sg-group { margin: 6px 0 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold); }
.sg-group.is-mine { color: var(--er-gold-light); }
.sg-group-mine { letter-spacing: .06em; text-transform: none; font-family: var(--er-font-body); font-weight: 400; }
.sg-error { margin: 0; font-size: 14px; color: var(--er-red-bright); }
.sg-error:empty { display: none; }

/* Le podium : trois marches en fausse 3D (2e, 1er, 3e). */
.sg-podium { display: grid; grid-template-columns: repeat(3, minmax(0, 240px)); justify-content: center; align-items: end; gap: 14px; margin: 0 0 8px; padding: 0; list-style: none; }
.sg-step { display: flex; flex-direction: column; align-items: center; gap: 6px; }
.sg-step-img { width: 100%; aspect-ratio: 4 / 5; padding: 0; overflow: hidden; border: 2px solid var(--er-medal-bronze); background: var(--er-panel-2); cursor: zoom-in; }
.sg-step--1 .sg-step-img { border-color: var(--er-medal-gold); }
.sg-step--2 .sg-step-img { border-color: var(--er-medal-silver); }
.sg-step-img img { width: 100%; height: 100%; object-fit: cover; }
.sg-step-who { font-weight: 700; color: var(--er-text); }
.sg-step-votes { font-size: 13px; color: var(--er-gold-pale); }
.sg-step-base { display: grid; place-items: center; width: 100%; font-family: var(--er-font-display); font-size: 26px; font-weight: 700; color: var(--er-on-gold); background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); box-shadow: inset 0 -6px 0 color-mix(in srgb, var(--er-bg) 30%, transparent); }
.sg-step--1 .sg-step-base { height: 70px; }
.sg-step--2 .sg-step-base { height: 50px; background: linear-gradient(180deg, var(--er-medal-silver), color-mix(in srgb, var(--er-medal-silver) 70%, var(--er-bg))); }
.sg-step--3 .sg-step-base { height: 36px; background: linear-gradient(180deg, var(--er-medal-bronze), color-mix(in srgb, var(--er-medal-bronze) 70%, var(--er-bg))); }

/* La visionneuse, posée sur le body (jamais dans un conteneur à filtre). */
.sg-lightbox { position: fixed; inset: 0; z-index: 1000; display: grid; place-items: center; padding: 40px 60px; background: var(--er-overlay); }
.sg-figure { display: flex; flex-direction: column; align-items: center; gap: 10px; max-width: 100%; max-height: 100%; margin: 0; }
.sg-figure img { max-width: min(90vw, 900px); max-height: 80vh; object-fit: contain; border: 1px solid var(--er-gold); }
.sg-figure figcaption { color: var(--er-text); font-weight: 700; }
.sg-lb-btn { position: absolute; display: grid; place-items: center; width: 44px; height: 44px; border: 1px solid var(--er-gold); background: var(--er-bg); color: var(--er-gold-pale); font-size: 24px; cursor: pointer; }
.sg-lb-btn:focus-visible { outline: 2px solid var(--er-gold-light); outline-offset: 2px; }
.sg-lb-close { top: 16px; right: 16px; font-size: 18px; }
.sg-lb-prev { left: 12px; top: 50%; transform: translateY(-50%); }
.sg-lb-next { right: 12px; top: 50%; transform: translateY(-50%); }
@media (max-width: 640px) {
  .sg-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  .sg-podium { gap: 8px; }
  .sg-lightbox { padding: 60px 10px; }
}
/* Sur téléphone, un skin par ligne : on doit pouvoir le juger sans l'ouvrir. */
@media (max-width: 480px) {
  .sg-grid { grid-template-columns: minmax(0, 1fr); gap: 14px; }
}
@media (prefers-reduced-motion: reduce) {
  .sg-img img { transition: none; }
  .sg-img:hover img, .sg-img:focus-visible img { transform: none; }
}
</style>
