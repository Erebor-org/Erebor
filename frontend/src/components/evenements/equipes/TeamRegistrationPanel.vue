<template>
  <EventPanel :id="`reg-${event.id}`" :title="title" class="trp">
    <EventCountdown v-if="open && event.registrationClosesAt" :until="event.registrationClosesAt" :now="now" />

    <!-- Sans personnage principal : ni créer, ni rejoindre, ni accepter (règle du lot). -->
    <div v-if="!me.character && !mine" class="trp-block">
      <p class="rp-text">Pour participer, il te faut un personnage principal actif. Choisis-le dans ton profil.</p>
      <ButtonRoyal to="/profil" variant="secondary" size="sm">Ouvrir mon profil</ButtonRoyal>
    </div>

    <!-- Dans une équipe : membre ou capitaine. -->
    <template v-else-if="myTeam">
      <div class="trp-team">
        <div class="trp-team-top">
          <span class="rp-label">Ton équipe</span>
          <span class="trp-size">{{ myTeam.size }} / {{ event.teamMax }}</span>
        </div>
        <p class="trp-name">{{ myTeam.name }}</p>
        <p class="trp-state" :class="`trp-tone--${state.tone}`">{{ state.label }}<template v-if="myTeam.missing > 0"> (au moins {{ event.teamMin }})</template></p>
        <ul class="trp-members">
          <li v-for="m in myTeam.members" :key="m.userId" class="trp-member">
            <PersonName :person="m" :laurels="laurels" />
            <span v-if="m.userId === myTeam.captainUserId" class="trp-cap">Capitaine</span>
            <button
              v-else-if="captain && open"
              type="button"
              class="pf-btn pf-btn--sm"
              :disabled="busy"
              :aria-label="`Retirer ${m.pseudo} de l’équipe`"
              @click="removeMember(m)"
            >Retirer</button>
          </li>
          <li v-for="inv in myTeam.invites ?? []" :key="`i-${inv.id}`" class="trp-member is-invite">
            <PersonName :person="inv.user" :laurels="laurels" />
            <span class="rp-note">invité</span>
            <button v-if="captain && open" type="button" class="pf-btn pf-btn--sm" :disabled="busy" :aria-label="`Annuler l’invitation de ${inv.user.pseudo}`" @click="cancelInvite(inv)">Annuler</button>
          </li>
        </ul>
      </div>

      <form v-if="loto && open" class="trp-prosp" @submit.prevent="saveProspection">
        <label :for="`prosp-${event.id}`" class="rp-label">Ma prospection</label>
        <div class="trp-row">
          <input :id="`prosp-${event.id}`" v-model.number="prospection" type="number" inputmode="numeric" :min="MIN" :max="MAX" step="1" class="rp-input" required />
          <ButtonRoyal type="submit" variant="secondary" size="sm" :disabled="busy || prospection === mine?.prospection">Modifier</ButtonRoyal>
        </div>
      </form>

      <!-- Le capitaine : nom, ouverture, invitations, passer le capitanat. -->
      <template v-if="captain && open">
        <form class="trp-rename" @submit.prevent="rename">
          <label :for="`trp-name-${event.id}`" class="rp-label">Nom de l’équipe</label>
          <div class="trp-row">
            <input :id="`trp-name-${event.id}`" v-model="name" class="rp-input trp-text" maxlength="40" :placeholder="myTeam.name" autocomplete="off" />
            <ButtonRoyal type="submit" variant="secondary" size="sm" :disabled="busy || name.trim() === (myTeam.customName ?? '')">Renommer</ButtonRoyal>
          </div>
        </form>
        <button type="button" class="eg-switch" :aria-pressed="myTeam.open ? 'true' : 'false'" :disabled="busy" @click="toggleOpen">
          <span class="eg-switch-track" aria-hidden="true" />Ouverte à tous
        </button>
        <p class="rp-note">{{ myTeam.open ? 'N’importe quel membre peut la rejoindre tant qu’il reste de la place.' : 'Seuls tes invités peuvent la rejoindre.' }}</p>
        <TeamInvitePicker v-if="myTeam.state !== 'complete'" ref="picker" :slug="event.slug" :busy="busy" @invite="invite" />
        <div v-if="others.length" class="trp-pass">
          <label :for="`trp-pass-${event.id}`" class="rp-label">Passer le capitanat</label>
          <div class="trp-row">
            <ErSelect :id="`trp-pass-${event.id}`" v-model="heir" :options="others" placeholder="Choisis un membre" />
            <button type="button" class="pf-btn pf-btn--sm" :disabled="busy || heir === null" @click="passCaptain">Passer</button>
          </div>
        </div>
      </template>

      <ButtonRoyal v-if="open" variant="secondary" size="sm" :disabled="busy" @click="leave">Quitter l’équipe</ButtonRoyal>
      <p v-else class="rp-note">Les inscriptions sont closes : pour te retirer, préviens l’animateur.</p>
    </template>

    <!-- Inscrit sans équipe (retiré ou équipe dissoute) : l'animateur le place. -->
    <template v-else-if="mine">
      <p class="rp-status is-wait" role="status">Tu es inscrit, sans équipe pour l’instant : l’animateur te place dans une équipe.</p>
      <ButtonRoyal v-if="open" variant="secondary" size="sm" :disabled="busy" @click="withdraw">Me désinscrire</ButtonRoyal>
      <p v-if="open" class="rp-note">Pour créer ton équipe ou en rejoindre une autre, désinscris-toi d’abord.</p>
    </template>

    <!-- Pas encore d'équipe : les invitations, puis créer ou rejoindre. -->
    <template v-else-if="open">
      <div class="trp-who">
        <span class="rp-label">Avec</span>
        <PersonName :person="me.character" :laurels="laurels" />
        <span class="rp-note">ton personnage principal</span>
      </div>

      <div v-if="loto" class="trp-prosp">
        <label :for="`prosp-${event.id}`" class="rp-label">Ma prospection (Dofus Kaliptus équipé)</label>
        <input :id="`prosp-${event.id}`" v-model.number="prospection" type="number" inputmode="numeric" :min="MIN" :max="MAX" step="1" class="rp-input" placeholder="ex. 334" />
        <p class="rp-note">Demandée pour créer, rejoindre ou accepter. L’animateur la vérifie en jeu.</p>
      </div>

      <section v-if="invites.length" class="trp-invites" aria-label="Mes invitations">
        <span class="rp-label">{{ invites.length > 1 ? 'Tes invitations' : 'Ton invitation' }}</span>
        <div v-for="inv in invites" :key="inv.id" class="trp-invite">
          <p class="trp-invite-text"><strong>{{ inv.team.name }}</strong> · {{ inv.team.size }} / {{ event.teamMax }}<template v-if="inv.invitedBy"> · de {{ inv.invitedBy.pseudo }}</template></p>
          <div class="trp-row">
            <ButtonRoyal size="sm" :disabled="busy || (loto && !validProspection)" @click="accept(inv)">Accepter</ButtonRoyal>
            <button type="button" class="pf-btn pf-btn--sm" :disabled="busy" @click="refuse(inv)">Refuser</button>
          </div>
        </div>
      </section>

      <form v-if="me.canCreateTeam" class="trp-create" @submit.prevent="create">
        <label :for="`trp-new-${event.id}`" class="rp-label">Créer mon équipe</label>
        <input :id="`trp-new-${event.id}`" v-model="newName" class="rp-input trp-text" maxlength="40" placeholder="Nom (facultatif)" autocomplete="off" />
        <ButtonRoyal type="submit" block :disabled="busy || (loto && !validProspection)">Créer mon équipe</ButtonRoyal>
        <p class="rp-note">Tu en es le capitaine : tu invites les tiens, de {{ event.teamMin }} à {{ event.teamMax }} en tout.</p>
      </form>
      <p v-else-if="full" class="rp-note">Les {{ event.capacity }} places d’équipe sont prises : rejoins une équipe ouverte ou attends une invitation.</p>

      <section v-if="joinable.length" class="trp-join" aria-label="Équipes ouvertes">
        <span class="rp-label">Ou rejoindre une équipe ouverte</span>
        <div v-for="t in joinable" :key="t.id" class="trp-join-row">
          <span class="trp-join-who"><strong>{{ t.name }}</strong><span class="rp-note">{{ teamLine(t, event) }}</span></span>
          <button type="button" class="pf-btn pf-btn--sm" :disabled="busy || (loto && !validProspection)" @click="join(t)">Rejoindre<span class="tv-sr-only"> {{ t.name }}</span></button>
        </div>
      </section>
    </template>

    <p v-else class="rp-text">{{ closedText }}</p>

    <p class="rp-msg" :class="{ 'is-error': error }" aria-live="polite">{{ error || done }}</p>
  </EventPanel>
