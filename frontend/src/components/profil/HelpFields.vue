<template>
  <div class="hf">
    <div v-for="side in SIDES" :key="side.kind" class="hf-col" :class="{ 'pf-well': well }">
      <span class="pf-label">{{ side.title }}</span>
      <TagPicker :model-value="profile.tags[side.kind]" :options="TAGS[side.kind]" :label="side.title" @update:model-value="(v) => setTags(side.kind, v)" />
      <label class="hf-note">
        <span class="pf-label">En deux mots</span>
        <textarea
          class="pf-textarea"
          :maxlength="NOTE_MAX"
          :placeholder="side.placeholder"
          :value="profile[side.note] ?? ''"
          @input="setNote(side.note, $event.target.value)"
        ></textarea>
        <span class="pf-note hf-count">{{ (profile[side.note] ?? '').length }} / {{ NOTE_MAX }}</span>
      </label>
    </div>
  </div>
</template>

<script setup>
import TagPicker from './TagPicker.vue';
import { me } from '@/services/profileApi';
import { NOTE_MAX, TAGS } from '@/utils/helpVocabulary';
import { useProfileEditor } from '@/composables/useProfileEditor';

// L'entraide : ce que je peux apporter, ce que je cherche, et deux notes de 500 caractères.
const props = defineProps({
  saver: { type: Object, default: null },
  well: { type: Boolean, default: true },
});

const SIDES = [
  { kind: 'HELP_OFFER', note: 'canHelpNote', title: 'Je peux aider pour…', placeholder: 'Ex. : je crafte des Dofus pour la guilde, je peux passer Frigost 3 le soir.' },
  { kind: 'HELP_NEED', note: 'needHelpNote', title: 'J\'ai besoin d\'aide pour…', placeholder: 'Ex. : je cherche un groupe pour un donjon, et un forgemage pour ma cape.' },
];

const editor = useProfileEditor();
const profile = editor.profile;
const saver = props.saver ?? editor.saver;

function save(delay) {
  const p = profile.value;
  saver.queue('help', () => me.update({
    tags: { HELP_OFFER: p.tags.HELP_OFFER, HELP_NEED: p.tags.HELP_NEED },
    canHelpNote: p.canHelpNote?.trim() ? p.canHelpNote : null,
    needHelpNote: p.needHelpNote?.trim() ? p.needHelpNote : null,
  }), delay);
}
function setTags(kind, list) { profile.value.tags[kind] = list; save(300); }
function setNote(key, value) { profile.value[key] = value; save(600); }
</script>

<style scoped>
.hf { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
.hf-col { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.hf-note { display: flex; flex-direction: column; }
.hf-count { align-self: flex-end; margin-top: 4px; }
@media (max-width: 900px) { .hf { grid-template-columns: 1fr; } }
</style>
