<template>
  <div class="en-page">
    <RouterLink :to="editId ? `/entraide/demandes/${editId}` : '/entraide'" class="en-back">← {{ editId ? 'Retour à la demande' : 'Retour au tableau' }}</RouterLink>
    <header class="ep-hero">
      <h1 class="en-h1 er-carved">{{ editId ? 'Modifier ma demande' : 'Poster une demande' }}</h1>
      <p v-if="summary && !editId" class="en-note">Tu as {{ summary.openRequests }} demande{{ summary.openRequests > 1 ? 's' : '' }} ouverte{{ summary.openRequests > 1 ? 's' : '' }} sur {{ MAX_ACTIVE_PER_AUTHOR }} possibles.</p>
    </header>

    <p v-if="loadError" class="en-state" role="alert">{{ loadError }} <button type="button" class="pf-link" @click="init">Réessayer</button></p>
    <p v-else-if="loading" class="en-state">Chargement…</p>

    <!-- Blocages : pas de personnage actif, ou déjà 5 demandes ouvertes -->
    <FramePanel v-else-if="blocker" variant="pierre" still class="ep-done">
      <h2 class="en-h2">{{ blocker.title }}</h2>
      <p class="en-text">{{ blocker.text }}</p>
      <div class="ep-done-actions">
        <ButtonRoyal :to="blocker.to">{{ blocker.action }}</ButtonRoyal>
        <ButtonRoyal to="/entraide" variant="secondary">Retour au tableau</ButtonRoyal>
      </div>
    </FramePanel>

    <!-- Écran de succès -->
    <FramePanel v-else-if="created" variant="pierre" still class="ep-done" role="status">
      <span class="ep-done-check" aria-hidden="true"><StateIcon icon="check" :size="28" /></span>
      <h2 class="en-h2">Ta demande est sur le tableau</h2>
      <p class="en-text">
        « {{ created.title }} »
        {{ created.discordPosted ? 'est annoncée dans #entraide.' : 'est en ligne.' }}
        Tu reçois une notification à chaque inscription.
      </p>
      <p v-if="invitedCount" class="en-text">{{ invitedCount }} invitation{{ invitedCount > 1 ? 's envoyées' : ' envoyée' }}.</p>
      <p v-if="inviteErrors" class="pf-callout pf-callout--error">{{ inviteErrors }} invitation{{ inviteErrors > 1 ? 's n’ont' : ' n’a' }} pas pu partir : tu peux réessayer depuis ta demande.</p>
      <div v-if="preview && preview.matching" class="ep-done-match">
        <h3 class="en-h3">Membres qui correspondent</h3>
        <p class="en-text">{{ matchingSentence }}</p>
      </div>
      <div class="ep-done-actions">
        <ButtonRoyal :to="`/entraide/demandes/${created.id}`">Voir ma demande et inviter</ButtonRoyal>
        <ButtonRoyal variant="secondary" @click="restart">Poster une autre demande</ButtonRoyal>
      </div>
    </FramePanel>

    <template v-else>
      <!-- Les étapes : cliquables une fois atteintes -->
      <ol class="ep-steps" aria-label="Étapes">
        <li v-for="s in steps" :key="s.n">
          <button
            type="button"
            class="ep-step"
            :class="{ 'is-current': step === s.n, 'is-done': isDone(s.n) }"
            :disabled="!canOpen(s.n)"
            :aria-current="step === s.n ? 'step' : undefined"
            @click="step = s.n"
          >
            <span class="ep-step-num"><StateIcon v-if="isDone(s.n)" icon="check" :size="12" /><template v-else>{{ s.n }}</template></span>
            <span class="ep-step-text"><strong>{{ s.label }}</strong><span>{{ s.sub }}</span></span>
          </button>
        </li>
      </ol>
      <p class="ep-step-mobile"><Kicker size="sm">Étape {{ step }} sur 5</Kicker> {{ steps[step - 1].label }}</p>

      <div class="ep-layout">
        <FramePanel as="section" variant="pierre" still class="ep-main" :aria-label="steps[step - 1].label">
          <!-- 1. Type -->
          <div v-if="step === 1">
            <h2 class="en-h2">De quoi as-tu besoin ?</h2>
            <div class="ep-types" role="radiogroup" aria-label="Type de demande">
              <button v-for="t in TYPES" :key="t.code" type="button" role="radio" class="ep-type" :aria-checked="form.type === t.code" @click="chooseType(t.code)">
                <span class="ep-type-icon"><TypeIcon :icon="t.icon" :size="22" /></span>
                <span class="ep-type-title">{{ t.label }}</span>
                <span class="ep-type-hint">{{ t.hint }}</span>
                <span class="ep-type-ex">{{ t.example }}</span>
              </button>
            </div>
            <p class="en-note">Une demande vise un seul objectif. Pour deux donjons, poste deux demandes.</p>
          </div>

          <!-- 2. Objectif : donjon -->
          <div v-else-if="step === 2 && form.type === 'DONJON'">
            <h2 class="en-h2">Quel donjon ?</h2>
            <div v-if="dungeon" class="ep-dungeon">
              <img v-if="dungeon.image" :src="dungeon.image" alt="" class="ep-dungeon-img" />
              <div class="ep-dungeon-text">
                <p class="ep-dungeon-name">{{ dungeon.name }}</p>
                <p class="en-muted">{{ dungeonMeta(dungeon, true) }}</p>
                <p v-if="dungeonInfo" class="ep-small">{{ dungeonWho }}</p>
              </div>
              <button v-if="!editId" type="button" class="pf-btn" @click="changeDungeon">Changer</button>
            </div>
            <template v-else>
              <label class="ep-field">
                <span class="pf-sr-only">Chercher un donjon</span>
                <input v-model="dungeonQuery" type="search" class="pf-input" placeholder="Chercher un donjon ou un boss…" />
              </label>
              <p class="en-note ep-list-label">{{ dungeonQuery.trim() ? `${dungeonResults.length} donjon${dungeonResults.length > 1 ? 's' : ''} trouvé${dungeonResults.length > 1 ? 's' : ''}` : 'Suggérés : les donjons que tu cherches ou où tu es partant' }}</p>
              <ul class="ep-dlist">
                <li v-for="d in dungeonResults" :key="d.id">
                  <button type="button" class="ep-drow" @click="chooseDungeon(d.id)">
                    <span class="ep-drow-img"><img v-if="d.image" :src="d.image" alt="" loading="lazy" /></span>
                    <span class="ep-drow-text"><strong>{{ d.name }}</strong><span class="en-muted">{{ dungeonMeta(d) }}</span></span>
                    <span class="ep-drow-who">{{ membersCount(counts.dungeons[d.id]) }}</span>
                  </button>
                </li>
              </ul>
              <p v-if="!dungeonResults.length" class="en-note">{{ dungeonQuery.trim() ? 'Aucun donjon ne porte ce nom.' : 'Tape le nom d’un donjon ou de son boss.' }}</p>
            </template>

            <template v-if="dungeon">
              <div class="ep-sub-head">
                <h3 class="en-h3">Des succès à tenter ? <span class="ep-optional">facultatif, plusieurs possibles</span></h3>
                <span class="en-note">{{ form.achievementIds.length }} choisi{{ form.achievementIds.length > 1 ? 's' : '' }}</span>
              </div>
              <p v-if="editId" class="en-note">Les succès sont fixés à la création.</p>
              <ul v-if="achievements.length" class="ep-achs">
                <li v-for="a in achievements" :key="a.id">
                  <button type="button" role="checkbox" class="ep-ach" :aria-checked="form.achievementIds.includes(a.id)" :disabled="!!editId" @click="toggleAchievement(a.id)">
                    <span class="ep-ach-mark" aria-hidden="true"><StateIcon v-if="form.achievementIds.includes(a.id)" icon="check" :size="12" /></span>
                    <strong class="ep-ach-name"><img v-if="a.icon" :src="a.icon" alt="" width="24" height="24" loading="lazy" class="ep-ach-icon" />{{ a.name }}</strong>
                    <span class="ep-ach-desc">{{ a.description }}</span>
                    <span class="ep-ach-who">{{ counts.achievements[a.id] ? `${counts.achievements[a.id]} le vise${counts.achievements[a.id] > 1 ? 'nt' : ''}` : '' }}</span>
                  </button>
                </li>
              </ul>
              <p v-else-if="achievementsLoaded" class="en-note">Ce donjon n'a pas de succès à cibler.</p>
            </template>
          </div>

          <!-- 2. Objectif : métier -->
          <div v-else-if="step === 2 && form.type === 'METIER'">
            <h2 class="en-h2">Quel métier ?</h2>
            <div class="ep-jobs" role="radiogroup" aria-label="Métier">
              <button v-for="j in jobs" :key="j.id" type="button" role="radio" class="ep-job" :aria-checked="form.jobId === j.id" :disabled="!!editId && form.jobId !== j.id" @click="form.jobId = j.id">
                <img :src="j.icon" alt="" loading="lazy" />
                <span class="ep-job-name">{{ j.name }}</span>
                <span class="ep-job-who">{{ counts.jobs[j.id] || 0 }} artisan{{ (counts.jobs[j.id] || 0) > 1 ? 's' : '' }}</span>
              </button>
            </div>
            <h3 class="pf-label ep-gap">Niveau minimum de l'artisan</h3>
            <div class="en-seg" role="group" aria-label="Niveau minimum de l'artisan">
              <button v-for="l in JOB_LEVELS" :key="l" type="button" :aria-pressed="form.jobMinLevel === l" :disabled="!!editId" @click="form.jobMinLevel = l">{{ l ? `${l}+` : 'Peu importe' }}</button>
            </div>
            <p v-if="form.jobId && jobMembers" class="en-text ep-gap-sm">{{ jobSentence }}</p>
          </div>

          <!-- 2. Objectif : quête ou autre -->
          <div v-else-if="step === 2">
            <h2 class="en-h2">{{ form.type === 'QUETE' ? 'Quelle quête ou quel succès ?' : 'Quelle activité ?' }}</h2>
            <template v-if="form.type === 'AUTRE'">
              <h3 class="pf-label">Activité</h3>
              <div class="en-seg" role="group" aria-label="Activité">
                <button v-for="a in ACTIVITIES" :key="a.code" type="button" :aria-pressed="form.activity === a.code" :disabled="!!editId" @click="form.activity = a.code">{{ a.label }}</button>
              </div>
            </template>
            <label class="ep-field ep-gap">
              <span class="pf-label">Ton objectif</span>
              <input v-model="form.objective" type="text" class="pf-input" :maxlength="OBJECTIVE_MAX" :disabled="!!editId" :placeholder="form.type === 'QUETE' ? 'Ex. : la quête du Dofus Vulbis' : 'Ex. : koli 3 contre 3 en soirée'" />
            </label>
            <p class="en-note ep-count">{{ form.objective.length }} / {{ OBJECTIVE_MAX }}</p>
          </div>

          <!-- 3. Étiquettes -->
          <div v-else-if="step === 3">
            <h2 class="en-h2">Comment ça va se passer ?</h2>
            <p class="en-text ep-lead">Choisis au moins une étiquette : elles aident les bons membres à trouver ta demande.</p>
            <div class="pf-chips" role="group" aria-label="Étiquettes">
              <button v-for="t in TAGS[form.type]" :key="t.code" type="button" class="pf-chip" :aria-pressed="form.tags.includes(t.code)" :disabled="successLocked && t.code === TAG_SUCCES" @click="toggleTag(t.code)">{{ t.label }}</button>
            </div>
            <p v-if="successLocked" class="en-note ep-gap-sm">« Succès » est mis d'office : tu as choisi des succès à l'étape précédente.</p>
            <hr class="ep-sep" />
            <h3 class="pf-label">Vocal</h3>
            <button type="button" class="pf-chip" :aria-pressed="form.voice" @click="form.voice = !form.voice">Vocal sur le Discord de la guilde</button>
          </div>

          <!-- 4. Groupe et horaire -->
          <div v-else-if="step === 4">
            <h2 class="en-h2">Qui et quand ?</h2>
            <div class="ep-two">
              <div>
                <h3 class="pf-label">Places à pourvoir, sans toi</h3>
                <div class="en-seg ep-seg-fill" role="group" aria-label="Places à pourvoir">
                  <button v-for="n in SLOTS_MAX" :key="n" type="button" :aria-pressed="form.slots === n" @click="form.slots = n">{{ n }}</button>
                </div>
                <p class="en-note ep-gap-xs">Un groupe compte 8 personnages au plus.</p>
              </div>
              <div>
                <h3 class="pf-label">Niveau minimum</h3>
                <div class="en-seg ep-seg-fill" role="group" aria-label="Niveau minimum">
                  <button v-for="l in MIN_LEVELS" :key="l" type="button" :aria-pressed="form.minLevel === l" @click="form.minLevel = l">{{ l ? `${l}+` : 'Aucun' }}</button>
                </div>
              </div>
            </div>

            <h3 class="pf-label ep-gap">Qui entre dans le groupe ?</h3>
            <div class="en-seg" role="group" aria-label="Qui entre dans le groupe">
              <button v-for="a in ACCEPTANCES" :key="a.code" type="button" :aria-pressed="form.acceptance === a.code" @click="form.acceptance = a.code">{{ a.label }}</button>
            </div>
            <p class="en-note ep-gap-xs">{{ ACCEPTANCES.find((a) => a.code === form.acceptance)?.hint }}</p>

            <hr class="ep-sep" />
            <h3 class="pf-label">Quand ?</h3>
            <div class="en-seg" role="group" aria-label="Quand">
              <button type="button" :aria-pressed="form.when === 'DATE'" @click="form.when = 'DATE'">À une date</button>
              <button type="button" :aria-pressed="form.when === 'ASAP'" @click="form.when = 'ASAP'">Dès que possible</button>
            </div>

            <template v-if="form.when === 'DATE'">
              <div class="ep-days" role="radiogroup" aria-label="Jour">
                <button v-for="d in dayOptions" :key="d.iso" type="button" role="radio" class="ep-day" :aria-checked="form.day === d.iso" @click="form.day = d.iso">
                  <span class="ep-day-name">{{ d.today ? 'Auj.' : d.short }}</span>
                  <span class="ep-day-num">{{ d.number }}</span>
                  <span class="ep-day-mine">{{ myDays.has(d.weekday) ? 'tes dispos' : '' }}</span>
                </button>
              </div>
              <div class="ep-hours" role="radiogroup" aria-label="Heure">
                <button v-for="h in HOURS" :key="h" type="button" role="radio" class="ep-hour" :aria-checked="form.hour === h" :disabled="isTodayPast(h)" @click="form.hour = h">{{ hourLabel(h) }}</button>
                <div class="ep-hour-other">
                  <span id="ep-hour-other">Autre heure</span>
                  <ErSelect v-model="otherHour" aria-labelledby="ep-hour-other" placeholder="--:--" :options="QUARTER_HOURS" />
                </div>
              </div>
              <p v-if="form.day && form.hour && isTodayPast(form.hour)" class="pf-callout pf-callout--error">Cette heure est déjà passée : choisis plus tard.</p>
              <div v-else-if="form.day && form.hour" class="pf-well ep-slot">
                <p><strong>{{ capitalize(slotText) }}</strong> : {{ inMySlots ? 'dans tes disponibilités' : 'hors de tes disponibilités' }}</p>
                <p v-if="slotPreview">{{ slotPreview.count ? `${slotPreview.count} membre${slotPreview.count > 1 ? 's sont' : ' est'} souvent là à ce moment : ${namesSentence(slotPreview.names, slotPreview.count)}.` : 'Aucun autre membre n’a indiqué ce créneau dans ses disponibilités.' }}</p>
              </div>
            </template>
            <p v-else class="en-note ep-gap-sm">La demande reste ouverte {{ ASAP_EXPIRY_DAYS }} jours, puis se ferme d'elle-même.</p>

            <p class="en-note ep-gap">
              <template v-if="form.when === 'DATE'">{{ reminderText }} </template>
              Un membre accepté ici est retiré des autres sorties à moins de {{ CONFLICT_HOURS }} heures d'écart.
            </p>
          </div>

          <!-- 5. Annonce -->
          <div v-else-if="step === 5">
            <h2 class="en-h2">Un mot pour la guilde</h2>
            <label class="ep-field">
              <span class="pf-label">Description <span class="ep-optional">facultative</span></span>
              <textarea v-model="form.description" class="pf-textarea" :maxlength="DESCRIPTION_MAX" rows="3" placeholder="La strat, ton stuff, ce que tu attends du groupe…" />
            </label>
            <p class="en-note ep-count">{{ form.description.length }} / {{ DESCRIPTION_MAX }}</p>
            <template v-if="!editId">
              <h3 class="pf-label ep-gap">Annonce dans #entraide sur Discord</h3>
              <div class="ep-discord" aria-label="Aperçu du message Discord">
                <p class="ep-discord-bot"><img :src="logo" alt="" /> <strong>Erebor</strong> <span class="ep-discord-app">APP</span></p>
                <div class="ep-embed">
                  <div class="ep-embed-body">
                    <p class="ep-embed-author">{{ authorName }} cherche de l'aide</p>
                    <p class="ep-embed-title">{{ typeOf(form.type)?.short.toUpperCase() }} · {{ previewCard.title }}</p>
                    <p class="ep-embed-desc">{{ form.description.trim() || 'Pas de description.' }}</p>
                    <dl class="ep-embed-fields">
                      <div><dt>Quand</dt><dd>{{ previewCard.when.label }}</dd></div>
                      <div><dt>Places</dt><dd>{{ discordPlaces }}</dd></div>
                      <div v-if="form.tags.length" class="is-wide"><dt>Étiquettes</dt><dd>{{ tagLabels.join(', ') }}</dd></div>
                      <div v-if="previewCard.achievements.length" class="is-wide"><dt>Succès</dt><dd><span v-for="a in previewCard.achievements" :key="a.id" class="ep-embed-line">{{ a.name }}</span></dd></div>
                    </dl>
                    <p class="ep-embed-foot">Erebor · Entraide</p>
                  </div>
                  <img v-if="previewCard.image" :src="previewCard.image" alt="" class="ep-embed-thumb" />
                </div>
              </div>
              <p class="en-note ep-gap-sm">Pas de mention : le message arrive dans #entraide, les membres s'inscrivent sur le site.</p>
            </template>
          </div>

          <p v-if="submitError" class="pf-callout pf-callout--error ep-gap" role="alert">{{ submitError }}</p>

          <div class="ep-nav">
            <button type="button" class="pf-btn ep-nav-btn" :disabled="step === firstStep" @click="step -= 1">← Précédent</button>
            <ButtonRoyal v-if="step < 5" :disabled="!stepValid[step]" @click="next">Suivant →</ButtonRoyal>
            <ButtonRoyal v-else :disabled="submitting || !allValid" @click="publish">{{ submitting ? 'Envoi…' : editId ? 'Enregistrer' : 'Publier la demande' }}</ButtonRoyal>
          </div>
        </FramePanel>

        <aside class="ep-aside" aria-label="Aperçu">
          <Kicker size="sm" class="ep-aside-kicker">Aperçu sur le tableau</Kicker>
          <HelpRequestCard :request="previewCard" preview />
          <div class="ep-guild">
            <Kicker size="sm">Dans la guilde</Kicker>
            <p v-if="!objectiveValid" class="en-text">Choisis un objectif pour voir qui peut venir.</p>
            <p v-else-if="preview" class="en-text">{{ preview.matching ? matchingSentence : 'Aucun membre ne correspond encore d’après les fiches.' }}</p>
            <p v-else class="en-text">…</p>
            <p v-if="!editId && invite.length" class="en-note">{{ invite.length }} membre{{ invite.length > 1 ? 's' : '' }} choisi{{ invite.length > 1 ? 's' : '' }} dans l'annuaire {{ invite.length > 1 ? 'seront invités' : 'sera invité' }} à la publication.</p>
            <p v-if="!editId" class="en-note">Après la publication, tu pourras les inviter un par un depuis ta demande.</p>
          </div>
        </aside>
      </div>
    </template>
  </div>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import TypeIcon from '@/components/entraide/TypeIcon.vue';
