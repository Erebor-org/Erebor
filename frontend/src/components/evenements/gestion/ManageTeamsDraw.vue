<template>
  <div class="eg-section">
    <div class="mtd-head">
      <p class="mtd-sum">{{ preview.text }}<template v-if="detail.teamsAnnouncedAt"> · annoncées {{ atText(detail.teamsAnnouncedAt, now) }}</template>.</p>
      <div v-if="!closed" class="mtd-acts">
        <ButtonRoyal size="sm" :disabled="busy || !canDraw" @click="draw">{{ teams.length ? 'Tirer à nouveau' : 'Tirer au sort' }}</ButtonRoyal>
        <button v-if="!detail.teamsAnnouncedAt" type="button" class="pf-btn" :disabled="busy || !teams.length" @click="announce">Annoncer les équipes</button>
      </div>
    </div>

    <p v-if="!canDraw && !closed && !teams.length" class="eg-intro">{{ drawWait }}</p>
    <p v-if="shortTeams.length" class="eg-intro mtd-short" role="status">
      {{ shortTeams.map((t) => t.name).join(', ') }} {{ shortTeams.length > 1 ? 'sont' : 'est' }} sous le minimum ({{ detail.teamMin }}) : ajuste la taille (onglet Infos) puis tire à nouveau, ou déplace des membres.
    </p>

    <ul v-if="teams.length" class="mtd-grid">
      <li v-for="t in teams" :key="t.id" class="mtd-team">
        <h3 class="mtd-name">{{ t.name }}</h3>
        <ul class="mtd-members">
          <li v-for="m in t.members" :key="m.userId" class="mtd-member">
            <span class="mtd-who">
              <PersonName :person="m" />
              <span v-if="m.userId === t.captainUserId" class="mtd-cap">Capitaine</span>
            </span>
            <span v-if="!closed" class="mtd-member-acts">
              <ErSelect
                v-if="teams.length > 1"
                class="mtd-move"
                :model-value="null"
                :options="teams.filter((o) => o.id !== t.id).map((o) => ({ value: o.id, label: o.name }))"
                placeholder="Déplacer vers…"
                :disabled="busy"
                :aria-label="`Déplacer ${m.pseudo} vers une autre équipe`"
                @update:model-value="(to) => to && move(m, Number(to))"
              />
              <button v-if="m.userId !== t.captainUserId" type="button" class="pf-link mtd-link" :disabled="busy" :aria-label="`Nommer ${m.pseudo} capitaine`" @click="captain(t, m)">nommer capitaine</button>
            </span>
          </li>
        </ul>
      </li>
    </ul>

    <p class="eg-help">Le jour J, parmi les présents (pointe les absents dans l’onglet Inscrits). Les équipes sont aussi équilibrées que possible, jamais plus que le maximum ; le capitaine est tiré au hasard. Tu peux le changer et déplacer un membre ; après l’annonce, seuls les membres concernés sont prévenus.</p>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// L'onglet Équipes au tirage au sort (lot 12.1, R1, maquette « gestion, tirage ») : ce que donne le
// tirage avec les présents, « Tirer au sort », les équipes en cartes (capitaine, déplacer), puis
// « Annoncer les équipes » (cloche et Discord, une fois). Le serveur tire (random_int) et vérifie.
import { confirmAction } from '@/composables/useConfirm';
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import PersonName from '../PersonName.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { atText } from '@/utils/events';
import { drawPreview } from '@/utils/eventsTeams';
import './gestion.css';

const props = defineProps({
  detail: { type: Object, required: true },
  now: { type: Date, default: () => new Date() },
});
const emit = defineEmits(['update']);

const { busy, error, done, run } = useManageAction();
const short = ref([]);

