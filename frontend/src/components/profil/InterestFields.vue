<template>
  <div class="if">
    <div>
      <span class="pf-label">Ce que j'aime faire</span>
      <TagPicker :model-value="profile.tags.INTEREST" :options="TAGS.INTEREST" label="Ce que j'aime faire" @update:model-value="(v) => set('INTEREST', v)" />
    </div>
    <div>
      <span class="pf-label">Mon rôle en groupe</span>
      <TagPicker :model-value="profile.tags.GROUP_ROLE" :options="TAGS.GROUP_ROLE" label="Mon rôle en groupe" @update:model-value="(v) => set('GROUP_ROLE', v)" />
      <p v-if="hint" class="pf-note if-hint">Plusieurs choix possibles : selon le personnage, tu ne joues pas forcément le même rôle.</p>
    </div>
  </div>
</template>

<script setup>
import TagPicker from './TagPicker.vue';
import { me } from '@/services/profileApi';
import { TAGS } from '@/utils/helpVocabulary';
import { useProfileEditor } from '@/composables/useProfileEditor';

// Envies et rôle en groupe : des puces, enregistrées à la modification.
const props = defineProps({
  saver: { type: Object, default: null },
  hint: { type: Boolean, default: true },
});

const editor = useProfileEditor();
const profile = editor.profile;
const saver = props.saver ?? editor.saver;

function set(kind, list) {
  profile.value.tags[kind] = list;
  const t = profile.value.tags;
  saver.queue('interests', () => me.update({ tags: { INTEREST: t.INTEREST, GROUP_ROLE: t.GROUP_ROLE } }), 300);
}
</script>

<style scoped>
.if { display: flex; flex-direction: column; gap: 20px; }
.if-hint { margin-top: 10px; }
</style>