import HelpRequestCard from '@/components/entraide/HelpRequestCard.vue';
import { me, referentials } from '@/services/profileApi';
import { directory, helpRequests, myEntraide, entraideError } from '@/services/entraideApi';
import {
  ACCEPTANCES, ACTIVITIES, ASAP_EXPIRY_DAYS, CONFLICT_HOURS, DESCRIPTION_MAX, HOURS, JOB_LEVELS, MAX_ACTIVE_PER_AUTHOR,
  MIN_LEVELS, OBJECTIVE_MAX, OBJECTIVE_MIN, SLOTS_MAX, TAGS, TAG_SUCCES, TYPES,
  dayOf, fold, hourLabel, isPastToday, namesSentence, nextDays, parisDayHour, places, prefillFromQuery, slotLabel, slotOfHour, typeOf,
} from '@/utils/entraide';
import logo from '@/assets/logo/logo-erebor-46.png';
import '@/components/entraide/entraide.css';

// M2 : l'assistant en 5 étapes (création), aussi utilisé pour modifier une demande
// (?modifier=12 : le type et l'objectif restent ceux de la création, comme le veut le serveur).
// Préremplissage par l'adresse depuis l'annuaire : ?dungeon=&achievements=&tag=PASSAGE&invite=12,34
// ou ?type=METIER&job=&jobLevel=. Le serveur valide tout à la publication.
const route = useRoute();
const router = useRouter();
const editId = Number(route.query.modifier) > 0 ? Number(route.query.modifier) : null;

