<template>
  <div class="en-page">
    <header class="en-hero">
      <Kicker size="lg">Entraide</Kicker>
      <h1 class="en-h1 er-carved">L'annuaire</h1>
      <p class="en-intro">
        Choisis un objectif : l'annuaire te montre qui le fait passer, qui est partant, qui le cherche ou qui a le métier,
        d'après les fiches des membres.
      </p>
    </header>

    <EntraideTabs />

    <p v-if="baseError" class="en-state ed-gap" role="alert">{{ baseError }} <button type="button" class="pf-link" @click="loadBase">Réessayer</button></p>

    <div v-else class="ed-layout">
      <!-- À gauche : l'objectif et le moment -->
      <FramePanel as="section" variant="pierre" still class="ed-side" aria-labelledby="ed-pick">
        <Kicker id="ed-pick" size="sm">Je cherche quelqu'un pour</Kicker>
        <div class="en-seg ed-modes" role="group" aria-label="Type d'objectif">
          <button v-for="m in MODES" :key="m.code" type="button" :aria-pressed="mode === m.code" @click="setMode(m.code)">{{ m.label }}</button>
        </div>

        <template v-if="mode !== 'METIER'">
          <label class="ed-search">
            <span class="pf-sr-only">Chercher un donjon ou un boss</span>
            <input v-model="dungeonQuery" type="search" class="pf-input" placeholder="Donjon ou boss" maxlength="60" />
          </label>
          <p class="en-note ed-list-label">{{ dungeonQuery.trim() ? resultCountLabel : 'Les plus renseignés dans la guilde' }}</p>
          <ul class="ed-dlist">
            <li v-for="d in dungeonList" :key="d.id">
              <button type="button" class="ed-drow" :aria-pressed="dungeonId === d.id" @click="chooseDungeon(d.id)">
                <span class="ed-drow-img"><img v-if="d.image" :src="d.image" alt="" loading="lazy" /></span>
                <span class="ed-drow-name">{{ d.name }}</span>
                <span class="ed-drow-count">{{ dungeonCount(d.id) }}</span>
              </button>
            </li>
          </ul>
          <p v-if="!dungeonList.length" class="en-note">{{ dungeonQuery.trim() ? 'Aucun donjon ne porte ce nom.' : 'Aucun donjon renseigné pour l’instant : cherche-le par son nom.' }}</p>

          <template v-if="mode === 'SUCCES' && chosenDungeon">
            <p class="pf-label ed-gap-sm">Succès de {{ chosenDungeon.name }}</p>
            <p v-if="achievementsState === 'loading'" class="en-note" role="status">Lecture des succès…</p>
            <ul v-else-if="achievements.length" class="ed-alist">
              <li v-for="a in achievements" :key="a.id">
                <button type="button" class="ed-arow" :aria-pressed="achievementId === a.id" @click="chooseAchievement(a.id)">
                  <span class="ed-arow-name"><img v-if="a.icon" :src="a.icon" alt="" width="24" height="24" loading="lazy" class="ed-arow-icon" /><span v-else aria-hidden="true">★</span> {{ a.name }}</span>
                  <span class="ed-drow-count">{{ targetCount(counts.achievements[a.id]) }}</span>
                </button>
              </li>
            </ul>
            <p v-else class="en-note">Ce donjon n'a pas de succès à cibler.</p>
          </template>
        </template>

        <template v-else>
          <div class="ed-jobs" role="radiogroup" aria-label="Métier">
            <button v-for="j in jobs" :key="j.id" type="button" role="radio" class="ed-job" :aria-checked="jobId === j.id" @click="chooseJob(j.id)">
              <img :src="j.icon" alt="" loading="lazy" />
              <span class="ed-job-name">{{ j.name }}</span>
            </button>
          </div>
          <p class="pf-label ed-gap-sm">Niveau minimum</p>
          <div class="en-seg ed-full" role="group" aria-label="Niveau minimum de l'artisan">
            <button v-for="l in JOB_LEVELS" :key="l" type="button" :aria-pressed="jobLevel === l" @click="jobLevel = l">{{ l ? `${l}+` : 'Tous' }}</button>
          </div>
        </template>

        <div class="ed-when">
          <p class="pf-label">Disponible</p>
          <div class="en-seg ed-full" role="group" aria-label="Disponibilité">
            <button v-for="w in DIRECTORY_WHEN" :key="w.code" type="button" :aria-pressed="when === w.code" @click="when = w.code">{{ w.label }}</button>
          </div>
          <p class="en-note">D'après les créneaux de la fiche. « Maintenant » : {{ moments.now }} ; « Ce soir » : {{ moments.tonight }}.</p>
        </div>
      </FramePanel>

      <!-- À droite : les membres -->
      <section ref="resultsEl" class="ed-main" aria-live="polite" :aria-busy="loading ? 'true' : 'false'">
        <p v-if="!hasObjective" class="en-state">
          {{ mode === 'SUCCES' ? (chosenDungeon ? `Choisis un succès de ${chosenDungeon.name}.` : 'Choisis un donjon, puis le succès à tenter.') : mode === 'METIER' ? 'Choisis un métier.' : 'Choisis un donjon.' }}
          L'annuaire te montre qui peut t'aider.
        </p>
        <p v-else-if="error" class="en-state" role="alert">{{ error }} <button type="button" class="pf-link" @click="loadResult">Réessayer</button></p>
        <p v-else-if="!result" class="en-state" role="status">Lecture de l'annuaire…</p>

        <template v-else>
          <FramePanel as="header" variant="pierre" still class="ed-head">
            <span class="ed-head-visual">
              <img v-if="head.image" :src="head.image" alt="" />
              <TypeIcon v-else icon="job" :size="28" />
            </span>
            <div class="ed-head-text">
              <span class="ed-kicker">{{ head.kicker }}</span>
              <h2 class="ed-title">{{ head.title }}</h2>
              <p class="en-muted ed-head-meta">{{ head.meta }}</p>
            </div>
            <span class="ed-head-count">{{ head.count }}</span>
          </FramePanel>

          <p v-if="result.openRequest" class="ed-open">
            {{ result.openRequest.isMine ? 'Tu as déjà une demande ouverte :' : 'Une demande est déjà ouverte :' }}
            <span>{{ result.openRequest.title }}{{ !result.openRequest.isMine && result.openRequest.author ? ` de ${result.openRequest.author.pseudo}` : '' }}, {{ result.openRequest.when.label }}</span>
            <RouterLink :to="`/entraide/demandes/${result.openRequest.id}`" class="pf-link">→ voir la demande</RouterLink>
          </p>

          <FramePanel v-for="g in groups" :key="g.key" as="section" variant="pierre" still class="ed-group" :style="{ '--tone': g.color }" :aria-labelledby="`ed-g-${g.key}`">
            <div class="ed-group-head">
              <h3 :id="`ed-g-${g.key}`" class="ed-group-title">{{ g.title }}</h3>
              <span class="ed-group-count">{{ g.list.length }}</span>
            </div>
            <p class="en-note">{{ g.sub }}</p>
            <ul v-if="g.list.length" class="ed-members">
              <MemberRow v-for="m in g.list" :key="m.userId" :member="m" :when="when">
                <span v-if="m.dungeonStatus" class="ed-extra">{{ DUNGEON_RELATION[m.dungeonStatus] }}</span>
                <span v-for="t in m.targets || []" :key="t.id" class="ed-extra"><span aria-hidden="true">★</span> {{ t.name }}</span>
                <span v-if="m.jobLevel" class="ed-extra">{{ result.job.name }} {{ m.jobLevel }}<template v-if="m.jobCharacter && m.jobCharacter.pseudo !== m.pseudo"> · sur {{ m.jobCharacter.pseudo }}</template></span>
                <template #actions>
                  <InviteMenu :member="m" :context="inviteContext" />
                </template>
              </MemberRow>
            </ul>
            <p v-else class="en-text ed-none">{{ when === 'ANY' ? 'Personne pour l’instant.' : `Personne de disponible ${when === 'NOW' ? 'maintenant' : 'ce soir'}.` }}</p>
          </FramePanel>
        </template>

        <p class="en-note ed-foot">
          L'annuaire ne montre que ce que chaque membre a rempli sur sa fiche. Pas de contact direct ici : on invite sur une demande,
          la discussion continue en jeu ou sur Discord.
        </p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import EntraideTabs from '@/components/entraide/EntraideTabs.vue';
