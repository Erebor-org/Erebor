<template>
  <div class="eg-section">
    <div class="mr-head">
      <p class="mr-count">
        <template v-if="detail.type === 'SKIN'">{{ skins.length }} skin{{ skins.length > 1 ? 's' : '' }} déposé{{ skins.length > 1 ? 's' : '' }}. Pénalise un skin déjà présenté (son historique est sous lui) ou exclus-le du classement.</template>
        <template v-else>{{ presentCount }} présent{{ presentCount > 1 ? 's' : '' }} sur {{ participants.length }} inscrit{{ participants.length > 1 ? 's' : '' }}<template v-if="detail.capacity"> ({{ detail.capacity }} places)</template> · le jour J, décoche les absents : seuls les présents reçoivent les points de participation.</template>
      </p>
      <button v-if="canAdd" type="button" class="pf-btn" :aria-expanded="String(adding)" aria-controls="mr-add" @click="adding = !adding">+ Inscrire un membre</button>
    </div>

    <form v-if="adding" id="mr-add" class="mr-add" @submit.prevent="add">
      <div class="eg-field mr-add-who">
        <label for="mr-member" class="pf-label">Membre</label>
        <ErSelect id="mr-member" v-model="newMember" :options="candidates.map((m) => ({ value: m.userId, label: m.pseudo }))" placeholder="Choisis un membre" required />
      </div>
      <div v-if="freeTeams" class="eg-field mr-add-who">
        <label for="mr-team" class="pf-label">Équipe</label>
        <ErSelect id="mr-team" v-model="newTeam" :options="teamOptions" />
      </div>
      <div v-if="freeTeams && newTeam === 'new'" class="eg-field mr-add-who">
        <label for="mr-team-name" class="pf-label">Nom de la nouvelle équipe (facultatif)</label>
        <input id="mr-team-name" v-model="newTeamName" class="pf-input" maxlength="40" autocomplete="off" />
      </div>
      <div v-if="isLoto" class="eg-field">
        <label for="mr-prosp" class="pf-label">Prospection</label>
        <input id="mr-prosp" v-model.number="newProspection" type="number" min="0" max="2000" class="pf-input" />
      </div>
      <button type="submit" class="pf-btn" :disabled="busy || newMember === null">Inscrire</button>
      <p class="eg-help mr-add-help">Avec son personnage principal. Une place libre, sinon il passe quand même : c’est toi qui décides.<template v-if="freeTeams"> En équipes libres, il rejoint l’équipe que tu choisis (même fermée), ou en crée une dont il est capitaine.</template></p>
    </form>

    <!-- Le concours de skin : les dépôts, le décompte provisoire, la pénalité et l'historique (§ 9.4). -->
    <template v-if="detail.type === 'SKIN'">
      <p v-if="!skins.length" class="eg-empty">Aucun skin déposé pour l’instant.</p>
      <ul v-else class="mr-skins">
        <li v-for="s in skins" :key="s.id" class="mr-skin" :class="{ 'is-out': s.disqualified }">
          <img :src="mediaUrl(s.thumbUrl)" alt="" class="mr-skin-img" loading="lazy" />
          <div class="mr-skin-body">
            <p class="mr-skin-title"><b>{{ s.title || 'Sans titre' }}</b> · <PersonName :person="s.author" /></p>
            <p class="eg-help">{{ s.votes }} vote{{ s.votes > 1 ? 's' : '' }}<template v-if="s.penalty"> · −{{ s.penalty }} de pénalité</template> · net {{ s.net }}<template v-if="s.place"> · {{ placeText(s.place) }} provisoire</template><template v-if="s.disqualified"> · exclu</template></p>
            <div v-if="s.history.length" class="mr-history">
              <span class="eg-help">Déjà présentés :</span>
              <RouterLink v-for="(h, i) in s.history" :key="i" :to="`/evenements/${h.slug}`" class="mr-history-item" :title="`${h.title || 'Sans titre'} · ${h.event}`">
                <img :src="mediaUrl(h.thumbUrl)" :alt="`${h.title || 'Sans titre'}, ${h.event}`" loading="lazy" />
              </RouterLink>
            </div>
            <details class="mr-judge" :open="judging === s.id" @toggle="(e) => { if (e.target.open) openJudge(s); }">
              <summary>Pénalité ou exclusion</summary>
              <div class="mr-judge-form">
                <div class="eg-field">
                  <label :for="`mr-pen-${s.id}`" class="pf-label">Votes retirés</label>
                  <input :id="`mr-pen-${s.id}`" v-model.number="judge.penaltyVotes" type="number" min="0" class="pf-input" />
                </div>
                <div class="eg-field mr-judge-reason">
                  <label :for="`mr-why-${s.id}`" class="pf-label">Raison (publique)</label>
                  <input :id="`mr-why-${s.id}`" v-model="judge.penaltyReason" class="pf-input" maxlength="120" placeholder="Skin déjà présenté en novembre" />
                </div>
                <button type="button" class="eg-switch" :aria-pressed="judge.disqualified ? 'true' : 'false'" @click="judge.disqualified = !judge.disqualified">
                  <span class="eg-switch-track" aria-hidden="true" />Exclu du classement
                </button>
                <button type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="saveJudge(s)">Enregistrer</button>
              </div>
            </details>
          </div>
        </li>
      </ul>
      <p class="eg-help">Le décompte reste secret côté membres jusqu’à la publication des résultats.</p>
    </template>

    <template v-else>
      <p v-if="!participants.length" class="eg-empty">Personne n’est inscrit pour l’instant.</p>
      <template v-for="g in groups" :key="g.team?.id ?? 'none'">
      <h3 v-if="team && (g.team || groups.length > 1)" class="eg-h3 mr-team">{{ g.team ? g.team.name : 'Sans équipe' }}<span class="eg-help mr-team-n"> · {{ g.people.length }}</span></h3>
      <ul class="mr-list">
        <li v-for="p in g.people" :key="p.userId" class="mr-row">
          <span class="mr-who">
            <PersonName :person="p" />
            <span class="eg-help mr-sub">{{ classLabel(p.class) }}<template v-if="isLoto"> · prospection {{ p.prospection ?? '—' }}</template> · inscrit le {{ shortDay(p.registeredAt) }}</span>
          </span>
          <button type="button" class="eg-switch" :aria-pressed="p.present !== false ? 'true' : 'false'" :disabled="busy || closed" @click="togglePresent(p)">
            <span class="eg-switch-track" aria-hidden="true" />présent<span class="tv-sr-only"> : {{ p.pseudo }}</span>
          </button>
          <button v-if="!closed" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Désinscrire ${p.pseudo}`" @click="unregister(p)">×</button>
        </li>
      </ul>
      </template>

      <template v-if="waitlist.length">
        <h3 class="eg-h3">Liste d’attente · {{ waitlist.length }}</h3>
        <ol class="mr-list mr-wait">
          <li v-for="p in waitlist" :key="p.userId" class="mr-row">
            <span class="mr-who"><PersonName :person="p" /><span class="eg-help mr-sub">inscrit le {{ shortDay(p.registeredAt) }}</span></span>
            <button v-if="!closed" type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="promote(p)">Inscrire</button>
            <button v-if="!closed" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Retirer ${p.pseudo} de la liste d’attente`" @click="unregister(p)">×</button>
          </li>
        </ol>
      </template>
    </template>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// Les inscrits (spec 12, § 9.7) : la liste, « présent » à pointer le jour J, inscrire un membre, la
