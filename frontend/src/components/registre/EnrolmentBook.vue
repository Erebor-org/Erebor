<template>
  <RegistreDialog :open="open" :labelledby="titleId" wide close-label="Fermer le registre d’enrôlement" @close="$emit('close')">
    <div class="eb">
      <!-- page de gauche : le formulaire -->
      <div class="eb-page eb-page--form">
        <p class="eb-kicker">Registre d’enrôlement</p>
        <h2 :id="titleId" class="eb-title">Inscrire un membre</h2>

        <ol class="eb-steps" aria-label="Étapes">
          <li v-for="(label, i) in STEPS" :key="label">
            <button
              type="button"
              class="eb-step"
              :class="{ 'is-current': step === i, 'is-ok': ok[i] }"
              :aria-current="step === i ? 'step' : undefined"
              @click="step = i"
            >
              <span class="eb-step-n" aria-hidden="true">{{ ok[i] && i < 3 ? '✓' : i + 1 }}</span>
              {{ label }}<span v-if="ok[i] && i < 3" class="sr-only"> (complet)</span>
            </button>
          </li>
        </ol>

        <form class="eb-form" @submit.prevent="onSubmit">
          <!-- 1. le personnage -->
          <div v-show="step === 0" class="eb-fields">
            <label class="eb-field">
              <span>Pseudo en jeu</span>
              <input ref="firstInput" v-model="pseudo" class="eb-input" maxlength="255" autocomplete="off" :aria-invalid="pseudoBlocked ? 'true' : 'false'" />
            </label>
            <p v-if="blacklistedPseudo" class="eb-alert" role="alert">« {{ pseudo.trim() }} » est sur la blacklist d’Erebor : l’inscription est bloquée.</p>
            <!-- Lot 16 : le pseudo d'un voyageur. Le recruter sur la même ligne, ou dire que ce n'est pas lui. -->
            <div v-else-if="traveler" class="eb-warn" role="status">
              <template v-if="choice === 'recruit'">
                Le compte {{ travelerName }} sera relié à cette fiche : ses titres, ses métiers et ses stuffs restent.
                <button type="button" class="eb-link" @click="choice = null">Changer</button>
              </template>
              <template v-else-if="choice === 'other'">
                Une nouvelle fiche sera créée. Le voyageur qui porte ce pseudo sera invité à en changer.
                <button type="button" class="eb-link" @click="choice = null">Changer</button>
              </template>
              <template v-else>
                {{ traveler.pseudo }} existe déjà sur le site, en voyageur ({{ travelerName }}). C'est la même personne&nbsp;?
                <span class="eb-choices">
                  <button type="button" class="eb-btn eb-btn--ink" @click="recruitTraveler">Oui, le recruter</button>
                  <button type="button" class="eb-btn" @click="choice = 'other'">Ce n'est pas lui</button>
                </span>
              </template>
            </div>
            <p v-else-if="known?.status === 'active'" class="eb-alert" role="alert">
              {{ knownText }}
              <button v-if="known.kind === 'character'" type="button" class="eb-link" @click="$emit('open', known.id)">Ouvrir sa fiche</button>
            </p>
            <p v-else-if="known?.status === 'archived' && known.kind === 'character'" class="eb-warn" role="status">
              {{ known.pseudo }} a déjà été membre et a été archivé.
              <button type="button" class="eb-btn eb-btn--ink" :disabled="busy" @click="reintegrate">Le réintégrer plutôt</button>
            </p>
            <p v-else-if="known?.status === 'archived'" class="eb-alert" role="alert">{{ knownText }}</p>

            <label class="eb-field">
              <span>Pseudo Ankama</span>
              <input v-model="ankama" class="eb-input" maxlength="255" autocomplete="off" />
            </label>
            <p v-if="blacklistedAnkama" class="eb-alert" role="alert">Ce compte Ankama est sur la blacklist d’Erebor.</p>

            <p class="eb-label">Classe <span class="eb-muted">{{ cls ? `: ${classLabel(cls)}` : '' }}</span></p>
            <ClassPicker v-model="cls" label="Classe du personnage" />
          </div>

          <!-- 2. le recrutement -->
          <div v-show="step === 1" class="eb-fields">
            <label class="eb-field">
              <span>Date d’arrivée</span>
              <ErDateField v-model="date" mode="date" tone="parchment" trigger-class="eb-input" :max="today" min="2000-01-01" aria-label="Date d’arrivée" />
            </label>
            <p v-if="dateError" class="eb-alert" role="alert">{{ dateError }}</p>
            <p v-else-if="startTier" class="eb-tier">
              <img :src="startTier.logo" alt="" width="28" height="28" />
              Il commencera au palier <strong>{{ startTier.name }}</strong><template v-if="startTier.index > 0"> (ancienneté reprise)</template>.
            </p>

            <p class="eb-label">Recruteur</p>
            <p v-if="recruitersState === 'error'" class="eb-alert" role="alert">La liste des recruteurs n’a pas pu être lue.</p>
            <div v-else class="eb-recruiters" role="group" aria-label="Recruteur">
              <button
                v-for="r in recruiters"
                :key="r.id"
                type="button"
                class="eb-recruiter"
                :class="{ 'is-on': recruiterId === r.id }"
                :aria-pressed="recruiterId === r.id ? 'true' : 'false'"
                @click="recruiterId = r.id"
              >
                <img :src="classIcon(r.class, r)" alt="" width="40" height="40" />
                <span><strong>{{ r.pseudo }}</strong><span class="eb-muted">{{ r.rank?.name }}</span></span>
              </button>
            </div>
          </div>

          <!-- 3. les mules -->
          <div v-show="step === 2" class="eb-fields">
            <p class="eb-muted">Facultatif : tu peux passer cette étape.</p>
            <fieldset v-for="(m, i) in mules" :key="m.key" class="eb-mule">
              <legend>Mule {{ i + 1 }}</legend>
              <div class="eb-mule-row">
                <label class="eb-field">
                  <span>Pseudo</span>
                  <input v-model="m.pseudo" class="eb-input" maxlength="255" autocomplete="off" />
                </label>
                <label class="eb-field">
                  <span>Classe</span>
                  <ErSelect v-model="m.cls" tone="parchment" trigger-class="eb-input" placeholder="Classe" :aria-label="`Classe de la mule ${i + 1}`" :options="CLASS_KEYS.map((k) => ({ value: k, label: classLabel(k) }))" />
                </label>
                <button type="button" class="eb-btn eb-remove" :aria-label="`Retirer la mule ${i + 1}`" @click="mules.splice(i, 1)">Retirer</button>
              </div>
              <label class="eb-check">
                <input v-model="m.same" type="checkbox" />
                <span>Même compte Ankama que {{ pseudo.trim() || 'le personnage' }}</span>
              </label>
              <label v-if="!m.same" class="eb-field">
                <span>Pseudo Ankama de la mule</span>
                <input v-model="m.ankama" class="eb-input" maxlength="255" autocomplete="off" />
              </label>
              <p v-if="muleErrors[i]" class="eb-alert" role="alert">{{ muleErrors[i] }}</p>
            </fieldset>
            <button type="button" class="eb-btn" @click="addMule">+ Ajouter une mule</button>
          </div>

          <!-- 4. la note -->
          <div v-show="step === 3" class="eb-fields">
            <label class="eb-field">
              <span>Note de recrutement (facultative)</span>
              <textarea v-model="note" rows="6" class="eb-input eb-textarea" />
            </label>
            <p class="eb-muted">Visible seulement des enrôleurs et de la table ronde.</p>
          </div>

          <div class="eb-foot">
            <p class="eb-state" aria-live="polite">{{ firstBad < 0 ? 'Tout est prêt.' : `À compléter : ${STEPS[firstBad].toLowerCase()}.` }}</p>
            <button v-if="step > 0" type="button" class="eb-btn" @click="step -= 1">Précédent</button>
            <button v-if="step < 3" type="button" class="eb-btn eb-btn--ink" @click="step += 1">Suivant</button>
            <button type="submit" class="eb-btn eb-btn--red" :disabled="firstBad >= 0 || busy">Sceller l’inscription</button>
          </div>
        </form>
      </div>

      <!-- page de droite : la fiche qui se remplit -->
      <aside class="eb-page eb-page--preview" aria-label="Aperçu de la fiche">
        <p class="eb-kicker">La fiche se remplit</p>
        <div class="pv">
          <div class="pv-medal">
            <img v-if="cls" :src="classIcon(cls)" alt="" width="96" height="96" />
            <span v-else class="pv-empty" aria-hidden="true">?</span>
          </div>
          <p class="pv-pseudo">{{ pseudo.trim() || 'Nouveau membre' }}</p>
          <p class="pv-class">{{ cls ? classLabel(cls) : 'Classe à choisir' }}</p>
          <p v-if="startTier" class="pv-tier"><img :src="startTier.logo" alt="" width="24" height="24" /> {{ startTier.name }}</p>
          <dl class="pv-facts">
            <div><dt>Arrivée</dt><dd>{{ dateText }}</dd></div>
            <div><dt>Recrutement</dt><dd>{{ recruiter ? `Recruté par ${recruiter.pseudo}` : 'Recruteur à choisir' }}</dd></div>
            <div v-if="previewMules.length"><dt>Mules</dt><dd>{{ previewMules.join(', ') }}</dd></div>
            <div v-if="note.trim()"><dt>Note</dt><dd class="pv-note">{{ note.trim() }}</dd></div>
          </dl>
          <span class="pv-seal" :class="{ 'is-ready': firstBad < 0 }" aria-hidden="true">E</span>
        </div>
      </aside>
    </div>
  </RegistreDialog>