import MemberRow from '@/components/entraide/MemberRow.vue';
import InviteMenu from '@/components/entraide/InviteMenu.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import { referentials } from '@/services/profileApi';
import { directory, entraideError } from '@/services/entraideApi';
import { DIRECTORY_WHEN, JOB_LEVELS, directoryMoments, fold } from '@/utils/entraide';
import '@/components/entraide/entraide.css';

// M4 : l'annuaire par objectif (donjon, succès, métier) et par moment. L'objectif choisi vit dans
// l'adresse (?donjon=110, ?succes=1697, ?metier=64&niveau=150, &quand=ce-soir) : « Voir qui »
// de « Je peux aider » y mène, et le retour depuis une demande retrouve la même vue.
const MODES = [
  { code: 'DONJON', label: 'Donjon', query: null },
  { code: 'SUCCES', label: 'Succès', query: 'succes' },
  { code: 'METIER', label: 'Métier', query: 'metier' },
];
const DUNGEON_RELATION = { CARRY: 'fait passer le donjon', PARTANT: 'partant pour le donjon', CHERCHE: 'cherche le donjon' };
const SEARCH_LIMIT = 12;

const route = useRoute();
const router = useRouter();

const mode = ref('DONJON');
const dungeonId = ref(null);
const achievementId = ref(null);
const jobId = ref(null);
const jobLevel = ref(0);
const when = ref('ANY');
const dungeonQuery = ref('');
const moments = directoryMoments();