</template>

<script setup>
// « Je participe » en équipes libres (lot 12.1, R2 ; maquettes « page, sans équipe »,
// « membre », « capitaine ») : sans équipe, mes invitations, créer mon équipe ou rejoindre une
// équipe ouverte ; membre, mon équipe et « Quitter » ; capitaine, en plus : nom, ouverture,
// invitations, retirer, passer le capitanat. Le serveur vérifie tout (principal, capitaine,
// places, clôture) ; chaque action renvoie le détail à jour.
import { confirmAction } from '@/composables/useConfirm';
import { computed, ref, watch } from 'vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventCountdown from '../EventCountdown.vue';
import EventPanel from '../EventPanel.vue';
import PersonName from '../PersonName.vue';
import TeamInvitePicker from './TeamInvitePicker.vue';
import { events, eventsError, teams } from '@/services/eventsApi';
import { joinableTeams, teamLine, teamState } from '@/utils/eventsTeams';
import '@/components/profil/profil.css';
import '../gestion/gestion.css';

const MIN = 0;
const MAX = 2000;
const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
  laurels: { type: Array, default: () => [] },
});
const emit = defineEmits(['update:event']);

const busy = ref(false);
const error = ref('');
const done = ref('');
const picker = ref(null);
const newName = ref('');
const heir = ref(null);

