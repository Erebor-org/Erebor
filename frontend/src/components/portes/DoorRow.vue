<template>
  <li class="dr">
    <img v-if="character?.class" :src="classIcon(character.class, character)" alt="" class="dr-portrait" :class="`dr-portrait--${tone}`" width="52" height="52" />
    <span v-else class="dr-portrait dr-portrait--none" aria-hidden="true">?</span>
    <div class="dr-who">
      <strong class="dr-name">{{ character?.pseudo || username }}</strong>
      <span class="dr-line"><template v-if="character?.class">{{ classLabel(character.class) }}</template><slot name="who" /></span>
    </div>
    <div class="dr-discord">
      <span v-if="discord?.username"><strong>{{ discord.username }}</strong> sur Discord</span>
      <span v-else>Compte <strong>{{ username }}</strong></span>
      <span class="dr-line"><slot name="discord" /></span>
    </div>
    <div class="dr-actions"><slot name="actions" /></div>
    <div v-if="$slots.more" class="dr-more"><slot name="more" /></div>
  </li>
</template>

<script setup>
import { classIcon, classLabel } from '@/utils/classes';

// Une ligne de la page « Les portes » (maquette V4) : le personnage, le compte Discord, les actions.
defineProps({
  character: { type: Object, default: null },
  username: { type: String, default: '' },
  discord: { type: Object, default: null },
  /** La médaille du portrait : gold, silver ou bronze. */
  tone: { type: String, default: 'gold' },
});
</script>

<style scoped>
.dr { display: grid; grid-template-columns: 52px minmax(0, 1.2fr) minmax(0, 1fr) minmax(190px, auto); gap: 6px 16px; align-items: center; padding: 14px 18px; border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent); }
.dr:last-child { border-bottom: 0; }
.dr-portrait { width: 52px; height: 52px; border-radius: 50%; border: 2px solid var(--er-medal-gold); object-fit: cover; }
.dr-portrait--silver { border-color: var(--er-medal-silver); }
.dr-portrait--bronze { border-color: var(--er-medal-bronze); }
.dr-portrait--none { display: grid; place-items: center; border-color: var(--er-line); color: var(--er-faint); font-size: 22px; }
.dr-who, .dr-discord { display: flex; flex-direction: column; min-width: 0; line-height: 1.4; overflow-wrap: anywhere; }
.dr-name { font-size: 18px; color: var(--er-text); }
.dr-discord { font-size: 15px; color: var(--er-text); }
.dr-line { font-size: 15px; color: var(--er-text-soft); }
.dr-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; }
.dr-more { grid-column: 2 / -1; }
@media (max-width: 860px) {
  .dr { grid-template-columns: 52px minmax(0, 1fr); padding: 14px; }
  .dr-discord, .dr-actions, .dr-more { grid-column: 1 / -1; }
  .dr-actions { justify-content: stretch; }
  .dr-actions > :deep(*) { flex: 1; min-height: 44px; }
}
</style>
