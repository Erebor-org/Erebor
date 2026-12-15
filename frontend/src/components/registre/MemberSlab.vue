<template>
  <FramePanel as="button" type="button" variant="pierre" lift class="ms" :class="{ 'ms--archived': member.isArchived }" @click="$emit('open', member)">
    <span class="ms-head">
      <span class="ms-socket"><img :src="member.icon" alt="" width="54" height="54" class="ms-portrait" loading="lazy" /></span>
      <span class="ms-names">
        <strong class="ms-pseudo">{{ member.pseudo }}<ChampionCrown v-if="member.crown" :rank="member.crown.rank" :season="member.crown.season" /></strong>
        <span class="ms-class">{{ member.classLabel }}</span>
      </span>
    </span>
    <span v-if="member.tierName" class="ms-tier">
      <img :src="tierLogo" alt="" width="20" height="20" />
      <span class="ms-tier-name">{{ member.tierName }}</span>
      <span v-if="!member.isArchived" class="ms-dur">· {{ duration }}</span>
    </span>
    <span v-if="member.title" class="ms-title">
      <RankBadge :rank="member.rank" size="sm" :show-label="false" />{{ member.title }}
    </span>
    <span class="ms-foot">
      <span v-if="member.isArchived" class="ms-archived">Archivé</span>
      <span>{{ mulesText }}</span>
      <span>{{ member.recruiter ? `Recruté par ${member.recruiter.pseudo}` : 'Recruteur inconnu' }}</span>
      <span v-if="member.warnings" class="ms-warn">{{ member.warnings }} avertissement{{ member.warnings > 1 ? 's' : '' }}</span>
      <span v-if="member.ghosts" class="ms-ghost">Veille · {{ member.ghosts }} signalement{{ member.ghosts > 1 ? 's' : '' }}</span>
    </span>
  </FramePanel>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import { computed } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import RankBadge from '@/components/RankBadge.vue';
import { rankLogo } from '@/utils/rankTiers';
import { formatDuration } from '@/utils/seniority';

// Carte en dalle d'un membre : portrait, pseudo, classe, palier et ancienneté, titre de
// fonction, mules, recruteur, et pour qui a le droit les avertissements et signalements.
const props = defineProps({ member: { type: Object, required: true } });
defineEmits(['open']);

const tierLogo = computed(() => rankLogo({ name: props.member.tierName }, props.member.tierIndex));
const duration = computed(() => formatDuration(props.member.days));
const mulesText = computed(() => {
  const n = props.member.activeMules.length;
  return n ? `${n} mule${n > 1 ? 's' : ''}` : 'Aucune mule';
});
</script>

<style scoped>
.ms {
  display: flex;
  flex-direction: column;
  gap: 10px;
  width: 100%;
  padding: 18px;
  color: var(--er-text);
  font: inherit;
  text-align: left;
  cursor: pointer;
}
.ms:focus-visible { outline: 2px solid var(--ring); outline-offset: 3px; }
.ms-head { display: flex; align-items: center; gap: 12px; min-width: 0; }
.ms-socket {
  flex: none;
  display: grid;
  place-items: center;
  padding: 4px;
  border-radius: 50%;
  background: var(--er-panel-2);
  box-shadow: inset 0 2px 2px rgba(255, 214, 150, .22), inset 0 -3px 5px rgba(0, 0, 0, .75), 0 8px 16px rgba(0, 0, 0, .45);
}
.ms-portrait { width: 54px; height: 54px; border-radius: 50%; border: 2px solid var(--er-gold); object-fit: cover; }
.ms-names { display: flex; flex-direction: column; min-width: 0; line-height: 1.25; }
.ms-pseudo {
  font-family: var(--er-font-display);
  font-size: 18px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.ms-class { font-size: 14px; color: var(--er-muted); }
.ms-tier { display: flex; align-items: center; gap: 8px; font-size: 14px; }
.ms-tier img { width: 20px; height: 20px; }
.ms-tier-name { color: var(--er-gold-light); }
.ms-dur { color: var(--er-faint); }
.ms-title {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 1px 8px 1px 4px;
  border: 1px solid var(--er-gold);
  font-size: 13px;
  color: var(--er-gold-pale);
}
.ms-foot {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 12px;
  margin-top: auto;
  padding-top: 8px;
  border-top: 1px solid var(--er-line-soft);
  font-size: 13px;
  color: var(--er-muted);
}
.ms-archived { color: var(--er-text-soft); font-weight: 700; }
.ms-warn { color: var(--er-red-bright); font-weight: 700; }
.ms-ghost { color: var(--er-gold-pale); }
[data-theme='royaume'] .ms-pseudo { text-shadow: 0 2px 0 rgba(0, 0, 0, .8); }
.ms--archived .ms-portrait { filter: grayscale(.8); opacity: .8; }
.ms--archived { filter: saturate(.6); }
</style>
