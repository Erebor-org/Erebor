<template>
  <RegistreDialog :open="open" :labelledby="titleId" close-label="Fermer l’ajout de mule" @close="$emit('close')">
    <p class="mf-kicker">Registre d’Erebor</p>
    <h2 :id="titleId" class="mf-title">Ajouter une mule</h2>

    <form class="mf" @submit.prevent="submit">
      <!-- 1. le personnage principal -->
      <fieldset class="mf-step">
        <legend>1. Le personnage principal</legend>
        <div v-if="main" class="mf-main">
          <img :src="main.icon" alt="" width="44" height="44" />
          <span>
            <strong>{{ main.pseudo }}</strong>
            <span class="mf-muted">{{ main.classLabel }} · {{ main.tierName || main.rank?.name || '—' }} · {{ main.activeMules.length }} mule(s)</span>
          </span>
          <button v-if="!locked" type="button" class="mf-link" @click="mainId = null">Changer</button>
        </div>
        <div v-else class="mf-search">
          <label class="mf-field">
            <span>Chercher par pseudo</span>
            <input v-model="query" type="search" class="mf-input" autocomplete="off" autofocus aria-controls="mf-results" />
          </label>
          <ul v-if="query.trim()" id="mf-results" class="mf-results" aria-label="Membres trouvés">
            <li v-for="m in results" :key="m.id">
              <button type="button" class="mf-result" @click="pickMain(m)">
                <img :src="m.icon" alt="" width="30" height="30" />
                <span><strong>{{ m.pseudo }}</strong> <span class="mf-muted">{{ m.classLabel }} · {{ m.tierName || m.rank?.name || '—' }}</span></span>
              </button>
            </li>
            <li v-if="!results.length" class="mf-muted">Aucun membre actif ne correspond.</li>
          </ul>
        </div>
      </fieldset>

      <!-- 2. la mule -->
      <fieldset class="mf-step" :disabled="!main">
        <legend>2. La mule</legend>
        <label class="mf-field">
          <span>Pseudo en jeu</span>
          <input ref="pseudoInput" v-model="pseudo" class="mf-input" maxlength="255" autocomplete="off" :aria-invalid="pseudoError ? 'true' : 'false'" />
        </label>
        <p v-if="pseudoError" class="mf-error" role="alert">{{ pseudoError }}</p>

        <label class="mf-check">
          <input v-model="sameAccount" type="checkbox" />
          <span>Même compte Ankama que {{ main?.pseudo || 'le personnage principal' }}</span>
        </label>
        <label v-if="!sameAccount" class="mf-field">
          <span>Pseudo Ankama de la mule</span>
          <input v-model="ankama" class="mf-input" maxlength="255" autocomplete="off" />
        </label>
        <p v-if="ankamaError" class="mf-error" role="alert">{{ ankamaError }}</p>
      </fieldset>

      <!-- 3. la classe -->
      <fieldset class="mf-step" :disabled="!main">
        <legend>3. La classe <span class="mf-muted">{{ cls ? `: ${classLabel(cls)}` : '' }}</span></legend>
        <ClassPicker v-model="cls" label="Classe de la mule" />
      </fieldset>

      <div class="mf-foot">
        <p class="mf-state" aria-live="polite">{{ stateText }}</p>
        <button type="button" class="mf-btn" @click="$emit('close')">Annuler</button>
        <button type="submit" class="mf-btn mf-btn--ink" :disabled="!ready || busy">Ajouter la mule</button>
      </div>
    </form>
  </RegistreDialog>
</template>

<script setup>
import { computed, inject, nextTick, ref, useId, watch } from 'vue';
import RegistreDialog from './RegistreDialog.vue';
import ClassPicker from './ClassPicker.vue';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';
import { useBlacklist } from '@/composables/useBlacklist';
import { createMule } from '@/services/registreApi';
import { classLabel } from '@/utils/classes';
import { normalize, pseudoOwner, pseudoTakenText } from '@/utils/registre';

// Ajouter une mule à un membre actif (POST /mules) : depuis la barre d'outils (recherche du
// principal) ou depuis une fiche (principal déjà choisi, « locked »). Contrôles en direct :
// liste noire et pseudo déjà pris ; le serveur re-contrôle tout (400, 409).
const props = defineProps({
  open: { type: Boolean, default: false },
  mainMember: { type: Object, default: null },
});
const emit = defineEmits(['close', 'added']);

const titleId = `mule-${useId()}`;
const registre = inject(REGISTRE_KEY);
const blacklist = useBlacklist();

const mainId = ref(null);
const query = ref('');
const pseudo = ref('');
const sameAccount = ref(true);
const ankama = ref('');
const cls = ref('');
const busy = ref(false);
const pseudoInput = ref(null);

const locked = computed(() => !!props.mainMember);
const main = computed(() => registre.active.value.find((m) => m.id === mainId.value) || null);
const results = computed(() => {
  const q = normalize(query.value);
  if (!q) return [];
  return registre.active.value.filter((m) => normalize(m.pseudo).includes(q)).slice(0, 6);
});
const ankamaValue = computed(() => (sameAccount.value ? main.value?.ankamaPseudo || '' : ankama.value).trim());

