<template>
  <span class="mc" :class="{ 'mc--muted': muted }">
    <img v-if="cls" :src="getClassIcon(cls, who)" alt="" class="mc-portrait" width="36" height="36" loading="lazy" />
    <span v-else class="mc-portrait mc-portrait--unknown" aria-hidden="true">?</span>
    <span class="mc-text">
      <strong class="mc-name">{{ pseudo }}</strong>
      <span v-if="rank || $slots.default" class="mc-sub">
        <img v-if="rankImg" :src="rankImg" alt="" width="20" height="20" class="mc-rank" />
        <span v-if="rank">{{ rank.name }}</span>
        <slot />
      </span>
    </span>
  </span>
</template>

<script setup>
import { computed } from 'vue';
import { getClassIcon } from '@/config/classIcons';
import { getRankVisual } from '@/utils/rankTiers';

// Un membre cité dans un outil : portrait de classe, pseudo, logo et nom du rang (via
// rankTiers.js, CLAUDE.md). Le slot ajoute une précision (« mule de X », ancienneté…).
const props = defineProps({
  pseudo: { type: String, required: true },
  cls: { type: String, default: '' },
  // Personnage ou mule affiché ({ id, sex }) : portrait homme ou femme.
  who: { type: Object, default: null },
  rank: { type: Object, default: null },
  muted: { type: Boolean, default: false },
});
const rankImg = computed(() => (props.rank ? getRankVisual(props.rank).img : null));
</script>

<style scoped>
.mc { display: inline-flex; align-items: center; gap: 10px; min-width: 0; }
.mc-portrait {
  flex: none;
  width: 36px;
  height: 36px;
  border-radius: 50%;
  border: 1px solid var(--er-gold);
  object-fit: cover;
  background: var(--er-panel-2);
}
.mc-portrait--unknown { display: grid; place-items: center; color: var(--er-faint); font-weight: 700; }
.mc--muted .mc-portrait { filter: grayscale(1); opacity: .7; }
.mc-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.mc-name { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.mc-sub { display: inline-flex; align-items: center; gap: 6px; flex-wrap: wrap; font-size: 13px; color: var(--er-muted); }
.mc-rank { flex: none; }
</style>
