<template>
  <!-- Le bandeau « Sous le pointeur » (spec 11, § 3.3) : il rend toutes les tailles de roue
       lisibles. aria-live="off" : c'est la ligne d'état de la page qui annonce le résultat. -->
  <div class="wt" :class="{ 'wt--spinning': spinning }" aria-live="off">
    <span class="wt-kicker">Sous le pointeur</span>
    <span class="wt-body">
      <span v-if="segment && segment.image" class="wt-portrait">
        <img v-if="!broken[segment.image]" :src="segment.image" alt="" @error="broken[segment.image] = true" />
        <span v-else class="wt-initial" aria-hidden="true">{{ initial }}</span>
      </span>
      <span class="wt-label">{{ segment ? segment.label : '…' }}</span>
    </span>
  </div>
</template>

<script setup>
import { computed, reactive } from 'vue';

const props = defineProps({
  /** La part sous le pointeur : { label, image? }, ou null. */
  segment: { type: Object, default: null },
  spinning: { type: Boolean, default: false },
});

const broken = reactive({});
const initial = computed(() => (props.segment?.label || '?').charAt(0).toUpperCase());
</script>

<style scoped>
.wt {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  width: 100%;
  max-width: 460px;
  min-height: 52px;
  margin: 0 auto;
  padding: 6px 14px;
  border: 1px solid var(--er-line);
  background: linear-gradient(180deg, var(--er-panel-2), var(--er-panel));
}
.wt-kicker {
  flex: none;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: .2em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.wt-body { display: flex; align-items: center; gap: 10px; min-width: 0; }
.wt-portrait {
  flex: none;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  overflow: hidden;
  border: 2px solid var(--er-gold);
  background: var(--er-parchment);
}
.wt-portrait img { width: 100%; height: 100%; object-fit: cover; }
.wt-initial { font-family: var(--er-font-display); font-weight: 700; color: var(--er-ink); }
.wt-label {
  overflow: hidden;
  white-space: nowrap;
  text-overflow: ellipsis;
  font-family: var(--er-font-display);
  font-size: 18px;
  font-weight: 600;
  color: var(--er-text);
}
@media (max-width: 480px) {
  .wt-kicker { display: none; }
}
</style>