const loading = ref(true);
const loadError = ref('');
const profile = ref(null);
const summary = ref(null);
const reminder = ref(null);
const counts = ref({ dungeons: {}, achievements: {}, jobs: {} });
const dungeons = ref([]);
const jobs = ref([]);
const achievements = ref([]);
const achievementsLoaded = ref(false);
const dungeonInfo = ref(null);
const jobMembers = ref(null);
const preview = ref(null);

const blank = () => ({
  type: null, dungeonId: null, achievementIds: [], jobId: null, jobMinLevel: 0, activity: null, objective: '',
  tags: [], voice: false, slots: 3, minLevel: 0, acceptance: 'MANUELLE', when: 'DATE', day: null, hour: null, description: '',
});
const form = reactive(blank());
const invite = ref([]);
const step = ref(1);
const reached = ref(1);
const firstStep = computed(() => (editId ? 3 : 1));
const dungeonQuery = ref('');
const otherHour = ref('');
// « Autre heure » : tous les quarts d'heure ; taper « 21 » filtre la liste.
const QUARTER_HOURS = Array.from({ length: 96 }, (_, i) => {
  const v = `${String(Math.floor(i / 4)).padStart(2, '0')}:${String((i % 4) * 15).padStart(2, '0')}`;
  return { value: v, label: v.replace(':', ' h ') };
});

