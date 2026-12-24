<template>
  <section class="cf" aria-labelledby="en-title">
    <header class="cf-head">
      <Kicker>{{ editing ? 'Mon profil' : friend ? 'J\'ai quitté la guilde' : 'Je découvre le site' }}</Kicker>
      <h1 id="en-title" class="en-title er-carved" tabindex="-1">{{ editing ? 'Mon personnage' : 'Crée ton personnage' }}</h1>
      <p class="en-lead">Le même que dans Dofus. Il te représentera partout sur le site.</p>
    </header>
    <FramePanel variant="pierre" still class="cf-panel">
      <form class="en-form" novalidate @submit.prevent="submit">
        <div class="cf-row">
          <div class="cf-grow">
            <label class="pf-label" for="cf-pseudo">Pseudo en jeu</label>
            <input id="cf-pseudo" v-model="draft.pseudo" class="pf-input" type="text" maxlength="255" autocomplete="off" />
          </div>
          <div>
            <span class="pf-label">Serveur</span>
            <SegmentedChoice :model-value="draft.server" :options="SERVERS" label="Serveur" @update:model-value="setServer" />
          </div>
        </div>
        <div>
          <span class="pf-label">Classe</span>
          <ClassPicker v-model="draft.class" dark :sex="draft.sex" />
        </div>
        <div class="cf-row">
          <div>
            <span class="pf-label">Apparence</span>
            <SegmentedChoice :model-value="SEX_CODES[draft.sex] ?? null" :options="SEX_OPTIONS" label="Apparence" @update:model-value="draft.sex = { f: 1, m: 0 }[$event] ?? null" />
          </div>
          <div>
            <label class="pf-label" for="cf-level">Niveau</label>
            <input id="cf-level" v-model="draft.level" class="pf-input pf-level" type="text" inputmode="numeric" maxlength="3" :aria-invalid="levelInvalid ? 'true' : 'false'" />
          </div>
        </div>
        <div v-if="draft.server === 'TYLEZIA'" class="cf-guild">
          <label class="cf-check"><input v-model="draft.seeksGuild" type="checkbox" aria-describedby="cf-seeks-note" /> Je cherche une guilde sur Tylezia</label>
          <p id="cf-seeks-note" class="pf-note">Les enrôleurs d'Erebor verront ta fiche et pourront t'écrire sur Discord.</p>
          <div v-if="draft.seeksGuild">
            <label class="pf-label" for="cf-ankama">Pseudo Ankama</label>
            <input id="cf-ankama" v-model="draft.ankamaPseudo" class="pf-input" type="text" maxlength="255" autocomplete="off" placeholder="Pseudo#1234" aria-describedby="cf-ankama-note" />
            <p id="cf-ankama-note" class="pf-note cf-under">Visible des enrôleurs et de la table ronde, jamais des autres joueurs.</p>
          </div>
        </div>
        <p v-if="error || failure" class="pf-callout pf-callout--error" role="alert">{{ error || failure }}</p>
        <div class="en-actions">
          <ButtonRoyal type="submit" :disabled="busy">{{ busy ? 'Un instant…' : editing ? 'Enregistrer' : 'Créer mon personnage' }}</ButtonRoyal>
          <button v-if="!editing" type="button" class="pf-btn" @click="$emit('back')">Retour</button>
        </div>
      </form>
    </FramePanel>
    <aside class="cf-side" aria-label="Ta fiche, en direct">
      <span class="pf-label">Ta fiche, en direct</span>
      <CharacterPreview :character="{ ...draft, level: level, seeksGuild: seeks }" :status="friend ? 'AMI' : 'VOYAGEUR'" />
      <p class="pf-note cf-under">Ni rang, ni date d'arrivée en guilde, ni enrôleur : seuls les membres sont dans le registre.</p>
    </aside>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import SegmentedChoice from '@/components/profil/SegmentedChoice.vue';
import ClassPicker from '@/components/registre/ClassPicker.vue';
import CharacterPreview from './CharacterPreview.vue';
import { parseLevel } from '@/utils/helpVocabulary';
import { SERVERS } from '@/utils/memberStatus';

// Créer le personnage d'un voyageur ou d'un ami (V1, écran 2). `draft` appartient au parcours : la
// saisie reste là quand on revient changer un pseudo déjà pris.
const props = defineProps({
  friend: { type: Boolean, default: false },
  // Depuis « Mon profil » : le même formulaire, pour changer son personnage.
  editing: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  failure: { type: String, default: '' },
});
const draft = defineModel('draft', { type: Object, required: true });
const emit = defineEmits(['submit', 'back']);

const SEX_OPTIONS = [{ code: 'f', label: 'Femme' }, { code: 'm', label: 'Homme' }];
const SEX_CODES = { 0: 'm', 1: 'f' };
const error = ref('');
const level = computed(() => parseLevel(draft.value.level));
const levelInvalid = computed(() => String(draft.value.level).trim() !== '' && level.value === null);
const seeks = computed(() => draft.value.server === 'TYLEZIA' && draft.value.seeksGuild);

// Un second clic sur le serveur choisi ne le retire pas : il en faut un.
function setServer(code) {
  if (code) draft.value.server = code;
}
function submit() {
  if (props.busy) return;
  const d = draft.value;
  error.value = !d.pseudo.trim() ? 'Écris ton pseudo en jeu.'
    : !d.class ? 'Choisis ta classe.'
      : levelInvalid.value ? 'Le niveau va de 1 à 200.'
        : seeks.value && !d.ankamaPseudo.trim() ? 'Écris ton pseudo Ankama : les enrôleurs en ont besoin.'
          : '';
  if (error.value) return;
  emit('submit', {
    pseudo: d.pseudo.trim(), server: d.server, class: d.class, sex: d.sex, level: level.value,
    seeksGuild: seeks.value, ankamaPseudo: seeks.value ? d.ankamaPseudo.trim() : null,
  });
}
</script>

<style scoped>
.cf { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 400px); gap: 22px 24px; align-items: start; width: 100%; max-width: 1240px; margin: 0 auto; }
.cf-head { grid-column: 1 / -1; display: flex; flex-direction: column; gap: 6px; }
.cf-panel { padding: 24px; }
@media (min-width: 961px) { .cf-side { position: sticky; top: 90px; } }
.cf-row { display: flex; flex-wrap: wrap; gap: 18px 24px; }
.cf-grow { flex: 1 1 240px; }
.cf-row :deep(.pf-seg button) { min-height: 44px; }
.cf-guild { display: flex; flex-direction: column; gap: 10px; padding-top: 16px; border-top: 1px solid var(--er-line); }
.cf-check { display: flex; align-items: center; gap: 10px; min-height: 40px; font-size: 17px; color: var(--er-text); cursor: pointer; }
.cf-check input { width: 20px; height: 20px; accent-color: var(--er-gold); }
.cf-check input:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.cf-under { margin-top: 8px; }
@media (max-width: 960px) { .cf { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 640px) { .cf-panel { padding: 20px 14px; } }
</style>
