<template>
  <div class="ct" :class="`ct--${tone}`">
    <button type="button" class="ct-btn" :aria-label="`${classLabel(classKey)}, ${starsLabel(starsOf(classKey))}${badge ? `, ${badge}` : ''}`" :aria-pressed="pressed === null ? undefined : String(pressed)" :disabled="disabled" @click="$emit('pick')">
      <img :src="classIcon(classKey)" alt="" width="44" height="44" class="ct-img" />
      <span class="ct-name">{{ classLabel(classKey) }}</span>
      <ClassStars :stars="starsOf(classKey)" class="ct-stars" aria-hidden="true" />
      <span v-if="badge" class="ct-badge">{{ badge }}</span>
    </button>
    <button v-if="withInfo" type="button" class="ct-info" :aria-label="`Fiche du ${classLabel(classKey)}`" @click="$emit('info', $event)">i</button>
  </div>
</template>

<script setup>
// Une classe dans les grilles des étapes 2 et 3 (spec 11, § 5.2) : portrait, nom, étoiles et un
// badge (« Dans l'équipe », « Retirée », « Sur la roue »). Le petit « i » ouvre la fiche (le
// clic sur la tuile choisit déjà la classe).
import ClassStars from '@/components/roues/ClassStars.vue';
import { starsLabel, starsOf } from '@/utils/classRoles';
import { classIcon, classLabel } from '@/utils/classes';

defineProps({
  classKey: { type: String, required: true },
  /** plain, on (dorée), off (grisée). */
  tone: { type: String, default: 'plain' },
  badge: { type: String, default: '' },
  pressed: { type: Boolean, default: null },
  disabled: { type: Boolean, default: false },
  withInfo: { type: Boolean, default: false },
});
defineEmits(['pick', 'info']);
</script>

<style scoped>
.ct { position: relative; }
.ct-btn {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 3px; width: 100%; min-height: 44px; padding: 8px 4px 6px;
  background: color-mix(in srgb, var(--er-bg) 55%, transparent); border: 1px solid var(--er-line-soft);
  color: var(--er-text-soft); font: inherit; font-size: 13px; cursor: pointer; text-align: center;
}
.ct-btn:hover:not(:disabled) { border-color: var(--er-gold); }
.ct-btn:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.ct-btn:disabled { cursor: not-allowed; }
.ct-img { width: 44px; height: 44px; border-radius: 50%; box-shadow: 0 0 0 1px var(--er-line); }
.ct-name { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: var(--er-text); }
.ct-stars { font-size: 11px; }
.ct-badge {
  margin-top: 2px; padding: 1px 6px; font-size: 11px; font-weight: 700; letter-spacing: .02em;
  color: var(--er-on-gold); background: var(--er-gold-light);
}
.ct--on .ct-btn { background: color-mix(in srgb, var(--er-red) 32%, transparent); border-color: var(--er-gold); }
.ct--on .ct-img { box-shadow: 0 0 0 2px var(--er-gold); }
.ct--off .ct-img { filter: grayscale(1) brightness(.55); }
.ct--off .ct-name { color: var(--er-muted); }
.ct--off .ct-badge { color: var(--er-text); background: color-mix(in srgb, var(--er-bg) 80%, transparent); border: 1px solid var(--er-line); }
.ct-info {
  position: absolute; top: 3px; right: 3px; width: 24px; height: 24px; padding: 0; display: grid; place-items: center;
  font: italic 700 13px/1 var(--er-font-display); color: var(--er-gold-pale);
  background: var(--er-panel); border: 1px solid var(--er-line); cursor: pointer;
  opacity: 0; transition: opacity .15s;
}
.ct:hover .ct-info, .ct-info:focus-visible, .ct:focus-within .ct-info { opacity: 1; }
.ct-info:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 1px; }
@media (hover: none) { .ct-info { opacity: 1; } }
@media (prefers-reduced-motion: reduce) { .ct-info { transition: none; } }
</style>
