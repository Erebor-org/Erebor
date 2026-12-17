<template>
  <div class="eg-section">
    <p v-if="!ready" class="eg-empty">
      <template v-if="detail.status === 'CANCELLED'">Cet événement est annulé : il n’a pas de résultats.</template>
      <template v-else>Les résultats se saisissent une fois l’événement commencé.</template>
    </p>

    <template v-else>
      <p class="eg-intro">
        <template v-if="closed">Les résultats sont publiés. Coche « remis » pour chaque membre quand sa part est donnée en jeu ; rouvre les résultats pour les corriger.</template>
        <template v-else-if="detail.type === 'LOTO'">Le classement vient du tirage : l’équipe du gagnant est 1ʳᵉ. Vérifie, puis publie.</template>
        <template v-else-if="detail.type === 'ORIENTATION'">Le classement vient des chronos (puis des étapes passées). Les gains d’une équipe sont partagés entre ses membres, et chacun reçoit les points de la place de son équipe. Vérifie, puis publie.</template>
        <template v-else-if="detail.type === 'SKIN'">Le classement vient de la somme des votes de chaque équipe. Vérifie, puis publie.</template>
        <template v-else>Classe les équipes : une place par ligne, les ex æquo partagent la même. Chaque membre reçoit les points de la place de son équipe ; les gains de l’équipe sont partagés à parts égales.</template>
      </p>

      <p v-if="!rows.length" class="eg-empty">Aucune équipe à classer. Pointe les présents dans l’onglet Inscrits, puis forme les équipes.</p>
      <ul v-else class="mt-list">
        <li v-for="(r, i) in rows" :key="r.teamId" class="mt-team" :class="{ 'is-unranked': !r.place, 'is-out': !r.classable }">
          <div class="mt-top">
            <div class="mx-place">
              <span v-if="!closed && r.classable" class="mx-move">
                <button type="button" class="mx-arrow" :disabled="busy || !r.place || i === 0" :aria-label="`Monter ${r.name}`" @click="move(r, -1)">▲</button>
                <button type="button" class="mx-arrow" :disabled="busy || !r.place || !rows[i + 1]?.place" :aria-label="`Descendre ${r.name}`" @click="move(r, 1)">▼</button>
              </span>
              <input
                v-model.number="r.place"
                type="number"
                min="1"
                max="10"
                class="pf-input mx-num"
                placeholder="—"
                :disabled="closed || !r.classable"
                :aria-label="`Place de ${r.name}`"
                @change="placeChanged(r)"
              />
            </div>
            <span class="mt-name">{{ r.name }}<span v-if="!r.classable" class="eg-help"> · sous le minimum, pas classée</span></span>
            <span class="eg-num mt-points">{{ pointsFor(r.place || null, detail.scoring) }} pts</span>
          </div>
          <div class="mt-fields">
            <label class="eg-field">
              <span class="pf-label">Kamas de l’équipe</span>
              <input v-model.number="r.kamasWon" type="number" min="0" step="1000" class="pf-input mx-kamas" placeholder="—" :disabled="closed || !r.classable" @input="r.auto = false" />
            </label>
            <label class="eg-field">
              <span class="pf-label">Objets</span>
              <input v-model="r.itemsWon" class="pf-input mx-text" maxlength="120" :disabled="closed || !r.classable" />
            </label>
            <label class="eg-field">
              <span class="pf-label">Note</span>
              <input v-model="r.note" class="pf-input mx-text" maxlength="120" placeholder="Score, temps…" :disabled="closed || !r.classable" />
            </label>
          </div>
          <ul class="mt-people">
            <li v-for="p in r.people" :key="p.userId" class="mt-person">
              <PersonName :person="p" />
              <span class="eg-help mt-share">{{ memberShare(r.kamasWon, r.people.length) ? `part : ${kamas(memberShare(r.kamasWon, r.people.length))}` : '—' }}</span>
              <button
                type="button"
                class="eg-switch"
                :aria-pressed="p.deliveredAt ? 'true' : 'false'"
                :disabled="busy || !r.saved || (!r.kamasWon && !r.itemsWon)"
                :title="r.saved ? '' : 'Enregistre d’abord les résultats'"
                @click="deliver(p)"
              >
                <span class="eg-switch-track" aria-hidden="true" />remis<span class="tv-sr-only"> à {{ p.pseudo }}</span>
              </button>
            </li>
          </ul>
        </li>
      </ul>

      <template v-if="unplaced.length">
        <h3 class="eg-h3">Présents sans équipe · {{ unplaced.length }}</h3>
        <p class="eg-help">{{ unplaced.map((p) => p.pseudo).join(', ') }} : les points de participation, ni place ni gain.</p>
      </template>

      <p v-if="rows.length" class="eg-help">
        Cagnotte : {{ kamas(detail.pot.kamas) }}<template v-if="detail.pot.prizes?.length"> · {{ prizesText(detail.pot.prizes) }}</template> (par équipe, puis partagée).
        <template v-if="detail.scoring">Points : {{ detail.scoring.participation }} de participation pour chaque présent, plus le barème de la place de son équipe.</template>
        <template v-else>Pour le plaisir : pas de points de saison.</template>
        <button v-if="!closed" type="button" class="pf-link mx-reset" @click="proposeGains(true)">Recalculer les gains</button>
      </p>

      <template v-if="detail.absents?.length">
        <h3 class="eg-h3">Absents · {{ detail.absents.length }}</h3>
        <p class="eg-help">{{ detail.absents.map((p) => p.pseudo).join(', ') }} : ni place ni points.</p>
      </template>

      <div class="eg-actions">
        <template v-if="closed">
          <button type="button" class="pf-btn" :disabled="busy" @click="reopen">Rouvrir les résultats</button>
        </template>
        <template v-else>
          <span v-if="problem" class="eg-msg eg-msg--error">{{ problem }}</span>
          <div class="eg-actions-end">
            <button type="button" class="pf-btn" :disabled="busy || Boolean(problem) || !rows.length" @click="save">Enregistrer</button>
            <ButtonRoyal :disabled="busy || Boolean(problem)" @click="publish">Publier les résultats</ButtonRoyal>
          </div>
        </template>
      </div>
    </template>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </div>
