<template>
  <FramePanel as="section" variant="pierre" still class="en-card" aria-labelledby="en-title">
    <Kicker>{{ former ? 'J\'ai quitté la guilde' : 'Je suis dans la guilde' }}</Kicker>
    <h1 id="en-title" class="en-title er-carved" tabindex="-1">{{ title }}</h1>
    <form class="en-form" novalidate @submit.prevent="found ? $emit('confirm', found) : search()">
      <div>
        <label class="pf-label" for="en-pseudo">{{ former ? 'Ton pseudo à l\'époque' : 'Pseudo dans le registre' }}</label>
        <input id="en-pseudo" v-model="pseudo" class="pf-input" type="text" autocomplete="off" maxlength="255" aria-describedby="en-pseudo-note" @input="reset" />
        <p id="en-pseudo-note" class="pf-note es-note">Écris-le en entier : la liste des membres sans compte n'est pas affichée.</p>
      </div>
      <div class="es-live" aria-live="polite">
        <template v-if="found">
          <div class="en-sheet">
            <span class="pf-portrait"><img :src="classIcon(found.class, found)" alt="" /></span>
            <span class="en-sheet-text"><strong>{{ found.pseudo }}</strong><span>{{ classLabel(found.class) }}{{ history }}</span></span>
          </div>
          <p v-if="!found.direct" class="pf-callout">Ton Discord ne suffit pas à le prouver. Un enrôleur doit confirmer que ce personnage est bien le tien.</p>
          <p v-else-if="former" class="pf-callout">Ton Discord porte le rôle réservé aux anciens : tu entres comme <strong>{{ statusOf('AMI').label }}</strong>.</p>
          <p v-else class="pf-callout">Ton Discord porte le rôle <strong>membre</strong> : ton compte est relié tout de suite.</p>
          <p v-if="former" class="en-lead">Tu retrouves tes personnages, tes métiers, tes stuffs et tes titres de la Taverne. Ton passé dans la guilde reste au registre.</p>
        </template>
        <template v-else-if="missing">
          <p class="pf-callout">{{ missing }}</p>
          <p v-if="former" class="en-lead">Tu étais peut-être là avant le site. Crée alors ton personnage, avec le même formulaire qu'un voyageur{{ friend ? ' : ton rôle Discord fait de toi un Ami de la Montagne' : '' }}.</p>
          <p v-else class="en-lead">Tu viens d'arriver ? Un enrôleur doit d'abord t'inscrire au registre : demande-le dans le salon recrutement.</p>
        </template>
      </div>
      <p v-if="error || failure" class="pf-callout pf-callout--error" role="alert">{{ error || failure }}</p>
      <div class="en-actions">
        <ButtonRoyal type="submit" :disabled="busy || searching">{{ action }}</ButtonRoyal>
        <button v-if="former && missing" type="button" class="pf-btn" @click="$emit('create')">Créer mon personnage</button>
        <button type="button" class="pf-btn" @click="$emit('back')">Retour</button>
      </div>
    </form>
  </FramePanel>
</template>

<script setup>
import { computed, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { entryApi } from '@/services/entryApi';
import { errorCode, errorMessage } from '@/services/profileApi';
import { classIcon, classLabel } from '@/utils/classes';
import { monthLabel, statusOf } from '@/utils/memberStatus';

// Retrouver sa fiche du registre (V1, écrans 3 et 4) : on tape son pseudo exact, on confirme.
// Introuvable, déjà reliée ou refusée : le serveur donne une seule et même réponse.
const props = defineProps({
  kind: { type: String, required: true },
  ticket: { type: String, default: null },
  start: { type: String, default: '' },
  friend: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  failure: { type: String, default: '' },
});
const emit = defineEmits(['confirm', 'create', 'back', 'expired']);

const former = computed(() => props.kind === 'ANCIEN');
const pseudo = ref(props.start);
const found = ref(null);
const missing = ref('');
const error = ref('');
const searching = ref(false);

const title = computed(() => {
  if (former.value) return found.value ? 'Te revoilà !' : missing.value ? 'Pas de trace de toi' : 'Quel était ton pseudo ?';
  return found.value && !found.value.direct ? 'Un enrôleur va vérifier' : 'Quel est ton personnage ?';
});
const action = computed(() => {
  if (props.busy) return 'Un instant…';
  if (!found.value) return searching.value ? 'Recherche…' : 'Chercher';
  return found.value.direct ? 'C\'est moi, entrer' : 'Envoyer la demande';
});
const history = computed(() => {
  const { since, until } = found.value;
  if (!since) return '';
  if (!former.value) return ` · dans la guilde depuis ${monthLabel(since)}`;
  return until ? ` · membre de ${monthLabel(since)} à ${monthLabel(until)}` : ` · dans la guilde dès ${monthLabel(since)}`;
});

function reset() {
  found.value = null;
  missing.value = '';
  error.value = '';
}
async function search() {
  reset();
  const wanted = pseudo.value.trim();
  if (!wanted) { error.value = 'Écris ton pseudo.'; return; }
  searching.value = true;
  try {
    const sheet = await entryApi.search(props.kind, wanted, props.ticket);
    // La saisie a changé pendant la recherche : cette réponse ne vaut plus.
    if (pseudo.value.trim() === wanted) found.value = sheet;
  } catch (e) {
    if (errorCode(e) === 'not_found') missing.value = errorMessage(e);
    else if (errorCode(e) === 'discord_ticket') emit('expired');
    else error.value = errorMessage(e, 'La recherche a échoué. Réessaie dans un instant.');
  } finally {
    searching.value = false;
  }
}
</script>

<style scoped>
.es-note { margin-top: 6px; }
.es-live { display: flex; flex-direction: column; gap: 14px; }
.es-live:empty { display: none; }
</style>
