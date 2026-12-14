<template>
  <span class="tv-head" :class="{ 'tv-head--anon': !src }" aria-hidden="true">
    <DofusImage v-if="src" :src="src" :fallback="fallback" alt="" width="36" height="36" />
    <template v-else>{{ initial }}</template>
  </span>
</template>

<script setup>
// Portrait rond d'un membre dans les listes de la Taverne : la tête de sa classe (pack), sinon
// le portrait du dépôt, sinon son initiale. Un membre masqué n'a ni classe ni portrait.
import { computed } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { classHead } from '@/utils/dofusAssets';
import { getClassIcon } from '@/config/classIcons';

const props = defineProps({
  breedId: { type: Number, default: null },
  sex: { type: Number, default: 0 },
  cls: { type: String, default: null },
  pseudo: { type: String, default: '' },
});

const src = computed(() => classHead(props.breedId, props.sex, 'small') || (props.cls ? getClassIcon(props.cls) : null));
const fallback = computed(() => (props.cls ? [getClassIcon(props.cls)] : []));
const initial = computed(() => (props.pseudo || '?').trim().charAt(0).toUpperCase() || '?');
</script>
