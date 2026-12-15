<template>
  <div class="wc er-stone-in">
    <Kicker size="sm">{{ kind === 'last' ? 'Le gagnant' : 'Le dernier tiré' }}</Kicker>
    <StandingFigure
      :pseudo="member.pseudo"
      :title="look.title || ''"
      :ornament="look.ornament"
      :skin="look.skin"
      :breed-id="member.breedId"
      :sex="member.sex"
      :width="220"
      :figure-height="120"
      :ornament-width="210"
      compact
    />
    <strong class="wc-name">
      {{ member.pseudo }}
      <ChampionCrown v-if="member.crown" :rank="member.crown.rank" :season="member.crown.season" :size="16" />
    </strong>
    <span v-if="look.title" class="wc-title">« {{ look.title }} »</span>
    <ButtonRoyal variant="secondary" size="sm" @click="$emit('replay')">Revoir la révélation</ButtonRoyal>
  </div>
</template>

<script setup>
// Le gagnant rappelé dans la colonne « Le tirage » après la révélation (spec 11, § 4.5) :
// la petite figure sur son socle, l'ornement avec le titre au-dessus, le pseudo et le titre.
import { computed } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import StandingFigure from '@/components/taverne/StandingFigure.vue';
import { memberLook } from '@/utils/wheelMembers';

const props = defineProps({
  member: { type: Object, required: true },
  kind: { type: String, default: 'direct' },
});
defineEmits(['replay']);

const look = computed(() => memberLook(props.member));
</script>

<style scoped>
.wc { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 14px 12px; text-align: center; animation: wc-fade .25s ease-out both; }
.wc-name { display: inline-flex; align-items: center; gap: 6px; font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-pale); }
.wc-title { color: var(--er-text-soft); font-size: 14px; margin-bottom: 4px; }
@keyframes wc-fade { from { opacity: 0; } to { opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .wc { animation: none; } }
</style>
