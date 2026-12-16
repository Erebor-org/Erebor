<template>
  <FramePanel as="section" variant="pierre" still class="evp" :class="{ 'evp--closed': folded }" :aria-labelledby="id">
    <div class="evp-head">
      <h2 :id="id" class="evp-title">
        <button v-if="foldable" type="button" class="evp-toggle" :aria-expanded="String(!folded)" :aria-controls="`${id}-body`" @click="open = !open">
          {{ title }}<span class="evp-chevron" aria-hidden="true">{{ folded ? '▸' : '▾' }}</span>
        </button>
        <template v-else>{{ title }}</template>
      </h2>
      <span v-if="badge" class="evp-badge">{{ badge }}</span>
      <slot name="head" />
    </div>
    <div v-show="!folded" :id="`${id}-body`" class="evp-body">
      <slot />
    </div>
  </FramePanel>
</template>

<script setup>
// Un panneau de la page d'un événement : une dalle de pierre, son titre et une étiquette.
// `collapsible` : sur mobile (640 px et moins), le panneau se replie en volet, fermé d'abord
// (spec 12, § 9.8) ; sur grand écran, il reste ouvert.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';

const props = defineProps({
  id: { type: String, required: true },
  title: { type: String, required: true },
  badge: { type: String, default: '' },
  collapsible: { type: Boolean, default: false },
});

const narrow = ref(false);
const open = ref(false);
const foldable = computed(() => props.collapsible && narrow.value);
const folded = computed(() => foldable.value && !open.value);

let media = null;
const sync = () => { narrow.value = Boolean(media?.matches); };
onMounted(() => {
  if (!props.collapsible || typeof window.matchMedia !== 'function') return;
  media = window.matchMedia('(max-width: 640px)');
  sync();
  media.addEventListener?.('change', sync);
});
onBeforeUnmount(() => media?.removeEventListener?.('change', sync));
</script>

<style scoped>
.evp { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.evp-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 12px; }
.evp-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-gold-pale); }
.evp-badge { padding: 2px 8px; border: 1px solid var(--er-line); font-size: 12px; color: var(--er-gold-light); font-variant-numeric: tabular-nums; }
.evp-body { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.evp-toggle { display: inline-flex; align-items: center; gap: 10px; min-height: 44px; padding: 0; border: 0; background: none; color: inherit; font: inherit; cursor: pointer; }
.evp-toggle:focus-visible { outline: 2px solid var(--er-gold); outline-offset: 2px; }
.evp-chevron { font-size: 16px; color: var(--er-gold); }
.evp--closed { gap: 0; }
@media (max-width: 640px) {
  .evp-title { font-size: 21px; }
}
</style>
