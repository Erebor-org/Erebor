<template>
  <span
    class="ib"
    @pointerenter="handlers.onPointerenter"
    @pointerleave="handlers.onPointerleave"
    @focusin="handlers.onFocusin"
    @focusout="handlers.onFocusout"
    @keydown="handlers.onKeydown"
  >
    <button
      type="button"
      class="ib-btn"
      :aria-label="label"
      :aria-describedby="tipId"
      :aria-expanded="open ? 'true' : 'false'"
      @pointerdown="handlers.onPointerdown"
    >?</button>
    <span :id="tipId" role="tooltip" class="ib-tip" :class="`ib-tip--${align}`" :hidden="!open">
      <slot />
    </span>
  </span>
</template>

<script setup>
import { useId } from 'vue';
import { useBubble } from '@/composables/useBubble';

// Le bouton « ? » et sa bulle (spec 10.1, § 8) : un vrai bouton, qui ouvre au survol, au focus
// clavier et au toucher ; un deuxième toucher ou Échap ferme. Le texte vient du parent (fichier
// de libellés commun : utils/ladders.js). La bulle reste dans le document pour aria-describedby.
defineProps({
  /** « C'est quoi, la Précision ? » */
  label: { type: String, required: true },
  /** De quel côté du bouton la bulle s'aligne. */
  align: { type: String, default: 'end', validator: (v) => ['start', 'end', 'center'].includes(v) },
});

const tipId = `ib-${useId()}`;
const { open, handlers } = useBubble();
</script>

<style scoped>
.ib { position: relative; display: inline-flex; }
.ib-btn {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: 1px solid var(--er-gold);
  border-radius: 50%;
  background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  color: var(--er-gold-light);
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: 15px;
  cursor: help;
}
/* Une cible tactile de 44 px autour d'un rond de 32 px */
.ib-btn::after { content: ''; position: absolute; inset: -6px; }
.ib-btn:hover, .ib-btn[aria-expanded='true'] { background: var(--er-gold); color: var(--er-on-gold, #1a0e0a); }
.ib-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ib-tip {
  position: absolute;
  top: calc(100% + 10px);
  z-index: 40;
  width: min(320px, calc(100vw - 32px));
  padding: 12px 14px;
  border: 1px solid var(--er-gold);
  background: var(--er-panel);
  box-shadow: 0 10px 30px rgba(0, 0, 0, .55);
  color: var(--er-text-soft);
  font-size: 14px;
  line-height: 1.5;
  text-align: left;
  text-transform: none;
  letter-spacing: normal;
  font-family: var(--er-font-body, inherit);
}
.ib-tip[hidden] { display: none; }
.ib-tip--end { right: 0; }
.ib-tip--start { left: 0; }
.ib-tip--center { left: 50%; transform: translateX(-50%); }
</style>
