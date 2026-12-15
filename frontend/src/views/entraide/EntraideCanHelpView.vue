<template>
  <div class="en-page">
    <header class="en-hero">
      <Kicker size="lg">Entraide</Kicker>
      <h1 class="en-h1 er-carved">Je peux aider</h1>
      <p class="en-intro">
        Ce que tu sais faire croisé avec ce que la guilde cherche.
        <template v-if="data">{{ profileSentence }}</template>
        <RouterLink to="/profil" class="pf-link ch-complete">Compléter ma fiche</RouterLink>
      </p>
    </header>

    <EntraideTabs />

    <div class="ch-bar">
      <div class="en-seg" role="group" aria-label="Quels membres">
        <button type="button" :aria-pressed="when === 'ANY'" @click="when = 'ANY'">Tous les membres</button>
        <button type="button" :aria-pressed="when === 'TONIGHT'" @click="when = 'TONIGHT'">Dispo ce soir</button>
      </div>
      <p v-if="data" class="en-note">{{ totals }}</p>
    </div>

    <p v-if="error" class="en-state" role="alert">{{ error }} <button type="button" class="pf-link" @click="load">Réessayer</button></p>
    <p v-else-if="!data" class="en-state" role="status">Calcul d'après ta fiche…</p>

    <div v-else class="ch-body" :aria-busy="loading ? 'true' : 'false'">
      <p v-if="!data.me.hasCharacter" class="pf-callout">Ton compte n'a pas encore de personnage principal : demande à un enrôleur de te rattacher pour aider la guilde.</p>

      <!-- 1. Les demandes qui me correspondent -->
      <section aria-labelledby="ch-requests">
        <h2 id="ch-requests" class="ch-h2">Demandes ouvertes qui te correspondent <span class="ch-count">({{ data.requests.length }})</span></h2>
        <ul v-if="data.requests.length" class="ch-requests">
          <li v-for="r in data.requests" :key="r.id" class="ch-req">
            <span class="ch-req-visual" :class="{ 'is-icon': !r.image }">
              <img v-if="r.image" :src="r.image" alt="" loading="lazy" />
              <TypeIcon v-else :icon="typeOf(r.type)?.icon || 'other'" :size="22" />
            </span>
            <div class="ch-req-text">
              <span class="en-chip en-chip--sm en-chip--state">{{ r.match }}</span>
              <h3 class="ch-req-title"><RouterLink :to="`/entraide/demandes/${r.id}`" class="ch-req-link">{{ r.title }}</RouterLink></h3>
              <p class="en-muted ch-req-meta">{{ [r.author?.pseudo, r.when.label, `${r.slots.accepted} / ${places(r.slots.total)}`].filter(Boolean).join(' · ') }}</p>
              <p v-if="joinError[r.id]" class="pf-callout pf-callout--error ch-req-error" role="alert">
                {{ joinError[r.id] }} <RouterLink :to="`/entraide/demandes/${r.id}`" class="pf-link">Ouvrir la demande</RouterLink>
              </p>
            </div>
            <span v-if="joined[r.id]" class="ch-req-done"><StateIcon icon="check" :size="12" /> {{ joined[r.id] }}</span>
            <button v-else type="button" class="pf-btn ch-req-btn" :disabled="busy !== null" @click="join(r)">
              {{ busy === `join:${r.id}` ? 'Inscription…' : r.acceptance === 'AUTO' ? 'Rejoindre' : 'Je viens' }}
            </button>
          </li>
        </ul>
        <p v-else class="en-state ch-empty">
          {{ when === 'TONIGHT' ? 'Aucune demande d’un membre dispo ce soir ne te correspond.' : 'Aucune demande ouverte ne te correspond pour l’instant.' }}
          <RouterLink to="/entraide" class="pf-link">Voir tout le tableau</RouterLink>
        </p>
      </section>

      <div class="ch-cols">
        <!-- 2. Ils cherchent un donjon que je fais passer -->
        <FramePanel as="section" variant="pierre" still class="ch-card" aria-labelledby="ch-seek">
          <h2 id="ch-seek" class="ch-h2">Ils cherchent un donjon que tu fais passer</h2>
          <p class="en-note ch-sub">
            « Proposer un passage » crée une demande à ton nom avec l'étiquette Passage, l'annonce dans #entraide et invite ces membres.
            Point vert : souvent là {{ moments.tonight }}.
          </p>
          <ul v-if="data.seek.length" class="ch-list">
            <li v-for="s in data.seek" :key="s.dungeon.id" class="ch-seek">
              <span class="ch-seek-img"><img v-if="s.dungeon.image" :src="s.dungeon.image" alt="" loading="lazy" /></span>
              <div class="ch-seek-text">
                <p class="ch-seek-name"><strong>{{ s.dungeon.name }}</strong><span v-if="s.dungeon.level" class="en-muted"> niv. {{ s.dungeon.level }}</span></p>
                <ul class="ch-people">
                  <li v-for="m in s.members" :key="m.userId" class="ch-person">
                    <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo"><span class="pf-portrait pf-portrait--sm"><img :src="classIcon(m.class, m)" alt="" /></span></MemberPortrait>
                    <span>{{ m.pseudo }}<span v-if="m.level" class="en-muted ch-lvl">niv. {{ m.level }}</span></span>
                    <span class="ch-dot" :class="{ 'is-on': m.availableTonight }" :title="m.availableTonight ? `Dispo ${moments.tonight}` : `Pas dispo ${moments.tonight}`">
                      <span class="pf-sr-only">{{ m.availableTonight ? `dispo ${moments.tonight}` : `pas dispo ${moments.tonight}` }}</span>
                    </span>
                    <RouterLink v-if="m.openRequestId" :to="`/entraide/demandes/${m.openRequestId}`" class="ch-posted">{{ m.pseudo }} a déjà posté une demande <span aria-hidden="true">→</span></RouterLink>
                  </li>
                </ul>
                <CloseConfirm
                  v-if="confirming === s.dungeon.id"
                  class="ch-confirm"
                  :busy="busy === `offer:${s.dungeon.id}`"
                  :text="offerText(s)"
                  confirm-label="Oui, proposer"
                  busy-label="Création…"
                  variant="royal"
                  label="Confirmer le passage"
                  @confirm="offer(s)"
                  @cancel="confirming = null"
                />
                <p v-if="offerError[s.dungeon.id]" class="pf-callout pf-callout--error" role="alert">{{ offerError[s.dungeon.id] }}</p>
              </div>
              <button v-if="confirming !== s.dungeon.id" type="button" class="pf-btn ch-action" :disabled="busy !== null" @click="confirming = s.dungeon.id">Proposer un passage</button>
            </li>
          </ul>
          <p v-else class="en-text ch-none">
            {{ data.me.carry ? (when === 'TONIGHT' ? 'Personne de dispo ce soir ne cherche tes donjons.' : 'Personne ne cherche, pour l’instant, les donjons que tu fais passer.') : 'Indique sur ta fiche les donjons que tu fais passer : les membres qui les cherchent apparaîtront ici.' }}
          </p>
        </FramePanel>

        <div class="ch-col">
          <!-- 3. Les succès visés dans mes donjons -->
          <FramePanel as="section" variant="pierre" still class="ch-card" aria-labelledby="ch-achs">
            <h2 id="ch-achs" class="ch-h2">Succès visés dans tes donjons</h2>
            <p class="en-note ch-sub">Des donjons que tu fais passer ou où tu es partant.</p>
            <ul v-if="data.achievements.length" class="ch-list">
              <li v-for="a in data.achievements" :key="a.achievement.id" class="ch-ach">
                <span class="ch-seek-img"><img v-if="a.dungeon.image" :src="a.dungeon.image" alt="" loading="lazy" /></span>
                <div class="ch-seek-text">
                  <p class="ch-seek-name"><strong><span aria-hidden="true">★</span> {{ a.achievement.name }}</strong><span class="en-muted"> · {{ a.dungeon.name }}</span></p>
                  <p class="ch-ach-who">{{ names(a.members) }} {{ a.members.length > 1 ? 'le visent' : 'le vise' }} · {{ MY_RELATION[a.myRelation] || '' }}</p>
                </div>
                <RouterLink :to="{ path: '/entraide/annuaire', query: { succes: String(a.achievement.id) } }" class="pf-btn ch-action">Voir qui</RouterLink>
              </li>
            </ul>
            <p v-else class="en-text ch-none">
              {{ data.me.carry || data.me.partant ? 'Aucun membre ne vise de succès dans tes donjons pour l’instant.' : 'Indique sur ta fiche les donjons que tu fais passer ou où tu es partant.' }}
            </p>
          </FramePanel>

          <!-- 4. Ils demandent de l'aide sur leur fiche -->
          <FramePanel as="section" variant="pierre" still class="ch-card" aria-labelledby="ch-needs">
            <h2 id="ch-needs" class="ch-h2">Ils demandent de l'aide sur leur fiche</h2>
            <p class="en-note ch-sub">
              {{ data.me.helpOffer.length ? `Ce que tu proposes : ${data.me.helpOffer.map((o) => o.label).join(', ')}.` : 'Indique sur ta fiche ce que tu proposes : les membres qui en ont besoin apparaîtront ici.' }}
            </p>
            <ul v-if="data.needs.length" class="ch-list">
              <li v-for="m in data.needs" :key="m.userId" class="ch-need">
                <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo"><span class="pf-portrait ch-need-face"><img :src="classIcon(m.class, m)" alt="" /></span></MemberPortrait>
                <div class="ch-seek-text">
                  <p class="ch-seek-name"><strong>{{ m.pseudo }}</strong><span class="en-muted"> · {{ classLevel(classLabel(m.class), m.level) }}</span></p>
                  <ul class="ch-chips">
                    <li v-for="c in m.codes" :key="c.code" class="en-chip en-chip--sm">{{ c.label }}</li>
                  </ul>
                </div>
                <RouterLink :to="{ path: '/membres', query: { fiche: String(m.characterId) } }" class="pf-btn ch-action">Voir sa fiche</RouterLink>
              </li>
            </ul>
            <p v-else-if="data.me.helpOffer.length" class="en-text ch-none">Personne n'a demandé, sur sa fiche, l'aide que tu proposes.</p>
          </FramePanel>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import EntraideTabs from '@/components/entraide/EntraideTabs.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import CloseConfirm from '@/components/entraide/CloseConfirm.vue';
