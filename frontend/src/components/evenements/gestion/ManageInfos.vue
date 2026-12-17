<template>
  <form class="eg-section mi" novalidate @submit.prevent="save()">
    <p v-if="locked" class="eg-intro">{{ detail.status === 'CLOSED' ? 'Les résultats sont publiés : rouvre-les (onglet Résultats) pour modifier l’événement.' : 'Cet événement est annulé : il ne se modifie plus.' }}</p>

    <fieldset class="eg-section mi-set" :disabled="locked || busy">
      <div class="eg-field">
        <label for="mi-title" class="pf-label">Titre</label>
        <input id="mi-title" v-model="form.title" class="pf-input" maxlength="120" required autocomplete="off" />
      </div>

      <div class="eg-field">
        <span id="mi-type" class="pf-label">Type</span>
        <div class="eg-choices" role="group" aria-labelledby="mi-type">
          <button
            v-for="(t, key) in EVENT_TYPES"
            :key="key"
            type="button"
            class="eg-choice"
            :aria-pressed="form.type === key ? 'true' : 'false'"
            :disabled="typeLocked && form.type !== key"
            @click="form.type = key"
          >
            {{ t.label }}
          </button>
        </div>
        <p class="eg-help">{{ TYPE_HELP[form.type] }}<template v-if="typeLocked"> Des membres sont inscrits : le type ne change plus.</template></p>
      </div>

      <ManageParticipation :form="form" :type="form.type" :has-registrations="typeLocked" :has-results="hasResults" @set="(key, value) => (form[key] = value)" />

      <div class="eg-field">
        <span class="pf-label">Illustration</span>
        <IllustrationPicker v-model="form.illustration" :type="form.type" />
      </div>

      <!-- Les dates : un concours de skin a un dépôt puis un vote ; les autres, un début et une durée. -->
      <div v-if="isSkin" class="eg-grid">
        <div class="eg-field">
          <label for="mi-starts" class="pf-label">Ouverture du dépôt</label>
          <ErDateField id="mi-starts" v-model="form.startsAt" />
        </div>
        <div class="eg-field">
          <label for="mi-closes" class="pf-label">Fin du dépôt</label>
          <ErDateField id="mi-closes" v-model="form.registrationClosesAt" />
        </div>
        <div class="eg-field">
          <label for="mi-vote-start" class="pf-label">Début du vote</label>
          <ErDateField id="mi-vote-start" v-model="form.skinVoteStartsAt" />
        </div>
        <div class="eg-field">
          <label for="mi-vote-end" class="pf-label">Fin du vote</label>
          <ErDateField id="mi-vote-end" v-model="form.skinVoteEndsAt" />
        </div>
        <div class="eg-field">
          <label for="mi-votes" class="pf-label">Votes par membre</label>
          <input id="mi-votes" v-model.number="form.skinVotesPerMember" type="number" min="1" max="10" class="pf-input" />
        </div>
      </div>
      <div v-else class="eg-grid">
        <div class="eg-field">
          <label for="mi-starts" class="pf-label">Début</label>
          <ErDateField id="mi-starts" v-model="form.startsAt" />
          <p v-if="form.startsAt === '' && detail?.status !== 'PUBLISHED'" class="eg-help">Vide si tu ouvres un sondage de date.</p>
        </div>
        <div class="eg-field">
          <span id="mi-duration" class="pf-label">Durée prévue</span>
          <ErDuration v-model="form.duration" :starts-at="form.startsAt" labelledby="mi-duration" />
        </div>
        <div class="eg-field">
          <label for="mi-closes" class="pf-label">Clôture des inscriptions</label>
          <ErDateField id="mi-closes" v-model="form.registrationClosesAt" />
          <button v-if="form.startsAt" type="button" class="pf-link mi-eve" @click="eve">La veille à 20 h</button>
        </div>
        <div class="eg-field">
          <label for="mi-capacity" class="pf-label">{{ placesLabel }}</label>
          <input id="mi-capacity" v-model="form.capacity" type="number" min="1" class="pf-input" placeholder="Sans limite" />
        </div>
      </div>

      <div v-if="form.type === 'LOTO'" class="eg-field">
        <span class="pf-label">La roue du loto</span>
        <div class="eg-grid">
          <div class="eg-field">
            <label for="mi-min" class="pf-label">Plus petit nombre</label>
            <input id="mi-min" v-model="form.lotoRangeMin" type="number" min="0" max="2000" class="pf-input" placeholder="Automatique" />
          </div>
          <div class="eg-field">
            <label for="mi-max" class="pf-label">Plus grand nombre</label>
            <input id="mi-max" v-model="form.lotoRangeMax" type="number" min="0" max="2000" class="pf-input" placeholder="Automatique" />
          </div>
        </div>
        <p class="eg-help">Vide : de la plus petite à la plus grande prospection des présents. 200 nombres au plus sur la roue.</p>
      </div>

      <div class="eg-grid">
        <div class="eg-field">
          <label for="mi-location" class="pf-label">Lieu du rendez-vous en jeu</label>
          <input id="mi-location" v-model="form.location" class="pf-input" maxlength="120" autocomplete="off" />
        </div>
        <div class="eg-field">
          <label for="mi-host" class="pf-label">Animé par</label>
          <ErSelect id="mi-host" v-model="form.hostUserId" :options="hostOptions" />
        </div>
        <div class="eg-field">
          <label for="mi-theme" class="pf-label">Thème (facultatif)</label>
          <input id="mi-theme" v-model="form.theme" class="pf-input" maxlength="80" placeholder="Kwismas, Frigost…" autocomplete="off" />
        </div>
        <div class="eg-field">
          <label for="mi-results" class="pf-label">Résultats attendus (facultatif)</label>
          <ErDateField id="mi-results" v-model="form.resultsExpectedAt" />
        </div>
      </div>

      <div class="eg-field">
        <label for="mi-desc" class="pf-label">Description</label>
        <textarea id="mi-desc" v-model="form.description" class="pf-textarea mi-desc" maxlength="5000" rows="6" />
        <p class="eg-help">Mise en forme simple : **gras**, *italique*, listes en « - », liens https. {{ form.description.length }} / 5 000.</p>
      </div>

      <div class="eg-grid">
        <div class="eg-field">
          <span id="mi-points" class="pf-label">Points</span>
          <div class="eg-choices" role="group" aria-labelledby="mi-points">
            <button type="button" class="eg-choice" :aria-pressed="form.countsForSeason ? 'true' : 'false'" @click="form.countsForSeason = true">Compte pour la saison</button>
            <button type="button" class="eg-choice" :aria-pressed="!form.countsForSeason ? 'true' : 'false'" @click="form.countsForSeason = false">Pour le plaisir</button>
          </div>
        </div>
        <div class="eg-field">
          <span class="pf-label">Discord</span>
          <button type="button" class="eg-switch" :aria-pressed="form.announceDiscord ? 'true' : 'false'" @click="form.announceDiscord = !form.announceDiscord">
            <span class="eg-switch-track" aria-hidden="true" />Annoncer à la publication (@membre)
          </button>
          <button type="button" class="eg-switch" :aria-pressed="form.reminders ? 'true' : 'false'" @click="form.reminders = !form.reminders">
            <span class="eg-switch-track" aria-hidden="true" />Rappels : la veille de la clôture, puis 1 h avant le début
          </button>
        </div>
      </div>
    </fieldset>

    <!-- L'annulation demande une raison, envoyée aux inscrits. -->
    <div v-if="cancelling" class="eg-section mi-cancel">
      <label for="mi-reason" class="pf-label">Raison de l’annulation (envoyée aux inscrits{{ form.announceDiscord ? ' et sur Discord' : '' }})</label>
      <input id="mi-reason" v-model="reason" class="pf-input" maxlength="200" autocomplete="off" />
      <div class="eg-actions-end">
        <button type="button" class="pf-btn" @click="cancelling = false">Garder l’événement</button>
        <button type="button" class="pf-btn eg-danger" :disabled="busy || !reason.trim()" @click="confirmCancel">Confirmer l’annulation</button>
      </div>
    </div>

    <div class="eg-actions">
      <button v-if="actions.cancel && !cancelling" type="button" class="pf-btn eg-danger" :disabled="busy" @click="cancelling = true">Annuler l’événement</button>
      <button v-if="actions.delete" type="button" class="pf-btn eg-danger" :disabled="busy" @click="remove">Supprimer le brouillon</button>
      <div class="eg-actions-end">
        <button v-if="actions.save" type="submit" class="pf-btn" :disabled="busy">{{ detail ? 'Enregistrer' : 'Créer le brouillon' }}</button>
        <button v-if="actions.openPoll && detail" type="button" class="pf-btn" :disabled="busy" @click="toPoll">Préparer un sondage de date</button>
        <ButtonRoyal v-if="actions.publish && detail" :disabled="busy" @click="publish">{{ isSkin ? 'Publier et ouvrir le dépôt' : 'Publier et ouvrir les inscriptions' }}</ButtonRoyal>
      </div>
    </div>
    <p class="eg-msg" :class="error ? 'eg-msg--error' : 'eg-msg--ok'" role="status">{{ error || done }}</p>
  </form>
