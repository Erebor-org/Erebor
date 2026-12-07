<template>
  <div class="avatar-stack-royal" :aria-label="ariaLabel" role="img">
    <span v-for="(person, i) in shown" :key="person.id ?? `${person.name}-${i}`" class="avatar-royal" :title="person.name">
      <img v-if="person.image" :src="person.image" alt="" />
      <template v-else>{{ initial(person.name) }}</template>
    </span>
    <span v-if="rest > 0" class="avatar-royal avatar-royal--more">+{{ rest }}</span>
  </div>
</template>

<script setup>
import { computed } from 'vue';

// Avatars ronds qui se chevauchent (-8 px), avec « +N » au-delà de `max`.
// people : [{ name, image? }] ; total : nombre réel si la liste est tronquée côté serveur.
const props = defineProps({
  people: { type: Array, default: () => [] },
  max: { type: Number, default: 4 },
  total: { type: Number, default: null },
});

const shown = computed(() => props.people.slice(0, props.max));
const rest = computed(() => (props.total ?? props.people.length) - shown.value.length);
const ariaLabel = computed(() => {
  const names = shown.value.map(p => p.name).join(', ');
  return rest.value > 0 ? `${names} et ${rest.value} autres` : names;
});
const initial = (name) => (name || '?').trim().charAt(0).toUpperCase();
</script>

<style scoped>
.avatar-stack-royal {
  display: inline-flex;
  align-items: center;
  padding-right: 8px;
}
.avatar-royal {
  width: 32px;
  height: 32px;
  margin-right: -8px;
  flex: none;
  display: grid;
  place-items: center;
  overflow: hidden;
  border-radius: 9999px;
  border: 2px solid var(--er-panel);
  background-color: var(--er-red);
  color: var(--er-on-red);
  font-family: var(--er-font-body);
  font-size: 13px;
  font-weight: 700;
}
.avatar-royal img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.avatar-royal--more {
  background-color: var(--er-panel-2);
  color: var(--er-text-soft);
  font-size: 12px;
}
</style>
