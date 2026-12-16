<template>
  <div class="eg-section">
    <p class="eg-intro">Tu saisis le montant de la cagnotte et choisis ses objets dans la liste du jeu. Des kamas en plus ou un objet ajouté, même seul, sont annoncés sur #évènements (regroupés par 15 minutes) ; une baisse ou un objet retiré ne l’est pas ; le message de clôture donne la cagnotte finale.</p>

    <div class="mo-total">
      <KamasIcon :size="28" />
      <span class="mo-amount">{{ kamas(detail.pot.kamas) }}</span>
      <span class="eg-help">kamas<template v-if="detail.pot.items"> · {{ detail.pot.items }}</template></span>
    </div>
    <ProgressBar v-if="detail.pot.goal" :value="potProgress(detail.pot)" :label="`${potProgress(detail.pot)} % de l’objectif`" />

    <form class="eg-section mo-form" @submit.prevent="savePot">
      <fieldset class="eg-grid mo-set" :disabled="closed || busy">
        <div class="eg-field">
          <label for="mo-kamas" class="pf-label">Montant (kamas)</label>
          <input id="mo-kamas" v-model.number="pot.kamas" type="number" min="0" step="1" class="pf-input" required />
        </div>
        <div class="eg-field">
          <label for="mo-note" class="pf-label">Note (facultative)</label>
          <input id="mo-note" v-model="pot.note" class="pf-input" maxlength="120" placeholder="Don de Mirelune" />
        </div>
        <div class="eg-field eg-field--wide">
          <PotItemPicker v-model="pot.items" :disabled="closed || busy" />
        </div>
      </fieldset>
      <div v-if="!closed" class="eg-actions-end">
        <button type="submit" class="pf-btn" :disabled="busy || !Number.isInteger(pot.kamas)">Enregistrer la cagnotte</button>
      </div>
    </form>

    <form class="mo-goal" @submit.prevent="saveGoal">
      <div class="eg-field">
        <label for="mo-goal" class="pf-label">Objectif (facultatif)</label>
        <input id="mo-goal" v-model="goal" type="number" min="0" step="1" class="pf-input" placeholder="Pas d’objectif" :disabled="closed" />
      </div>
      <button v-if="!closed" type="submit" class="pf-btn" :disabled="busy">Enregistrer l’objectif</button>
    </form>

    <h3 class="eg-h3">La répartition</h3>
    <form class="eg-section" @submit.prevent="savePrizes">
      <table class="eg-table mo-prizes">
        <thead><tr><th scope="col">Place</th><th scope="col">Part</th><th scope="col" class="eg-num">Kamas</th><th scope="col"><span class="tv-sr-only">Retirer</span></th></tr></thead>
        <tbody>
          <tr v-for="(row, i) in prizes" :key="i">
            <td><input v-model.number="row.place" type="number" min="1" max="10" class="pf-input mo-small" :aria-label="`Place de la ligne ${i + 1}`" :disabled="closed" /></td>
            <td><input v-model.number="row.percent" type="number" min="0" max="100" class="pf-input mo-small" :aria-label="`Part en pour cent de la ligne ${i + 1}`" :disabled="closed" /> %</td>
            <td class="eg-num">{{ kamas(Math.floor(((row.percent || 0) * detail.pot.kamas) / 100)) }}</td>
            <td><button v-if="!closed" type="button" class="pf-btn pf-btn--sm" :aria-label="`Retirer la ligne ${i + 1}`" @click="prizes.splice(i, 1)">×</button></td>
          </tr>
        </tbody>
      </table>
      <p class="eg-help">Total : {{ prizeTotal }} %. {{ detail.type === 'LOTO' ? 'Au loto, le gagnant remporte tout ; s’ils sont plusieurs, ils partagent.' : 'Des ex æquo partagent les parts de leurs places.' }}</p>
      <div v-if="!closed" class="eg-actions-end">
        <button type="button" class="pf-btn" :disabled="prizes.length >= 10" @click="addPrize">+ Ajouter une place</button>
        <button type="submit" class="pf-btn" :disabled="busy || prizeTotal > 100">Enregistrer la répartition</button>
      </div>
    </form>

    <template v-if="history.length">
      <h3 class="eg-h3">L’historique</h3>
      <ul class="mo-history">
        <li v-for="u in history" :key="u.id">
          <span>{{ potHistoryLine(u, kamas) }}</span>
          <span class="eg-help">{{ atText(u.createdAt, now) }}<template v-if="u.by"> · {{ u.by.pseudo }}</template><template v-if="u.note"> · {{ u.note }}</template> · {{ announceText(u) }}</span>
        </li>
      </ul>
    </template>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// La cagnotte (décision du 16 décembre 2026) : le montant et les objets saisis par l'animateur,