const me = computed(() => props.event.me);
const mine = computed(() => me.value.registration);
const myTeam = computed(() => props.event.myTeam);
const captain = computed(() => Boolean(myTeam.value?.isCaptain));
const invites = computed(() => props.event.myInvites ?? []);
const joinable = computed(() => joinableTeams(props.event));
const loto = computed(() => props.event.type === 'LOTO');
const open = computed(() => props.event.moment === 'OPEN');
const full = computed(() => props.event.capacity !== null && (props.event.teams?.length ?? 0) >= props.event.capacity);
const state = computed(() => teamState(myTeam.value));
const others = computed(() => (myTeam.value?.members ?? []).filter((m) => m.userId !== myTeam.value.captainUserId).map((m) => ({ value: m.userId, label: m.pseudo })));
const title = computed(() => (myTeam.value || mine.value ? 'Ma participation' : 'Je participe'));
const closedText = computed(() => (props.event.moment === 'POLL' ? 'Les inscriptions ouvriront une fois la date choisie.' : 'Les inscriptions sont closes.'));

const prospection = ref(mine.value?.prospection ?? null);
const validProspection = computed(() => Number.isInteger(prospection.value) && prospection.value >= MIN && prospection.value <= MAX);
const name = ref(myTeam.value?.customName ?? '');
watch(mine, (m) => { prospection.value = m?.prospection ?? prospection.value; });
watch(() => myTeam.value?.customName, (n) => { name.value = n ?? ''; });

async function act(call, success = '') {
  busy.value = true;
  error.value = '';
  done.value = '';
  try {
    emit('update:event', await call());
    done.value = success;
    return true;
  } catch (e) {
    error.value = eventsError(e);
    return false;
  } finally {
    busy.value = false;
  }
}

const slug = () => props.event.slug;
const prosp = () => (loto.value ? prospection.value : null);