const dungeons = ref([]);
const jobs = ref([]);
const popular = ref([]);
const counts = ref({ dungeons: {}, achievements: {}, dungeonTargets: {}, jobs: {} });
const baseError = ref('');
const achievements = ref([]);
const achievementsState = ref('idle');
const result = ref(null);
const loading = ref(false);
const error = ref('');
const resultsEl = ref(null);

// ------------------------------------------------------------ l'adresse

const id = (v) => (Number.isInteger(Number(v)) && Number(v) > 0 ? Number(v) : null);
function readQuery() {
  const q = route.query;
  achievementId.value = id(q.succes);
  jobId.value = id(q.metier);
  dungeonId.value = id(q.donjon);
  jobLevel.value = JOB_LEVELS.includes(Number(q.niveau)) ? Number(q.niveau) : 0;
  when.value = DIRECTORY_WHEN.find((w) => w.query && w.query === q.quand)?.code || 'ANY';
  if (jobId.value || q.mode === 'metier') mode.value = 'METIER';
  else if (achievementId.value || q.mode === 'succes') mode.value = 'SUCCES';
  else mode.value = 'DONJON';
}
function writeQuery() {
  const query = {};
  const m = MODES.find((x) => x.code === mode.value);
  if (m.query && !(mode.value === 'SUCCES' && achievementId.value) && !(mode.value === 'METIER' && jobId.value)) query.mode = m.query;
  if (mode.value !== 'METIER' && dungeonId.value) query.donjon = String(dungeonId.value);
  if (mode.value === 'SUCCES' && achievementId.value) query.succes = String(achievementId.value);
  if (mode.value === 'METIER' && jobId.value) query.metier = String(jobId.value);
  if (mode.value === 'METIER' && jobLevel.value) query.niveau = String(jobLevel.value);
  const w = DIRECTORY_WHEN.find((x) => x.code === when.value);
  if (w?.query) query.quand = w.query;
  if (JSON.stringify(query) !== JSON.stringify(route.query)) router.replace({ query });
}
readQuery();

// ------------------------------------------------------------ les référentiels

