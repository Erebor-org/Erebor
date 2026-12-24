<template>
  <div ref="root" class="ef">
    <EntryChoice v-if="screen === 'choice'" :discord="discord" @choose="choose">
      <template #notice><slot name="notice" /></template>
      <template #more><slot name="more" /></template>
    </EntryChoice>

    <EntrySearch
      v-else-if="screen === 'MEMBRE' || screen === 'ANCIEN'"
      :key="screen"
      :kind="screen"
      :ticket="ticket"
      :start="startPseudo"
      :friend="friend"
      :busy="busy"
      :failure="failure"
      @confirm="(sheet) => send(() => entryApi.link(screen, sheet.pseudo, ticket))"
      @create="choose('create')"
      @back="back"
      @expired="$emit('expired')"
    />

    <CharacterForm
      v-else-if="screen === 'create'"
      v-model:draft="draft"
      :friend="friend"
      :busy="busy"
      :failure="failure"
      @submit="(character) => send(() => entryApi.create(character, ticket))"
      @back="choose('choice')"
    />

    <FramePanel v-else-if="screen === 'taken'" as="section" variant="pierre" still class="en-card" aria-labelledby="en-title">
      <Kicker>Ce pseudo est déjà pris</Kicker>
      <h1 id="en-title" class="en-title er-carved" tabindex="-1">{{ taken.pseudo }} {{ taken.inRegistry ? 'est dans le registre' : 'est déjà sur le site' }}</h1>
      <p class="en-lead">
        Sur Tylezia, un pseudo n'appartient qu'à un joueur.
        {{ taken.inRegistry ? 'Si c\'est bien toi, passe par ta fiche du registre.' : 'Si c\'est bien toi, écris à la table ronde.' }}
      </p>
      <div class="en-actions">
        <ButtonRoyal v-if="taken.inRegistry" @click="itsMe">C'est moi</ButtonRoyal>
        <button type="button" class="pf-btn" @click="choose('create')">Changer de pseudo</button>
      </div>
    </FramePanel>

    <FramePanel v-else as="section" variant="pierre" still class="en-card" aria-labelledby="en-title">
      <Kicker>Inscription refusée</Kicker>
      <h1 id="en-title" class="en-title er-carved" tabindex="-1">Nous ne pouvons pas ouvrir ce compte</h1>
      <p class="en-lead">Si tu penses que c'est une erreur, écris à la table ronde sur notre Discord.</p>
      <div class="en-actions"><button type="button" class="pf-btn" @click="choose('choice')">Retour</button></div>
    </FramePanel>
  </div>
</template>

<script setup>
import { nextTick, ref } from 'vue';
import { useRouter } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EntryChoice from './EntryChoice.vue';
import EntrySearch from './EntrySearch.vue';
import CharacterForm from './CharacterForm.vue';
import '@/components/profil/profil.css';
import './entree.css';
import { entryApi } from '@/services/entryApi';
import { errorCode, errorMessage } from '@/services/profileApi';
import { useAuthStore } from '@/stores/authStore';

// Entrer sur le site (lot 16, maquette V1), pour un nouveau venu (`ticket` Discord) ou pour un compte
// connecté sans fiche (`ticket` nul). À la fin : membre → le parcours du profil ; sinon → /sans-membre.
const props = defineProps({
  ticket: { type: String, default: null },
  discord: { type: Object, default: null },
  friend: { type: Boolean, default: false },
  // Ouvrir directement un écran : 'MEMBRE' depuis la page d'un voyageur (« Retour » rend la main).
  start: { type: String, default: 'choice' },
});
const emit = defineEmits(['expired', 'discord-taken', 'leave']);

const router = useRouter();
const auth = useAuthStore();
const root = ref(null);
const screen = ref(props.start);
const busy = ref(false);
const failure = ref('');
const startPseudo = ref('');
const taken = ref(null);
const draft = ref({ pseudo: '', server: 'TYLEZIA', class: '', sex: null, level: '', seeksGuild: false, ankamaPseudo: '' });

function choose(next) {
  failure.value = '';
  if (next === 'choice') startPseudo.value = '';
  screen.value = next;
  // Le lecteur d'écran et le clavier repartent du titre du nouvel écran.
  nextTick(() => root.value?.querySelector('#en-title')?.focus());
}
function back() {
  if (props.start === 'choice') choose('choice');
  else emit('leave');
}
function itsMe() {
  startPseudo.value = taken.value.pseudo;
  choose('MEMBRE');
}

async function send(call) {
  if (busy.value) return;
  busy.value = true;
  failure.value = '';
  try {
    const { token, user } = await call();
    const to = user.member ? '/profil/parcours' : '/sans-membre';
    if (token) {
      auth.openSession(token, user, to);
    } else {
      auth.patchUser(user);
      router.replace(to);
    }
  } catch (e) {
    const code = errorCode(e);
    if (code === 'discord_ticket') emit('expired');
    else if (code === 'discord_taken') emit('discord-taken');
    else if (code === 'pseudo_taken') { taken.value = e.response.data; choose('taken'); }
    else if (code === 'refused') choose('refused');
    else {
      failure.value = errorMessage(e, 'Ça n\'a pas marché. Réessaie dans un instant.');
      // Déjà fait dans un autre onglet : on relit le compte, la page suit.
      if (code === 'already' || code === 'pending') auth.syncRoles({ force: true });
    }
  } finally {
    busy.value = false;
  }
}
</script>