const submitting = ref(false);
const submitError = ref('');
const created = ref(null);
const invitedCount = ref(0);
const inviteErrors = ref(0);

// ------------------------------------------------------------ chargement

async function init() {
  loading.value = true;
  loadError.value = '';
  try {
    const [p, s, c, d, j, r] = await Promise.all([
      me.profile(), myEntraide.summary(), directory.counts(), referentials.dungeons(), referentials.jobs(), myEntraide.reminders().catch(() => null),
    ]);
    profile.value = p;
    summary.value = s;
    counts.value = c;
    dungeons.value = d;
    jobs.value = [...j].sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
    reminder.value = r;
    if (editId) {
      await loadForEdit();
    } else {
      applyPrefill();
    }
  } catch (e) {
    loadError.value = entraideError(e, 'L’assistant n’a pas pu être chargé.');
  } finally {
    loading.value = false;
  }
}

function applyPrefill() {
  const p = prefillFromQuery(route.query);
  if (!p.type) return;
  form.type = p.type;
  if (p.dungeonId && dungeons.value.some((d) => d.id === p.dungeonId)) form.dungeonId = p.dungeonId;
  form.achievementIds = p.achievementIds;
  if (p.jobId && jobs.value.some((j) => j.id === p.jobId)) form.jobId = p.jobId;
  form.jobMinLevel = p.jobMinLevel;
  form.tags = p.tags;
  invite.value = p.invite;
  if (p.invite.length) {
    form.slots = Math.max(form.slots, Math.min(SLOTS_MAX, p.invite.length));
    if (p.tags.includes('PASSAGE')) form.when = 'ASAP';
  }
  step.value = 2;
  reached.value = objectiveValid.value ? 3 : 2;
}

async function loadForEdit() {
  const d = await helpRequests.detail(editId);
  if (!d.viewer?.isAuthor) {
    throw { response: { data: { message: 'Seul l’auteur peut modifier cette demande.' } } };
  }
  Object.assign(form, {
    type: d.type,
    dungeonId: d.dungeonId,
    achievementIds: d.achievements.map((a) => a.id),
    jobId: d.jobId,
    jobMinLevel: d.jobMinLevel ?? 0,
    activity: d.activity,
    objective: d.type === 'QUETE' || d.type === 'AUTRE' ? (d.objective || '') : '',
    tags: d.tags.map((t) => t.code),
    voice: d.voice,
    slots: d.slots.total,
    minLevel: d.minLevel,
    acceptance: d.acceptance,
    when: d.when.mode,
    description: d.description || '',
  });
  if (d.when.startsAt) {
    const at = parisDayHour(d.when.startsAt);
    form.day = at.day;
    form.hour = at.hour;
    if (!HOURS.includes(at.hour)) otherHour.value = at.hour;
  }
  step.value = 3;
  reached.value = 5;
}

init();

// ------------------------------------------------------------ objectif

const dungeon = computed(() => dungeons.value.find((d) => d.id === form.dungeonId) || null);
const job = computed(() => jobs.value.find((j) => j.id === form.jobId) || null);

