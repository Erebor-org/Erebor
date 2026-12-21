<template>
  <div class="eg-section">
    <p v-if="!ready" class="eg-empty">
      <template v-if="detail.status === 'CANCELLED'">Cet événement est annulé : il n’a pas de résultats.</template>
      <template v-else>Les résultats se saisissent une fois l’événement commencé.</template>
    </p>

    <template v-else>
      <p class="eg-intro">
        <template v-if="closed">Les résultats sont publiés. Coche « remis » quand les gains sont donnés en jeu ; rouvre les résultats pour les corriger.</template>
        <template v-else-if="detail.type === 'LOTO'">Le classement vient du tirage : le gagnant est 1er. Vérifie, puis publie.</template>
        <template v-else-if="detail.type === 'ORIENTATION'">Le classement vient des chronos (puis des étapes passées). Vérifie, puis publie.</template>
        <template v-else-if="detail.type === 'SKIN'">Le classement vient des votes (pénalités et exclusions comprises). Vérifie, puis publie.</template>
        <template v-else>Classe les présents : une place par ligne, les ex æquo partagent la même. Les gains se proposent d’après la répartition de la cagnotte.</template>
      </p>

      <p v-if="!rows.length" class="eg-empty">Aucun présent à classer. Pointe les présents dans l’onglet Inscrits.</p>
      <div v-else class="eg-scroll">
        <table class="eg-table mx-table">
          <thead>
            <tr>
              <th scope="col">Place</th>
              <th scope="col">Membre</th>
              <th scope="col" class="eg-num">Points</th>
              <th scope="col">Kamas gagnés</th>
              <th scope="col">Objets</th>
              <th scope="col">Note</th>
              <th scope="col">Remis</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(r, i) in rows" :key="r.userId" :class="{ 'is-unranked': !r.place }">
              <td class="mx-c-place">
                <div class="mx-place">
                <span v-if="!closed" class="mx-move">
                  <button type="button" class="mx-arrow" :disabled="busy || !r.place || i === 0" :aria-label="`Monter ${r.person.pseudo}`" @click="move(r, -1)">▲</button>
                  <button type="button" class="mx-arrow" :disabled="busy || !r.place || !rows[i + 1]?.place" :aria-label="`Descendre ${r.person.pseudo}`" @click="move(r, 1)">▼</button>
                </span>
                <input
                  v-model.number="r.place"
                  type="number"
                  min="1"
                  max="10"
                  class="pf-input mx-num"
                  placeholder="—"
                  :disabled="closed"
                  :aria-label="`Place de ${r.person.pseudo}`"
                  @change="placeChanged(r)"
                />
                </div>
              </td>
              <td class="mx-c-who"><PersonName :person="r.person" /></td>
              <td class="eg-num mx-c-points" data-label="Points">{{ pointsFor(r.place || null, detail.scoring) }}</td>
              <td data-label="Kamas gagnés">
                <input v-model.number="r.kamasWon" type="number" min="0" step="1000" class="pf-input mx-kamas" placeholder="—" :disabled="closed" :aria-label="`Kamas gagnés par ${r.person.pseudo}`" @input="r.auto = false" />
              </td>
              <td data-label="Objets"><input v-model="r.itemsWon" class="pf-input mx-text" maxlength="120" :disabled="closed" :aria-label="`Objets gagnés par ${r.person.pseudo}`" /></td>
              <td data-label="Note"><input v-model="r.note" class="pf-input mx-text" maxlength="120" placeholder="Score, temps…" :disabled="closed" :aria-label="`Note pour ${r.person.pseudo}`" /></td>
              <td data-label="Remis">
                <button
                  type="button"
                  class="eg-switch"
                  :aria-pressed="r.deliveredAt ? 'true' : 'false'"
                  :disabled="busy || !r.saved || (!r.kamasWon && !r.itemsWon)"
                  :title="r.saved ? '' : 'Enregistre d’abord les résultats'"
                  @click="deliver(r)"
                >
                  <span class="eg-switch-track" aria-hidden="true" /><span class="tv-sr-only">Gains remis à {{ r.person.pseudo }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-if="rows.length" class="eg-help">
        Cagnotte : {{ kamas(detail.pot.kamas) }}<template v-if="detail.pot.prizes?.length"> · {{ prizesText(detail.pot.prizes) }}</template>.
        <template v-if="detail.scoring">Points : {{ detail.scoring.participation }} de participation pour chaque présent, plus le barème de la place.</template>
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
// Les résultats (spec 12, § 9.7) : la proposition du serveur (saisie, tirage du loto ou votes du
// skin), à corriger ligne à ligne ; les points se calculent avec le barème ; « Publier » enregistre
// puis clôture (annonce et points de saison). Le serveur revérifie places, présents et gains.
import { confirmAction } from '@/composables/useConfirm';
import { computed, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import PersonName from '../PersonName.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { kamas } from '@/utils/events';
import { moveRow, placesProblem, pointsFor, prizeShares, prizesText, resultRows, resultsPayload, sortRows } from '@/utils/eventsManage';
import './gestion.css';

const props = defineProps({
  detail: { type: Object, required: true },
  // Course d'orientation (lot 12.2) : le message de fin et « Dévoiler » s'enregistrent avant la publication.
  beforePublish: { type: Function, default: null },
});
const emit = defineEmits(['update']);

const { busy, error, done, run } = useManageAction();

/** Une ligne garde `auto` tant que ses gains suivent la proposition (aucune saisie à la main). */
function load(detail) {
  return sortRows(resultRows(detail.resultsDraft).map((r, i) => ({
    ...r,
    auto: !r.saved || detail.resultsDraft[i].kamasWon === detail.resultsDraft[i].proposedKamas,
  })));
}
const rows = ref(load(props.detail));

const closed = computed(() => props.detail.status === 'CLOSED');
const ready = computed(() => closed.value || (props.detail.status === 'PUBLISHED' && props.detail.startsAt && Date.parse(props.detail.startsAt) <= Date.now()));
const problem = computed(() => placesProblem(rows.value));

/** Les gains des lignes « auto » suivent les places et la répartition. */
function proposeGains(all = false) {
  const shares = prizeShares(props.detail.pot.kamas ?? 0, props.detail.pot.prizes ?? [], rows.value);
  rows.value.forEach((r) => {
    if (all === true || r.auto) {
      r.kamasWon = shares[r.userId];
      r.auto = true;
    }
  });
}
function placeChanged(r) {
  if (r.place === '' || r.place === 0) r.place = null;
  proposeGains();
}
function move(r, delta) {
  rows.value = sortRows(moveRow(rows.value, r.userId, delta));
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

const save = () => apply(() => adminEvents.results(props.detail.id, resultsPayload(rows.value)), 'Résultats enregistrés.');

async function publish() {
  const discord = props.detail.raw?.announceDiscord ? ' Les résultats partent sur Discord.' : '';
  if (!(await confirmAction({ title: `Publier les résultats de « ${props.detail.title} » ?`, body: `Les points de saison sont attribués.${discord}`, confirmLabel: 'Publier les résultats' }))) return;
  apply(async () => {
    if (rows.value.length) await adminEvents.results(props.detail.id, resultsPayload(rows.value));
    if (props.beforePublish) await props.beforePublish();
    return adminEvents.close(props.detail.id);
  }, 'Résultats publiés.');
}

async function reopen() {
  if (!(await confirmAction({ title: 'Rouvrir les résultats ?', body: 'Ils redeviennent modifiables ; publie-les à nouveau une fois corrigés.', confirmLabel: 'Rouvrir' }))) return;
  apply(() => adminEvents.reopen(props.detail.id), 'Résultats rouverts.');
}

/** « Remis » ne touche que cette colonne : une saisie en cours (places, gains) reste à l'écran. */
async function deliver(r) {
  const next = await run(() => adminEvents.delivered(props.detail.id, r.userId, !r.deliveredAt));
  if (!next) return;
  const delivered = Object.fromEntries((next.resultsDraft ?? []).map((d) => [d.userId, d.deliveredAt ?? null]));
  rows.value.forEach((row) => { row.deliveredAt = delivered[row.userId] ?? null; });
  emit('update', next);
}
</script>

<style scoped>
.mx-table { min-width: 860px; }
.mx-table tr.is-unranked td { color: var(--er-text-soft); }
.mx-place { display: flex; align-items: center; gap: 4px; white-space: nowrap; }
.mx-move { display: inline-flex; flex-direction: column; }
.mx-arrow { width: 26px; height: 20px; padding: 0; font-size: 10px; line-height: 1; color: var(--er-gold-light); background: none; border: 1px solid var(--er-line); cursor: pointer; }
.mx-arrow:disabled { opacity: .3; cursor: not-allowed; }
.mx-arrow:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.mx-num { width: 64px; min-height: 40px; text-align: center; }
.mx-kamas { width: 140px; min-height: 40px; font-variant-numeric: tabular-nums; }
.mx-text { min-width: 140px; min-height: 40px; font-size: 14px; }
.mx-reset { margin-left: 6px; font-size: 13px; }
/* Sur un téléphone, une carte par membre : place et nom, puis les champs avec leur libellé. */
@media (max-width: 640px) {
  .mx-table { min-width: 0; }
  .mx-table thead { display: none; }
  .mx-table tr { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 8px 10px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--er-line); }
  .mx-table td { display: block; padding: 0; border: 0; }
  .mx-table td[data-label]:not(.mx-c-points) { grid-column: 1 / -1; display: grid; grid-template-columns: 110px minmax(0, 1fr); align-items: center; gap: 8px; }
  .mx-table td[data-label]::before { content: attr(data-label); font-size: 12px; color: var(--er-faint); }
  .mx-table .mx-c-points::before { margin-right: 4px; }
  .mx-kamas, .mx-text { width: 100%; min-width: 0; }
}
</style>
