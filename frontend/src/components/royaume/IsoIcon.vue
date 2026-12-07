<template>
  <svg class="iso-icon" :width="size" :height="size" viewBox="0 0 72 72" aria-hidden="true">
    <!-- Bloc avec bannière (événement) -->
    <g v-if="name === 'event'">
      <path d="M36 10 L62 25 L36 40 L10 25 Z" class="f-gold" />
      <path d="M10 25 L36 40 L36 64 L10 49 Z" class="f-gold-mid" />
      <path d="M62 25 L36 40 L36 64 L62 49 Z" class="f-gold-dark" />
      <path d="M30 14 L30 2 L44 6 L30 10" class="f-red" />
    </g>
    <!-- Parchemin (gazette, mouvements) -->
    <g v-else-if="name === 'scroll'">
      <path d="M14 22 L46 8 L60 16 L28 30 Z" class="f-paper" />
      <path d="M14 22 L28 30 L28 62 L14 54 Z" class="f-paper-mid" />
      <path d="M60 16 L28 30 L28 62 L60 48 Z" class="f-paper-dark" />
      <path d="M34 38 L54 30 M34 44 L54 36 M34 50 L48 44" class="s-ink" stroke-width="2" />
    </g>
    <!-- Table ronde (le Conseil) -->
    <g v-else-if="name === 'roundtable'">
      <ellipse cx="36" cy="30" rx="28" ry="15" class="f-wood" />
      <path d="M8 30 L8 40 A28 15 0 0 0 64 40 L64 30 A28 15 0 0 1 8 30 Z" class="f-wood-dark" />
      <ellipse cx="36" cy="30" rx="20" ry="10" fill="none" class="s-gold" stroke-width="2" />
      <path d="M20 44 L20 62 M52 44 L52 62 M36 47 L36 66" class="s-wood" stroke-width="5" />
    </g>
    <!-- Marches (montées de rang) -->
    <g v-else-if="name === 'stairs'">
      <path d="M8 46 L22 38 L32 44 L18 52 Z" class="f-gold-mid" />
      <path d="M8 46 L18 52 L18 60 L8 54 Z" class="f-gold-dark" />
      <path d="M22 30 L36 22 L46 28 L32 36 Z" class="f-gold-mid" />
      <path d="M18 52 L32 44 L32 36 L46 28 L46 50 L18 62 Z" class="f-gold-dark" />
      <path d="M36 14 L50 6 L60 12 L46 20 Z" class="f-gold" />
      <path d="M46 20 L60 12 L60 40 L46 48 Z" class="f-gold-mid" />
      <path d="M48 0 L54 6 L48 12 L42 6 Z" class="f-pale" />
    </g>
    <!-- Mains tendues (entraide) -->
    <g v-else-if="name === 'help'">
      <path d="M36 14 L62 29 L36 44 L10 29 Z" class="f-wood" />
      <path d="M10 29 L36 44 L36 60 L10 45 Z" class="f-wood-dark" />
      <path d="M62 29 L36 44 L36 60 L62 45 Z" class="f-wood-darker" />
      <path d="M22 26 C28 20 34 22 36 28 C38 22 44 20 50 26 L36 38 Z" class="f-red" />
    </g>
    <!-- Coffre (outils) -->
    <g v-else>
      <path d="M36 18 L60 30 L36 42 L12 30 Z" class="f-gold-mid" />
      <path d="M12 30 L36 42 L36 62 L12 50 Z" class="f-wood-dark" />
      <path d="M60 30 L36 42 L36 62 L60 50 Z" class="f-wood-darker" />
      <path d="M33 44 L39 44 L39 52 L33 52 Z" class="f-gold" />
    </g>
  </svg>
</template>

<script setup>
// Petites icônes isométriques en SVG (maquette de l'accueil). Les teintes dérivent des
// tokens (or, rouge) par color-mix, pour rester cohérentes dans les trois thèmes.
defineProps({
  name: { type: String, default: 'event', validator: v => ['event', 'scroll', 'roundtable', 'stairs', 'help', 'chest'].includes(v) },
  size: { type: Number, default: 60 },
});
</script>

<style scoped>
.iso-icon { flex: none; display: block; }
.f-gold { fill: var(--er-gold); }
.f-gold-mid { fill: color-mix(in srgb, var(--er-gold) 58%, #000); }
.f-gold-dark { fill: color-mix(in srgb, var(--er-gold) 42%, #000); }
.f-pale { fill: var(--er-gold-pale); }
.f-red { fill: var(--er-red-bright); }
.f-paper { fill: #efe2c4; }
.f-paper-mid { fill: #cbb991; }
.f-paper-dark { fill: #a8956c; }
.s-ink { stroke: #5c4a3a; }
.f-wood { fill: #8a5a32; }
.f-wood-dark { fill: #5a3a20; }
.f-wood-darker { fill: #452c18; }
.s-wood { stroke: #3a2614; }
.s-gold { stroke: var(--er-gold); }
</style>
