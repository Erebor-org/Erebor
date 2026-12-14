<template>
  <div class="sj">
    <div class="sj-tabs" role="tablist" aria-label="Personnages">
      <button
        v-for="c in profile.characters"
        :key="keyOf(c)"
        type="button"
        role="tab"
        class="sj-tab"
        :aria-selected="active === keyOf(c)"
        @click="active = keyOf(c)"
      >
        <span class="pf-portrait pf-portrait--sm"><img :src="classIcon(c.class, c)" alt="" /></span>
        {{ c.pseudo }}
        <span class="sj-count" :aria-label="`${savedCount(c)} métier(s)`">{{ savedCount(c) }}</span>
      </button>
    </div>

    <div v-if="current" class="sj-body" role="tabpanel">
      <JobTiles :jobs="jobs" :selected="lists[keyOf(current)].map((r) => r.jobId)" @toggle="toggle" />
      <aside class="sj-side pf-well">
        <span class="pf-label">Métiers de {{ current.pseudo }}</span>
        <p v-if="!lists[keyOf(current)].length" class="pf-note">Choisis ses métiers dans les tuiles.</p>
        <JobList
          :model-value="lists[keyOf(current)]"
          :jobs="jobs"
          :label="`Métiers de ${current.pseudo}`"
          @update:model-value="(v) => update(current, v)"
        />
        <label class="sj-none">
          <input type="checkbox" :checked="noJobs" :disabled="anyJob" @change="$emit('update:noJobs', $event.target.checked)" />
          Je n'ai aucun métier pour l'instant
        </label>
      </aside>
    </div>
    <p class="pf-note">
      La forgemagie est un métier à part : Forgemage pour les armes, Joaillomage pour les anneaux et amulettes, et ainsi de suite.
    </p>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import JobTiles from '../JobTiles.vue';
import JobList from '../JobList.vue';
import { jobKey, useJobLists } from '@/composables/useJobLists';
import { classIcon } from '@/utils/classes';
import { useProfileEditor } from '@/composables/useProfileEditor';

// Étape « Métiers » : un onglet par personnage, les tuiles des métiers, la liste avec les niveaux.
const props = defineProps({
  jobs: { type: Array, default: () => [] },
  noJobs: { type: Boolean, default: false },
});
const emit = defineEmits(['update:noJobs', 'update:hasJobs']);

const { profile, saver } = useProfileEditor();
const { lists, savedCount, update, toggle: toggleJob } = useJobLists(profile.value.characters, saver);
const keyOf = jobKey;
const active = ref(profile.value.characters[0] ? keyOf(profile.value.characters[0]) : null);
const current = computed(() => profile.value.characters.find((c) => keyOf(c) === active.value));

const anyJob = computed(() => profile.value.characters.some((c) => savedCount(c) > 0));
watch(anyJob, (v) => {
  emit('update:hasJobs', v);
  if (v && props.noJobs) emit('update:noJobs', false);
}, { immediate: true });

const toggle = (job) => toggleJob(current.value, job);
</script>

<style scoped>
.sj { display: flex; flex-direction: column; gap: 18px; }
.sj-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
.sj-tab {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  padding: 4px 10px 4px 4px;
  font: inherit;
  font-size: 16px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.sj-tab:hover { border-color: var(--er-gold); }
.sj-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.sj-tab[aria-selected='true'] { border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); background: color-mix(in srgb, var(--er-gold) 14%, transparent); }
.sj-count { min-width: 22px; padding: 0 5px; font-size: 13px; text-align: center; color: var(--er-gold-pale); border: 1px solid var(--er-line); }
.sj-body { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(280px, 1fr); gap: 20px; align-items: start; }
.sj-side { position: sticky; top: 12px; }
.sj-none { display: flex; align-items: center; gap: 10px; margin-top: 14px; font-size: 15px; color: var(--er-text-soft); cursor: pointer; }
.sj-none input { width: 18px; height: 18px; accent-color: var(--er-gold); }
@media (max-width: 900px) {
  .sj-body { grid-template-columns: 1fr; }
  .sj-side { position: static; }
}
</style>