// liste d'attente ; pour un concours de skin, les dépôts avec l'historique de leur auteur et la
// pénalité. Le serveur vérifie tout (personnage principal, statut, droits).
import { confirmAction } from '@/composables/useConfirm';
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, reactive, ref } from 'vue';
import PersonName from '../PersonName.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { classLabel } from '@/utils/classes';
import { mediaUrl, placeText, shortDay } from '@/utils/events';
import { groupByTeam, isFreeTeams, isTeam } from '@/utils/eventsTeams';
import './gestion.css';

const props = defineProps({
  detail: { type: Object, required: true },
  members: { type: Array, default: () => [] },
});
const emit = defineEmits(['update']);

const { busy, error, done, run } = useManageAction();
const adding = ref(false);
const newMember = ref(null);
const newProspection = ref(null);
const newTeam = ref('new');
const newTeamName = ref('');
const judging = ref(null);
const judge = reactive({ penaltyVotes: 0, penaltyReason: '', disqualified: false });

const isLoto = computed(() => props.detail.type === 'LOTO');
const team = computed(() => isTeam(props.detail));
const freeTeams = computed(() => isFreeTeams(props.detail));
const teamOptions = computed(() => [
  { value: 'new', label: 'Une nouvelle équipe (il en est capitaine)' },
  ...(props.detail.teams ?? []).filter((t) => t.members.length < props.detail.teamMax).map((t) => ({ value: t.id, label: `${t.name} · ${t.members.length} / ${props.detail.teamMax}` })),
]);
/** Groupés par équipe (lot 12.1, R4) ; un seul groupe pour un événement individuel. */
const groups = computed(() => (team.value ? groupByTeam(participants.value, props.detail.teams ?? []).filter((g) => g.people.length) : [{ team: null, people: participants.value }]));
const closed = computed(() => ['CLOSED', 'CANCELLED'].includes(props.detail.status));
const canAdd = computed(() => props.detail.type !== 'SKIN' && props.detail.status === 'PUBLISHED');
const participants = computed(() => props.detail.participants ?? []);
const waitlist = computed(() => props.detail.waitlistMembers ?? []);
const skins = computed(() => props.detail.skinsAdmin ?? []);
const presentCount = computed(() => participants.value.filter((p) => p.present !== false).length);
const candidates = computed(() => {
  const taken = new Set(participants.value.map((p) => p.userId));
  return props.members.filter((m) => !taken.has(m.userId));
});