import { directory, helpRequests, entraideError } from '@/services/entraideApi';
import { classIcon, classLabel } from '@/utils/classes';
import { SLOTS_MAX, classLevel, directoryMoments, namesSentence, places, typeOf } from '@/utils/entraide';
import '@/components/entraide/entraide.css';

// M5 : « Je peux aider », calculé par le serveur d'après ma fiche (spec 09, § 7) : les demandes
// qui me correspondent, les membres qui cherchent un donjon que je fais passer, les succès visés
// dans mes donjons, les besoins d'aide qui croisent ce que je propose.
const MY_RELATION = { CARRY: 'tu fais passer', PARTANT: 'tu es partant' };

const router = useRouter();
const when = ref('ANY');
const data = ref(null);
const loading = ref(false);
const error = ref('');
const busy = ref(null);
const joined = ref({});
const joinError = ref({});
const confirming = ref(null);
const offerError = ref({});
const moments = directoryMoments();

let token = 0;
async function load() {
  const mine = ++token;
  loading.value = true;
  error.value = '';
  try {
    const result = await directory.canHelp(when.value);
    if (mine === token) data.value = result;
  } catch (e) {
    if (mine === token) error.value = entraideError(e, '« Je peux aider » n’a pas pu être calculé.');
  } finally {
    if (mine === token) loading.value = false;
  }
}
watch(when, load, { immediate: true });