</template>

<script setup>
// Les résultats par équipe (lot 12.1, R4) : une ligne par équipe (place, kamas de l'équipe, objets,
// note), ses membres avec leur part et « remis » chacun. Le serveur recalcule points et parts,
// vérifie les places et refuse une équipe sous le minimum.
import { confirmAction } from '@/composables/useConfirm';
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import PersonName from '../PersonName.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { kamas } from '@/utils/events';
import { moveRow, placesProblem, pointsFor, prizeShares, prizesText, sortRows } from '@/utils/eventsManage';
import { memberShare, teamResultRows, teamResultsPayload, unplacedResults } from '@/utils/eventsTeams';
import './gestion.css';

const props = defineProps({
  detail: { type: Object, required: true },
  // Course d'orientation (lot 12.2) : le message de fin et « Dévoiler » s'enregistrent avant la publication.
  beforePublish: { type: Function, default: null },
});
const emit = defineEmits(['update']);

const { busy, error, done, run } = useManageAction();
const load = (detail) => sortRows(teamResultRows(detail.resultsDraft));
const rows = ref(load(props.detail));

const closed = computed(() => props.detail.status === 'CLOSED');
const ready = computed(() => closed.value || (props.detail.status === 'PUBLISHED' && props.detail.startsAt && Date.parse(props.detail.startsAt) <= Date.now()));
const problem = computed(() => placesProblem(rows.value));
const unplaced = computed(() => unplacedResults(props.detail.resultsDraft));

function proposeGains(all = false) {
  const shares = prizeShares(props.detail.pot.kamas ?? 0, props.detail.pot.prizes ?? [], rows.value.filter((r) => r.classable));
  rows.value.forEach((r) => {
    if (r.classable && (all === true || r.auto)) {
      r.kamasWon = shares[r.teamId] ?? null;
      r.auto = true;
    }
  });
}
function placeChanged(r) {
  if (r.place === '' || r.place === 0) r.place = null;
  proposeGains();
}
function move(r, delta) {
  rows.value = sortRows(moveRow(rows.value, r.teamId, delta));
  proposeGains();
}

