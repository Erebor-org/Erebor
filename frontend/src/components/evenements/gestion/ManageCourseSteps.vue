<template>
  <div class="eg-section">
    <p v-if="!admin && !loadError" class="eg-empty">Chargement du parcours…</p>
    <p v-else-if="loadError" class="eg-msg eg-msg--error" role="alert">{{ loadError }}</p>

    <div v-else class="cs-layout">
      <div class="cs-main">
        <div class="cs-head">
          <h3 class="cs-kicker">Les étapes, dans l’ordre</h3>
          <span class="eg-help cs-head-help">{{ locked ? 'La course est partie : l’ordre et le nombre d’étapes ne bougent plus.' : 'Glisse ou utilise ▲▼ pour réordonner. La dernière est l’arrivée.' }}</span>
        </div>

        <p v-if="!steps.length" class="eg-empty">Aucune étape. Ajoute la première : un personnage en jeu, tenu par un donneur.</p>

        <ol class="cs-list">
          <li
            v-for="(s, i) in steps" :key="s.key" class="cs-step" :class="{ 'is-open': open === s.key, 'is-drop': dropAt === i }"
            @dragover.prevent="dropAt = i" @dragleave="dropAt = null" @drop.prevent="onDrop(i)"
          >
            <div class="cs-line">
              <span
                v-if="!locked" class="cs-grip" draggable="true" aria-hidden="true" title="Glisser"
                @dragstart="dragFrom = i" @dragend="dragFrom = null; dropAt = null"
              >⋮⋮</span>
              <span class="cs-num" aria-hidden="true">{{ i + 1 }}</span>
              <button type="button" class="cs-summary" :aria-expanded="open === s.key ? 'true' : 'false'" :aria-controls="`cs-form-${s.key}`" @click="toggle(s.key)">
                <span class="cs-name"><span class="pf-sr-only">Étape {{ i + 1 }} : </span>{{ s.characterName || 'Nouveau personnage' }}<template v-if="i === steps.length - 1 && steps.length > 1"> · arrivée</template></span>
                <span class="cs-sub">{{ lineText(s) }}</span>
              </button>
              <span class="cs-pass"><span class="cs-pass-label">mot de passe</span><strong>{{ s.password || '—' }}</strong></span>
              <span class="cs-filled" :class="{ 'is-missing': stepMissing(s).length }">
                {{ stepMissing(s).length ? `il manque ${stepMissing(s).join(', ')}` : `✓ ${stepFilled(s).join(', ')}` }}
              </span>
              <span v-if="!locked" class="cs-move">
                <button type="button" class="mx-arrow" :disabled="i === 0" :aria-label="`Monter l’étape ${i + 1}`" @click="moveStep(i, i - 1)">▲</button>
                <button type="button" class="mx-arrow" :disabled="i === steps.length - 1" :aria-label="`Descendre l’étape ${i + 1}`" @click="moveStep(i, i + 1)">▼</button>
              </span>
            </div>

            <div v-if="open === s.key" :id="`cs-form-${s.key}`" class="cs-form">
              <div class="eg-grid">
                <label class="eg-field"><span class="pf-label">Personnage en jeu</span><input v-model="s.characterName" class="pf-input" maxlength="40" /></label>
                <label class="eg-field">
                  <span class="pf-label">Tenu par</span>
                  <select v-model="s.holderId" class="pf-select">
                    <option :value="null">— personne pour l’instant —</option>
                    <option v-for="p in admin.holderChoices" :key="p.userId" :value="p.userId">{{ p.pseudo }}{{ p.helper ? ' (volontaire)' : ' (gestion)' }}</option>
                  </select>
                </label>
                <label class="eg-field"><span class="pf-label">Position</span><input v-model="s.coords" class="pf-input" placeholder="[21,6]" inputmode="numeric" /><span v-if="s.coords && !parseCoords(s.coords)" class="eg-help eg-msg--error">Une position s’écrit [x,y], par exemple [-25,36].</span></label>
                <label class="eg-field"><span class="pf-label">Lieu (dévoilé à la fin)</span><input v-model="s.place" class="pf-input" maxlength="120" /></label>
                <label class="eg-field eg-field--wide"><span class="pf-label">Indice</span><textarea v-model="s.clue" class="pf-textarea" maxlength="300" /></label>
                <label class="eg-field"><span class="pf-label">Indice de secours (après {{ form.backupAfterMin }} min)</span><textarea v-model="s.backupClue" class="pf-textarea" maxlength="300" /></label>
                <label class="eg-field"><span class="pf-label">Zone ({{ form.zoneAfterMin }} min après le secours)</span><textarea v-model="s.zone" class="pf-textarea" maxlength="120" /></label>
                <label class="eg-field eg-field--wide"><span class="pf-label">Réponse (dévoilée à la fin)</span><textarea v-model="s.answer" class="pf-textarea" maxlength="500" /></label>
                <div class="eg-field eg-field--wide">
                  <label class="pf-label" :for="`cs-pw-${s.key}`">Mot de passe</label>
                  <div class="cs-pw">
                    <input :id="`cs-pw-${s.key}`" v-model="s.password" class="pf-input" maxlength="40" autocomplete="off" />
                    <button type="button" class="pf-btn" @click="s.password = suggestPassword(steps.map((x) => x.password))">Un autre</button>
                  </div>
                  <p class="eg-help">Donné en jeu par le donneur. Majuscules et accents ne comptent pas.</p>
                </div>
              </div>
              <div v-if="!locked" class="cs-form-foot">
                <button type="button" class="pf-btn eg-danger" @click="removeStep(i)">Retirer cette étape</button>
              </div>
            </div>
          </li>
        </ol>

        <div class="eg-actions">
          <button v-if="!locked" type="button" class="pf-btn" :disabled="steps.length >= 30" @click="addStep">+ Ajouter une étape</button>
          <span class="eg-actions-end">
            <span v-if="dirty" class="eg-help cs-dirty">Modifications non enregistrées</span>
            <p class="eg-msg" role="status">{{ done }}</p>
            <ButtonRoyal :disabled="busy || !dirty" @click="saveSteps">Enregistrer le parcours</ButtonRoyal>
          </span>
        </div>
        <p class="eg-msg eg-msg--error" role="alert">{{ error }}</p>
      </div>

      <aside class="cs-side" aria-label="Réglages de la course">
        <div class="eg-field">
          <span class="pf-label">Départ</span>
          <p class="cs-location">{{ admin.location || 'Pas encore de lieu de rendez-vous.' }}</p>
          <p class="eg-help">Le lieu se règle dans <button type="button" class="pf-link" @click="emit('go', 'infos')">Infos</button>. Le top départ se donne sur le site, dans « En direct ».</p>
        </div>
        <div class="eg-grid">
          <label class="eg-field"><span class="pf-label">Secours après</span><input v-model.number="form.backupAfterMin" type="number" min="0" max="120" class="pf-input" @change="saveSettings({ backupAfterMin: form.backupAfterMin })" /></label>
          <label class="eg-field"><span class="pf-label">Puis la zone</span><input v-model.number="form.zoneAfterMin" type="number" min="0" max="120" class="pf-input" @change="saveSettings({ zoneAfterMin: form.zoneAfterMin })" /></label>
        </div>
        <p class="eg-help cs-unit">En minutes. 0 : l’aide est tout de suite disponible.</p>
        <div class="cs-switches">
          <button type="button" class="eg-switch" :aria-pressed="form.showNames ? 'true' : 'false'" :disabled="busy" @click="saveSettings({ showNames: !form.showNames })">
            <span class="eg-switch-track" aria-hidden="true" />Montrer les noms des personnages dès les inscriptions
          </button>
          <button type="button" class="eg-switch" :aria-pressed="form.shiftedStarts ? 'true' : 'false'" :disabled="busy || locked" @click="saveSettings({ shiftedStarts: !form.shiftedStarts })">
            <span class="eg-switch-track" aria-hidden="true" />Départs décalés : chacun commence à une étape différente (l’arrivée reste commune)
          </button>
          <button type="button" class="eg-switch" :aria-pressed="form.livePublic ? 'true' : 'false'" :disabled="busy" @click="saveSettings({ livePublic: !form.livePublic })">
            <span class="eg-switch-track" aria-hidden="true" />Classement en direct visible de tous
          </button>
        </div>

        <div class="cs-box">
          <h4 class="cs-box-title">Les volontaires</h4>
          <p v-if="!admin.helpers.length" class="eg-help">Personne ne s’est encore proposé depuis la page de l’événement. Les gestionnaires peuvent tenir une étape.</p>
          <ul v-else class="cs-helpers">
            <li v-for="h in admin.helpers" :key="h.userId"><PersonName :person="h" /><span class="eg-help">{{ h.holds.length ? `étape${h.holds.length > 1 ? 's' : ''} ${h.holds.join(', ')}` : 'aucune étape' }}</span></li>
          </ul>
          <p class="eg-help">Ceux qui tiennent une étape ne courent pas. Un membre peut tenir plusieurs personnages.</p>
        </div>

        <p v-if="admin.state !== 'PREP'" class="cs-ready is-ok">La course est partie.</p>
        <p v-else-if="dirty" class="cs-ready">Enregistre le parcours pour vérifier qu’il est prêt.</p>
        <p v-else-if="admin.startProblem" class="cs-ready is-warn">Pas encore prêt : {{ admin.startProblem }}</p>
        <p v-else class="cs-ready is-ok">Prêt : {{ admin.stepCount }} étape{{ admin.stepCount > 1 ? 's' : '' }}, chacune avec un donneur, un indice et un mot de passe.</p>
      </aside>
    </div>
  </div>