const plural = (n, one, many) => (n > 1 ? many : one);
const profileSentence = computed(() => {
  const me = data.value.me;
  const parts = [
    me.carry ? `tu fais passer ${me.carry} donjon${plural(me.carry, '', 's')}` : null,
    me.partant ? `tu es partant pour ${me.partant}` : null,
    me.jobs ? `tu as ${me.jobs} métier${plural(me.jobs, '', 's')}` : null,
  ].filter(Boolean);
  return parts.length ? `Calculé d'après ta fiche : ${parts.join(', ')}.` : 'Ta fiche est encore vide : complète-la pour voir où tu peux aider.';
});

const totals = computed(() => {
  const d = data.value;
  const toCarry = d.seek.reduce((n, s) => n + s.members.length, 0);
  return [
    `${d.requests.length} demande${plural(d.requests.length, '', 's')}`,
    `${toCarry} membre${plural(toCarry, '', 's')} à faire passer`,
    `${d.achievements.length} succès visé${plural(d.achievements.length, '', 's')}`,
  ].join(' · ');
});

const names = (members) => namesSentence(members.map((m) => m.pseudo), members.length);

// « Je viens » / « Rejoindre » : avec le personnage principal (le serveur le choisit) ; pour un
// autre personnage, la demande elle-même propose le choix.
async function join(request) {
  busy.value = `join:${request.id}`;
  joinError.value = { ...joinError.value, [request.id]: '' };
  try {
    const detail = await helpRequests.join(request.id, {});
    const status = detail.viewer?.participation?.status;
    joined.value = { ...joined.value, [request.id]: status === 'ACCEPTE' ? 'Tu fais partie du groupe' : 'Inscription envoyée' };
  } catch (e) {
    joinError.value = { ...joinError.value, [request.id]: entraideError(e, 'L’inscription n’a pas pu être envoyée.') };
  } finally {
    busy.value = null;
  }
}