function dungeonMeta(d, withBoss = false) {
  return [d.level ? `Niveau ${d.level}` : null, d.area?.name, d.boss?.name ? (withBoss ? `boss ${d.boss.name}` : d.boss.name) : null].filter(Boolean).join(' · ');
}
const membersCount = (n) => (n ? `${n} membre${n > 1 ? 's' : ''} concerné${n > 1 ? 's' : ''}` : '');

// Suggestions : mes donjons cherchés, puis ceux où je suis partant.
const suggestions = computed(() => {
  const mine = profile.value?.dungeons || {};
  const ids = [...(mine.CHERCHE || []), ...(mine.PARTANT || [])].map((d) => d.id);
  return [...new Set(ids)].map((id) => dungeons.value.find((d) => d.id === id)).filter(Boolean);
});
const dungeonResults = computed(() => {
  const q = fold(dungeonQuery.value.trim());
  if (!q) return suggestions.value;
  return dungeons.value.filter((d) => fold(d.name).includes(q) || fold(d.boss?.name).includes(q)).slice(0, 12);
});

function chooseDungeon(id) {
  form.dungeonId = id;
  form.achievementIds = [];
  dungeonQuery.value = '';
}
function changeDungeon() {
  form.dungeonId = null;
  form.achievementIds = [];
}

watch(() => form.dungeonId, async (id) => {
  achievements.value = [];
  achievementsLoaded.value = false;
  dungeonInfo.value = null;
  if (!id) return;
  try {
    const [list, info] = await Promise.all([referentials.achievements(id), directory.dungeon(id)]);
    if (form.dungeonId !== id) return;
    achievements.value = list;
    dungeonInfo.value = info;
  } catch {
    // les succès et les comptes ne sont qu'une aide : le choix du donjon reste valable
  } finally {
    achievementsLoaded.value = true;
  }
}, { immediate: true });

const dungeonWho = computed(() => {
  const i = dungeonInfo.value;
  if (!i) return '';
  const parts = [];
  if (i.carry.length) parts.push(`${i.carry.length} fait passer`);
  if (i.partant.length) parts.push(`${i.partant.length} partant${i.partant.length > 1 ? 's' : ''}`);
  if (i.cherche.length) parts.push(`${i.cherche.length} cherche${i.cherche.length > 1 ? 'nt' : ''}`);
  return parts.length ? parts.join(' · ') : 'Aucun membre ne l’a encore noté sur sa fiche.';
});

function toggleAchievement(id) {
  const list = form.achievementIds;
  form.achievementIds = list.includes(id) ? list.filter((a) => a !== id) : [...list, id];
}

watch(() => [form.jobId, form.jobMinLevel], async ([id, level]) => {
  jobMembers.value = null;
  if (!id) return;
  try {
    const data = await directory.job(id, level);
    if (form.jobId === id && form.jobMinLevel === level) jobMembers.value = data.items;
  } catch {
    jobMembers.value = null;
  }
}, { immediate: true });

const jobSentence = computed(() => {
  const list = jobMembers.value || [];
  const where = form.jobMinLevel ? ' à ce niveau' : '';
  if (!list.length) return `Aucun membre n’a ce métier${where} pour le moment.`;
  return `${list.length} membre${list.length > 1 ? 's ont' : ' a'} ce métier${where} : ${namesSentence(list.map((m) => m.pseudo), list.length)}.`;
});

const objectiveValid = computed(() => {
  switch (form.type) {
    case 'DONJON': return !!form.dungeonId;
    case 'METIER': return !!form.jobId;
    case 'QUETE': return form.objective.trim().length >= OBJECTIVE_MIN;
    case 'AUTRE': return !!form.activity && form.objective.trim().length >= OBJECTIVE_MIN;
    default: return false;
  }
});

function chooseType(code) {
  if (form.type === code) return;
  Object.assign(form, { type: code, dungeonId: null, achievementIds: [], jobId: null, jobMinLevel: 0, activity: null, objective: '', tags: [] });
  reached.value = 1;
}

// ------------------------------------------------------------ étiquettes

// « Succès » est mis d'office (et figé) dès qu'un succès est coché, comme le fait le serveur.
const successLocked = computed(() => form.type === 'DONJON' && form.achievementIds.length > 0);
watch(successLocked, (locked) => {
  if (locked && !form.tags.includes(TAG_SUCCES)) form.tags = [...form.tags, TAG_SUCCES];
}, { immediate: true });

function toggleTag(code) {
  form.tags = form.tags.includes(code) ? form.tags.filter((t) => t !== code) : [...form.tags, code];
}
const tagLabels = computed(() => form.tags.map((c) => TAGS[form.type]?.find((t) => t.code === c)?.label || c));

// ------------------------------------------------------------ groupe et horaire

const days = nextDays();
const dayOptions = computed(() => (form.day && !days.some((d) => d.iso === form.day) ? [dayOf(form.day), ...days] : days));
const today = days[0].iso;
const isTodayPast = (h) => form.day === today && isPastToday(h);
const myAvailability = computed(() => profile.value?.availability || []);
const myDays = computed(() => new Set(myAvailability.value.map((a) => a.day)));

watch(otherHour, (h) => { if (h) form.hour = h; });
watch(() => form.hour, (h) => { if (HOURS.includes(h)) otherHour.value = ''; });

const chosenDay = computed(() => dayOptions.value.find((d) => d.iso === form.day) || null);
const chosenSlot = computed(() => (form.hour ? slotOfHour(Number(form.hour.split(':')[0])) : null));
const slotText = computed(() => (chosenDay.value && chosenSlot.value ? slotLabel(chosenDay.value.weekday, chosenSlot.value) : ''));
const inMySlots = computed(() => !!chosenDay.value && myAvailability.value.some((a) => a.day === chosenDay.value.weekday && a.slot === chosenSlot.value));
const slotPreview = computed(() => {
  const s = preview.value?.slot;
  return s && chosenDay.value && s.day === chosenDay.value.weekday && s.slot === chosenSlot.value ? s : null;
});
const capitalize = (t) => t.charAt(0).toUpperCase() + t.slice(1);

const reminderText = computed(() => {
  const r = reminder.value;
  if (r && !r.enabled) return 'Ton rappel en message privé est désactivé (Mon profil, onglet Contact).';
  const minutes = r?.minutes ?? 30;
  const delay = minutes >= 60 ? '1 heure' : `${minutes} minutes`;
  return `Toi et les membres acceptés recevez un rappel en message privé Discord ${delay} avant (si Discord est relié).`;
});

const whenReady = computed(() => form.when === 'ASAP' || (!!form.day && !!form.hour && !isTodayPast(form.hour)));

// ------------------------------------------------------------ étapes

