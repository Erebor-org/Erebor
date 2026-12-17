<template>
  <div class="eg-section">
    <div class="mtf-head">
      <p class="mtf-sum">{{ teamsSummary(detail) }}<template v-if="detail.registrationClosesAt"> · clôture {{ atText(detail.registrationClosesAt, now) }}</template>. Les capitaines composent ; tu peux corriger.</p>
      <button v-if="!closed" type="button" class="pf-btn" :aria-expanded="String(creating)" aria-controls="mtf-create" @click="creating = !creating">+ Créer une équipe</button>
    </div>

    <form v-if="creating" id="mtf-create" class="mtf-form" @submit.prevent="create">
      <div class="eg-field mtf-grow">
        <label for="mtf-new-name" class="pf-label">Nom (facultatif)</label>
        <input id="mtf-new-name" v-model="newName" class="pf-input" maxlength="40" autocomplete="off" />
      </div>
      <div class="eg-field mtf-grow">
        <label for="mtf-new-captain" class="pf-label">Capitaine (un inscrit)</label>
        <ErSelect id="mtf-new-captain" v-model="newCaptain" :options="registeredOptions" placeholder="Choisis un inscrit" />
      </div>
      <button type="submit" class="pf-btn" :disabled="busy || newCaptain === null">Créer</button>
      <p class="eg-help mtf-full">Un inscrit déjà dans une équipe la quitte. Pour un membre pas encore inscrit, passe par « Inscrire un membre » (onglet Inscrits).</p>
    </form>

    <p v-if="detail.toSettle" class="eg-intro mtf-settle" role="status">Des équipes sont sous le minimum ({{ detail.teamMin }}) ou des inscrits n’ont pas d’équipe : complète-les, place-les ou dissous-les avant de classer.</p>

    <p v-if="!teams.length" class="eg-empty">Aucune équipe pour l’instant : les membres en créent une en s’inscrivant.</p>
    <div v-else class="mtf-layout">
      <ul class="mtf-list" aria-label="Les équipes">
        <li v-for="t in teams" :key="t.id">
          <button type="button" class="mtf-team" :class="{ 'is-current': t.id === current?.id }" :aria-current="t.id === current?.id ? 'true' : undefined" @click="selected = t.id">
            <span class="mtf-team-top">
              <span class="mtf-team-name">{{ t.name }}</span>
              <span class="eg-badge" :class="`mtf-tone--${teamState(t).tone}`">{{ teamState(t).label }}</span>
            </span>
            <span class="mtf-team-line"><TeamHeads :members="t.members" /><span class="eg-help">{{ teamLine(t, detail) }}</span></span>
          </button>
        </li>
      </ul>

      <section v-if="current" class="mtf-detail" :aria-labelledby="`mtf-t-${current.id}`">
        <div class="mtf-team-top">
          <h3 :id="`mtf-t-${current.id}`" class="eg-h3">{{ current.name }}</h3>
          <span class="eg-badge">{{ current.open ? 'Ouverte à tous' : 'Sur invitation' }}</span>
        </div>
        <ul class="mtf-members">
          <li v-for="m in current.members" :key="m.userId" class="mtf-member">
            <span class="mtf-who"><PersonName :person="m" /><span v-if="m.userId === current.captainUserId" class="eg-help">capitaine</span></span>
            <span class="mtf-acts">
              <button v-if="m.userId !== current.captainUserId" type="button" class="pf-btn pf-btn--sm" :disabled="busy || closed" @click="captain(current, m)">Nommer capitaine</button>
              <ErSelect
                v-if="others.length"
                class="mtf-move"
                :model-value="null"
                :options="others"
                placeholder="Déplacer vers…"
                :disabled="busy || closed"
                :aria-label="`Déplacer ${m.pseudo} vers une autre équipe`"
                @update:model-value="(to) => to && move(m, Number(to))"
              />
              <button type="button" class="pf-btn pf-btn--sm" :disabled="busy || closed" :aria-label="`Retirer ${m.pseudo} de l’équipe`" @click="takeOut(current, m)">Retirer</button>
            </span>
          </li>
          <li v-for="inv in current.invites ?? []" :key="`i-${inv.id}`" class="mtf-member is-invite">
            <span class="mtf-who"><PersonName :person="inv.user" /><span class="eg-help">invité, n’a pas encore répondu</span></span>
          </li>
        </ul>

        <form v-if="renaming" class="mtf-form" @submit.prevent="rename">
          <div class="eg-field mtf-grow">
            <label :for="`mtf-name-${current.id}`" class="pf-label">Nom de l’équipe</label>
            <input :id="`mtf-name-${current.id}`" v-model="name" class="pf-input" maxlength="40" autocomplete="off" />
          </div>
          <button type="submit" class="pf-btn" :disabled="busy">Renommer</button>
          <button type="button" class="pf-btn" @click="renaming = false">Annuler</button>
        </form>

        <div v-if="!closed" class="mtf-bar">
          <ErSelect
            v-if="unplaced.length && current.members.length < detail.teamMax"
            class="mtf-add"
            :model-value="null"
            :options="unplaced.map((p) => ({ value: p.userId, label: p.pseudo }))"
            placeholder="Ajouter un inscrit"
            :disabled="busy"
            aria-label="Ajouter un inscrit sans équipe"
            @update:model-value="(id) => id && add(current, Number(id))"
          />
          <button type="button" class="pf-btn" :disabled="busy" @click="startRename">Renommer</button>
          <button type="button" class="eg-switch" :aria-pressed="current.open ? 'true' : 'false'" :disabled="busy" @click="toggleOpen(current)">
            <span class="eg-switch-track" aria-hidden="true" />Ouverte à tous
          </button>
          <button type="button" class="pf-btn eg-danger" :disabled="busy" @click="dissolve(current)">Dissoudre</button>
        </div>
        <p class="eg-help">Une équipe sous le minimum à la clôture ne joue pas : son capitaine est prévenu la veille, puis tu la complètes ou tu la dissous.</p>
      </section>
    </div>

    <template v-if="unplaced.length">
      <h3 class="eg-h3">Sans équipe · {{ unplaced.length }}</h3>
      <ul class="mtf-members">
        <li v-for="p in unplaced" :key="p.userId" class="mtf-member">
          <span class="mtf-who"><PersonName :person="p" /></span>
          <ErSelect
            v-if="teams.length && !closed"
            class="mtf-move"
            :model-value="null"
            :options="teams.filter((t) => t.members.length < detail.teamMax).map((t) => ({ value: t.id, label: t.name }))"
            placeholder="Placer dans…"
            :disabled="busy"
            :aria-label="`Placer ${p.pseudo} dans une équipe`"
            @update:model-value="(to) => to && move(p, Number(to))"
          />
        </li>
      </ul>
    </template>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// L'onglet Équipes en équipes libres (lot 12.1, R1, maquette « gestion, équipes libres ») : la