async function loadBase() {
  baseError.value = '';
  try {
    const [d, j, c, p] = await Promise.all([referentials.dungeons(), referentials.jobs(), directory.counts(), directory.popularDungeons()]);
    dungeons.value = d;
    jobs.value = [...j].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
    counts.value = { dungeons: {}, achievements: {}, dungeonTargets: {}, jobs: {}, ...c };
    popular.value = p.items;
  } catch (e) {
    baseError.value = entraideError(e, 'L’annuaire n’a pas pu être chargé.');
  }
}
loadBase();

const chosenDungeon = computed(() => dungeons.value.find((d) => d.id === dungeonId.value) || popular.value.find((d) => d.id === dungeonId.value) || null);

const dungeonList = computed(() => {
  const q = fold(dungeonQuery.value.trim());
  if (!q) return popular.value;
  return dungeons.value.filter((d) => fold(d.name).includes(q) || fold(d.boss?.name).includes(q)).slice(0, SEARCH_LIMIT);
});
const resultCountLabel = computed(() => `${dungeonList.value.length} donjon${dungeonList.value.length > 1 ? 's' : ''} trouvé${dungeonList.value.length > 1 ? 's' : ''}`);

const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;
const targetCount = (n) => (n ? `${n} le vise${n > 1 ? 'nt' : ''}` : '');
function dungeonCount(dId) {
  if (mode.value === 'SUCCES') {
    const n = counts.value.dungeonTargets[dId] || 0;
    return `${n} visée${n > 1 ? 's' : ''}`;
  }
  const n = counts.value.dungeons[dId] || 0;
  return n ? plural(n, 'membre') : '';
}

// ------------------------------------------------------------ les choix

