<template>
  <div class="fz" aria-hidden="true">
    <svg class="fz-band" height="30"><rect width="100%" height="30" :fill="`url(#${id})`" /></svg>
    <svg width="44" height="44" viewBox="0 0 44 44" class="fz-gem">
      <path d="M22 2 L42 22 L22 42 L2 22 Z" class="fz-gem-bg" />
      <path d="M10 30 L18 17 L22 23 L26 15 L34 30 Z" class="fz-gem-peak" />
    </svg>
    <svg class="fz-band" height="30"><rect width="100%" height="30" :fill="`url(#${id})`" /></svg>
    <svg width="0" height="0" class="fz-defs">
      <defs>
        <pattern :id="id" width="56" height="30" patternUnits="userSpaceOnUse">
          <path d="M0 3 H56 M0 27 H56" class="fz-rule" />
          <path d="M0 15 L14 5 L28 15 L14 25 Z M28 15 L42 5 L56 15 L42 25 Z" class="fz-diamond" />
          <path d="M14 10 L19 15 L14 20 L9 15 Z" class="fz-ruby" />
          <path d="M42 12 L45 15 L42 18 L39 15 Z" class="fz-dot" />
        </pattern>
      </defs>
    </svg>
  </div>
</template>

<script setup>
import { useId } from 'vue';

// Frise ornementale (losanges dorés et rubis) avec l'emblème de la montagne au centre.
const id = `frise-${useId()}`;
</script>

<style scoped>
.fz { display: flex; align-items: center; gap: 14px; }
.fz-band { flex: 1; min-width: 0; }
.fz-defs { position: absolute; }
.fz-rule { stroke: var(--er-gold); stroke-width: 1.2; opacity: .6; }
.fz-diamond { fill: none; stroke: var(--er-gold); stroke-width: 1.4; }
.fz-ruby { fill: var(--er-red); stroke: var(--er-gold-light); stroke-width: 1; }
.fz-dot { fill: var(--er-gold); }
.fz-gem { flex: none; }
.fz-gem-bg { fill: var(--er-panel); stroke: var(--er-gold); stroke-width: 2; }
.fz-gem-peak { fill: none; stroke: var(--er-gold-light); stroke-width: 1.8; stroke-linejoin: round; }
</style>
