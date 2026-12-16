<template>
  <div class="eg-section">
    <p v-if="detail.type === 'SKIN'" class="eg-empty">Un concours de skin n’a pas de sondage de date : il se règle par ses dates de dépôt et de vote (onglet Infos).</p>
    <p v-else-if="!editable && !slots.length" class="eg-empty">Pas de sondage : la date de cet événement est déjà fixée.</p>

    <template v-else>
      <p class="eg-intro">
        <template v-if="detail.status === 'DRAFT'">Propose au moins deux créneaux, puis ouvre le sondage : les membres répondent Oui, Peut-être ou Non depuis la page de l’événement.</template>
        <template v-else-if="detail.status === 'POLL'">Le sondage est ouvert<template v-if="poll?.closesAt"> jusqu’au {{ atText(poll.closesAt, now) }}</template>. Choisis le créneau : la date est fixée, l’événement est publié et les inscriptions s’ouvrent.</template>
        <template v-else>Le sondage est terminé : le créneau a été choisi.</template>
      </p>

      <div v-if="slots.length" class="eg-scroll">
        <table class="eg-table">
          <thead>
            <tr>
              <th scope="col">Créneau</th>
              <th scope="col" class="eg-num mp-yes">Oui</th>
              <th scope="col" class="eg-num mp-maybe">Peut-être</th>
              <th scope="col" class="eg-num mp-no">Non</th>
              <th scope="col"><span class="tv-sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="slot in slots" :key="slot.id">
              <td>
                <div class="mp-slot">
                <form v-if="moving === slot.id" class="mp-move" @submit.prevent="moveSlot(slot)">
                  <ErDateField v-model="movedTo" required :aria-label="`Nouvelle date du créneau du ${whenText(slot.startsAt, now)}`" />
                  <button type="submit" class="pf-btn pf-btn--sm" :disabled="busy || !movedTo">OK</button>
                  <button type="button" class="pf-btn pf-btn--sm" @click="moving = null">Annuler</button>
                </form>
                <strong v-else>{{ whenText(slot.startsAt, now) }}<span v-if="chosen(slot)" class="eg-badge mp-chosen">✓ retenu</span></strong>
                <span class="mp-bar" aria-hidden="true"><span :style="{ width: `${slotShare(slot)}%` }" /></span>
                <details v-if="answered(slot)" class="mp-who">
                  <summary>Qui a répondu</summary>
                  <p v-for="a in ANSWERS" v-show="slot.who?.[a.key]?.length" :key="a.key"><b>{{ a.label }} :</b> {{ names(slot.who?.[a.key]) }}</p>
                </details>
                </div>
              </td>
              <td class="eg-num mp-yes">{{ slot.counts.YES }}</td>
              <td class="eg-num mp-maybe">{{ slot.counts.MAYBE }}</td>
              <td class="eg-num mp-no">{{ slot.counts.NO }}</td>
              <td>
                <div class="mp-actions">
                <button v-if="detail.status === 'POLL'" type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="choose(slot)">Choisir</button>
                <button v-if="editable && moving !== slot.id" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Modifier le créneau du ${whenText(slot.startsAt, now)}`" @click="startMove(slot)">Modifier</button>
                <button v-if="editable" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Retirer le créneau du ${whenText(slot.startsAt, now)}`" @click="removeSlot(slot)">×</button>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <form v-if="editable" class="mp-add" @submit.prevent="addSlot">
        <div class="eg-field">
          <label for="mp-new" class="pf-label">Nouveau créneau</label>
          <ErDateField id="mp-new" v-model="newSlot" required />
        </div>
        <button type="submit" class="pf-btn" :disabled="busy || !newSlot">+ Ajouter un créneau</button>
      </form>

      <div class="eg-actions">
        <template v-if="detail.status === 'DRAFT'">
          <div class="eg-field mp-closes">
            <label for="mp-closes" class="pf-label">Fin du sondage (facultatif)</label>
            <ErDateField id="mp-closes" v-model="closesAt" default-time="20:00" />
          </div>
          <div class="eg-actions-end">
            <ButtonRoyal :disabled="busy || slots.length < 2" @click="open">Ouvrir le sondage</ButtonRoyal>
          </div>
        </template>
        <template v-else-if="detail.status === 'POLL'">
          <span class="eg-help">{{ responders }} membre{{ responders > 1 ? 's ont' : ' a' }} répondu.</span>
          <div class="eg-actions-end">
            <button type="button" class="pf-btn" :disabled="busy" @click="remind">Relancer sur Discord</button>
          </div>
        </template>
      </div>
    </template>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// Le sondage de date (spec 12, § 9.7) : les créneaux avec les réponses (et qui), ajouter ou retirer