function setMode(code) {
  if (mode.value === code) return;
  mode.value = code;
  if (code !== 'SUCCES') achievementId.value = null;
}
function chooseDungeon(dId) {
  dungeonId.value = dId;
  achievementId.value = null;
  dungeonQuery.value = '';
  if (mode.value === 'DONJON') revealResults();
}
function chooseAchievement(aId) {
  achievementId.value = aId;
  revealResults();
}
function chooseJob(jId) {
  jobId.value = jId;
  revealResults();
}
// Sur un écran étroit, la liste des membres est sous le choix : on la fait venir.
async function revealResults() {
  if (!window.matchMedia('(max-width: 960px)').matches) return;
  await nextTick();
  resultsEl.value?.scrollIntoView({ block: 'start', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}

// Les succès du donjon choisi (mode Succès).
watch([mode, dungeonId], async ([m, dId]) => {
  if (m !== 'SUCCES' || !dId) {
    achievements.value = [];
    achievementsState.value = 'idle';
    return;
  }
  achievementsState.value = 'loading';
  try {
    const list = await referentials.achievements(dId);
    if (dungeonId.value === dId) achievements.value = list;
  } catch {
    achievements.value = [];
  } finally {
    if (dungeonId.value === dId) achievementsState.value = 'done';
  }
}, { immediate: true });

// ------------------------------------------------------------ le résultat

const hasObjective = computed(() => (mode.value === 'DONJON' && dungeonId.value) || (mode.value === 'SUCCES' && achievementId.value) || (mode.value === 'METIER' && jobId.value));

let token = 0;
async function loadResult() {
  const mine = ++token;
  error.value = '';
  if (!hasObjective.value) {
    result.value = null;
    return;
  }
  loading.value = true;
  try {
    let data;
    if (mode.value === 'DONJON') data = await directory.dungeon(dungeonId.value, when.value);
    else if (mode.value === 'SUCCES') data = await directory.achievement(achievementId.value, when.value);
    else data = await directory.job(jobId.value, jobLevel.value, when.value);
    if (mine !== token) return;
    result.value = { mode: mode.value, ...data };
    // « Voir qui » n'apporte que le succès : la liste de gauche suit son donjon.
    if (mode.value === 'SUCCES' && data.dungeon?.id && dungeonId.value !== data.dungeon.id) dungeonId.value = data.dungeon.id;
  } catch (e) {
    if (mine === token) {
      result.value = null;
      error.value = entraideError(e, 'L’annuaire n’a pas pu être lu.');
    }
  } finally {
    if (mine === token) loading.value = false;
  }
}

watch([mode, dungeonId, achievementId, jobId, jobLevel, when], (now, before) => {
  writeQuery();
  // Changer le donjon en mode Succès ne recharge rien tant qu'aucun succès n'est choisi.
  const onlyDungeon = before && now[0] === 'SUCCES' && now[1] !== before[1] && now.slice(2).every((v, i) => v === before[i + 2]);
  if (onlyDungeon && result.value?.dungeon?.id === now[1]) return;
  if (result.value && result.value.mode !== mode.value) result.value = null;
  loadResult();
}, { immediate: true });

// Précédent / suivant du navigateur.
watch(() => route.query, () => { if (route.name === 'EntraideDirectory') readQuery(); });

const head = computed(() => {
  const r = result.value;
  if (!r) return {};
  if (r.mode === 'DONJON') {
    const d = r.dungeon;
    const n = r.carry.length + r.partant.length + r.cherche.length;
    return {
      image: d.image,
      kicker: 'Donjon',
      title: d.name,
      meta: [d.level ? `Niveau ${d.level}` : null, d.area, d.boss ? `boss ${d.boss}` : null].filter(Boolean).join(' · '),
      count: `${plural(n, 'membre')} concerné${n > 1 ? 's' : ''}`,
    };
  }
  if (r.mode === 'SUCCES') {
    const n = r.targeting.length;
    return {
      image: r.dungeon?.image,
      kicker: `Succès · ${r.dungeon?.name || ''}`,
      title: r.achievement.name,
      meta: r.achievement.description,
      count: `${plural(n, 'membre')} le vise${n > 1 ? 'nt' : ''}`,
    };
  }
  return {
    image: r.job.image,
    kicker: 'Métier',
    title: r.minLevel ? `${r.job.name} ${r.minLevel} et plus` : r.job.name,
    meta: 'Niveau du personnage qui a le métier',
    count: plural(r.items.length, 'artisan'),
  };
});

const groups = computed(() => {
  const r = result.value;
  if (!r) return [];
  if (r.mode === 'DONJON') {
    return [
      { key: 'carry', title: 'Font passer', sub: 'Ils peuvent t’emmener.', color: 'var(--er-state-carry)', list: r.carry },
      { key: 'partant', title: 'Partants', sub: 'Ils le referont volontiers.', color: 'var(--er-state-partant)', list: r.partant },
      { key: 'cherche', title: 'Le cherchent', sub: 'Ils ne l’ont pas encore fait.', color: 'var(--er-state-cherche)', list: r.cherche },
    ];
  }
  if (r.mode === 'SUCCES') {
    return [
      { key: 'targeting', title: 'Visent ce succès', sub: 'Faites-le ensemble.', color: 'var(--er-state-cherche)', list: r.targeting },
      { key: 'carry', title: 'Font passer le donjon', sub: 'Ils connaissent le combat.', color: 'var(--er-state-carry)', list: r.carry },
    ];
  }
  return [{ key: 'items', title: 'Artisans', sub: 'Du plus haut niveau au plus bas.', color: 'var(--er-gold)', list: r.items }];
});

const inviteContext = computed(() => {
  const r = result.value;
  if (!r) return {};
  if (r.mode === 'DONJON') return { dungeonId: r.dungeon.id };
  if (r.mode === 'SUCCES') return { dungeonId: r.dungeon?.id, achievementId: r.achievement.id };
  return { jobId: r.job.id, jobLevel: r.minLevel };
});
</script>

<style scoped>
.ed-gap { margin-top: 24px; }
.ed-gap-sm { margin-top: 18px; }
.ed-layout { display: grid; grid-template-columns: 380px minmax(0, 1fr); gap: 24px; align-items: start; margin-top: 24px; }

/* Colonne de gauche */
.ed-side { display: flex; flex-direction: column; gap: 12px; padding: 22px 20px; }
.ed-modes, .ed-full { display: grid; grid-auto-columns: minmax(0, 1fr); grid-auto-flow: column; }
.ed-modes button, .ed-full button { padding: 0 8px; }
.ed-search { display: block; }
.ed-list-label { margin-top: 2px; }
.ed-dlist, .ed-alist { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.ed-drow, .ed-arow {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 46px;
  padding: 6px 12px;
  font: inherit;
  font-size: 15px;
  color: var(--er-text);
  text-align: left;
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ed-drow:hover, .ed-arow:hover { border-color: var(--er-line); }
.ed-drow:focus-visible, .ed-arow:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ed-drow[aria-pressed='true'] { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 14%, var(--er-panel)); border-color: var(--er-gold); }
.ed-arow[aria-pressed='true'] { color: var(--er-text); background: color-mix(in srgb, var(--er-state-cherche) 14%, var(--er-panel)); border-color: var(--er-state-cherche); }
.ed-drow-img { display: grid; place-items: center; flex: none; width: 32px; height: 32px; }
.ed-drow-img img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.ed-drow-name, .ed-arow-name { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.ed-arow-icon { display: inline-block; width: 24px; height: 24px; vertical-align: -6px; }
.ed-drow-count { flex: none; font-size: 13px; color: var(--er-muted); }
.ed-jobs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; }
.ed-job {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  min-height: 72px;
  padding: 8px 2px 6px;
  font: inherit;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ed-job img { width: 32px; height: 32px; object-fit: contain; }
.ed-job-name { max-width: 100%; font-size: 12px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ed-job:hover { border-color: var(--er-line); }
.ed-job:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ed-job[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 14%, var(--er-panel)); border-color: var(--er-gold); }
.ed-when { display: flex; flex-direction: column; gap: 10px; margin-top: 8px; padding-top: 16px; border-top: 1px solid var(--er-line-soft); }

/* Colonne de droite */
.ed-main { display: flex; flex-direction: column; gap: 18px; min-width: 0; scroll-margin-top: 16px; }
.ed-main[aria-busy='true'] > :not(.ed-foot) { opacity: .65; }
.ed-head { display: flex; align-items: center; gap: 18px; padding: 20px 24px; }
.ed-head-visual { display: grid; place-items: center; flex: none; width: 64px; height: 64px; color: var(--er-gold-light); }
.ed-head-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.ed-head-text { flex: 1; min-width: 0; }
.ed-kicker { display: block; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .22em; text-transform: uppercase; color: var(--er-gold-light); }
.ed-title { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 600; line-height: 1.15; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.ed-head-meta { margin: 0; font-size: 15px; }
.ed-head-count { flex: none; font-size: 15px; color: var(--er-text-soft); }
.ed-open {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 8px;
  margin: 0;
  padding: 12px 16px;
  font-size: 15px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-state-partant) 12%, var(--er-panel));
  border: 1px solid color-mix(in srgb, var(--er-state-partant) 55%, transparent);
}
.ed-group { padding: 20px 22px 10px; border-top: 2px solid var(--tone); }
.ed-group-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }
.ed-group-title { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--tone); }
.ed-group-count { font-size: 14px; color: var(--er-muted); }
.ed-members { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); column-gap: 32px; margin: 8px 0 0; padding: 0; list-style: none; }
.ed-extra { color: var(--er-text-soft); }
.ed-none { margin: 10px 0 12px; color: var(--er-muted); }
.ed-foot { margin-top: 4px; }

@media (max-width: 1200px) {
  .ed-members { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 960px) {
  .ed-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .ed-side { padding: 18px 16px; }
  .ed-jobs { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .ed-head { flex-wrap: wrap; gap: 12px; padding: 18px 16px; }
  .ed-head-visual { width: 52px; height: 52px; }
  .ed-title { font-size: 22px; }
  .ed-head-count { width: 100%; }
  .ed-group { padding: 18px 16px 8px; }
}
</style>
