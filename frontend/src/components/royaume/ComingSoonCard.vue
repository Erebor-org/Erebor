<template>
  <FramePanel as="article" class="coming-soon" variant="pierre">
    <IsoIcon :name="icon" :size="48" class="coming-soon-icon" />
    <div class="coming-soon-text">
      <span class="coming-soon-head">
        <Kicker size="sm">{{ kicker }}</Kicker>
        <span class="coming-soon-badge">Bientôt</span>
      </span>
      <h3 class="coming-soon-title">{{ title }}</h3>
      <p class="coming-soon-desc"><slot /></p>
      <a v-if="linkHref" :href="linkHref" class="coming-soon-link" target="_blank" rel="noopener">{{ linkLabel }}</a>
      <RouterLink v-else-if="linkTo" :to="linkTo" class="coming-soon-link">{{ linkLabel }}</RouterLink>
    </div>
  </FramePanel>
</template>

<script setup>
import FramePanel from './FramePanel.vue';
import IsoIcon from './IsoIcon.vue';
import Kicker from './Kicker.vue';

// Carte « bientôt » pour une fonctionnalité pas encore développée.
// Elle disparaît quand la fonctionnalité arrive (voir docs/roadmap.md, phase 3).
defineProps({
  icon: { type: String, default: 'event' },
  kicker: { type: String, required: true },
  title: { type: String, required: true },
  linkTo: { type: [String, Object], default: null },
  linkHref: { type: String, default: null },
  linkLabel: { type: String, default: '' },
});
</script>

<style scoped>
.coming-soon {
  display: flex;
  align-items: flex-start;
  gap: 16px;
  padding: 20px;
}
.coming-soon-icon {
  opacity: 0.8;
}
.coming-soon-text {
  display: flex;
  flex-direction: column;
  gap: 4px;
  min-width: 0;
}
.coming-soon-head {
  display: flex;
  align-items: center;
  gap: 10px;
}
.coming-soon-badge {
  padding: 0 8px;
  border: 1px solid var(--er-line);
  font-size: 12px;
  line-height: 1.6;
  color: var(--er-gold-light);
}
.coming-soon-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 18px;
  color: var(--er-text);
}
.coming-soon-desc {
  margin: 0;
  font-size: 15px;
  color: var(--er-text-soft);
}
.coming-soon-link {
  font-size: 15px;
  color: var(--er-gold-light);
  text-decoration: underline;
  text-underline-offset: 3px;
}
</style>
