<template>
  <div class="pfd" :class="{ 'pfd--inline': inline }">
    <label v-if="!hideLevel" class="pfd-level">
      <span class="pfd-level-label">Niveau</span>
      <input
        class="pf-input pf-level"
        type="text"
        inputmode="numeric"
        maxlength="3"
        :value="levelDraft"
        :aria-invalid="levelInvalid"
        :aria-label="`Niveau de ${character.pseudo}, de 1 à 200`"
        @input="onLevel($event.target.value)"
      />
    </label>
    <div v-if="!hideSex" class="pfd-sex">
      <span class="pfd-book-label">Portrait</span>
      <SegmentedChoice :model-value="sexCode" :options="SEX_OPTIONS" :label="`Portrait de ${character.pseudo}`" @update:model-value="onSex" />
      <span v-if="sexCode === null" class="pf-muted pfd-sex-hint">non choisi : le site en a tiré un au hasard</span>
    </div>
    <ElementPicker v-if="!hideElements" :model-value="character.elements" :label="`Éléments de ${character.pseudo}`" @update:model-value="onElements" />
    <label v-if="!hideDofusbook" class="pfd-book">
      <span class="pfd-book-label">Lien Dofusbook de ce personnage <span class="pf-muted">(facultatif)</span></span>
      <input
        class="pf-input"
        type="url"
        :value="bookDraft"
        :aria-invalid="bookInvalid"
        :aria-describedby="bookSeenId"
        placeholder="https://d-bk.net/fr/d/…"
        @input="onBook($event.target.value)"
      />
    </label>
    <!-- Lot 08.1 : la reconnaissance en direct ; ce lien devient le stuff mis en avant -->
    <p v-if="!hideDofusbook" :id="bookSeenId" class="pf-note pfd-seen" :class="{ 'pfd-error': bookInvalid, 'is-ok': bookSeen.ok }" aria-live="polite">
      <template v-if="bookDraft.trim()">
        <SiteMark v-if="bookSeen.ok" site="DOFUSBOOK" small />
        {{ recognitionText(bookSeen) }}
      </template>
    </p>
    <p v-if="levelInvalid && !hideLevel" class="pf-note pfd-error">Le niveau va de 1 à 200.</p>
  </div>
</template>

<script setup>
import { computed, ref, useId } from 'vue';
import ElementPicker from './ElementPicker.vue';
import SegmentedChoice from './SegmentedChoice.vue';
import SiteMark from './SiteMark.vue';
import { me } from '@/services/profileApi';
import { isDofusbookUrl, parseLevel } from '@/utils/helpVocabulary';
import { recognitionText, recognizeStuff } from '@/utils/linkSites';
import { useProfileEditor } from '@/composables/useProfileEditor';
import { useAuthStore } from '@/stores/authStore';

// Niveau, éléments, lien Dofusbook et portrait (homme ou femme) d'un personnage joué (principal ou mule).
// Le lien Dofusbook (parcours seulement) est le stuff mis en avant (lot 08.1), reconnu en direct.
// Enregistré à la modification ; une saisie invalide reste affichée et ne part pas.
const props = defineProps({
  // Un personnage de profile.characters : on le retrouve dans le profil partagé pour le modifier.
  character: { type: Object, required: true },
  saver: { type: Object, default: null },
  hideLevel: { type: Boolean, default: false },
  hideElements: { type: Boolean, default: false },
  hideDofusbook: { type: Boolean, default: false },
  hideSex: { type: Boolean, default: false },
  inline: { type: Boolean, default: false },
});

const editor = useProfileEditor();
const auth = useAuthStore();
const saver = props.saver ?? editor.saver;
const target = () => editor.profile.value.characters.find((c) => c.type === props.character.type && c.id === props.character.id);

const levelDraft = ref(props.character.level ?? '');
const bookDraft = ref(props.character.dofusbookUrl ?? '');
const levelInvalid = computed(() => String(levelDraft.value).trim() !== '' && parseLevel(levelDraft.value) === null);
const bookInvalid = computed(() => !isDofusbookUrl(bookDraft.value));
const bookSeen = computed(() => recognizeStuff(bookDraft.value));
const bookSeenId = `pfd-seen-${useId()}`;

// Portrait du jeu : 0 homme, 1 femme ; null tant que le membre n'a pas choisi (un second clic retire le choix).
const SEX_OPTIONS = [{ code: 'm', label: 'Homme' }, { code: 'f', label: 'Femme' }];
const sexCode = computed(() => ({ 0: 'm', 1: 'f' })[props.character.sex] ?? null);

// Les valeurs valides vont aussitôt dans le profil partagé : deux champs du même personnage
// (le niveau dans la ligne, les éléments dans le panneau « Modifier ») envoient le même état.
function save(delay) {
  const c = target();
  saver.queue(`played:${c.type}:${c.id}`, async () => {
    const result = await me.updatePlayed(c.type, c.id, { level: c.level, elements: c.elements, dofusbookUrl: c.dofusbookUrl, sex: c.sex ?? null });
    c.level = result.level;
    if ('sex' in result) c.sex = result.sex;
    if ('displaySex' in result) c.displaySex = result.displaySex;
    // Son propre personnage principal : le menu et « Mon personnage » suivent aussitôt.
    const own = auth.user?.character;
    if (c.type === 'character' && own && own.id === c.id && 'displaySex' in result) own.sex = result.displaySex;
    c.elements = result.elements ?? c.elements;
    c.dofusbookUrl = result.dofusbookUrl;
  }, delay);
}

function onLevel(value) {
  levelDraft.value = value;
  if (levelInvalid.value) return;
  target().level = parseLevel(value);
  save(600);
}
function onElements(elements) {
  target().elements = elements;
  save(300);
}
function onSex(code) {
  target().sex = code === 'f' ? 1 : code === 'm' ? 0 : null;
  save(0);
}
function onBook(value) {
  bookDraft.value = value;
  if (bookInvalid.value) return;
  target().dofusbookUrl = value.trim() || null;
  save(600);
}
</script>

<style scoped>
.pfd { display: grid; grid-template-columns: auto 1fr; align-items: center; gap: 12px 16px; }
.pfd-level { display: inline-flex; align-items: center; gap: 10px; }
.pfd-level-label { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.pfd-book { grid-column: 1 / -1; display: grid; grid-template-columns: auto 1fr; align-items: center; gap: 12px; }
.pfd-book-label { font-size: 14px; color: var(--er-text-soft); white-space: nowrap; }
.pfd-seen { grid-column: 1 / -1; display: flex; align-items: center; gap: 8px; min-height: 1.4em; margin: 0; }
.pfd-seen.is-ok { color: var(--er-el-air); }
.pfd-sex { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.pfd-sex-hint { font-size: 13px; }
.pfd-error { grid-column: 1 / -1; color: var(--er-gold-pale); }
@media (max-width: 640px) {
  .pfd { grid-template-columns: 1fr; }
  .pfd-book { grid-template-columns: 1fr; gap: 6px; }
}
</style>