</template>

<script setup>
// L'onglet Infos de la gestion (spec 12, § 9.7) : tous les champs de l'événement, puis Enregistrer,
// Publier, Annuler ou Supprimer selon son statut. Le serveur vérifie l'ordre des dates, les champs
// obligatoires à la publication et les droits ; ses messages s'affichent sous les boutons.
import { confirmAction } from '@/composables/useConfirm';
import { computed, reactive, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import IllustrationPicker from './IllustrationPicker.vue';
import ManageParticipation from './ManageParticipation.vue';
import ErDateField from '@/components/forms/ErDateField.vue';
import ErDuration from '@/components/forms/ErDuration.vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminEvents } from '@/services/eventsApi';
import { EVENT_TYPES } from '@/utils/events';
import { TYPE_HELP, addMinutes, infoActions, infoForm, infoPayload, rangeChanged } from '@/utils/eventsManage';
import './gestion.css';

const props = defineProps({
  /** Le détail de gestion, ou null pour un nouvel événement. */
  detail: { type: Object, default: null },
  members: { type: Array, default: () => [] },
});
const emit = defineEmits(['update', 'created', 'deleted', 'go']);

const form = reactive(infoForm(props.detail));
const { busy, error, done, run } = useManageAction();
const cancelling = ref(false);
const reason = ref('');

const isSkin = computed(() => form.type === 'SKIN');
const locked = computed(() => ['CLOSED', 'CANCELLED'].includes(props.detail?.status));
const typeLocked = computed(() => Boolean(props.detail) && (props.detail.registered > 0 || (props.detail.waitlist ?? 0) > 0));
const actions = computed(() => infoActions(props.detail));
const hasResults = computed(() => props.detail?.status === 'CLOSED' || (props.detail?.resultsDraft ?? []).some((r) => r.kamasWon !== null && r.kamasWon !== undefined));
const placesLabel = computed(() => {
  if (form.participation !== 'TEAM') return 'Places';
  return form.teamFormation === 'FREE' ? 'Places (équipes)' : 'Places (joueurs)';
});
const hostOptions = computed(() => [
  { value: null, label: props.detail ? 'Personne d’affiché' : 'Moi' },
  ...props.members.map((m) => ({ value: m.userId, label: m.pseudo })),
]);

/** La clôture des inscriptions la veille à 20 h (comme le choix d'un créneau du sondage). */
function eve() {
  const day = addMinutes(`${form.startsAt.slice(0, 10)}T20:00`, -24 * 60);
  form.registrationClosesAt = day < form.startsAt ? day : addMinutes(form.startsAt, -60);
}

/** Enregistre (ou crée) l'événement, puis la plage du loto si elle a changé. Renvoie le détail. */
async function persist() {
  const body = infoPayload(form);
  let next;
  if (props.detail) {
    next = await adminEvents.update(props.detail.id, body);
  } else {
    if (body.hostUserId === null) delete body.hostUserId; // l'animateur affiché est alors le créateur
    next = await adminEvents.create(body);
  }
  if (form.type === 'LOTO' && rangeChanged(form, next)) {
    const min = form.lotoRangeMin === '' || form.lotoRangeMin === null ? null : Number(form.lotoRangeMin);
    const max = form.lotoRangeMax === '' || form.lotoRangeMax === null ? null : Number(form.lotoRangeMax);
    next = await adminEvents.lotoRange(next.id, min, max);
  }
  return next;
}

async function save() {
  const next = await run(persist, props.detail ? 'Enregistré.' : 'Brouillon créé.');
  if (next) emit(props.detail ? 'update' : 'created', next);
}

async function toPoll() {
  const next = await run(persist);
  if (next) {
    emit('update', next);
    emit('go', 'sondage');
  }
}

async function publish() {
  const discord = form.announceDiscord ? ' L’annonce part sur Discord.' : '';
  const ok = await confirmAction({
    title: `Publier « ${form.title} » ?`,
    body: `${isSkin.value ? 'Le dépôt des skins' : 'Les inscriptions'} s’ouvre${isSkin.value ? '' : 'nt'} et l’événement devient visible de tous les membres.${discord}`,
    confirmLabel: 'Publier',
  });
  if (!ok) return;
  const next = await run(async () => {
    const saved = await persist();
    return adminEvents.publish(saved.id);
  }, 'Publié.');
  if (next) emit('update', next);
}

async function confirmCancel() {
  const next = await run(() => adminEvents.cancel(props.detail.id, reason.value.trim()), 'Événement annulé.');
  if (next) {
    cancelling.value = false;
    emit('update', next);
  }
}

async function remove() {
  if (!(await confirmAction({ title: `Supprimer le brouillon « ${props.detail.title} » ?`, body: 'Il disparaît pour de bon.', confirmLabel: 'Supprimer', danger: true }))) return;
  const ok = await run(() => adminEvents.remove(props.detail.id));
  if (ok) emit('deleted');
}
</script>

<style scoped>
.mi-set { margin: 0; padding: 0; border: 0; min-width: 0; }
.mi-set:disabled { opacity: .7; }
.mi-desc { min-height: 140px; }
.mi-eve { align-self: flex-start; margin-top: 6px; font-size: 13px; }
.mi-cancel { padding: 14px; border: 1px solid color-mix(in srgb, var(--er-red-bright) 50%, transparent); }
</style>