const stepValid = computed(() => ({
  1: !!form.type,
  2: objectiveValid.value,
  3: form.tags.length > 0,
  4: whenReady.value && form.slots >= 1,
  5: form.description.length <= DESCRIPTION_MAX,
}));
const allValid = computed(() => [1, 2, 3, 4, 5].every((n) => stepValid.value[n]));

const whenShort = computed(() => {
  if (form.when === 'ASAP') return 'dès que possible';
  if (!chosenDay.value || !form.hour) return 'à choisir';
  return `${chosenDay.value.short} ${hourLabel(form.hour)}`;
});

const steps = computed(() => [
  { n: 1, label: 'Type', sub: typeOf(form.type)?.label || 'à choisir' },
  { n: 2, label: 'Objectif', sub: objectiveValid.value ? previewCard.value.title : 'à choisir' },
  { n: 3, label: 'Étiquettes', sub: form.tags.length ? `${form.tags.length} choisie${form.tags.length > 1 ? 's' : ''}` : 'à choisir' },
  { n: 4, label: 'Groupe et horaire', sub: `${places(form.slots)} · ${whenShort.value}` },
  { n: 5, label: 'Annonce', sub: editId ? 'description' : 'aperçu Discord' },
]);

// Une étape est cochée une fois dépassée (et toujours valable), pas avant d'avoir été ouverte.
const isDone = (n) => n !== step.value && n < reached.value && stepValid.value[n];

function canOpen(n) {
  if (editId && n < 3) return false;
  if (n > reached.value) return false;
  for (let i = 1; i < n; i += 1) if (!stepValid.value[i]) return false;
  return true;
}

// Le défilement se fait dans .app-scroll (App.vue), pas dans la fenêtre.
const scrollToTop = () => document.querySelector('.app-scroll')?.scrollTo({ top: 0 });

function next() {
  if (!stepValid.value[step.value]) return;
  step.value += 1;
  reached.value = Math.max(reached.value, step.value);
  scrollToTop();
}

// ------------------------------------------------------------ aperçus

const authorCharacter = computed(() => (profile.value?.characters || []).find((c) => c.type === 'character') || null);
const authorName = computed(() => authorCharacter.value?.pseudo || profile.value?.pseudo || 'Toi');

const previewCard = computed(() => {
  const type = form.type;
  let title = 'Ton objectif';
  let subtitle = '';
  let image = null;
  if (type === 'DONJON' && dungeon.value) {
    title = dungeon.value.name;
    subtitle = [dungeon.value.level ? `Niveau ${dungeon.value.level}` : null, dungeon.value.area?.name].filter(Boolean).join(' · ');
    image = dungeon.value.image;
  } else if (type === 'METIER' && job.value) {
    title = form.jobMinLevel ? `${job.value.name} ${form.jobMinLevel} et plus` : job.value.name;
    subtitle = 'Un artisan pour un craft ou une forgemagie';
    image = job.value.icon;
  } else if ((type === 'QUETE' || type === 'AUTRE') && form.objective.trim()) {
    title = form.objective.trim();
    subtitle = type === 'QUETE' ? 'Quête' : (ACTIVITIES.find((a) => a.code === form.activity)?.label || 'Autre activité');
  }
  let whenLabel = 'Dès que possible';
  if (form.when === 'DATE') whenLabel = chosenDay.value && form.hour ? `${chosenDay.value.label} · ${hourLabel(form.hour)}` : 'Date à choisir';
  return {
    id: 0,
    type: type || 'AUTRE',
    typeLabel: typeOf(type)?.short || 'Demande',
    title,
    subtitle,
    image,
    when: { mode: form.when, label: whenLabel },
    voice: form.voice,
    minLevel: form.minLevel,
    tags: form.tags.map((code, i) => ({ code, label: tagLabels.value[i] })),
    achievements: achievements.value.filter((a) => form.achievementIds.includes(a.id)).map((a) => ({ id: a.id, name: a.name })),
    description: form.description.trim() || null,
    slots: { accepted: 0, total: form.slots },
    members: [],
    author: authorCharacter.value ? { pseudo: authorCharacter.value.pseudo, class: authorCharacter.value.class, level: authorCharacter.value.level } : null,
    match: null,
  };
});

const discordPlaces = computed(() => {
  let text = places(form.slots);
  if (form.minLevel > 0) text += ` · niveau ${form.minLevel} minimum`;
  return text + (form.acceptance === 'AUTO' ? ' · premiers inscrits' : ' · le demandeur choisit');
});

const matchingSentence = computed(() => {
  const p = preview.value;
  if (!p?.matching) return '';
  return `${p.matching} membre${p.matching > 1 ? 's correspondent' : ' correspond'} : ${namesSentence(p.names, p.matching)}.`;
});

// ------------------------------------------------------------ envoi

function body() {
  const b = {
    slots: form.slots,
    minLevel: form.minLevel,
    acceptance: form.acceptance,
    voice: form.voice,
    description: form.description.trim() || null,
    when: form.when,
    tags: form.tags,
  };
  if (form.when === 'DATE') b.startsAt = `${form.day} ${form.hour}`;
  if (editId) return b;
  b.type = form.type;
  if (form.type === 'DONJON') Object.assign(b, { dungeonId: form.dungeonId, achievementIds: form.achievementIds });
  if (form.type === 'METIER') Object.assign(b, { jobId: form.jobId, jobMinLevel: form.jobMinLevel });
  if (form.type === 'QUETE' || form.type === 'AUTRE') b.objective = form.objective.trim();
  if (form.type === 'AUTRE') b.activity = form.activity;
  return b;
}

// L'aperçu « Dans la guilde » : un brouillon complété par des valeurs provisoires (les étiquettes
// et l'heure ne changent pas qui correspond), 400 ms après la dernière modification.
let previewTimer = null;
let previewId = 0;
watch(() => (objectiveValid.value && !editId ? JSON.stringify(body()) : null), (key) => {
  clearTimeout(previewTimer);
  if (!key) return;
  previewTimer = setTimeout(async () => {
    const id = ++previewId;
    const draft = body();
    if (!draft.tags.length) draft.tags = [TAGS[form.type][0].code];
    if (draft.when === 'DATE' && !whenReady.value) {
      draft.when = 'ASAP';
      delete draft.startsAt;
    }
    try {
      const data = await helpRequests.preview(draft);
      if (id === previewId) preview.value = data;
    } catch {
      if (id === previewId) preview.value = null;
    }
  }, 400);
});

