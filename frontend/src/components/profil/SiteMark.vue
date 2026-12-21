<template>
  <span class="sm" :class="[`sm--${tone}`, { 'sm--parchment': parchment, 'sm--sm': small }]" aria-hidden="true">{{ mark }}</span>
</template>

<script setup>
import { computed } from 'vue';
import { SITES } from '@/utils/linkSites';

// L'icône locale d'un site de stuffs (lot 08.1, spec 08.1 § 2) : des lettres dans un carré, jamais
// une favicon chargée depuis le site. Décorative : le nom du site est toujours écrit à côté.
// Les couleurs reprennent des tokens existants (or, et les pastilles des éléments).
const props = defineProps({
  site: { type: String, default: 'AUTRE' },
  // Sur le parchemin de la fiche : encres foncées, lisibles sur papier clair.
  parchment: { type: Boolean, default: false },
  small: { type: Boolean, default: false },
});
const info = computed(() => SITES[props.site] ?? SITES.AUTRE);
const mark = computed(() => info.value.mark);
const tone = computed(() => info.value.tone);
</script>

<style scoped>
.sm {
  --sm-color: var(--er-gold);
  flex: none;
  display: inline-grid;
  place-items: center;
  min-width: 32px;
  height: 28px;
  padding: 0 5px;
  font-family: var(--er-font-display);
  font-size: 13px;
  font-weight: 700;
  line-height: 1;
  color: var(--sm-color);
  background: color-mix(in srgb, var(--sm-color) 14%, transparent);
  border: 1px solid color-mix(in srgb, var(--sm-color) 70%, transparent);
}
.sm--sm { min-width: 24px; height: 22px; font-size: 11px; padding: 0 3px; }
.sm--gold { --sm-color: var(--er-gold); }
.sm--green { --sm-color: var(--er-el-air); }
.sm--red { --sm-color: var(--er-el-feu); }
.sm--blue { --sm-color: var(--er-el-eau); }
.sm--grey { --sm-color: var(--er-el-neutre); }
.sm--parchment.sm--gold { --sm-color: var(--er-ink-gold); }
.sm--parchment.sm--green { --sm-color: color-mix(in srgb, var(--er-el-air) 55%, var(--er-ink)); }
.sm--parchment.sm--red { --sm-color: var(--er-ink-red); }
.sm--parchment.sm--blue { --sm-color: var(--er-ink-partant); }
.sm--parchment.sm--grey { --sm-color: var(--er-ink-muted); }
</style>