async function apply(call, success) {
  const next = await run(call, success);
  if (next) emit('update', next);
  return next;
}

async function add() {
  const prospection = isLoto.value && Number.isInteger(newProspection.value) ? newProspection.value : null;
  const call = freeTeams.value
    ? () => adminEvents.registerInTeam(props.detail.id, newMember.value, newTeam.value === 'new' ? null : newTeam.value, newTeamName.value.trim(), prospection)
    : () => adminEvents.register(props.detail.id, newMember.value, prospection);
  if (await apply(call, 'Membre inscrit.')) {
    newMember.value = null;
    newProspection.value = null;
    newTeam.value = 'new';
    newTeamName.value = '';
    adding.value = false;
  }
}
const promote = (p) => apply(() => adminEvents.register(props.detail.id, p.userId), `${p.pseudo} est inscrit.`);
const togglePresent = (p) => apply(() => adminEvents.setPresent(props.detail.id, p.userId, p.present === false));
async function unregister(p) {
  if (!(await confirmAction({ title: `Désinscrire ${p.pseudo} ?`, confirmLabel: 'Désinscrire', danger: true }))) return;
  apply(() => adminEvents.unregister(props.detail.id, p.userId), `${p.pseudo} est désinscrit.`);
}

function openJudge(s) {
  judging.value = s.id;
  Object.assign(judge, { penaltyVotes: s.penalty ?? 0, penaltyReason: s.penaltyReason ?? '', disqualified: s.disqualified });
}
const saveJudge = (s) => apply(() => adminEvents.judgeSkin(props.detail.id, s.id, {
  penaltyVotes: Number(judge.penaltyVotes) || 0,
  penaltyReason: judge.penaltyReason.trim() || null,
  disqualified: judge.disqualified,
}), 'Enregistré.');
</script>

<style scoped>
.mr-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mr-count { margin: 0; flex: 1; min-width: 240px; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.mr-add { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; padding: 14px; border: 1px solid var(--er-line); }
.mr-add-who { flex: 1; min-width: 200px; }
.mr-add-help { flex-basis: 100%; margin: 0; }
.mr-team { display: flex; align-items: baseline; gap: 4px; margin-top: 10px; }
.mr-team-n { margin: 0; font-family: var(--er-font-body); }
.mr-list { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 22px; margin: 0; padding: 0; list-style: none; }
.mr-row { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
.mr-who { display: flex; flex-direction: column; flex: 1; min-width: 0; font-weight: 700; }
.mr-sub { margin: 0; font-weight: 400; }
.mr-skins { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.mr-skin { display: flex; gap: 14px; padding: 10px; border: 1px solid var(--er-line); }
.mr-skin.is-out { opacity: .6; }
.mr-skin-img { flex: none; width: 96px; height: 96px; object-fit: cover; border: 1px solid var(--er-line); }
.mr-skin-body { display: flex; flex-direction: column; gap: 6px; flex: 1; min-width: 0; }
.mr-skin-title { margin: 0; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.mr-history { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.mr-history-item img { display: block; width: 40px; height: 40px; object-fit: cover; border: 1px solid var(--er-line); }
.mr-judge summary { cursor: pointer; font-size: 13px; color: var(--er-gold-light); }
.mr-judge-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; margin-top: 8px; }
.mr-judge-form .eg-field { width: 150px; }
.mr-judge-form .mr-judge-reason { flex: 1; min-width: 200px; width: auto; }
@media (max-width: 760px) {
  .mr-list { grid-template-columns: minmax(0, 1fr); }
}
</style>