// un créneau, ouvrir le sondage, le relancer sur Discord, choisir le créneau (ce qui publie).
import { confirmAction } from '@/composables/useConfirm';
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ErDateField from '@/components/forms/ErDateField.vue';
import { useManageAction } from '@/composables/useManageAction';
import { useNow } from '@/composables/useNow';
import { adminEvents } from '@/services/eventsApi';
import { atText, whenText } from '@/utils/events';
import { durationOf, parisInput, slotShare } from '@/utils/eventsManage';
import './gestion.css';

const props = defineProps({ detail: { type: Object, required: true } });
const emit = defineEmits(['update']);

const ANSWERS = [{ key: 'YES', label: 'Oui' }, { key: 'MAYBE', label: 'Peut-être' }, { key: 'NO', label: 'Non' }];
const now = useNow();
const { busy, error, done, run } = useManageAction();
const newSlot = ref('');
const closesAt = ref('');
const moving = ref(null);
const movedTo = ref('');

const poll = computed(() => props.detail.poll);
const slots = computed(() => poll.value?.slots ?? []);
const editable = computed(() => ['DRAFT', 'POLL'].includes(props.detail.status) && props.detail.type !== 'SKIN');
const responders = computed(() => new Set(slots.value.flatMap((s) => ANSWERS.flatMap((a) => (s.who?.[a.key] ?? []).map((p) => p.userId)))).size);

const chosen = (slot) => !editable.value && slot.startsAt === props.detail.startsAt;
const answered = (slot) => slot.counts.YES + slot.counts.MAYBE + slot.counts.NO > 0;
const names = (people = []) => people.map((p) => p.pseudo).join(', ');

async function apply(call, success) {
  const next = await run(call, success);
  if (next) emit('update', next);
  return next;
}

async function addSlot() {
  if (await apply(() => adminEvents.addSlot(props.detail.id, newSlot.value), 'Créneau ajouté.')) newSlot.value = '';
}
function startMove(slot) {
  moving.value = slot.id;
  movedTo.value = parisInput(slot.startsAt);
}
async function moveSlot(slot) {
  if (await apply(() => adminEvents.moveSlot(props.detail.id, slot.id, movedTo.value), 'Créneau déplacé.')) moving.value = null;
}
async function removeSlot(slot) {
  if (answered(slot) && !(await confirmAction({ title: 'Retirer ce créneau ?', body: 'Des membres ont répondu pour ce créneau : le retirer efface leurs réponses.', confirmLabel: 'Retirer', danger: true }))) return;
  apply(() => adminEvents.removeSlot(props.detail.id, slot.id), 'Créneau retiré.');
}
function open() {
  apply(() => adminEvents.openPoll(props.detail.id, closesAt.value || null), 'Sondage ouvert.');
}
function remind() {
  apply(() => adminEvents.remindPoll(props.detail.id), 'Relance envoyée sur Discord.');
}
async function choose(slot) {
  const discord = props.detail.raw?.announceDiscord ? ' L’annonce part sur Discord.' : '';
  if (!(await confirmAction({ title: `Fixer la date au ${whenText(slot.startsAt, now.value)} ?`, body: `Les inscriptions s’ouvrent.${discord}`, confirmLabel: 'Fixer la date' }))) return;
  apply(() => adminEvents.chooseSlot(props.detail.id, slot.id, { durationMinutes: durationOf(props.detail.startsAt, props.detail.endsAt) }), 'Date fixée : l’événement est publié.');
}
</script>

<style scoped>
.mp-slot { display: flex; flex-direction: column; gap: 6px; min-width: 200px; }
.mp-chosen { margin-left: 8px; color: var(--er-el-air); border-color: var(--er-el-air); }
.mp-bar { display: block; height: 6px; background: var(--er-panel-2); }
.mp-bar span { display: block; height: 100%; background: var(--er-el-air); }
.mp-yes { color: var(--er-el-air); }
.mp-maybe { color: var(--er-gold-light); }
.mp-no { color: var(--er-red-bright); }
.mp-actions { display: flex; justify-content: flex-end; gap: 6px; }
.mp-who { font-size: 13px; color: var(--er-text-soft); }
.mp-who summary { cursor: pointer; color: var(--er-faint); }
.mp-who p { margin: 4px 0 0; }
.mp-move { display: flex; flex-wrap: wrap; gap: 6px; }
.mp-move .pf-input { width: auto; min-height: 36px; }
.mp-add { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.mp-add .eg-field { flex: 1; min-width: 220px; }
.mp-closes { min-width: 240px; }
</style>
