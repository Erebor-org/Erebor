<template>
  <FramePanel as="article" variant="pierre" lift class="week-card" :aria-labelledby="titleId">
    <header class="week-card-head">
      <IsoIcon :name="icon" />
      <span class="week-card-titles">
        <Kicker>{{ kicker }}</Kicker>
        <h3 :id="titleId" class="week-card-title">{{ title }}</h3>
      </span>
    </header>
    <div class="week-card-body">
      <slot />
    </div>
    <footer v-if="$slots.footer" class="week-card-footer">
      <slot name="footer" />
    </footer>
  </FramePanel>
</template>

<script setup>
import { useId } from 'vue';
import FramePanel from './FramePanel.vue';
import IsoIcon from './IsoIcon.vue';
import Kicker from './Kicker.vue';

// Carte de « Cette semaine au royaume » : icône isométrique, sur-titre, titre, contenu libre
// et un pied (lien « Tout voir »…) poussé en bas de la carte.
defineProps({
  icon: { type: String, default: 'event' },
  kicker: { type: String, required: true },
  title: { type: String, required: true },
});
const titleId = `week-card-${useId()}`;
</script>

<style scoped>
.week-card {
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.week-card-head {
  display: flex;
  align-items: center;
  gap: 16px;
}
.week-card-titles {
  display: flex;
  flex-direction: column;
  gap: 2px;
  min-width: 0;
}
.week-card-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 21px;
  line-height: 1.2;
  color: var(--er-text);
}
.week-card-body {
  display: flex;
  flex-direction: column;
  gap: 12px;
  color: var(--er-text-soft);
}
.week-card-footer {
  margin-top: auto;
  font-size: 15px;
}
.week-card-footer :deep(a) {
  color: var(--er-gold-light);
  text-decoration: underline;
  text-underline-offset: 3px;
}
.week-card-footer :deep(a:hover) {
  color: var(--er-gold-pale);
}
</style>
