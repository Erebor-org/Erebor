<template>
  <div class="wp">
    <header class="wp-head">
      <div class="wp-intro">
        <Kicker size="lg">Les roues · Tirages au sort</Kicker>
        <h1 class="wp-title er-carved">{{ title }}</h1>
        <p class="wp-lead">{{ intro }}</p>
      </div>
      <nav class="wp-tabs" aria-label="Les roues">
        <RouterLink v-for="t in tabs" :key="t.name" :to="{ name: t.name }" class="wp-tab" :class="{ 'is-on': t.name === active }" :aria-current="t.name === active ? 'page' : undefined">
          <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <template v-if="t.name === 'Wheel'">
              <circle cx="9" cy="8" r="3.2" fill="none" stroke="currentColor" stroke-width="1.8" />
              <path d="M3 19c.6-3.4 3-5 6-5s5.4 1.6 6 5M16 5.5a3 3 0 010 5.6M18 14.5c1.6.6 2.6 2 3 4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
            </template>
            <template v-else-if="t.name === 'WheelClasses'">
              <path d="M12 3l7 4v10l-7 4-7-4V7z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
              <path d="M12 8v8M8 10l8 4M16 10l-8 4" fill="none" stroke="currentColor" stroke-width="1.4" />
            </template>
            <template v-else>
              <rect x="4" y="4" width="16" height="16" rx="2" fill="none" stroke="currentColor" stroke-width="1.8" />
              <circle cx="9" cy="9" r="1.4" fill="currentColor" /><circle cx="15" cy="15" r="1.4" fill="currentColor" />
              <circle cx="15" cy="9" r="1.4" fill="currentColor" /><circle cx="9" cy="15" r="1.4" fill="currentColor" />
            </template>
          </svg>
          {{ t.label }}
        </RouterLink>
      </nav>
    </header>

    <!-- Pleine largeur, au-dessus des colonnes (« Construis ton équipe » : taille, options, étapes) -->
    <slot name="top" />

    <div class="wp-grid" :class="`wp-grid--${layout}`">
      <!-- Au centre : la roue (en premier dans le flux : sur téléphone, elle vient d'abord) -->
      <FramePanel as="section" variant="pierre" still class="wp-center" :aria-label="centerLabel">
        <slot />
      </FramePanel>

      <FramePanel v-for="side in sides" :key="side.key" as="section" variant="pierre" still class="wp-side" :class="`wp-${side.key}`" :aria-labelledby="`wp-${side.key}-h`">
        <div class="wp-side-head">
          <h2 :id="`wp-${side.key}-h`" class="wp-side-title">
            <button v-if="narrow && fold" type="button" class="wp-fold" :aria-expanded="String(open[side.key])" :aria-controls="`wp-${side.key}-b`" @click="open[side.key] = !open[side.key]">
              <span>{{ side.title }}</span>
              <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" :class="{ 'is-open': open[side.key] }"><path d="M6 9l6 6 6-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
            </button>
            <template v-else>{{ side.title }}</template>
          </h2>
          <slot :name="`${side.key}-meta`" />
        </div>
        <div v-show="!narrow || !fold || open[side.key]" :id="`wp-${side.key}-b`" class="wp-side-body">
          <slot :name="side.key" />
        </div>
      </FramePanel>
    </div>

    <!-- Pleine largeur, sous les colonnes (le bilan de l'équipe) -->
    <slot name="bottom" />
  </div>
</template>

<script setup>
// Le cadre commun des Roues (spec 11, § 2) : sur-titre, h1, phrase, onglets Membres / Équipe /
// Nombres (des liens), et trois colonnes, la roue au centre. Sur téléphone (maquette P4) : la
// roue d'abord, puis les deux colonnes repliées en volets.
// « Construis ton équipe » (§ 5) prend layout="team" : la roue à gauche, l'équipe à droite (pas
// de colonne de gauche), et deux emplacements pleine largeur, #top et #bottom.
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import { useAuthStore } from '@/stores/authStore';

const props = defineProps({
  title: { type: String, required: true },
  intro: { type: String, required: true },
  /** Vide : pas de colonne de gauche. */
  leftTitle: { type: String, default: '' },
  rightTitle: { type: String, required: true },
  centerLabel: { type: String, default: 'La roue' },
  /** 'three' (roue au centre) ou 'team' (roue à gauche, colonne de droite large). */
  layout: { type: String, default: 'three', validator: (v) => ['three', 'team'].includes(v) },
  /** Sur téléphone, les colonnes sont des volets fermés au départ (sinon, toujours ouvertes). */
  fold: { type: Boolean, default: true },
});

const TABS = [
  { name: 'Wheel', label: 'Membres' },
  { name: 'WheelClasses', label: 'Équipe' },
  { name: 'NumberWheel', label: 'Nombres' },
];
const route = useRoute();
// Lot 16 : la roue des membres n'existe pas pour un ami ou un voyageur.
const auth = useAuthStore();
const tabs = computed(() => (auth.isMember ? TABS : TABS.filter((t) => t.name !== 'Wheel')));
const active = computed(() => route?.name);
const sides = computed(() => [
  ...(props.leftTitle ? [{ key: 'left', title: props.leftTitle }] : []),
  { key: 'right', title: props.rightTitle },
]);

/** Sous 1024 px, les colonnes sont des volets (fermés au départ). */
const NARROW = '(max-width: 1023.98px)';
const narrow = ref(false);
const open = reactive({ left: false, right: false });
let mq = null;
const onMq = () => { narrow.value = Boolean(mq?.matches); };
onMounted(() => {
  mq = typeof window.matchMedia === 'function' ? window.matchMedia(NARROW) : null;
  onMq();
  mq?.addEventListener?.('change', onMq);
});
onBeforeUnmount(() => mq?.removeEventListener?.('change', onMq));

defineExpose({ open });
</script>

<style scoped>
.wp { max-width: 1360px; margin: 0 auto; padding: 24px 40px 48px; display: flex; flex-direction: column; gap: 22px; }
.wp-head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 18px; }
.wp-intro { display: flex; flex-direction: column; gap: 4px; max-width: 820px; }
.wp-title { margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 46px; line-height: 1.05; }
.wp-lead { margin: 0; font-size: 17px; color: var(--er-text-soft); }

.wp-tabs { display: flex; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.wp-tab {
  display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 16px;
  font-family: var(--er-font-display); font-weight: 600; font-size: 14px; letter-spacing: .06em;
  color: var(--er-text-soft); text-decoration: none; border-right: 1px solid var(--er-line-soft);
}
.wp-tab:last-child { border-right: 0; }
.wp-tab:hover { color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.wp-tab.is-on { background: var(--er-gold); color: var(--er-on-gold); }
.wp-tab:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }

.wp-grid { display: grid; grid-template-columns: minmax(0, 360px) minmax(0, 1fr) minmax(0, 300px); gap: 22px; align-items: start; }
.wp-left { grid-column: 1; grid-row: 1; }
.wp-center { grid-column: 2; grid-row: 1; display: flex; flex-direction: column; align-items: center; gap: 16px; padding: 20px; }
.wp-right { grid-column: 3; grid-row: 1; }
.wp-grid--team { grid-template-columns: minmax(0, 520px) minmax(0, 1fr); }
.wp-grid--team .wp-center { grid-column: 1; }
.wp-grid--team .wp-right { grid-column: 2; }
.wp-side { display: flex; flex-direction: column; gap: 14px; padding: 20px; }
.wp-side-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.wp-side-title { margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 20px; color: var(--er-gold-light); flex: 1; }
.wp-side-body { display: flex; flex-direction: column; gap: 14px; }
.wp-fold {
  display: flex; align-items: center; justify-content: space-between; width: 100%; min-height: 44px;
  padding: 0; border: 0; background: none; color: inherit; font: inherit; cursor: pointer; text-align: left;
}
.wp-fold svg { transition: transform .2s; }
.wp-fold svg.is-open { transform: rotate(180deg); }

@media (max-width: 1279.98px) {
  .wp-grid { grid-template-columns: minmax(0, 300px) minmax(0, 1fr) minmax(0, 270px); gap: 16px; }
  .wp-grid--team { grid-template-columns: minmax(0, 420px) minmax(0, 1fr); }
}
@media (max-width: 1023.98px) {
  .wp { padding: 16px 14px 36px; gap: 16px; }
  .wp-title { font-size: 32px; }
  .wp-lead { font-size: 15px; }
  .wp-tabs { width: 100%; }
  .wp-tab { flex: 1; justify-content: center; padding: 0 8px; }
  .wp-grid { display: flex; flex-direction: column; align-items: stretch; }
  .wp-center { padding: 14px 10px; }
  .wp-side { padding: 12px 16px; gap: 8px; }
  .wp-side-head { align-items: center; }
}
@media (prefers-reduced-motion: reduce) {
  .wp-fold svg { transition: none; }
}
</style>
