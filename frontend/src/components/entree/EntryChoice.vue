<template>
  <FramePanel as="section" variant="pierre" still class="en-card" aria-labelledby="en-title">
    <DiscordIdentity v-if="discord" :discord="discord" :linked="false" />
    <Kicker>Première visite</Kicker>
    <h1 id="en-title" class="en-title er-carved" tabindex="-1">Qui frappe à la porte ?</h1>
    <slot name="notice" />
    <p class="en-lead">Ta réponse décide de ce que tu verras. Elle pourra changer plus tard, sans recréer de compte.</p>
    <button v-for="c in CHOICES" :key="c.go" type="button" class="ec-choice" @click="$emit('choose', c.go)">
      <span class="ec-icon" :class="`ec-icon--${statusOf(c.status).tone}`"><StatusIcon :status="c.status" :size="28" /></span>
      <span class="ec-text"><strong>{{ c.title }}</strong><span>{{ c.text }}</span></span>
      <span class="ec-arrow" aria-hidden="true">→</span>
    </button>
    <slot name="more" />
    <p v-if="discord" class="pf-note">Le site lit ton pseudo Discord, ta présence sur notre serveur et tes rôles. Jamais ton e-mail ni tes messages. Ce choix reste ouvert 30 minutes.</p>
  </FramePanel>
</template>

<script setup>
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import StatusIcon from '@/components/royaume/StatusIcon.vue';
import DiscordIdentity from '@/components/profil/DiscordIdentity.vue';
import { statusOf } from '@/utils/memberStatus';

// « Qui frappe à la porte ? » (V1, écran 1) : trois chemins.
defineProps({ discord: { type: Object, default: null } });
defineEmits(['choose']);

const CHOICES = [
  { go: 'MEMBRE', status: 'MEMBRE', title: 'Je suis dans la guilde', text: 'Je retrouve mon personnage dans le registre.' },
  { go: 'ANCIEN', status: 'AMI', title: 'J\'ai quitté la guilde', text: 'Je reviens en ami, avec mon ancienne fiche.' },
  { go: 'create', status: 'VOYAGEUR', title: 'Je découvre le site', text: 'Je crée mon personnage, sans lien avec la guilde.' },
];
</script>

<style scoped>
.ec-choice {
  display: flex;
  align-items: center;
  gap: 16px;
  width: 100%;
  min-height: 90px;
  padding: 14px 18px;
  font: inherit;
  color: var(--er-text);
  text-align: left;
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
  cursor: pointer;
  transition: border-color .2s, background-color .2s;
}
.ec-choice:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.ec-choice:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ec-icon { flex: none; display: grid; place-items: center; width: 54px; height: 54px; color: var(--er-medal-bronze); border: 1px solid; border-radius: 50%; }
.ec-icon--gold { color: var(--er-medal-gold); }
.ec-icon--silver { color: var(--er-medal-silver); }
.ec-text { display: flex; flex: 1; flex-direction: column; gap: 2px; font-size: 16px; line-height: 1.35; color: var(--er-text-soft); }
.ec-text strong { font-family: var(--er-font-display); font-size: 19px; color: var(--er-gold-pale); }
.ec-arrow { font-size: 24px; color: var(--er-gold-light); }
@media (max-width: 640px) {
  .ec-choice { gap: 12px; padding: 12px; }
  .ec-icon { width: 44px; height: 44px; }
  .ec-text strong { font-size: 17px; }
}
</style>
