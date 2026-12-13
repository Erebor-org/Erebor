<template>
  <ContactFields>
    <template #before>
      <div class="sct-discord pf-well">
        <span class="pf-label">Discord</span>
        <template v-if="profile.discord">
          <DiscordIdentity :discord="profile.discord" />
          <p class="pf-note sct-lock">Ton pseudo et ton avatar Discord sont visibles des membres de la guilde ; ton identifiant, de la table ronde seulement.</p>
        </template>
        <template v-else>
          <p class="sct-text">Relie ton compte pour que les membres puissent te mentionner. Tu pourras aussi te connecter au site avec Discord.</p>
          <DiscordLinkButton :before-leave="beforeLeave" />
          <p class="pf-note">Facultatif : l'étape reste valide sans Discord.</p>
        </template>
      </div>
    </template>
  </ContactFields>
</template>

<script setup>
import ContactFields from '../ContactFields.vue';
import DiscordIdentity from '../DiscordIdentity.vue';
import DiscordLinkButton from '../DiscordLinkButton.vue';
import { useProfileEditor } from '@/composables/useProfileEditor';

// Étape « Contact et disponibilités » : Discord (facultatif), vocal, langues, créneaux.
const { profile, saver } = useProfileEditor();
const beforeLeave = () => saver.flush();
</script>

<style scoped>
.sct-discord { display: flex; flex-direction: column; gap: 12px; }
.sct-text { margin: 0; font-size: 16px; line-height: 1.45; color: var(--er-text-soft); }
</style>