</template>

<script setup>
import ErDateField from '@/components/forms/ErDateField.vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, inject, nextTick, reactive, ref, useId, watch } from 'vue';
import RegistreDialog from './RegistreDialog.vue';
import ClassPicker from './ClassPicker.vue';
import { useAuthStore } from '@/stores/authStore';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';
import { useBlacklist } from '@/composables/useBlacklist';
import { createCharacter, fetchRecruiters, lookupPseudo } from '@/services/registreApi';
import { doorsApi } from '@/services/doorsApi';
import { CLASS_KEYS, classIcon, classLabel } from '@/utils/classes';
import { pseudoOwner, pseudoTakenText } from '@/utils/registre';
import { rankLogo } from '@/utils/rankTiers';
import { seniorityDays, seniorityRankIndex } from '@/utils/seniority';
import { parseLocalDate } from '@/utils/dashboardFormat';

// Registre d'enrôlement (spec 04 § 3) : livre ouvert, formulaire en 4 étapes à gauche et fiche
// qui se remplit à droite. Contrôles en direct : liste noire, pseudo déjà actif (bloquant),
// ancien membre archivé (« Le réintégrer plutôt »), date future, palier de départ calculé.
// POST /characters re-contrôle tout côté serveur (liste noire, 409, date).
const props = defineProps({
  open: { type: Boolean, default: false },
  tiers: { type: Array, default: () => [] },
});
const emit = defineEmits(['close', 'open']);

