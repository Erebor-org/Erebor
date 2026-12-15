<template>
  <WheelPage
    ref="pageRef"
    title="La roue des classes"
    intro="Ton prochain personnage, un reroll ou un défi : retire les classes dont tu ne veux pas et laisse la roue choisir."
    left-title="Les classes"
    right-title="La classe tirée"
  >
    <WheelStage3D
      :segments="segments"
      :highlight="d.highlight.value"
      :spin-request="d.spinRequest.value"
      :size="560"
      @done="onDone"
    />
    <div class="wc-launch">
      <ButtonRoyal size="lg" :disabled="!d.canSpin.value" @click="launch">
        Lancer la roue <kbd class="wc-kbd">Espace</kbd>
      </ButtonRoyal>
      <p class="wc-status" aria-live="polite">{{ status }}</p>
    </div>

    <template #left-meta>
      <span class="wc-count">{{ onList.length }} sur {{ WHEEL_CLASSES.length }}</span>
    </template>
    <template #left>
      <div class="wc-row">
        <ButtonRoyal variant="secondary" size="sm" :disabled="d.spinning.value" @click="setAll(true)">Toutes</ButtonRoyal>
        <ButtonRoyal variant="secondary" size="sm" :disabled="d.spinning.value" @click="setAll(false)">Aucune</ButtonRoyal>
      </div>
      <div class="wc-grid">
        <button
          v-for="c in WHEEL_CLASSES"
          :key="c.key"
          type="button"
          class="wc-tile"
          :aria-pressed="String(!off.has(c.key))"
          :title="classTitle(c)"
          :disabled="d.spinning.value"
          @click="toggle(c.key)"
        >
          <img :src="classIcon(c.key)" alt="" width="48" height="48" />
          <span>{{ c.label }}</span>
          <svg v-if="!off.has(c.key)" class="wc-ck" width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
            <path d="M5 13l4 4L19 7" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </button>
      </div>
      <p class="wc-note">Les portraits viennent du jeu. Un clic retire ou remet une classe ; ton choix reste si tu reviens plus tard.</p>
    </template>

    <template #right>
      <ClassResult :cls="shown" :can-spin="d.canSpin.value" @again="launch" />
      <div class="wc-hist">
        <span class="wc-tk">Derniers tirages</span>
        <ol v-if="d.history.value.length" class="wc-chips">
          <li v-for="(h, i) in d.history.value" :key="i" class="wc-chip">
            <img :src="classIcon(h.item.key)" alt="" width="22" height="22" />{{ h.item.label }}
          </li>
        </ol>
        <p v-else class="wc-note">Aucun tirage pour l’instant.</p>
      </div>
    </template>
  </WheelPage>
</template>

<script setup>
// La roue des classes (spec 11, § 5 ; maquette P2). Le tirage est fait par useDrawWheel avant
// l'animation ; WheelStage3D ne fait que le montrer. Les classes retirées restent sur l'appareil.
import { computed, defineAsyncComponent, reactive, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ClassResult from '@/components/roues/ClassResult.vue';
import WheelPage from '@/components/roues/WheelPage.vue';
import { useDrawWheel } from '@/composables/useDrawWheel';
import { useWheelHotkey } from '@/composables/useWheelHotkey';
import { useWheelSave } from '@/composables/useWheelSave';
import { classIcon } from '@/utils/classes';
import { HISTORY_SIZE, SAVE_KEY, WHEEL_CLASSES, classSegment, classStatus, classTitle, sanitizeClassSave } from '@/utils/wheelClasses';

// La scène Three.js n'est chargée qu'ici, à la demande.
const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const store = useWheelSave(SAVE_KEY, { version: 1, sanitize: sanitizeClassSave });
const off = reactive(new Set(store.load()?.off ?? []));
const onList = computed(() => WHEEL_CLASSES.filter((c) => !off.has(c.key)));
const segments = computed(() => onList.value.map(classSegment));
const d = useDrawWheel({ items: onList, historySize: HISTORY_SIZE });
const pageRef = ref(null);

/** Le résultat n'est montré qu'à l'arrêt de la roue. */
const shown = computed(() => (d.spinning.value ? null : d.result.value?.item ?? null));
const status = computed(() => classStatus({ count: onList.value.length, spinning: d.spinning.value, result: shown.value }));

function save() {
  store.save({ off: [...off] });
}

function toggle(key) {
  if (d.spinning.value) return;
  if (off.has(key)) off.delete(key);
  else off.add(key);
  save();
}

function setAll(on) {
  if (d.spinning.value) return;
  off.clear();
  if (!on) WHEEL_CLASSES.forEach((c) => off.add(c.key));
  save();
}

function launch() {
  d.spin();
}

function onDone(k) {
  d.onDone(k);
  // Sur téléphone, le résultat est dans un volet : on l'ouvre.
  if (pageRef.value?.open) pageRef.value.open.right = true;
}

useWheelHotkey(launch, computed(() => true));
</script>

<style scoped>
.wc-launch { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.wc-kbd {
  margin-left: 10px; padding: 1px 6px; font: 600 11px/1.6 var(--er-font-display); letter-spacing: .08em;
  border: 1px solid color-mix(in srgb, var(--er-on-gold) 45%, transparent); color: inherit; background: transparent;
}
.wc-status { margin: 0; min-height: 1.5em; font-size: 16px; color: var(--er-text-soft); text-align: center; }
.wc-count {
  padding: 1px 8px; font-size: 13px; white-space: nowrap; color: var(--er-gold-pale);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent); border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
}
.wc-row { display: flex; flex-wrap: wrap; gap: 8px; }
.wc-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.wc-tile {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; min-height: 44px; padding: 8px 4px 6px;
  background: color-mix(in srgb, var(--er-bg) 55%, transparent); border: 1px solid var(--er-line-soft);
  color: var(--er-muted); font: inherit; font-size: 12px; letter-spacing: -.01em; cursor: pointer; text-align: center;
}
.wc-tile span { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wc-tile img { width: 48px; height: 48px; border-radius: 50%; filter: grayscale(1) brightness(.6); transition: filter .2s; }
.wc-tile:hover:not(:disabled) { border-color: var(--er-gold); }
.wc-tile:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.wc-tile[aria-pressed='true'] { background: color-mix(in srgb, var(--er-red) 32%, transparent); border-color: var(--er-gold); color: var(--er-text); }
.wc-tile[aria-pressed='true'] img { filter: none; box-shadow: 0 0 0 2px var(--er-gold); }
.wc-tile:disabled { cursor: not-allowed; }
.wc-ck { position: absolute; top: 4px; right: 4px; padding: 1px; background: var(--er-gold-light); color: var(--er-on-gold); }
.wc-note { margin: 0; font-size: 14px; color: var(--er-muted); }
.wc-hist { display: flex; flex-direction: column; gap: 6px; }
.wc-tk { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.wc-chips { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.wc-chip {
  display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 0 10px; font-size: 14px; color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent); border: 1px solid var(--er-line);
}
.wc-chip img { width: 22px; height: 22px; border-radius: 50%; }

@media (max-width: 1279.98px) {
  .wc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 1023.98px) {
  .wc-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
}
@media (max-width: 420px) {
  .wc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
</style>