async function publish() {
  if (!allValid.value || submitting.value) return;
  submitting.value = true;
  submitError.value = '';
  try {
    if (editId) {
      await helpRequests.update(editId, body());
      router.push(`/entraide/demandes/${editId}`);
      return;
    }
    const d = await helpRequests.create(body());
    // Les invitations partent ensemble (7 au plus) : le serveur les range une à une sur la demande.
    const sent = await Promise.allSettled(invite.value.map((userId) => helpRequests.invite(d.id, userId)));
    invitedCount.value = sent.filter((r) => r.status === 'fulfilled').length;
    inviteErrors.value = sent.length - invitedCount.value;
    created.value = d;
    if (summary.value) summary.value.openRequests += 1;
    scrollToTop();
  } catch (e) {
    submitError.value = entraideError(e, 'La demande n’a pas pu être publiée.');
  } finally {
    submitting.value = false;
  }
}

function restart() {
  Object.assign(form, blank());
  invite.value = [];
  created.value = null;
  preview.value = null;
  step.value = 1;
  reached.value = 1;
  router.replace({ query: {} });
}

// ------------------------------------------------------------ blocages

const blocker = computed(() => {
  if (!profile.value || created.value) return null;
  if (!profile.value.characterId) {
    return { title: 'Il te faut un personnage', text: 'Ton compte n’a pas de personnage actif dans le registre : demande à un enrôleur de le relier, puis reviens poster ta demande.', to: '/profil', action: 'Voir mon profil' };
  }
  if (!editId && summary.value && summary.value.openRequests >= MAX_ACTIVE_PER_AUTHOR) {
    return { title: `Tu as déjà ${MAX_ACTIVE_PER_AUTHOR} demandes ouvertes`, text: 'Clos une de tes demandes pour en poster une nouvelle.', to: '/entraide/mes-demandes', action: 'Voir mes demandes' };
  }
  return null;
});
</script>

<style scoped>
.ep-hero { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 6px 24px; margin: 4px 0 22px; }
.ep-hero .en-h1 { margin: 0; }

/* Étapes */
.ep-steps { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin: 0 0 22px; padding: 0; list-style: none; }
.ep-step {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 56px;
  padding: 8px 12px;
  font: inherit;
  text-align: left;
  color: var(--er-text-soft);
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.ep-step:disabled { cursor: default; }
.ep-step:not(:disabled):hover { border-color: var(--er-gold); }
.ep-step:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ep-step.is-current { color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 16%, var(--er-panel)); border-color: var(--er-gold); }
.ep-step-num { display: grid; place-items: center; flex: none; width: 30px; height: 30px; font-size: 13px; border: 1px solid var(--er-line); border-radius: 50%; }
.ep-step.is-done .ep-step-num { color: var(--success); border-color: var(--success); }
.ep-step-text { display: flex; flex-direction: column; min-width: 0; font-size: 13px; line-height: 1.3; }
.ep-step-text strong { font-size: 15px; color: var(--er-text); }
.ep-step.is-done .ep-step-text strong { color: var(--success); }
.ep-step-text span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--er-muted); }
.ep-step-mobile { display: none; }

.ep-layout { display: grid; grid-template-columns: minmax(0, 1fr) 400px; gap: 26px; align-items: start; }
.ep-main { padding: 28px; }
.ep-aside { position: sticky; top: 24px; display: flex; flex-direction: column; gap: 10px; }
.ep-aside-kicker { margin-bottom: 4px; }
.ep-guild { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; padding: 0 4px; }

.ep-optional { font-family: var(--er-font-body); font-size: 14px; font-weight: 400; letter-spacing: 0; text-transform: none; color: var(--er-muted); }
.ep-lead { margin-bottom: 16px; }
.ep-field { display: block; }
.ep-count { margin-top: 4px; text-align: right; }
.ep-gap { margin-top: 22px; }
.ep-gap-sm { margin-top: 12px; }
.ep-gap-xs { margin-top: 6px; }
.ep-small { margin: 4px 0 0; font-size: 15px; color: var(--er-text-soft); }
.ep-sep { margin: 22px 0 18px; border: 0; border-top: 1px solid var(--er-line-soft); }
.ep-two { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; }
.ep-seg-fill { display: flex; }
.ep-seg-fill button { flex: 1; min-width: 0; padding: 0 6px; }

/* 1. Types */
.ep-types { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; margin-bottom: 16px; }
.ep-type {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 6px;
  padding: 20px;
  font: inherit;
  text-align: left;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.ep-type:hover { border-color: var(--er-gold); }
.ep-type:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ep-type[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 16%, transparent); border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); }
.ep-type-icon { display: grid; place-items: center; width: 48px; height: 48px; margin-bottom: 8px; color: var(--er-gold-light); border: 1px solid var(--er-line); border-radius: 50%; }
.ep-type-title { font-family: var(--er-font-display); font-size: 19px; font-weight: 600; color: var(--er-gold-pale); }
.ep-type-hint { font-size: 15px; color: var(--er-text-soft); }
.ep-type-ex { font-size: 13px; font-style: italic; color: var(--er-faint); }

