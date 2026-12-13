<template>
  <RegistreDialog :open="open" variant="pierre" :labelledby="titleId" close-label="Plus tard" @close="$emit('later')">
    <div class="pjp">
      <Kicker size="sm">Nouveau sur le site</Kicker>
      <h2 :id="titleId" class="pjp-title">Ton profil d'entraide</h2>
      <p class="pjp-lead">
        Dis à la guilde ce que tu joues et ce que tu sais faire : tes métiers, tes donjons, tes soirées libres. Chacun saura vers qui se tourner.
      </p>
      <ul class="pjp-points">
        <li>{{ requiredText }}</li>
        <li>Tu peux t'arrêter à tout moment : chaque étape est enregistrée.</li>
        <li>Visible des membres de la guilde ; ton identifiant Discord, de la table ronde seulement.</li>
      </ul>
      <div class="pjp-actions">
        <ButtonRoyal autofocus :disabled="busy" @click="$emit('start')">Commencer</ButtonRoyal>
        <ButtonRoyal variant="secondary" :disabled="busy" @click="$emit('later')">Plus tard</ButtonRoyal>
      </div>
      <p class="pjp-note">Proposé une seule fois. Ensuite, la carte de l'accueil et ton profil te ramènent au parcours.</p>
    </div>
  </RegistreDialog>
</template>

<script setup>
import { computed, useId } from 'vue';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import Kicker from '@/components/royaume/Kicker.vue';

// Proposition du parcours à la connexion (maquette L4) : une seule fois, tant que le parcours
// n'est pas terminé. « Commencer », « Plus tard », Échap et × marquent tous la proposition
// comme vue (POST /me/onboarding/prompted, géré par la page).
const props = defineProps({
  open: { type: Boolean, default: false },
  onboarding: { type: Object, default: null },
  busy: { type: Boolean, default: false },
});
defineEmits(['start', 'later']);

const titleId = `pjp-${useId()}`;
const requiredText = computed(() => {
  const n = props.onboarding?.required?.length ?? 3;
  return n > 1 ? `${n === 3 ? 'Trois' : n} étapes obligatoires, environ ${n === 3 ? 'trois' : n} minutes.` : 'Une étape obligatoire, environ une minute.';
});
</script>

<style scoped>
.pjp { display: flex; flex-direction: column; gap: 14px; padding-right: 24px; }
.pjp-title { margin: 0; font-family: var(--er-font-display); font-size: 32px; line-height: 1.15; color: var(--er-gold-light); }
.pjp-lead { margin: 0; font-size: 17px; line-height: 1.55; color: var(--er-text); }
.pjp-points { margin: 0; padding-left: 20px; list-style: disc; display: flex; flex-direction: column; gap: 6px; font-size: 16px; color: var(--er-text-soft); }
.pjp-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
.pjp-note { margin: 0; font-size: 14px; color: var(--er-muted); }
@media (max-width: 760px) {
  .pjp { padding-right: 0; }
  .pjp-title { font-size: 26px; padding-right: 36px; }
}
</style>