// liste des équipes (nom, membres, état) et le détail de celle qu'on choisit : nommer capitaine,
// déplacer, retirer (l'inscrit reste, sans équipe), invitations en attente, ajouter un inscrit,
// renommer, ouvrir, dissoudre. Le serveur vérifie tout (EVENT_MANAGE, tailles, inscrits).
import { confirmAction } from '@/composables/useConfirm';
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, ref } from 'vue';
import PersonName from '../PersonName.vue';
import TeamHeads from '../equipes/TeamHeads.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { atText } from '@/utils/events';
import { teamLine, teamState, teamsSummary } from '@/utils/eventsTeams';
import './gestion.css';

const props = defineProps({
  detail: { type: Object, required: true },
  now: { type: Date, default: () => new Date() },
});
const emit = defineEmits(['update']);

const { busy, error, done, run } = useManageAction();
const selected = ref(null);
const creating = ref(false);
const newName = ref('');
const newCaptain = ref(null);
const renaming = ref(false);
const name = ref('');

const closed = computed(() => ['CLOSED', 'CANCELLED'].includes(props.detail.status));
const teams = computed(() => props.detail.teams ?? []);
const unplaced = computed(() => props.detail.unplaced ?? []);
const current = computed(() => teams.value.find((t) => t.id === selected.value) ?? teams.value[0] ?? null);
const others = computed(() => teams.value.filter((t) => t.id !== current.value?.id && t.members.length < props.detail.teamMax).map((t) => ({ value: t.id, label: t.name })));
const registeredOptions = computed(() => (props.detail.participants ?? []).map((p) => ({ value: p.userId, label: p.pseudo })));
const ids = (team) => team.members.map((m) => m.userId);

async function apply(call, success) {
  const next = await run(call, success);
  if (next) emit('update', next);
  return next;
}

