<template>
  <article class="cjr" :class="{ 'cjr--open': open }">
    <div class="cjr-head">
      <span class="pf-portrait"><img :src="classIcon(character.class, character)" alt="" /></span>
      <div class="cjr-name">
        <strong>{{ character.pseudo }}</strong>
        <span>{{ classLabel(character.class) }} · {{ character.type === 'character' ? 'principal' : 'mule' }}</span>
      </div>
      <PlayedFields :character="character" :saver="saver" hide-elements hide-dofusbook hide-sex inline class="cjr-level" />
      <ElementDots :model-value="character.elements" class="cjr-dots" />
      <button type="button" class="pf-btn pf-btn--sm cjr-toggle" :aria-expanded="open ? 'true' : 'false'" :aria-controls="panelId" @click="$emit('toggle')">
        {{ open ? 'Terminer' : 'Modifier' }}<span class="pf-sr-only"> {{ character.pseudo }}</span>
      </button>
    </div>

    <template v-if="!open">
      <ul v-if="character.jobs.length" class="cjr-jobs" :aria-label="`Métiers de ${character.pseudo}`">
        <li v-for="j in character.jobs" :key="j.jobId" class="cjr-job">
          <img :src="j.icon" alt="" width="26" height="26" loading="lazy" />
          <span>{{ j.name }}</span>
          <strong>{{ j.level }}</strong>
        </li>
      </ul>
      <p v-else class="pf-note cjr-none">Aucun métier.</p>
    </template>

    <div v-else :id="panelId" class="cjr-edit">
      <PlayedFields :character="character" :saver="saver" hide-level hide-dofusbook />
      <div class="cjr-joblist">
        <JobList
          :model-value="list"
          :jobs="jobs"
          :label="`Métiers de ${character.pseudo}`"
          @update:model-value="(v) => $emit('update-jobs', v)"
        />
        <ErSelect
          :id="`${panelId}-add`"
          class="cjr-add"
          :model-value="null"
          placeholder="+ Ajouter un métier…"
          :aria-label="`Ajouter un métier à ${character.pseudo}`"
          :options="free.map((j) => ({ value: j.id, label: j.name }))"
          @update:model-value="add"
        />
      </div>
      <div v-if="character.type === 'mule' && manage" class="cjr-mule">
        <button type="button" class="pf-btn pf-btn--sm" @click="$emit('rename')">Renommer</button>
        <button type="button" class="pf-btn pf-btn--sm" @click="$emit('change-class')">Changer de classe</button>
      </div>
    </div>
  </article>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed } from 'vue';
import PlayedFields from './PlayedFields.vue';
import ElementDots from './ElementDots.vue';
import JobList from './JobList.vue';
import { classIcon, classLabel } from '@/utils/classes';

// Une ligne de « Mes personnages et leurs métiers » (Mon profil, maquette L2) : niveau modifiable
// sur place, éléments et métiers en lecture ; « Modifier » ouvre les éléments, le portrait, les
// niveaux des métiers (les stuffs ont leur section depuis le lot 08.1) et, pour une mule, le renommage et le changement de classe.
const props = defineProps({
  character: { type: Object, required: true },
  list: { type: Array, required: true },
  jobs: { type: Array, default: () => [] },
  saver: { type: Object, required: true },
  open: { type: Boolean, default: false },
  // Renommer et changer de classe : pas quand la table ronde modifie le profil d'un autre.
  manage: { type: Boolean, default: true },
});
const emit = defineEmits(['toggle', 'update-jobs', 'rename', 'change-class']);

const panelId = computed(() => `cjr-${props.character.type}-${props.character.id}`);
const free = computed(() => props.jobs.filter((j) => !props.list.some((r) => r.jobId === j.id)));

function add(value) {
  const id = Number(value);
  if (id) emit('update-jobs', [...props.list, { jobId: id, level: null }]);
}
</script>

<style scoped>
.cjr { padding: 14px 16px; background: color-mix(in srgb, var(--er-bg) 62%, transparent); border: 1px solid var(--er-line-soft); }
.cjr--open { border-color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
.cjr-head { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
.cjr-name { display: flex; flex-direction: column; min-width: 0; margin-right: auto; }
.cjr-name strong { font-size: 18px; color: var(--er-text); }
.cjr-name span { font-size: 14px; color: var(--er-text-soft); }
.cjr-level { display: inline-flex; }
.cjr-jobs { display: flex; flex-wrap: wrap; gap: 6px; margin: 12px 0 0; padding: 0; list-style: none; }
.cjr-job {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 38px;
  padding: 4px 10px 4px 4px;
  font-size: 15px;
  color: var(--er-text);
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
}
.cjr-job strong { font-family: var(--er-font-display); color: var(--er-gold-light); }
.cjr-none { margin: 10px 0 0; }
.cjr-edit { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 16px 22px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--er-line-soft); }
.cjr-joblist { display: flex; flex-direction: column; gap: 10px; }
.cjr-add { max-width: 280px; }
.cjr-mule { grid-column: 1 / -1; display: flex; flex-wrap: wrap; gap: 8px; }
@media (max-width: 900px) {
  .cjr-edit { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 640px) {
  .cjr { padding: 12px; }
  .cjr-dots { order: 5; }
  .cjr-toggle { margin-left: auto; }
  .cjr-add { max-width: none; }
}
</style>