const STEPS = ['Le personnage', 'Le recrutement', 'Les mules', 'La note'];
const titleId = `enrol-${useId()}`;
const registre = inject(REGISTRE_KEY);
const auth = useAuthStore();
const blacklist = useBlacklist();

const pad = (n) => String(n).padStart(2, '0');
const isoDay = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const today = isoDay(new Date());
const longDate = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });

const step = ref(0);
const pseudo = ref('');
const ankama = ref('');
const cls = ref('');
const date = ref(today);
const recruiterId = ref(null);
const mules = reactive([]);
const note = ref('');
const busy = ref(false);
const firstInput = ref(null);
let muleKey = 0;

// ── recruteurs ──────────────────────────────────────────────────────────
const allRecruiters = ref([]);
const recruitersState = ref('idle');
const recruiters = computed(() => {
  const activeIds = new Set(registre.active.value.map((m) => m.id));
  return allRecruiters.value.filter((r) => activeIds.has(r.id))
    .sort((a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' }));
});
const recruiter = computed(() => recruiters.value.find((r) => r.id === recruiterId.value) || null);
async function loadRecruiters() {
  recruitersState.value = 'loading';
  try {
    allRecruiters.value = await fetchRecruiters();
    recruitersState.value = 'ready';
    const mine = recruiters.value.find((r) => r.id === auth.user?.characterId);
    if (mine && recruiterId.value === null) recruiterId.value = mine.id;
  } catch {
    recruitersState.value = 'error';
  }
}

// ── contrôles du personnage ─────────────────────────────────────────────
const blacklistedPseudo = computed(() => !!pseudo.value.trim() && blacklist.isPseudoBlacklisted(pseudo.value));
const blacklistedAnkama = computed(() => !!ankama.value.trim() && blacklist.isAnkamaBlacklisted(ankama.value));

// Le registre chargé répond tout de suite ; GET /characters/lookup confirme (source de vérité).
const lookup = ref(null);
let lookupTimer = null;
watch(pseudo, (value) => {
  clearTimeout(lookupTimer);
  const q = value.trim();
  if (!q) { lookup.value = null; return; }
  lookupTimer = setTimeout(async () => {
    try {
      const res = await lookupPseudo(q);
      if (pseudo.value.trim() === q) lookup.value = { q, ...res };
    } catch { /* le registre chargé suffit en repli */ }
  }, 300);
});
const known = computed(() => {
  const q = pseudo.value.trim();
  if (!q) return null;
  if (lookup.value?.q === q) return lookup.value.status === 'unknown' ? null : lookup.value;
  const owner = pseudoOwner(q, registre.members.value);
  if (!owner) return null;
  return owner.kind === 'mule'
    ? { status: owner.member.isArchived || owner.mule.isArchived ? 'archived' : 'active', kind: 'mule', pseudo: owner.mule.pseudo, mainPseudo: owner.member.pseudo, mainId: owner.member.id }
    : { status: owner.member.isArchived ? 'archived' : 'active', kind: 'character', id: owner.member.id, pseudo: owner.member.pseudo, rank: owner.member.rank?.name };
});
const knownText = computed(() => {
  const k = known.value;
  if (!k) return '';
  if (k.kind === 'mule') return `« ${k.pseudo} » est déjà le pseudo d’une mule de ${k.mainPseudo}.`;
  return `${k.pseudo} est déjà dans le registre${k.rank ? ` (${k.rank})` : ''}.`;
});
// Lot 16 : un voyageur porte ce pseudo. On choisit : le recruter ('recruit') ou ce n'est pas lui ('other').
const traveler = computed(() => (known.value?.circle === 'EXTERIEUR' ? known.value.traveler ?? null : null));
const travelerName = computed(() => (traveler.value?.discord?.username
  ? `${traveler.value.discord.username} sur Discord` : `compte ${traveler.value?.username ?? 'inconnu'}`));
const choice = ref(null);
watch(() => traveler.value?.id, () => { choice.value = null; });
function recruitTraveler() {
  choice.value = 'recruit';
  if (!cls.value) cls.value = traveler.value.class;
  if (!ankama.value.trim()) ankama.value = traveler.value.ankamaPseudo ?? '';
}
const pseudoBlocked = computed(() => blacklistedPseudo.value || (traveler.value ? !choice.value : !!known.value));

// ── recrutement ─────────────────────────────────────────────────────────
const dateError = computed(() => {
  if (!date.value) return 'La date d’arrivée est obligatoire.';
  if (date.value > today) return 'La date ne peut pas être dans le futur.';
  if (date.value < '2000-01-01') return 'La date est trop ancienne.';
  return '';
});
const startTier = computed(() => {
  if (dateError.value || !props.tiers.length) return null;
  const index = seniorityRankIndex(seniorityDays(date.value, new Date()), props.tiers);
  if (index < 0) return null;
  return { index, name: props.tiers[index].name, logo: rankLogo(props.tiers[index], index) };
});
const dateText = computed(() => {
  const d = !dateError.value ? parseLocalDate(date.value) : null;
  return d ? `Arrivé le ${longDate.format(d)}` : 'Date d’arrivée à préciser';
});

// ── mules ───────────────────────────────────────────────────────────────
function addMule() {
  mules.push({ key: ++muleKey, pseudo: '', same: true, ankama: '', cls: '' });
}
const muleErrors = computed(() => mules.map((m, i) => {
  const p = m.pseudo.trim();
  if (!p) return '';
  if (blacklist.isPseudoBlacklisted(p)) return `« ${p} » est sur la blacklist d’Erebor.`;
  const lc = p.toLowerCase();
  if (lc === pseudo.value.trim().toLowerCase() || mules.some((o, j) => j < i && o.pseudo.trim().toLowerCase() === lc)) return 'Ce pseudo est saisi deux fois.';
  const owner = pseudoOwner(p, registre.members.value);
  if (owner) return pseudoTakenText(owner);
  if (!m.same && m.ankama.trim() && blacklist.isAnkamaBlacklisted(m.ankama)) return 'Ce compte Ankama est sur la blacklist d’Erebor.';
  return '';
}));
const muleAnkama = (m) => (m.same ? ankama.value : m.ankama).trim();
const previewMules = computed(() => mules.map((m) => m.pseudo.trim()).filter(Boolean));

// ── validation ──────────────────────────────────────────────────────────
const ok = computed(() => [
  !!pseudo.value.trim() && !!ankama.value.trim() && !!cls.value && !pseudoBlocked.value && !blacklistedAnkama.value,
  !dateError.value && !!recruiter.value,
  mules.every((m, i) => m.pseudo.trim() && muleAnkama(m) && m.cls && !muleErrors.value[i]),
  true,
]);
const firstBad = computed(() => ok.value.findIndex((v) => !v));

function reset() {
  step.value = 0;
  pseudo.value = '';
  ankama.value = '';
  cls.value = '';
  date.value = today;
  recruiterId.value = null;
  mules.splice(0);
  note.value = '';
  lookup.value = null;
}
watch(() => props.open, async (open) => {
  if (!open) return;
  reset();
  blacklist.ensure();
  loadRecruiters();
  await nextTick();
  firstInput.value?.focus();
});

async function reintegrate() {
  const k = known.value;
  if (!k || k.kind !== 'character') return;
  busy.value = true;
  const done = await registre.unarchive({ id: k.id, pseudo: k.pseudo });
  busy.value = false;
  if (done) emit('open', k.id);
}

function onSubmit() {
  // Entrée dans un champ : on avance d'une étape ; « Sceller » n'envoie que si tout est prêt.
  if (firstBad.value >= 0) { step.value = firstBad.value; return; }
  seal();
}
async function seal() {
  if (firstBad.value >= 0 || busy.value) return;
  busy.value = true;
  const name = pseudo.value.trim();
  let created = null;
  const done = await registre.run(async () => {
    const body = {
      pseudo: name,
      ankamaPseudo: ankama.value.trim(),
      class: cls.value,
      recruitedAt: date.value,
      recruiterId: recruiter.value.id,
      notes: note.value.trim() || null,
      mules: mules.map((m) => ({ pseudo: m.pseudo.trim(), ankamaPseudo: muleAnkama(m), class: m.cls })),
    };
    if (traveler.value && choice.value === 'recruit') created = await doorsApi.recruit(traveler.value.id, { ...body, confirmed: true });
    else created = await createCharacter(traveler.value ? { ...body, notTheTraveler: true } : body);
  }, `Sceau apposé : ${name} rejoint la guilde.`, { fallback: 'L’inscription a échoué.' });
  busy.value = false;
  if (done && created?.id) emit('open', created.id);
}
</script>

<style scoped>
.eb { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 0; }
.eb-page { padding: 4px 28px 0; min-width: 0; }
.eb-page--form { border-right: 1px solid var(--er-parchment-line); padding-left: 4px; }
.eb-page--preview { padding-right: 4px; }
.eb-kicker { margin: 0; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-ink-muted); }
.eb-title { margin: 2px 0 14px; font-family: var(--er-font-display); font-size: 30px; color: var(--er-ink); }
.eb-steps { list-style: none; margin: 0 0 16px; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.eb-step {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 5px 12px 5px 5px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink-muted);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.eb-step.is-ok { color: var(--er-ink); }
.eb-step.is-current { background: var(--er-ink-red); border-color: var(--er-ink-red); color: var(--er-parchment); }
.eb-step-n {
  width: 24px;
  height: 24px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  border: 1px solid currentColor;
  font-family: var(--er-font-display);
  font-size: 13px;
}
.eb-form { display: flex; flex-direction: column; gap: 14px; }
.eb-fields { display: flex; flex-direction: column; gap: 10px; min-height: 360px; }
.eb-field { display: flex; flex-direction: column; gap: 3px; font-size: 14px; color: var(--er-ink-soft); }
.eb-label { margin: 4px 0 0; font-size: 14px; color: var(--er-ink-soft); }
:deep(.eb-input) {
  padding: 7px 10px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font: inherit;
  font-size: 16px;
}
:deep(.eb-input[aria-invalid='true']) { border-color: var(--er-ink-red); }
.eb-textarea { resize: vertical; min-height: 120px; }
.eb-muted { color: var(--er-ink-muted); font-size: 14px; }
.eb-choices { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 8px; }
.eb-alert, .eb-warn {
  margin: 0;
  padding: 8px 10px;
  border-left: 3px solid var(--er-ink-red);
  background: color-mix(in srgb, var(--er-ink-red) 9%, transparent);
  color: var(--er-ink-red);
  font-size: 15px;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 12px;
}
.eb-warn { border-left-color: var(--er-ink-gold); background: color-mix(in srgb, var(--er-ink-gold) 14%, transparent); color: var(--er-ink); }
.eb-tier { margin: 0; display: flex; align-items: center; gap: 8px; font-size: 16px; }
.eb-recruiters { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 6px; }
.eb-recruiter {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 8px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.eb-recruiter img { border-radius: 50%; flex: none; }
.eb-recruiter > span { display: flex; flex-direction: column; min-width: 0; }
.eb-recruiter.is-on { border-color: var(--er-ink-red); background: color-mix(in srgb, var(--er-ink-red) 12%, transparent); box-shadow: inset 0 0 0 1px var(--er-ink-red); }
.eb-mule { margin: 0; padding: 10px 12px; border: 1px solid var(--er-parchment-line); display: flex; flex-direction: column; gap: 8px; }
.eb-mule legend { padding: 0 6px; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-ink-soft); }
.eb-mule-row { display: grid; grid-template-columns: 1fr 160px auto; gap: 8px; align-items: end; }
.eb-check { display: flex; align-items: center; gap: 8px; font-size: 15px; cursor: pointer; }
.eb-check input { width: 18px; height: 18px; accent-color: var(--er-ink-red); }
.eb-link { padding: 0; border: 0; background: none; color: var(--er-ink-red); font: inherit; text-decoration: underline; cursor: pointer; }
.eb-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; padding-top: 10px; border-top: 1px dashed var(--er-parchment-line); }
.eb-state { flex: 1 1 100%; margin: 0; font-size: 15px; font-style: italic; color: var(--er-ink-soft); }
.eb-btn {
  padding: 8px 14px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.eb-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.eb-btn--red { background: var(--er-ink-red); border-color: var(--er-ink-red); color: var(--er-parchment); }
.eb-btn:disabled { opacity: .45; cursor: default; }

.pv { position: relative; margin-top: 12px; padding: 18px 16px 70px; border: 1px solid var(--er-parchment-line); display: flex; flex-direction: column; align-items: center; text-align: center; gap: 4px; }
.pv-medal { width: 104px; height: 104px; border-radius: 50%; border: 3px solid var(--er-ink-gold); display: grid; place-items: center; overflow: hidden; }
.pv-medal img { width: 96px; height: 96px; border-radius: 50%; }
.pv-empty { font-family: var(--er-font-display); font-size: 40px; color: var(--er-ink-muted); }
.pv-pseudo { margin: 8px 0 0; font-family: var(--er-font-display); font-size: 28px; color: var(--er-ink); overflow-wrap: anywhere; }
.pv-class { margin: 0; color: var(--er-ink-red); }
.pv-tier { margin: 4px 0 0; display: flex; align-items: center; gap: 6px; }
.pv-facts { margin: 14px 0 0; width: 100%; display: flex; flex-direction: column; gap: 8px; text-align: left; }
.pv-facts dt { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: var(--er-ink-muted); }
.pv-facts dd { margin: 1px 0 0; font-size: 15px; }
.pv-note { white-space: pre-line; }
.pv-seal {
  position: absolute;
  right: 16px;
  bottom: 12px;
  width: 54px;
  height: 54px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: var(--er-wax);
  color: var(--er-wax-text);
  font-family: var(--er-font-display);
  font-size: 22px;
  opacity: .25;
  transition: opacity .3s ease;
}
.pv-seal.is-ready { opacity: 1; }
:deep(.eb-input:focus-visible), .eb-btn:focus-visible, .eb-step:focus-visible, .eb-recruiter:focus-visible, .eb-link:focus-visible, .eb-check input:focus-visible {
  outline: 2px solid var(--er-ink-red);
  outline-offset: 2px;
}
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
@media (max-width: 860px) {
  .eb { grid-template-columns: 1fr; }
  .eb-page { padding: 0; }
  .eb-page--form { border-right: 0; padding-bottom: 16px; border-bottom: 1px solid var(--er-parchment-line); }
  .eb-page--preview { padding-top: 12px; }
  .eb-fields { min-height: 0; }
  .eb-mule-row { grid-template-columns: 1fr; }
}
@media (prefers-reduced-motion: reduce) { .pv-seal { transition: none; } }
</style>