</template>

<script setup>
// L'onglet « Parcours » de la gestion (spec 12.2 § 5.2, maquette Q8) : les étapes repliées en une
// ligne, dépliées en formulaire, à glisser ou à monter et descendre ; à droite, le départ, les
// délais des aides, les interrupteurs, les volontaires et la vérification « Prêt ». Le serveur
// revérifie tout (gestionnaires seuls, ordre figé après le top départ).
import { computed, onMounted, reactive, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import PersonName from '@/components/evenements/PersonName.vue';
import { useManageAction } from '@/composables/useManageAction';
import { confirmAction } from '@/composables/useConfirm';
import { adminCourse, eventsError } from '@/services/eventsApi';
import { coords, move, parseCoords, stepDraft, stepFilled, stepMissing, stepsPayload, suggestPassword } from '@/utils/eventsCourse';
import './gestion.css';
import '@/components/profil/profil.css';

const props = defineProps({ detail: { type: Object, required: true } });
const emit = defineEmits(['go']);

const { busy, error, done, run } = useManageAction();
const admin = ref(null);
const loadError = ref('');
const steps = ref([]);
const saved = ref('[]');
const open = ref(null);
const dragFrom = ref(null);
const dropAt = ref(null);
const form = reactive({ backupAfterMin: 10, zoneAfterMin: 5, showNames: false, shiftedStarts: false, livePublic: true });

const locked = computed(() => admin.value?.state !== 'PREP');
const dirty = computed(() => JSON.stringify(stepsPayload(steps.value)) !== saved.value);
const holderName = (id) => admin.value?.holderChoices.find((p) => p.userId === id)?.pseudo ?? null;

function lineText(s) {
  const pos = parseCoords(s.coords);
  return [holderName(s.holderId) ? `tenu par ${holderName(s.holderId)}` : 'sans donneur', pos ? coords(pos.x, pos.y) : '', s.place].filter(Boolean).join(' · ');
}

function apply(view) {
  admin.value = view;
  steps.value = view.steps.map(stepDraft);
  saved.value = JSON.stringify(stepsPayload(steps.value));
  Object.assign(form, view.settings);
}

onMounted(async () => {
  try {
    apply(await adminCourse.view(props.detail.id));
  } catch (e) {
    loadError.value = eventsError(e, 'Le parcours ne répond pas. Réessaie dans un instant.');
  }
});

function toggle(key) { open.value = open.value === key ? null : key; }
function moveStep(from, to) { steps.value = move(steps.value, from, to); }
function onDrop(to) {
  if (dragFrom.value !== null && !locked.value) moveStep(dragFrom.value, to);
  dragFrom.value = null;
  dropAt.value = null;
}
function addStep() {
  const s = stepDraft({ password: suggestPassword(steps.value.map((x) => x.password)) });
  steps.value = [...steps.value, s];
  open.value = s.key;
}
async function removeStep(i) {
  const s = steps.value[i];
  if (s.id && !(await confirmAction({ title: `Retirer l’étape ${i + 1} ?`, body: 'Elle disparaît à l’enregistrement du parcours.', confirmLabel: 'Retirer', danger: true }))) return;
  steps.value = steps.value.filter((_, j) => j !== i);
}

async function saveSteps() {
  if (steps.value.some((s) => s.coords && !parseCoords(s.coords))) {
    error.value = 'Une position s’écrit [x,y], par exemple [-25,36].';
    return;
  }
  const openIndex = steps.value.findIndex((s) => s.key === open.value);
  const next = await run(() => adminCourse.steps(props.detail.id, stepsPayload(steps.value)), 'Parcours enregistré.');
  if (!next) return;
  apply(next);
  open.value = openIndex >= 0 ? steps.value[openIndex]?.key ?? null : null;
}

async function saveSettings(change) {
  const next = await run(() => adminCourse.settings(props.detail.id, change), 'Réglage enregistré.');
  if (next) {
    // La réponse est toute la régie : les étapes en cours de saisie restent à l'écran.
    admin.value = next;
    Object.assign(form, next.settings);
  } else {
    Object.assign(form, admin.value.settings);
  }
}
</script>

<style scoped>
.cs-layout { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 24px; align-items: start; }
.cs-main, .cs-side { display: flex; flex-direction: column; gap: 12px; min-width: 0; }
.cs-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 14px; }
.cs-kicker { margin: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 500; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.cs-head-help { margin: 0; }
.cs-list { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.cs-step { border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 45%, transparent); }
.cs-step.is-open { border-color: var(--er-gold); }
.cs-step.is-drop { box-shadow: inset 0 3px 0 var(--er-gold); }
.cs-line { display: grid; grid-template-columns: auto auto minmax(0, 1fr) 120px 170px auto; align-items: center; gap: 12px; padding: 8px 12px; }
.cs-step:not(:has(.cs-grip)) .cs-line { grid-template-columns: auto minmax(0, 1fr) 120px 170px; }
.cs-grip { cursor: grab; color: var(--er-faint); letter-spacing: -2px; user-select: none; }
.cs-num { display: grid; place-items: center; width: 32px; height: 32px; border-radius: 50%; background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); color: var(--er-on-gold); font-family: var(--er-font-display); font-weight: 700; }
.cs-summary { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; min-width: 0; min-height: 44px; justify-content: center; padding: 0; font: inherit; text-align: left; color: inherit; background: none; border: 0; cursor: pointer; }
.cs-summary:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.cs-name { font-size: 15px; font-weight: 700; color: var(--er-text); }
.cs-sub { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 12px; color: var(--er-muted); }
.cs-pass { display: flex; flex-direction: column; font-size: 13px; color: var(--er-gold-pale); min-width: 0; overflow-wrap: anywhere; }
.cs-pass-label { font-size: 12px; color: var(--er-muted); }
.cs-filled { font-size: 12px; color: var(--success); }
.cs-filled.is-missing { color: var(--warning); }
.cs-move { display: flex; gap: 2px; }
.cs-form { padding: 14px; border-top: 1px solid var(--er-line); }
.cs-pw { display: flex; gap: 8px; }
.cs-pw .pf-input { flex: 1; min-width: 0; }
.cs-form-foot { display: flex; justify-content: flex-end; margin-top: 12px; }
.cs-dirty { margin: 0; color: var(--warning); }
.cs-location { margin: 0; padding: 10px 12px; border: 1px solid var(--er-line); color: var(--er-text); }
.cs-unit { margin-top: -6px; }
.cs-switches { display: flex; flex-direction: column; gap: 4px; }
.cs-switches .eg-switch { text-align: left; }
.cs-box { display: flex; flex-direction: column; gap: 8px; padding: 12px 14px; border-left: 3px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 7%, transparent); }
.cs-box-title { margin: 0; font-size: 14px; font-weight: 700; color: var(--er-gold-pale); }
.cs-helpers { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.cs-helpers li { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.cs-ready { margin: 0; padding: 12px 14px; border: 1px solid var(--er-line); font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.cs-ready.is-ok { border-color: var(--success); color: var(--er-text); background: color-mix(in srgb, var(--success) 10%, transparent); }
.cs-ready.is-warn { border-color: var(--warning); color: var(--er-text); background: color-mix(in srgb, var(--warning) 10%, transparent); }
.mx-arrow { display: grid; place-items: center; width: 28px; height: 28px; padding: 0; font-size: 11px; color: var(--er-text-soft); background: none; border: 1px solid var(--er-line); cursor: pointer; }
.mx-arrow:disabled { opacity: .35; cursor: not-allowed; }
@media (max-width: 1100px) {
  .cs-layout { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 720px) {
  .cs-line, .cs-step:not(:has(.cs-grip)) .cs-line { grid-template-columns: auto minmax(0, 1fr) auto; }
  .cs-grip, .cs-pass, .cs-filled { display: none; }
}
</style>