async function apply(call, success) {
  const next = await run(call, success);
  if (next) {
    rows.value = load(next);
    emit('update', next);
  }
  return next;
}

const save = () => apply(() => adminEvents.results(props.detail.id, teamResultsPayload(rows.value)), 'Résultats enregistrés.');

async function publish() {
  const discord = props.detail.raw?.announceDiscord ? ' Les résultats partent sur Discord, par équipe.' : '';
  if (!(await confirmAction({ title: `Publier les résultats de « ${props.detail.title} » ?`, body: `Les points de saison sont attribués à chaque membre.${discord}`, confirmLabel: 'Publier les résultats' }))) return;
  apply(async () => {
    if (rows.value.length) await adminEvents.results(props.detail.id, teamResultsPayload(rows.value));
    if (props.beforePublish) await props.beforePublish();
    return adminEvents.close(props.detail.id);
  }, 'Résultats publiés.');
}

async function reopen() {
  if (!(await confirmAction({ title: 'Rouvrir les résultats ?', body: 'Ils redeviennent modifiables ; publie-les à nouveau une fois corrigés.', confirmLabel: 'Rouvrir' }))) return;
  apply(() => adminEvents.reopen(props.detail.id), 'Résultats rouverts.');
}

/** « Remis » par membre : la saisie en cours reste à l'écran. */
async function deliver(p) {
  const next = await run(() => adminEvents.delivered(props.detail.id, p.userId, !p.deliveredAt));
  if (!next) return;
  const delivered = Object.fromEntries((next.resultsDraft ?? []).flatMap((d) => d.people ?? []).map((x) => [x.userId, x.deliveredAt ?? null]));
  rows.value.forEach((row) => row.people.forEach((x) => { x.deliveredAt = delivered[x.userId] ?? null; }));
  emit('update', next);
}
</script>

<style scoped>
.mt-list { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.mt-team { display: flex; flex-direction: column; gap: 10px; padding: 12px 14px; border: 1px solid var(--er-line); }
.mt-team.is-unranked .mt-name { color: var(--er-text-soft); }
.mt-team.is-out { opacity: .7; }
.mt-top { display: flex; align-items: center; gap: 12px; }
.mt-name { flex: 1; min-width: 0; font-family: var(--er-font-display); font-size: 17px; font-weight: 600; color: var(--er-gold-pale); }
.mt-name .eg-help { font-family: var(--er-font-body); font-weight: 400; }
.mt-points { font-weight: 700; color: var(--er-gold-pale); white-space: nowrap; }
.mt-fields { display: flex; flex-wrap: wrap; gap: 10px; }
.mt-fields .eg-field { flex: 1; min-width: 140px; }
.mt-people { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 22px; margin: 0; padding: 0; list-style: none; }
.mt-person { display: flex; align-items: center; gap: 10px; padding: 6px 0; border-top: 1px solid var(--er-line-soft); }
.mt-person > :first-child { flex: 1; min-width: 0; }
.mt-share { margin: 0; white-space: nowrap; font-variant-numeric: tabular-nums; }
.mx-place { display: flex; align-items: center; gap: 4px; white-space: nowrap; }
.mx-move { display: inline-flex; flex-direction: column; }
.mx-arrow { width: 26px; height: 20px; padding: 0; font-size: 10px; line-height: 1; color: var(--er-gold-light); background: none; border: 1px solid var(--er-line); cursor: pointer; }
.mx-arrow:disabled { opacity: .3; cursor: not-allowed; }
.mx-arrow:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.mx-num { width: 64px; min-height: 40px; text-align: center; }
.mx-kamas { width: 100%; min-height: 40px; font-variant-numeric: tabular-nums; }
.mx-text { width: 100%; min-height: 40px; font-size: 14px; }
.mx-reset { margin-left: 6px; font-size: 13px; }
@media (max-width: 640px) {
  .mt-people { grid-template-columns: minmax(0, 1fr); }
}
</style>
