<template>
  <li class="mr">
    <MemberPortrait :character-id="member.characterId" :pseudo="member.pseudo"><span class="pf-portrait mr-face"><img :src="classIcon(member.class, member)" alt="" /></span></MemberPortrait>
    <div class="mr-text">
      <p class="mr-name">
        <strong>{{ member.pseudo }}</strong><span class="en-muted"> · {{ classLevel(classLabel(member.class), member.level) }}</span>
      </p>
      <p class="mr-meta">
        <span class="en-avail" :class="{ 'is-on': on }">{{ availability }}</span>
        <slot />
      </p>
    </div>
    <div class="mr-actions"><slot name="actions" /></div>
    <slot name="below" />
  </li>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed } from 'vue';
import { classIcon, classLabel } from '@/utils/classes';
import { classLevel } from '@/utils/entraide';

// Un membre de l'annuaire et de « Je peux aider » : visage de classe, pseudo, classe et niveau,
// et sa disponibilité selon le filtre (Peu importe : le résumé de sa fiche ; Maintenant, Ce soir).
const props = defineProps({
  member: { type: Object, required: true },
  when: { type: String, default: 'ANY' },
});

const availability = computed(() => {
  if (props.when === 'NOW') return props.member.availableNow ? 'Dispo maintenant' : 'Pas dispo maintenant';
  if (props.when === 'TONIGHT') return props.member.availableTonight ? 'Dispo ce soir' : 'Pas dispo ce soir';
  return props.member.availabilitySummary || 'Pas de créneau sur sa fiche';
});
const on = computed(() => {
  if (props.when === 'NOW') return props.member.availableNow;
  if (props.when === 'TONIGHT') return props.member.availableTonight;
  return Boolean(props.member.availabilitySummary);
});
</script>

<style scoped>
.mr {
  display: grid;
  grid-template-columns: 48px minmax(0, 1fr) auto;
  align-items: center;
  gap: 4px 14px;
  padding: 12px 0;
  border-bottom: 1px solid var(--er-line-soft);
}
.mr-face { width: 48px; height: 48px; }
.mr-text { min-width: 0; }
.mr-name { margin: 0; font-size: 16px; overflow-wrap: anywhere; }
.mr-name strong { font-family: var(--er-font-display); font-size: 17px; color: var(--er-text); }
.mr-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; margin: 2px 0 0; font-size: 14px; color: var(--er-text-soft); }
/* Les actions se placent dans la grille de la ligne (colonne 3) ; le panneau « Inviter ▾ » occupe
   toute la largeur sous le membre. Plusieurs boutons : les envelopper dans un bloc. */
.mr-actions { display: contents; }
</style>