const pseudoError = computed(() => {
  if (!pseudo.value.trim()) return '';
  if (blacklist.isPseudoBlacklisted(pseudo.value)) return `« ${pseudo.value.trim()} » est sur la liste noire d’Erebor.`;
  const owner = pseudoOwner(pseudo.value, registre.members.value);
  return owner ? `« ${pseudo.value.trim()} » existe déjà dans le registre. ${pseudoTakenText(owner)}` : '';
});
const ankamaError = computed(() => {
  if (!main.value) return '';
  if (!ankamaValue.value) return sameAccount.value ? `Le compte Ankama de ${main.value.pseudo} n’est pas renseigné : décoche la case.` : '';
  return blacklist.isAnkamaBlacklisted(ankamaValue.value) ? 'Ce compte Ankama est sur la liste noire d’Erebor.' : '';
});
const missing = computed(() => {
  if (!main.value) return 'le personnage principal';
  if (!pseudo.value.trim()) return 'le pseudo de la mule';
  if (!ankamaValue.value) return 'le pseudo Ankama';
  if (!cls.value) return 'la classe';
  return '';
});
const ready = computed(() => !missing.value && !pseudoError.value && !ankamaError.value);
const stateText = computed(() => {
  if (pseudoError.value || ankamaError.value) return 'Corrige l’erreur signalée.';
  return missing.value ? `À compléter : ${missing.value}.` : 'Tout est prêt.';
});

function reset() {
  mainId.value = props.mainMember?.id ?? null;
  query.value = '';
  pseudo.value = '';
  sameAccount.value = true;
  ankama.value = '';
  cls.value = '';
}
watch(() => props.open, async (open) => {
  if (!open) return;
  reset();
  blacklist.ensure();
  if (locked.value) { await nextTick(); pseudoInput.value?.focus(); }
}, { immediate: true });

async function pickMain(m) {
  mainId.value = m.id;
  query.value = '';
  await nextTick();
  pseudoInput.value?.focus();
}

async function submit() {
  if (!ready.value || busy.value) return;
  busy.value = true;
  const name = pseudo.value.trim();
  const owner = main.value;
  const ok = await registre.run(
    () => createMule({ pseudo: name, ankamaPseudo: ankamaValue.value, class: cls.value, characterId: owner.id }),
    `Mule ${name} ajoutée à ${owner.pseudo}.`,
    { fallback: 'La mule n’a pas pu être ajoutée.' },
  );
  busy.value = false;
  if (ok) emit('added', owner.id);
}
</script>

<style scoped>
.mf-kicker { margin: 0; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-ink-muted); }
.mf-title { margin: 2px 0 16px; font-family: var(--er-font-display); font-size: 30px; color: var(--er-ink); }
.mf { display: flex; flex-direction: column; gap: 14px; }
.mf-step { margin: 0; padding: 12px 14px 14px; border: 1px solid var(--er-parchment-line); display: flex; flex-direction: column; gap: 8px; }
.mf-step:disabled { opacity: .55; }
.mf-step legend { padding: 0 6px; font-family: var(--er-font-display); font-size: 14px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-ink-soft); }
.mf-main { display: flex; align-items: center; gap: 12px; }
.mf-main img { border-radius: 50%; }
.mf-main > span { display: flex; flex-direction: column; flex: 1; }
.mf-muted { color: var(--er-ink-muted); font-size: 14px; }
.mf-field { display: flex; flex-direction: column; gap: 3px; font-size: 14px; color: var(--er-ink-soft); }
.mf-input {
  padding: 7px 10px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font: inherit;
  font-size: 16px;
}
.mf-input[aria-invalid='true'] { border-color: var(--er-ink-red); }
.mf-results { list-style: none; margin: 4px 0 0; padding: 0; display: flex; flex-direction: column; gap: 2px; }
.mf-result {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 5px 8px;
  border: 0;
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.mf-result:hover { background: color-mix(in srgb, var(--er-ink-gold) 15%, transparent); }
.mf-result img { border-radius: 50%; }
.mf-check { display: flex; align-items: center; gap: 8px; font-size: 15px; cursor: pointer; }
.mf-check input { width: 18px; height: 18px; accent-color: var(--er-ink-red); }
.mf-error { margin: 0; font-size: 14px; color: var(--er-ink-red); }
.mf-link { padding: 0; border: 0; background: none; color: var(--er-ink-red); font: inherit; font-size: 15px; text-decoration: underline; cursor: pointer; }
.mf-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: 8px; }
.mf-state { flex: 1; margin: 0; font-size: 15px; color: var(--er-ink-soft); font-style: italic; }
.mf-btn {
  padding: 8px 14px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.mf-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.mf-btn:disabled { opacity: .45; cursor: default; }
.mf-input:focus-visible, .mf-btn:focus-visible, .mf-link:focus-visible, .mf-result:focus-visible, .mf-check input:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
</style>