async function create() {
  if (await apply(() => adminEvents.createTeam(props.detail.id, newName.value.trim(), [newCaptain.value]), 'Équipe créée.')) {
    creating.value = false;
    newName.value = '';
    newCaptain.value = null;
  }
}
const captain = (team, m) => apply(() => adminEvents.updateTeam(props.detail.id, team.id, { captainUserId: m.userId }), `${m.pseudo} est capitaine.`);
const toggleOpen = (team) => apply(() => adminEvents.updateTeam(props.detail.id, team.id, { open: !team.open }));
const add = (team, userId) => apply(() => adminEvents.composeTeam(props.detail.id, team.id, [...ids(team), userId]), 'Ajouté.');
function move(person, toId) {
  const target = teams.value.find((t) => t.id === toId);
  if (!target) return null;
  return apply(() => adminEvents.composeTeam(props.detail.id, toId, [...ids(target), person.userId]), `${person.pseudo} rejoint ${target.name}.`);
}
async function takeOut(team, m) {
  if (!(await confirmAction({ title: `Retirer ${m.pseudo} de ${team.name} ?`, body: 'Il reste inscrit, sans équipe : place-le ensuite dans une autre.', confirmLabel: 'Retirer' }))) return;
  apply(() => adminEvents.composeTeam(props.detail.id, team.id, ids(team).filter((id) => id !== m.userId)), `${m.pseudo} n’a plus d’équipe.`);
}
function startRename() {
  name.value = current.value?.customName ?? '';
  renaming.value = true;
}
async function rename() {
  if (await apply(() => adminEvents.updateTeam(props.detail.id, current.value.id, { name: name.value.trim() || null }), 'Équipe renommée.')) renaming.value = false;
}
async function dissolve(team) {
  if (!(await confirmAction({ title: `Dissoudre ${team.name} ?`, body: 'Ses membres restent inscrits, sans équipe, et sont prévenus.', confirmLabel: 'Dissoudre', danger: true }))) return;
  if (await apply(() => adminEvents.dissolveTeam(props.detail.id, team.id), 'Équipe dissoute.')) selected.value = null;
}
</script>

<style scoped>
.mtf-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.mtf-sum { margin: 0; flex: 1; min-width: 240px; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.mtf-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; padding: 14px; border: 1px solid var(--er-line); }
.mtf-grow { flex: 1; min-width: 200px; }
.mtf-full { flex-basis: 100%; margin: 0; }
.mtf-settle { border-left-color: var(--er-red-bright); }
.mtf-layout { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 18px; align-items: start; }
.mtf-list { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.mtf-team {
  display: flex; flex-direction: column; gap: 8px; width: 100%; padding: 12px 14px; text-align: left;
  font: inherit; color: var(--er-text); background: color-mix(in srgb, var(--er-bg) 45%, transparent); border: 1px solid var(--er-line); cursor: pointer;
}
.mtf-team:hover { border-color: color-mix(in srgb, var(--er-gold) 60%, transparent); }
.mtf-team:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.mtf-team.is-current { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.mtf-team-top { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.mtf-team-name { font-family: var(--er-font-display); font-size: 16px; font-weight: 600; color: var(--er-gold-pale); }
.mtf-team-line { display: flex; align-items: center; gap: 10px; }
.mtf-tone--green { color: var(--er-el-air); border-color: color-mix(in srgb, var(--er-el-air) 60%, transparent); }
.mtf-tone--red { color: var(--er-red-bright); border-color: color-mix(in srgb, var(--er-red-bright) 60%, transparent); }
.mtf-detail { display: flex; flex-direction: column; gap: 12px; padding: 14px; border: 1px solid var(--er-line); }
.mtf-members { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.mtf-member { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 0; border-bottom: 1px solid var(--er-line-soft); }
/* Dans le détail d'une équipe, les actions passent sous le nom : toutes les lignes restent alignées. */
.mtf-detail .mtf-member { flex-direction: column; align-items: stretch; }
.mtf-member.is-invite { opacity: .8; }
.mtf-who { display: flex; flex-direction: column; min-width: 0; font-weight: 700; }
.mtf-who .eg-help { margin: 0; font-weight: 400; }
.mtf-acts { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.mtf-acts .mtf-move { flex: 1; }
.mtf-move { min-width: 150px; }
.mtf-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.mtf-add { min-width: 180px; }
@media (max-width: 900px) {
  .mtf-layout { grid-template-columns: minmax(0, 1fr); }
}
</style>
