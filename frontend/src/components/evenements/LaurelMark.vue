<template>
  <svg class="lm" :width="size" :height="size" viewBox="0 0 24 24" role="img" aria-label="Gagnant d’un événement ce mois-ci" focusable="false">
    <title>Gagnant d’un événement ce mois-ci</title>
    <g fill="var(--er-gold)">
      <path d="M11.2 21.5C6 20 3.2 15.6 3.6 9.2l1.5.2c-.2 5.5 2.2 9.3 6.6 10.6z" />
      <path d="M12.8 21.5c5.2-1.5 8-5.9 7.6-12.3l-1.5.2c.2 5.5-2.2 9.3-6.6 10.6z" />
      <ellipse cx="4.1" cy="5.6" rx="1.7" ry="3" transform="rotate(-12 4.1 5.6)" />
      <ellipse cx="3.6" cy="11.2" rx="1.6" ry="2.9" transform="rotate(-48 3.6 11.2)" />
      <ellipse cx="5.6" cy="16" rx="1.5" ry="2.8" transform="rotate(-70 5.6 16)" />
      <ellipse cx="19.9" cy="5.6" rx="1.7" ry="3" transform="rotate(12 19.9 5.6)" />
      <ellipse cx="20.4" cy="11.2" rx="1.6" ry="2.9" transform="rotate(48 20.4 11.2)" />
      <ellipse cx="18.4" cy="16" rx="1.5" ry="2.8" transform="rotate(70 18.4 16)" />
    </g>
  </svg>
</template>

<script setup>
// Le laurier : gagnant d'un événement dans les 30 derniers jours (décision du 16 décembre 2026).
// Seulement sur les pages Événements et l'accueil, à côté du pseudo.
defineProps({ size: { type: Number, default: 18 } });
</script>

<style scoped>
.lm { flex: none; vertical-align: -3px; }
</style>
