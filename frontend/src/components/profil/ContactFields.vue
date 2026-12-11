<template>
  <div class="cf" :class="{ 'cf--stack': stack }">
    <div class="cf-left">
      <slot name="before" />
      <div>
        <span class="pf-label">Vocal sur Discord</span>
        <SegmentedChoice :model-value="profile.voice" :options="VOICE" label="Vocal sur Discord" @update:model-value="setVoice" />
      </div>
      <div>
        <span class="pf-label">Langues parlées</span>
        <TagPicker :model-value="profile.tags.LANGUAGE" :options="TAGS.LANGUAGE" label="Langues parlées" show-code @update:model-value="setLanguages" />
      </div>
    </div>
    <div class="cf-right" :class="{ 'pf-well': well }">
      <div class="cf-grid-head">
        <span class="pf-label">Quand joues-tu ?</span>
        <span class="pf-note">{{ profile.availability.length }} créneau{{ profile.availability.length > 1 ? 'x' : '' }} coché{{ profile.availability.length > 1 ? 's' : '' }}</span>
      </div>
      <AvailabilityGrid :model-value="profile.availability" :presets="presets" @update:model-value="setAvailability" />
    </div>
  </div>
</template>

<script setup>
import SegmentedChoice from './SegmentedChoice.vue';
import TagPicker from './TagPicker.vue';
import AvailabilityGrid from './AvailabilityGrid.vue';
import { me } from '@/services/profileApi';
import { useProfileEditor } from '@/composables/useProfileEditor';
import { TAGS, VOICE } from '@/utils/helpVocabulary';

// Contact et disponibilités : vocal, langues, grille de la semaine. Enregistré à la modification.
const props = defineProps({
  // Par défaut, l'enregistreur de la page ; Mon profil en donne un par section.
  saver: { type: Object, default: null },
  presets: { type: Boolean, default: true },
  stack: { type: Boolean, default: false },
  well: { type: Boolean, default: true },
});

const editor = useProfileEditor();
const profile = editor.profile;
const saver = props.saver ?? editor.saver;

function save() {
  const p = profile.value;
  saver.queue('contact', () => me.update({ voice: p.voice, availability: p.availability, tags: { LANGUAGE: p.tags.LANGUAGE } }), 300);
}
function setVoice(v) { profile.value.voice = v; save(); }
function setLanguages(list) { profile.value.tags.LANGUAGE = list; save(); }
function setAvailability(list) { profile.value.availability = list; save(); }
</script>

<style scoped>
.cf { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.05fr); gap: 20px; align-items: start; }
/* stack : tout l'un sous l'autre (colonne étroite de Mon profil), vocal et langues côte à côte. */
.cf--stack { grid-template-columns: minmax(0, 1fr); }
.cf-left { display: flex; flex-direction: column; gap: 18px; }
.cf--stack .cf-left { flex-direction: row; flex-wrap: wrap; gap: 16px 28px; }
.cf-grid-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
@media (max-width: 900px) { .cf { grid-template-columns: minmax(0, 1fr); } }
</style>