// l'objectif, la répartition par place et l'historique des changements.
import { computed, reactive, ref } from 'vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import KamasIcon from '../KamasIcon.vue';
import PotItemPicker from './PotItemPicker.vue';
import { useManageAction } from '@/composables/useManageAction';
import { useNow } from '@/composables/useNow';
import { adminEvents } from '@/services/eventsApi';
import { atText, kamas, potProgress } from '@/utils/events';
import { potHistoryLine } from '@/utils/eventsManage';
import './gestion.css';

const props = defineProps({ detail: { type: Object, required: true } });
const emit = defineEmits(['update']);

const now = useNow();
const { busy, error, done, run } = useManageAction();
const pot = reactive({ kamas: props.detail.pot.kamas ?? 0, items: (props.detail.pot.itemList ?? []).map((i) => ({ ...i })), note: '' });
const goal = ref(props.detail.raw?.potGoalKamas ?? '');
const prizes = ref((props.detail.pot.prizes ?? []).map((p) => ({ place: p.place, percent: p.percent })));

const closed = computed(() => ['CLOSED', 'CANCELLED'].includes(props.detail.status));
const history = computed(() => props.detail.potHistory ?? []);
const prizeTotal = computed(() => prizes.value.reduce((sum, p) => sum + (Number(p.percent) || 0), 0));

/** Une hausse (kamas en plus ou objet ajouté) s'annonce, regroupée par 15 minutes, sauf si l'événement n'est pas annoncé sur Discord. */
function announceText(u) {
  if (!u.increase) return 'non annoncé (ni kamas ni objet en plus)';
  if (u.announcedAt) return 'annoncé sur Discord';
  return props.detail.raw?.announceDiscord ? 'annonce dans les 15 minutes' : 'pas d’annonce Discord pour cet événement';
}

async function apply(call, success) {
  const next = await run(call, success);
  if (next) emit('update', next);
  return next;
}

async function savePot() {
  const itemList = pot.items.map((i) => (i.id ? { id: i.id, quantity: i.quantity } : { name: i.name, quantity: i.quantity }));
  if (await apply(() => adminEvents.pot(props.detail.id, pot.kamas, itemList, pot.note.trim() || null), 'Cagnotte enregistrée.')) pot.note = '';
}
function saveGoal() {
  const value = goal.value === '' || goal.value === null ? null : Math.trunc(Number(goal.value));
  apply(() => adminEvents.update(props.detail.id, { potGoalKamas: value }), 'Objectif enregistré.');
}
function addPrize() {
  const used = new Set(prizes.value.map((p) => p.place));
  let place = 1;
  while (used.has(place) && place < 10) place += 1;
  prizes.value.push({ place, percent: 0 });
}
function savePrizes() {
  apply(() => adminEvents.prizes(props.detail.id, prizes.value.map((p) => ({ place: Number(p.place), percent: Number(p.percent) || 0 }))), 'Répartition enregistrée.');
}
</script>

<style scoped>
.mo-total { display: flex; flex-wrap: wrap; align-items: baseline; gap: 10px; }
.mo-amount { font-family: var(--er-font-display); font-size: 34px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.mo-set { margin: 0; padding: 0; border: 0; min-width: 0; }
.mo-goal { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
.mo-goal .eg-field { width: 240px; }
.mo-prizes { max-width: 520px; }
.mo-small { width: 90px; }
.mo-history { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.mo-history li { display: flex; flex-direction: column; gap: 2px; padding-bottom: 8px; border-bottom: 1px solid var(--er-line-soft); font-variant-numeric: tabular-nums; }
</style>