/* 2. Donjon */
.ep-dungeon { display: flex; align-items: center; gap: 18px; padding: 8px 0 18px; }
.ep-dungeon-img { flex: none; width: 76px; height: 76px; object-fit: contain; }
.ep-dungeon-text { flex: 1; min-width: 0; }
.ep-dungeon-text p { margin: 0; }
.ep-dungeon-name { font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.ep-list-label { margin: 12px 0 8px; }
.ep-dlist { display: flex; flex-direction: column; gap: 6px; max-height: 420px; margin: 0; padding: 0; overflow-y: auto; list-style: none; }
.ep-drow {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 56px;
  padding: 6px 12px;
  font: inherit;
  text-align: left;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ep-drow:hover { border-color: var(--er-gold); }
.ep-drow:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.ep-drow-img { display: grid; place-items: center; flex: none; width: 42px; height: 42px; }
.ep-drow-img img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.ep-drow-text { display: flex; flex-direction: column; flex: 1; min-width: 0; font-size: 15px; }
.ep-drow-text span { font-size: 14px; }
.ep-drow-who { flex: none; font-size: 14px; color: var(--er-muted); }

.ep-sub-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 12px; margin: 10px 0 10px; }
.ep-sub-head .en-h3 { margin: 0; }
.ep-achs { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.ep-ach-icon { display: inline-block; width: 24px; height: 24px; margin-right: 6px; vertical-align: -6px; }
.ep-ach {
  display: grid;
  grid-template-columns: 24px 150px minmax(0, 1fr) auto;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 48px;
  padding: 8px 12px;
  font: inherit;
  text-align: left;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ep-ach:not(:disabled):hover { border-color: var(--er-gold); }
.ep-ach:disabled { cursor: default; }
.ep-ach:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.ep-ach[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 12%, transparent); border-color: var(--er-gold); }
.ep-ach-mark { display: grid; place-items: center; color: var(--er-gold-light); }
.ep-ach-name { font-size: 16px; }
.ep-ach-desc { font-size: 14px; color: var(--er-text-soft); }
.ep-ach-who { font-size: 13px; color: var(--er-muted); white-space: nowrap; }

/* 2. Métier */
.ep-jobs { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 8px; }
.ep-job {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  min-height: 104px;
  padding: 10px 6px;
  font: inherit;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ep-job img { width: 40px; height: 40px; object-fit: contain; }
.ep-job:not(:disabled):hover { border-color: var(--er-gold); }
.ep-job:disabled { opacity: .4; cursor: default; }
.ep-job:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.ep-job[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 16%, transparent); border-color: var(--er-gold); opacity: 1; }
.ep-job-name { font-size: 15px; text-align: center; }
.ep-job-who { font-size: 13px; color: var(--er-muted); }

/* 4. Jours et heures */
.ep-days { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 8px; margin-top: 14px; }
.ep-day {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 2px;
  min-height: 82px;
  padding: 8px 4px;
  font: inherit;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ep-day:hover { border-color: var(--er-gold); }
.ep-day:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.ep-day[aria-checked='true'] { background: color-mix(in srgb, var(--er-gold) 14%, transparent); border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); }
.ep-day-name { font-size: 13px; color: var(--er-muted); }
.ep-day-num { font-family: var(--er-font-display); font-size: 20px; font-weight: 600; }
.ep-day-mine { min-height: 16px; font-size: 12px; color: var(--success); }
.ep-hours { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-top: 10px; }
.ep-hour {
  min-width: 52px;
  min-height: 44px;
  padding: 0 10px;
  font: inherit;
  font-size: 15px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 40%, transparent);
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.ep-hour:not(:disabled):hover { border-color: var(--er-gold); }
.ep-hour:disabled { opacity: .35; cursor: not-allowed; }
.ep-hour:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.ep-hour[aria-checked='true'] { color: var(--er-gold-pale); border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); }
.ep-hour-other { display: inline-flex; align-items: center; gap: 8px; font-size: 14px; color: var(--er-muted); }
.ep-hour-other .ers { width: 130px; }
.ep-slot { margin-top: 16px; font-size: 16px; }
.ep-slot p { margin: 0 0 6px; }
.ep-slot p:last-child { margin: 0; }

/* 5. Aperçu Discord (stylisé avec les tokens du site) */
.ep-discord { padding: 14px 16px; background: color-mix(in srgb, var(--er-bg) 70%, var(--er-panel-2)); border: 1px solid var(--er-line-soft); }
.ep-discord-bot { display: flex; align-items: center; gap: 8px; margin: 0 0 10px; font-size: 15px; }
.ep-discord-bot img { width: 32px; height: 32px; border-radius: 50%; }
.ep-discord-app { padding: 0 5px; font-size: 11px; font-weight: 700; color: var(--er-on-discord); background: var(--er-discord); }
.ep-embed { display: flex; gap: 14px; padding: 12px 14px; background: var(--er-panel-2); border-left: 4px solid var(--er-gold); }
.ep-embed-body { flex: 1; min-width: 0; font-size: 15px; }
.ep-embed-body p { margin: 0 0 6px; }
.ep-embed-author { font-size: 14px; color: var(--er-text-soft); }
.ep-embed-title { font-weight: 700; color: var(--er-state-partant); }
.ep-embed-desc { overflow-wrap: anywhere; }
.ep-embed-fields { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 16px; margin: 8px 0; }
.ep-embed-fields .is-wide { grid-column: 1 / -1; }
.ep-embed-fields dt { font-weight: 700; }
.ep-embed-fields dd { margin: 0; color: var(--er-text-soft); }
.ep-embed-line { display: block; }
.ep-embed-foot { font-size: 12px; color: var(--er-muted); }
.ep-embed-thumb { flex: none; width: 72px; height: 72px; object-fit: contain; }

/* Navigation */
.ep-nav { display: flex; justify-content: space-between; gap: 12px; margin-top: 28px; padding-top: 18px; border-top: 1px solid var(--er-line-soft); }
.ep-nav-btn { min-height: 46px; padding: 0 18px; }

/* Succès et blocages */
.ep-done { max-width: 740px; margin: 10px auto 0; padding: 36px 32px; text-align: center; }
.ep-done .en-text { margin-bottom: 10px; }
.ep-done-check { display: inline-grid; place-items: center; width: 64px; height: 64px; margin-bottom: 14px; color: var(--er-on-gold); background: var(--success); border-radius: 50%; }
.ep-done-match { margin: 18px 0 6px; text-align: left; }
.ep-done-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; margin-top: 22px; }

@media (max-width: 1100px) {
  .ep-layout { grid-template-columns: minmax(0, 1fr) 340px; }
  .ep-jobs { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .ep-ach { grid-template-columns: 24px minmax(0, 1fr) auto; }
  .ep-ach-desc { grid-column: 2 / -1; }
}
@media (max-width: 960px) {
  .ep-layout { grid-template-columns: minmax(0, 1fr); }
  .ep-aside { position: static; }
  .ep-steps { display: none; }
  .ep-step-mobile { display: flex; flex-direction: column; gap: 2px; margin: 0 0 12px; font-family: var(--er-font-display); font-size: 20px; color: var(--er-gold-pale); }
}
@media (max-width: 640px) {
  .ep-main { padding: 20px 16px 0; }
  .ep-types { grid-template-columns: minmax(0, 1fr); }
  .ep-two { grid-template-columns: minmax(0, 1fr); }
  .ep-jobs { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  .ep-days { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .ep-ach { grid-template-columns: 20px minmax(0, 1fr); }
  .ep-ach-who { grid-column: 2; }
  .ep-embed-fields { grid-template-columns: minmax(0, 1fr); }
  .ep-dungeon { flex-wrap: wrap; align-items: flex-start; gap: 12px 14px; }
  .ep-dungeon-img { width: 56px; height: 56px; }
  .ep-dungeon-text { flex-basis: calc(100% - 70px); }
  .ep-dungeon-name { font-size: 19px; }
  .ep-dungeon > .pf-btn { margin-left: 70px; }
  /* Retour / Suivant collés en bas */
  .ep-nav { position: sticky; bottom: 0; z-index: 5; margin: 24px -16px 0; padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); background: var(--er-panel); }
  .ep-nav > * { flex: 1; }
  .ep-done { padding: 28px 18px; }
}
</style>
