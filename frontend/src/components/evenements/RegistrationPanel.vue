<template>
  <EventPanel :id="`reg-${event.id}`" :title="title" class="rp">
    <EventCountdown v-if="open && event.registrationClosesAt" :until="event.registrationClosesAt" :now="now" />

    <!-- Sans personnage principal : on ne peut pas s'inscrire (règle du lot). -->
    <div v-if="!me.character && !mine" class="rp-block">
      <p class="rp-text">Pour t’inscrire, il te faut un personnage principal actif. Choisis-le dans ton profil.</p>
      <ButtonRoyal to="/profil" variant="secondary" size="sm">Ouvrir mon profil</ButtonRoyal>
    </div>

    <template v-else>
      <div v-if="me.character" class="rp-who">
        <span class="rp-label">Avec</span>
        <PersonName :person="me.character" :laurels="laurels" />
        <span class="rp-hint">ton personnage principal</span>
      </div>

      <!-- Inscrit ou sur liste d'attente. -->
      <template v-if="mine">
        <p class="rp-status" :class="mine.status === 'WAITLIST' ? 'is-wait' : 'is-in'" role="status">
          <template v-if="mine.status === 'WAITLIST'">Tu es sur la liste d’attente<template v-if="mine.waitlistPosition">, n° {{ mine.waitlistPosition }}</template>. Une place se libère ? Tu passes inscrit et la cloche te prévient.</template>
          <template v-else>✓ Tu es inscrit.</template>
        </p>
        <form v-if="loto && open" class="rp-prosp" @submit.prevent="saveProspection">
          <label :for="`prosp-${event.id}`" class="rp-label">Ma prospection</label>
          <div class="rp-row">
            <input :id="`prosp-${event.id}`" v-model.number="prospection" type="number" inputmode="numeric" :min="MIN" :max="MAX" step="1" class="rp-input" required />
            <ButtonRoyal type="submit" variant="secondary" size="sm" :disabled="busy || prospection === mine.prospection">Modifier</ButtonRoyal>
          </div>
        </form>
        <p v-else-if="loto && mine.prospection !== null" class="rp-text">Prospection déclarée : <strong>{{ mine.prospection }}</strong></p>
        <!-- Au tirage (lot 12.1) : « Ton équipe » une fois les équipes annoncées. -->
        <div v-if="event.myTeam" class="rp-team">
          <span class="rp-label">Ton équipe</span>
          <strong class="rp-team-name">{{ event.myTeam.name }}</strong>
          <span class="rp-text">avec {{ teammates }}</span>
          <a href="#equipes" class="tv-link rp-team-link">Voir les équipes</a>
        </div>
        <p v-else-if="drawTeams && mine.status !== 'WAITLIST'" class="rp-note">Les équipes sont tirées au sort le jour J, parmi les présents. La cloche te donne la tienne.</p>
        <ButtonRoyal v-if="open" variant="secondary" size="sm" :disabled="busy" @click="withdraw">Me désinscrire</ButtonRoyal>
        <p v-else class="rp-note">Les inscriptions sont closes : pour te retirer, préviens l’animateur.</p>
      </template>

      <!-- Inscription ouverte. -->
      <form v-else-if="me.canRegister" class="rp-form" @submit.prevent="register">
        <div v-if="loto" class="rp-prosp">
          <label :for="`prosp-${event.id}`" class="rp-label">Ma prospection (Dofus Kaliptus équipé)</label>
          <input :id="`prosp-${event.id}`" v-model.number="prospection" type="number" inputmode="numeric" :min="MIN" :max="MAX" step="1" class="rp-input" placeholder="ex. 334" required />
          <p class="rp-note">L’animateur la vérifie en jeu avant le donjon. Tu peux la modifier jusqu’à la clôture.</p>
        </div>
        <ButtonRoyal type="submit" block :disabled="busy">{{ full ? 'M’inscrire sur la liste d’attente' : 'Je m’inscris' }}</ButtonRoyal>
        <p v-if="drawTeams" class="rp-note">Par équipes {{ teamSizeText(event) }}, tirées au sort le jour J : tu t’inscris seul.</p>
        <p v-if="full" class="rp-note">Les {{ event.capacity }} places sont prises : tu passes inscrit dès qu’une place se libère.</p>
      </form>

      <p v-else class="rp-text">{{ closedText }}</p>
    </template>

    <p class="rp-msg" :class="{ 'is-error': error }" aria-live="polite">{{ error }}</p>
  </EventPanel>