const closed = computed(() => ['CLOSED', 'CANCELLED'].includes(props.detail.status));
const teams = computed(() => props.detail.teams ?? []);
const presents = computed(() => (props.detail.type === 'SKIN'
  ? (props.detail.skinsAdmin ?? []).filter((s) => !s.disqualified).length
  : (props.detail.participants ?? []).filter((p) => p.present !== false).length));
const preview = computed(() => drawPreview(presents.value, props.detail.teamMax));
const resultsEntered = computed(() => (props.detail.resultsDraft ?? []).some((r) => r.kamasWon !== null && r.kamasWon !== undefined));
const registrationOpen = computed(() => props.detail.moment === 'OPEN');
const canDraw = computed(() => props.detail.status === 'PUBLISHED' && !registrationOpen.value && presents.value > 0 && !resultsEntered.value);
const drawWait = computed(() => {
  if (registrationOpen.value) return props.detail.type === 'SKIN' ? 'Le tirage se fait une fois le dépôt clos.' : 'Le tirage se fait une fois les inscriptions closes, le jour J.';
  if (!presents.value) return 'Personne n’est présent : rien à tirer.';
  return '';
});
const shortTeams = computed(() => teams.value.filter((t) => short.value.includes(t.id) || t.members.length < props.detail.teamMin));

async function apply(call, success) {
  const next = await run(call, success);
  if (next) emit('update', next);
  return next;
}

async function draw() {
  if (teams.value.length) {
    const body = props.detail.teamsAnnouncedAt ? 'Les équipes sont déjà annoncées : chacun est prévenu de sa nouvelle équipe.' : 'Le tirage précédent est remplacé.';
    if (!(await confirmAction({ title: 'Tirer les équipes à nouveau ?', body, confirmLabel: 'Tirer à nouveau' }))) return;
  }
  const next = await apply(() => adminEvents.drawTeams(props.detail.id), 'Équipes tirées.');
  if (next) short.value = next.short ?? [];
}
async function announce() {
  const discord = props.detail.raw?.announceDiscord ? ' Les équipes partent aussi sur Discord.' : '';
  if (!(await confirmAction({ title: 'Annoncer les équipes ?', body: `Chaque membre reçoit son équipe dans sa cloche.${discord} Une seule fois.`, confirmLabel: 'Annoncer' }))) return;
  apply(() => adminEvents.announceTeams(props.detail.id), 'Équipes annoncées.');
}
const captain = (team, m) => apply(() => adminEvents.updateTeam(props.detail.id, team.id, { captainUserId: m.userId }), `${m.pseudo} est capitaine.`);
function move(m, toId) {
  const target = teams.value.find((t) => t.id === toId);
  return apply(() => adminEvents.composeTeam(props.detail.id, toId, [...target.members.map((x) => x.userId), m.userId]), `${m.pseudo} rejoint ${target.name}.`);
}
</script>

<style scoped>
.mtd-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mtd-sum { margin: 0; flex: 1; min-width: 220px; font-size: 15px; color: var(--er-text-soft); }
.mtd-acts { display: flex; flex-wrap: wrap; gap: 8px; }
.mtd-short { border-left-color: var(--er-red-bright); }
.mtd-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
.mtd-team { display: flex; flex-direction: column; gap: 8px; padding: 12px 14px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 45%, transparent); }
.mtd-name { margin: 0; font-family: var(--er-font-display); font-size: 17px; font-weight: 600; color: var(--er-gold-pale); }
.mtd-members { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.mtd-member { display: flex; flex-direction: column; gap: 4px; padding: 6px 0; font-size: 14px; border-top: 1px solid var(--er-line-soft); }
.mtd-who { display: flex; align-items: center; justify-content: space-between; gap: 6px; min-height: 36px; font-weight: 700; }
.mtd-member-acts { display: flex; align-items: center; gap: 8px; }
.mtd-cap { padding: 1px 6px; border: 1px solid var(--er-gold); font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--er-gold-light); }
.mtd-link { font-size: 12px; }
.mtd-move { flex: 1; min-width: 0; }
</style>
