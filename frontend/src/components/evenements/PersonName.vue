<template>
  <span class="pn">
    <MemberPortrait v-if="head" :character-id="person.characterId" :pseudo="person.pseudo">
      <TaverneHead :breed-id="breed" :sex="person.sex ?? 0" :cls="person.class" :pseudo="person.pseudo" />
    </MemberPortrait>
    <span class="pn-name">{{ person.pseudo }}</span>
    <LaurelMark v-if="laurel" :size="15" />
  </span>
</template>

<script setup>
// Un membre dans les pages Événements : la tête de sa classe (cliquable vers sa fiche), son pseudo
// et, s'il a gagné un événement ce mois-ci, le laurier.
import { computed } from 'vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import LaurelMark from './LaurelMark.vue';
import '@/components/taverne/taverne.css';
import { breedId } from '@/utils/classes';
import { hasLaurel } from '@/utils/events';

const props = defineProps({
  person: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
  head: { type: Boolean, default: true },
});
const breed = computed(() => breedId(props.person.class));
const laurel = computed(() => hasLaurel(props.laurels, props.person.userId));
</script>

<style scoped>
.pn { display: inline-flex; align-items: center; gap: 8px; min-width: 0; }
.pn-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
</style>
