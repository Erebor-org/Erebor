<template>
  <div class="jt">
    <section v-for="cat in groups" :key="cat.code" class="jt-cat">
      <h4 class="pf-label">{{ cat.label }}</h4>
      <div class="jt-grid">
        <button
          v-for="job in cat.jobs"
          :key="job.id"
          type="button"
          class="jt-tile"
          :aria-pressed="selected.includes(job.id)"
          @click="$emit('toggle', job)"
        >
          <img :src="job.icon" alt="" width="40" height="40" loading="lazy" />
          <span>{{ job.name }}</span>
        </button>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import { JOB_CATEGORIES } from '@/utils/helpVocabulary';

// Les métiers en tuiles, par catégorie (récolte, artisanat, forgemagie, élevage).
const props = defineProps({
  jobs: { type: Array, default: () => [] },
  selected: { type: Array, default: () => [] },
});
defineEmits(['toggle']);

const groups = computed(() =>
  JOB_CATEGORIES.map((c) => ({
    ...c,
    jobs: props.jobs.filter((j) => j.category === c.code).sort((a, b) => (a.position ?? 0) - (b.position ?? 0) || a.name.localeCompare(b.name)),
  })).filter((c) => c.jobs.length),
);
</script>

<style scoped>
.jt { display: flex; flex-direction: column; gap: 18px; }
.jt-cat .pf-label { margin-bottom: 8px; }
.jt-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(84px, 1fr)); gap: 6px; }
.jt-tile {
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  gap: 4px;
  min-height: 78px;
  padding: 8px 4px 6px;
  font: inherit;
  font-size: 13px;
  line-height: 1.15;
  color: var(--er-text-soft);
  text-align: center;
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  border: 1px solid var(--er-line-soft);
  border-radius: 0;
  cursor: pointer;
}
.jt-tile img { width: 40px; height: 40px; object-fit: contain; }
.jt-tile:hover { border-color: var(--er-gold); color: var(--er-text); }
.jt-tile:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.jt-tile[aria-pressed='true'] {
  color: var(--er-gold-pale);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent);
  border-color: var(--er-gold);
  box-shadow: inset 0 0 0 1px var(--er-gold);
}
@media (max-width: 560px) {
  .jt-grid { grid-template-columns: repeat(4, 1fr); }
  .jt-tile { min-height: 70px; font-size: 12px; }
  .jt-tile img { width: 34px; height: 34px; }
}
</style>