// « Proposer un passage » : la demande est créée, annoncée et les membres invités par le serveur,
// au plus SLOTS_MAX (une place chacun) : ceux qui sont là ce soir d'abord.
const invitees = (seek) => [...seek.members].sort((a, b) => Number(b.availableTonight) - Number(a.availableTonight)).slice(0, SLOTS_MAX);
function offerText(seek) {
  const list = invitees(seek);
  const rest = seek.members.length - list.length;
  return `Créer une demande « Passage » pour ${seek.dungeon.name}, l'annoncer dans #entraide et inviter ${names(list)} ?`
    + (rest > 0 ? ` (${SLOTS_MAX} places au plus : les ${rest} autres pourront être invités depuis la demande.)` : '');
}
async function offer(seek) {
  const dungeonId = seek.dungeon.id;
  busy.value = `offer:${dungeonId}`;
  offerError.value = { ...offerError.value, [dungeonId]: '' };
  try {
    const detail = await directory.offerPassage(dungeonId, invitees(seek).map((m) => m.userId));
    router.push(`/entraide/demandes/${detail.id}`);
  } catch (e) {
    offerError.value = { ...offerError.value, [dungeonId]: entraideError(e, 'Le passage n’a pas pu être proposé.') };
  } finally {
    busy.value = null;
    confirming.value = null;
  }
}
</script>

