<template>
  <FramePanel as="section" variant="pierre" class="pjc" :aria-labelledby="titleId">
    <button type="button" class="pjc-close" aria-label="Masquer la carte du profil d'entraide" :disabled="busy" @click="$emit('dismiss')">×</button>
    <div class="pjc-text">
      <span class="pjc-badge">{{ content.badge }}</span>
      <h2 :id="titleId" class="pjc-title">{{ content.title }}</h2>
      <p class="pjc-lead">{{ content.text }}</p>
    </div>

    <div class="pjc-progress">
      <div class="pjc-bar">
        <ProgressBar :value="onboarding.percent" label="Avancement du profil d'entraide" :value-text="`${onboarding.percent} % du profil d'entraide`" />
        <span class="pjc-percent" aria-hidden="true">{{ onboarding.percent }} %</span>
      </div>
      <ol class="pjc-steps">
        <li v-for="(s, i) in steps" :key="s.key" :class="{ 'is-done': s.done }">
          <span class="pjc-dot" aria-hidden="true">
            <svg v-if="s.done" viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 8.5l3.2 3L13 4.5" /></svg>
            <template v-else>{{ i + 1 }}</template>
          </span>
          <span class="pjc-step">{{ SHORT[s.key] }}<span class="sr-only">{{ s.done ? ' : fait' : s.required ? ' : obligatoire, à faire' : ' : à faire' }}</span></span>
        </li>
      </ol>
    </div>

    <div class="pjc-actions">
      <ButtonRoyal :to="content.to">{{ content.action }}</ButtonRoyal>
      <ButtonRoyal variant="secondary" :disabled="busy" @click="$emit('dismiss')">Plus tard</ButtonRoyal>
    </div>
  </FramePanel>
</template>

<script setup>
import { computed, useId } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import { journeySteps } from '@/utils/helpVocabulary';
import { journeyCardContent } from '@/utils/journeyCard';

// Carte « Complète ton profil » de l'accueil (maquette L4) : en tête des blocs tant que le
// profil d'entraide n'est pas à 100 %. Son texte suit l'avancement. « Plus tard » et ×
// la masquent sur le compte (POST /me/onboarding/dismiss-card, géré par la page).
const props = defineProps({
  onboarding: { type: Object, required: true },
  busy: { type: Boolean, default: false },
});
defineEmits(['dismiss']);

const titleId = `pjc-${useId()}`;
const SHORT = { characters: 'Personnages', jobs: 'Métiers', contact: 'Contact', dungeons: 'Donjons', interests: 'Envies', help: 'Entraide' };
const steps = computed(() => journeySteps(props.onboarding));
const content = computed(() => journeyCardContent(props.onboarding));
</script>

<style scoped>
.pjc {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) auto;
  align-items: center;
  gap: 18px 32px;
  padding: 24px 56px 24px 28px;
  border-color: var(--er-gold);
  box-shadow: 0 0 0 1px color-mix(in srgb, var(--er-gold) 40%, transparent), 0 0 24px color-mix(in srgb, var(--er-gold) 18%, transparent);
}
.pjc-close {
  position: absolute;
  top: 10px;
  right: 10px;
  width: 40px;
  height: 40px;
  border: 0;
  background: transparent;
  color: var(--er-gold-light);
  font-size: 22px;
  line-height: 1;
  cursor: pointer;
}
.pjc-close:hover { color: var(--er-text); }
.pjc-close:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.pjc-badge {
  display: inline-block;
  padding: 1px 9px;
  border: 1px solid var(--er-gold);
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .14em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.pjc-title { margin: 10px 0 6px; font-family: var(--er-font-display); font-size: 26px; line-height: 1.2; color: var(--er-text); }
.pjc-lead { margin: 0; font-size: 17px; line-height: 1.5; color: var(--er-text-soft); }
.pjc-progress { display: flex; flex-direction: column; gap: 14px; min-width: 0; }
.pjc-bar { display: flex; align-items: center; gap: 12px; }
.pjc-bar > :first-child { flex: 1; }
.pjc-percent { font-family: var(--er-font-display); font-size: 17px; font-weight: 700; color: var(--er-gold-light); white-space: nowrap; }
.pjc-steps { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(auto-fit, minmax(58px, 1fr)); gap: 8px 4px; }
.pjc-steps li { display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; }
.pjc-dot {
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border: 1px solid var(--er-gold);
  border-radius: 50%;
  font-size: 13px;
  color: var(--er-gold-light);
}
.is-done .pjc-dot { background: var(--er-gold); color: var(--er-on-state); }
.pjc-step { font-size: 13px; color: var(--er-muted); }
.is-done .pjc-step { color: var(--er-text-soft); }
.pjc-actions { display: flex; flex-direction: column; align-items: stretch; gap: 10px; }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 1080px) {
  .pjc { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
  .pjc-actions { grid-column: 1 / -1; flex-direction: row; flex-wrap: wrap; }
}
@media (max-width: 700px) {
  .pjc { grid-template-columns: minmax(0, 1fr); padding: 22px 18px; }
  .pjc-text { padding-right: 32px; }
  .pjc-title { font-size: 22px; }
  .pjc-steps { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
</style>
