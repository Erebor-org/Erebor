<template>
  <FramePanel as="section" variant="pierre" still class="en-card" aria-labelledby="en-title">
    <Kicker>Demande envoyée</Kicker>
    <h1 id="en-title" class="en-title er-carved" tabindex="-1">Un enrôleur va te répondre</h1>
    <p v-if="open" class="en-lead">En attendant, tu te promènes sur le site comme un voyageur. Dès que c'est validé, tout s'ouvre, sans te reconnecter.</p>
    <p v-else class="en-lead">Dès que c'est validé, tout s'ouvre, sans te reconnecter. Tu peux fermer cette page et revenir plus tard.</p>
    <div class="en-sheet">
      <span class="pf-portrait"><img :src="classIcon(request.class, request)" alt="" /></span>
      <span class="en-sheet-text"><strong>{{ request.pseudo }}</strong><span>demande envoyée {{ ago(request.createdAt) }}</span></span>
    </div>
    <div class="en-actions"><slot /></div>
  </FramePanel>
</template>

<script setup>
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import { classIcon } from '@/utils/classes';
import { ago } from '@/utils/entraide';

// La demande attend un enrôleur (V1, écran 5).
defineProps({
  request: { type: Object, required: true },
  // Un Meneur a ouvert le site à ce statut : « Voir le site » a un sens.
  open: { type: Boolean, default: false },
});
</script>
