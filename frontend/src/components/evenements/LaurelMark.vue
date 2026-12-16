<template>
  <svg class="lm" :width="size" :height="size" viewBox="0 0 24 24" role="img" aria-label="Gagnant d’un événement ce mois-ci" focusable="false">
    <title>Gagnant d’un événement ce mois-ci</title>
    <g fill="var(--er-gold)">
      <path d="M11 20.5C6.5 19 4 15 4.2 9.5c.5 0 1 .1 1.4.3C5.6 14.6 7.7 17.8 11.6 19.4z" />
      <path d="M13 20.5c4.5-1.5 7-5.5 6.8-11-.5 0-1 .1-1.4.3.1 4.8-2.1 8-6 9.6z" />
      <ellipse cx="4.6" cy="7.4" rx="1.2" ry="2.3" transform="rotate(-18 4.6 7.4)" />
      <ellipse cx="5.4" cy="12.2" rx="1.1" ry="2.2" transform="rotate(-50 5.4 12.2)" />
      <ellipse cx="7.6" cy="16.3" rx="1" ry="2.1" transform="rotate(-68 7.6 16.3)" />
      <ellipse cx="19.4" cy="7.4" rx="1.2" ry="2.3" transform="rotate(18 19.4 7.4)" />
      <ellipse cx="18.6" cy="12.2" rx="1.1" ry="2.2" transform="rotate(50 18.6 12.2)" />
      <ellipse cx="16.4" cy="16.3" rx="1" ry="2.1" transform="rotate(68 16.4 16.3)" />
    </g>
  </svg>
</template>

<script setup>
// Le laurier : gagnant d'un événement dans les 30 derniers jours (décision du 16 décembre 2026).
// Seulement sur les pages Événements et l'accueil, à côté du pseudo.
defineProps({ size: { type: Number, default: 16 } });
</script>

<style scoped>
.lm { flex: none; vertical-align: -3px; }
</style>