<style scoped>
.ch-complete { margin-left: 6px; font-size: 15px; }
.ch-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin: 22px 0 26px; }
.ch-body { display: flex; flex-direction: column; gap: 28px; }
.ch-body[aria-busy='true'] { opacity: .65; }
.ch-h2 { margin: 0 0 14px; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.ch-count { font-family: var(--er-font-body); font-size: 16px; font-weight: 400; color: var(--er-muted); }
.ch-sub { margin: -6px 0 8px; }
.ch-empty { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 12px; }

/* Demandes qui me correspondent : cartes compactes en 2 colonnes */
.ch-requests { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin: 0; padding: 0; list-style: none; }
.ch-req {
  position: relative;
  display: grid;
  grid-template-columns: 60px minmax(0, 1fr) auto;
  align-items: center;
  gap: 4px 16px;
  padding: 16px 18px;
  background: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
  border: 1px solid var(--er-line);
}
[data-theme='royaume'] .ch-req { background: var(--er-slab-tint), url('@/assets/textures/pierre.webp') 0 0 / 380px; border-color: var(--er-slab-line); box-shadow: var(--er-slab-shadow); }
.ch-req:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.ch-req-visual { display: grid; place-items: center; width: 56px; height: 56px; }
.ch-req-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.ch-req-visual.is-icon { color: var(--er-gold-light); border: 1px solid var(--er-line); border-radius: 50%; }
.ch-req-text { min-width: 0; }
.ch-req-title { margin: 6px 0 2px; font-family: var(--er-font-display); font-size: 18px; font-weight: 600; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.ch-req-link { color: inherit; text-decoration: none; }
.ch-req-link:hover { text-decoration: underline; }
.ch-req-link:focus-visible { outline: none; }
.ch-req-meta { margin: 0; font-size: 14px; }
.ch-req-error { margin: 8px 0 0; }
.ch-req-btn { position: relative; z-index: 1; }
.ch-req-done { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: var(--success); }

/* Les trois blocs */
.ch-cols { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 24px; align-items: start; }
.ch-col { display: flex; flex-direction: column; gap: 24px; min-width: 0; }
.ch-card { padding: 22px 22px 12px; }
.ch-list { margin: 0; padding: 0; list-style: none; }
.ch-seek, .ch-ach, .ch-need {
  display: grid;
  grid-template-columns: 44px minmax(0, 1fr) auto;
  align-items: center;
  gap: 6px 14px;
  padding: 14px 0;
  border-top: 1px solid var(--er-line-soft);
}
.ch-seek-img { display: grid; place-items: center; width: 44px; height: 44px; }
.ch-seek-img img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.ch-seek-text { min-width: 0; }
.ch-seek-name { margin: 0; font-size: 16px; overflow-wrap: anywhere; }
.ch-seek-name strong { font-weight: 700; color: var(--er-text); }
.ch-lvl { margin-left: 6px; }
.ch-people { display: flex; flex-wrap: wrap; gap: 6px 16px; margin: 6px 0 0; padding: 0; list-style: none; }
.ch-person { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 15px; color: var(--er-text-soft); }
.ch-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--er-faint); }
.ch-dot.is-on { background: var(--success); }
.ch-posted {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 28px;
  padding: 0 8px;
  font-size: 13px;
  color: var(--er-text);
  text-decoration: none;
  border: 1px solid color-mix(in srgb, var(--er-state-partant) 60%, transparent);
  background: color-mix(in srgb, var(--er-state-partant) 12%, transparent);
}
.ch-posted:hover { border-color: var(--er-state-partant); }
.ch-posted:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ch-confirm { margin-top: 10px; }
.ch-action { white-space: nowrap; }
.ch-ach-who { margin: 2px 0 0; font-size: 14px; color: var(--er-text-soft); }
.ch-need-face { width: 44px; height: 44px; }
.ch-chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 0; padding: 0; list-style: none; }
.ch-none { margin: 4px 0 12px; color: var(--er-muted); }

@media (max-width: 1100px) {
  .ch-requests, .ch-cols { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .ch-req { grid-template-columns: 48px minmax(0, 1fr); padding: 14px; }
  .ch-req-visual { width: 46px; height: 46px; }
  .ch-req-btn, .ch-req-done { grid-column: 2; justify-self: start; }
  .ch-seek, .ch-ach, .ch-need { grid-template-columns: 44px minmax(0, 1fr); }
  .ch-action { grid-column: 2; justify-self: start; }
  .ch-card { padding: 18px 16px 8px; }
}
</style>
