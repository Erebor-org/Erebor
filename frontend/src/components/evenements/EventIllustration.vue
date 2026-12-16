<template>
  <div class="eil" :class="{ 'eil--empty': !src }">
    <img v-if="src" :src="src" alt="" :loading="eager ? 'eager' : 'lazy'" decoding="async" @error="failed = true" />
    <EventTypeIcon v-else :type="type" :size="iconSize" />
    <slot />
  </div>
</template>

<script setup>
// L'illustration d'un événement : une image du pack (© Ankama Games) ou une image envoyée
// (servie par /media, réencodée). Sans image, ou si elle ne charge pas, un fond de pierre et le
// pictogramme du type. Décorative : le titre de l'événement est toujours écrit.
import { computed, ref, watch } from 'vue';
import EventTypeIcon from './EventTypeIcon.vue';
import { mediaUrl } from '@/utils/events';

const props = defineProps({
  illustration: { type: Object, default: null },
  type: { type: String, default: 'AUTRE' },
  /** La grande image (bannière, prochain événement) plutôt que la vignette. */
  full: { type: Boolean, default: false },
  eager: { type: Boolean, default: false },
  iconSize: { type: Number, default: 44 },
});

const failed = ref(false);
watch(() => props.illustration, () => { failed.value = false; });
const src = computed(() => {
  if (failed.value || !props.illustration) return null;
  const url = props.full ? props.illustration.url : (props.illustration.thumbUrl || props.illustration.url);
  if (!url) return null;
  // Les images envoyées sont servies par l'API (/media/…), celles du pack par le site (/dofus/…).
  return props.illustration.kind === 'media' ? mediaUrl(url) : url;
});
</script>

<style scoped>
.eil { position: relative; overflow: hidden; background: linear-gradient(160deg, var(--er-panel-2), var(--er-bg)); }
.eil img { display: block; width: 100%; height: 100%; object-fit: cover; }
.eil--empty { display: grid; place-items: center; }
.eil--empty :deep(.eti) { color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
</style>
