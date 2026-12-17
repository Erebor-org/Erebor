<template>
  <span class="th" :aria-label="label">
    <MemberPortrait v-for="m in members" :key="m.userId" :character-id="m.characterId" :pseudo="m.pseudo" class="th-one">
      <TaverneHead :breed-id="breedId(m.class)" :sex="m.sex ?? 0" :cls="m.class" :pseudo="m.pseudo" />
    </MemberPortrait>
  </span>
</template>

<script setup>
// Les têtes des membres d'une équipe, qui se chevauchent (AvatarStack du thème). Le nom de chacun
// est dans l'étiquette, pour les lecteurs d'écran.
import { computed } from 'vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import '@/components/taverne/taverne.css';
import { breedId } from '@/utils/classes';

const props = defineProps({ members: { type: Array, required: true } });
const label = computed(() => props.members.map((m) => m.pseudo).join(', '));
</script>

<style scoped>
.th { display: inline-flex; align-items: center; }
.th-one + .th-one { margin-left: -8px; }
</style>
