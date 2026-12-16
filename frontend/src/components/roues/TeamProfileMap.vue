<template>
  <figure class="tpm">
    <figcaption class="tpm-h">Le profil de l’équipe</figcaption>
    <svg viewBox="0 0 240 240" class="tpm-svg" role="img" :aria-label="`Profil de l’équipe. ${profile.sentence}`">
      <rect x="20" y="20" width="200" height="200" class="tpm-frame" />
      <line x1="120" y1="20" x2="120" y2="220" class="tpm-axis" />
      <line x1="20" y1="120" x2="220" y2="120" class="tpm-axis" />
      <text x="120" y="13" class="tpm-lbl" text-anchor="middle">Dégâts</text>
      <text x="120" y="236" class="tpm-lbl" text-anchor="middle">Soutien</text>
      <text x="24" y="114" class="tpm-lbl">Contrôle</text>
      <text x="216" y="114" class="tpm-lbl" text-anchor="end">Encaisse</text>
      <g v-for="p in profile.points" :key="p.key">
        <circle :cx="px(p.x)" :cy="py(p.y)" r="5" class="tpm-pt"><title>{{ p.label }}</title></circle>
      </g>
      <circle :cx="px(profile.team.x)" :cy="py(profile.team.y)" r="10" class="tpm-team"><title>L’équipe</title></circle>
    </svg>
    <p class="tpm-s">{{ profile.sentence }}</p>
  </figure>
</template>

<script setup>
// Le profil de l'équipe (spec 11, § 5.6) : une petite carte SVG à deux axes, un point gris par
// personnage (son nom au survol), un gros point doré pour l'équipe, et une phrase.
defineProps({ profile: { type: Object, required: true } });

// x de -1 (Contrôle) à 1 (Encaisse), y de -1 (Soutien) à 1 (Dégâts), dans un carré de 200 px.
const px = (x) => 120 + x * 92;
const py = (y) => 120 - y * 92;
</script>

<style scoped>
.tpm { display: flex; flex-direction: column; gap: 6px; margin: 0; }
.tpm-h { font-family: var(--er-font-display); font-weight: 700; font-size: 17px; color: var(--er-gold-light); }
.tpm-svg { width: 100%; max-width: 260px; height: auto; }
.tpm-frame { fill: color-mix(in srgb, var(--er-bg) 60%, transparent); stroke: var(--er-line); }
.tpm-axis { stroke: var(--er-line-soft); stroke-dasharray: 3 3; }
.tpm-lbl { fill: var(--er-muted); font-size: 11px; font-family: inherit; }
.tpm-pt { fill: var(--er-muted); stroke: var(--er-bg); stroke-width: 1.5; }
.tpm-team { fill: var(--er-gold); stroke: var(--er-gold-pale); stroke-width: 2; }
.tpm-s { margin: 0; font-size: 15px; color: var(--er-text); }
</style>