async function create() {
  if (await act(() => teams.create(slug(), newName.value.trim(), prosp()), 'Ton équipe est créée : invite les tiens.')) newName.value = '';
}
const join = (t) => act(() => teams.join(slug(), t.id, prosp()), `Tu as rejoint ${t.name}.`);
const accept = (inv) => act(() => teams.accept(slug(), inv.id, prosp()), `Tu as rejoint ${inv.team.name}.`);
const refuse = (inv) => act(() => teams.refuse(slug(), inv.id), 'Invitation refusée.');
const saveProspection = () => act(() => events.updateProspection(slug(), prospection.value), 'Prospection modifiée.');
const rename = () => act(() => teams.update(slug(), myTeam.value.id, { name: name.value.trim() || null }), 'Équipe renommée.');
const toggleOpen = () => act(() => teams.update(slug(), myTeam.value.id, { open: !myTeam.value.open }));
async function invite(m) {
  if (await act(() => teams.invite(slug(), myTeam.value.id, m.userId), `${m.pseudo} est invité : la cloche le prévient.`)) picker.value?.markInvited(m.userId);
}
const cancelInvite = (inv) => act(() => teams.cancelInvite(slug(), myTeam.value.id, inv.id), 'Invitation annulée.');
async function removeMember(m) {
  if (!(await confirmAction({ title: `Retirer ${m.pseudo} de l’équipe ?`, body: 'Il est désinscrit de l’événement et la cloche le prévient.', confirmLabel: 'Retirer', danger: true }))) return;
  act(() => teams.removeMember(slug(), myTeam.value.id, m.userId), `${m.pseudo} est retiré.`);
}
async function passCaptain() {
  const next = others.value.find((o) => o.value === heir.value);
  if (!next || !(await confirmAction({ title: `Passer le capitanat à ${next.label} ?`, body: 'Tu restes dans l’équipe, sans pouvoir inviter ni retirer.', confirmLabel: 'Passer' }))) return;
  if (await act(() => teams.passCaptain(slug(), myTeam.value.id, heir.value), `${next.label} est capitaine.`)) heir.value = null;
}
async function leave() {
  const body = captain.value && myTeam.value.size > 1
    ? 'Tu es désinscrit ; un autre membre devient capitaine.'
    : captain.value ? 'Tu es désinscrit et l’équipe est dissoute.' : 'Tu es désinscrit de l’événement.';
  if (!(await confirmAction({ title: `Quitter ${myTeam.value.name} ?`, body, confirmLabel: 'Quitter', danger: true }))) return;
  act(() => teams.removeMember(slug(), myTeam.value.id, mine.value?.userId ?? me.value.character?.userId), 'Tu as quitté l’équipe.');
}
async function withdraw() {
  if (!(await confirmAction({ title: 'Te désinscrire de cet événement ?', body: props.event.title, confirmLabel: 'Me désinscrire', danger: true }))) return;
  act(() => events.withdraw(slug()));
}
</script>

<style scoped>
.trp-block, .trp-prosp, .trp-create, .trp-rename, .trp-pass, .trp-invites, .trp-join { display: flex; flex-direction: column; align-items: stretch; gap: 8px; }
.trp-block { align-items: flex-start; }
.trp-who { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 10px 12px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); font-weight: 700; }
.trp-team { display: flex; flex-direction: column; gap: 6px; padding: 12px 14px; border: 1px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.trp-team-top { display: flex; justify-content: space-between; align-items: baseline; }
.trp-size { font-family: var(--er-font-display); font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.trp-name { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 700; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.trp-state { margin: 0; font-size: 13px; font-weight: 700; }
.trp-tone--green { color: var(--er-el-air); }
.trp-tone--gold { color: var(--er-gold-light); }
.trp-tone--red { color: var(--er-red-bright); }
.trp-members { display: flex; flex-direction: column; margin: 4px 0 0; padding: 0; list-style: none; }
.trp-member { display: flex; align-items: center; gap: 8px; min-height: 44px; border-top: 1px solid var(--er-line-soft); }
.trp-member > :first-child { flex: 1; min-width: 0; font-weight: 700; }
.trp-member.is-invite > :first-child { font-weight: 400; opacity: .75; }
.trp-cap { padding: 1px 6px; border: 1px solid var(--er-gold); font-size: 11px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--er-gold-light); }
.trp-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.trp-row > :first-child { flex: 1; min-width: 0; }
.trp-text { width: 100%; font-size: 15px; }
.trp-invite { display: flex; flex-direction: column; gap: 8px; padding: 10px 12px; border-left: 3px solid var(--er-state-partant); background: color-mix(in srgb, var(--er-state-partant) 10%, transparent); }
.trp-invite-text { margin: 0; font-size: 14px; color: var(--er-text); }
.trp-invite-text strong, .trp-join-who strong { color: var(--er-gold-pale); }
.trp-join-row { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--er-line-soft); }
.trp-join-who { display: flex; flex-direction: column; min-width: 0; }
.rp-label { font-size: 12px; font-weight: 400; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.rp-input { width: 140px; min-height: 44px; padding: 6px 10px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; font-size: 18px; font-variant-numeric: tabular-nums; }
.rp-input.trp-text { width: 100%; font-size: 15px; }
.rp-input:focus { outline: 2px solid var(--er-gold); outline-offset: -1px; }
.rp-text { margin: 0; color: var(--er-text-soft); }
.rp-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.rp-status { margin: 0; padding: 10px 12px; border-left: 3px solid var(--er-gold); color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.rp-msg { margin: 0; font-size: 14px; color: var(--er-el-air); }
.rp-msg:empty { display: none; }
.rp-msg.is-error { color: var(--er-red-bright); }
</style>