</template>

<script setup>
// L'inscription (spec 12, § 9.2) : compte à rebours, mon personnage principal, la prospection
// pour le loto, « Je m'inscris » ou « Tu es inscrit » et « Me désinscrire ». Le serveur vérifie
// tout (principal actif, clôture, places) ; chaque action renvoie le détail à jour.
import { confirmAction } from '@/composables/useConfirm';
import { computed, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventCountdown from './EventCountdown.vue';
import EventPanel from './EventPanel.vue';
import PersonName from './PersonName.vue';
import { events, eventsError } from '@/services/eventsApi';
import { isDrawTeams, teamSizeText } from '@/utils/eventsTeams';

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
const me = computed(() => props.event.me);
const mine = computed(() => me.value.registration);
const loto = computed(() => props.event.type === 'LOTO');
const open = computed(() => props.event.moment === 'OPEN');
const full = computed(() => props.event.capacity !== null && props.event.registered >= props.event.capacity);
const drawTeams = computed(() => isDrawTeams(props.event));
const teammates = computed(() => {
  const myId = me.value.character?.userId;
  const others = (props.event.myTeam?.members ?? []).filter((m) => m.userId !== myId)
    .map((m) => (m.userId === props.event.myTeam.captainUserId ? `${m.pseudo} (capitaine)` : m.pseudo));
  return others.length ? others.join(', ') : 'personne d’autre';
});
const title = computed(() => (mine.value ? 'Ma participation' : 'Je participe'));
const prospection = ref(mine.value?.prospection ?? null);
watch(mine, (m) => { prospection.value = m?.prospection ?? prospection.value; });

const closedText = computed(() => {
  if (props.event.moment === 'POLL') return 'Les inscriptions ouvriront une fois la date choisie.';
  return 'Les inscriptions sont closes.';
});

async function act(call) {
  busy.value = true;
  error.value = '';
  try {
    emit('update:event', await call());
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}

const register = () => act(() => events.register(props.event.slug, loto.value ? prospection.value : null));
const saveProspection = () => act(() => events.updateProspection(props.event.slug, prospection.value));
async function withdraw() {
  if (!(await confirmAction({ title: 'Te désinscrire de cet événement ?', body: props.event.title, confirmLabel: 'Me désinscrire', danger: true }))) return;
  act(() => events.withdraw(props.event.slug));
}
</script>

<style scoped>
.rp-block, .rp-form, .rp-prosp { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; }
.rp-form { align-items: stretch; }
.rp-who { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding: 10px 12px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); font-weight: 700; }
.rp-label { font-size: 12px; font-weight: 400; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.rp-hint { font-size: 12px; font-weight: 400; color: var(--er-muted); }
.rp-row { display: flex; gap: 8px; align-items: center; }
.rp-input { width: 140px; min-height: 44px; padding: 6px 10px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; font-size: 18px; font-variant-numeric: tabular-nums; }
.rp-input:focus { outline: 2px solid var(--er-gold); outline-offset: -1px; }
.rp-text { margin: 0; color: var(--er-text-soft); }
.rp-text strong { color: var(--er-gold-pale); }
.rp-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.rp-status { margin: 0; padding: 10px 12px; border-left: 3px solid; }
.rp-status.is-in { border-color: var(--er-el-air); color: var(--er-el-air); background: color-mix(in srgb, var(--er-el-air) 10%, transparent); font-weight: 700; }
.rp-status.is-wait { border-color: var(--er-gold); color: var(--er-text); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.rp-team { display: flex; flex-direction: column; gap: 4px; padding: 10px 12px; border: 1px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.rp-team-name { font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-pale); }
.rp-team-link { align-self: flex-start; font-size: 14px; }
.rp-msg { margin: 0; font-size: 14px; }
.rp-msg:empty { display: none; }
.rp-msg.is-error { color: var(--er-red-bright); }
</style>
