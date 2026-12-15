<template>
  <div v-if="cls" :key="cls.key" class="cr">
    <div class="cr-stage">
      <span class="cr-plate">{{ cls.label }}</span>
      <span class="cr-halo" aria-hidden="true" />
      <div class="cr-fig">
        <DofusImage v-if="packSrc" class="cr-img" :src="packSrc" :fallback="packFallback" :alt="alt" :height="FIG_H" loading="eager" />
        <img v-else-if="repoFigure" class="cr-img cr-img--sprite" :src="repoFigure" :alt="alt" :style="{ objectPosition: figurePosition({ sex }) }" />
        <img v-else class="cr-img cr-img--head" :src="classIcon(cls.key, { sex })" :alt="alt" />
      </div>
      <span class="cr-pedestal" aria-hidden="true"><span class="cr-top" /><span class="cr-front" /></span>
    </div>
    <p class="cr-line">{{ classTitle(cls) }}</p>
    <div class="cr-actions">
      <ButtonRoyal variant="secondary" size="sm" :aria-pressed="String(sex === 1)" @click="sex = sex === 1 ? 0 : 1">
        Changer d’apparence
      </ButtonRoyal>
      <ButtonRoyal size="sm" :disabled="!canSpin" @click="$emit('again')">Relancer</ButtonRoyal>
    </div>
  </div>
  <p v-else class="cr-empty">Lance la roue : la classe tirée apparaîtra ici, en pied sur son socle.</p>
</template>

<script setup>
// La classe tirée (spec 11, § 5) : en pied sur son socle (fausse 3D), la plaque à son nom, et
// « Changer d'apparence » : l'autre apparence de la classe (affichage seulement : le tirage
// ne change pas). Le libellé reste neutre, il ne nomme pas l'apparence montrée.
// La figure : la pose d'attente du pack, sinon la figure du dépôt (classFigure), sinon le portrait.
import { computed, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { classFigure, classIcon, figurePosition } from '@/utils/classes';
import { classHead, idle } from '@/utils/dofusAssets';
import { classTitle } from '@/utils/wheelClasses';

const FIG_H = 260;

const props = defineProps({
  /** Une entrée de WHEEL_CLASSES, ou null (rien de tiré, ou la roue tourne). */
  cls: { type: Object, default: null },
  canSpin: { type: Boolean, default: false },
});
defineEmits(['again']);

const sex = ref(0);
watch(() => props.cls?.key, () => { sex.value = 0; });

const packSrc = computed(() => (props.cls ? idle(props.cls.breedId, sex.value, 0) : null));
const packFallback = computed(() => [classHead(props.cls?.breedId, sex.value, 'big'), classIcon(props.cls?.key, { sex: sex.value })].filter(Boolean));
const repoFigure = computed(() => (props.cls ? classFigure(props.cls.key) : null));
const alt = computed(() => (props.cls ? `${props.cls.label}, en pied` : ''));
</script>

<style scoped>
.cr { display: flex; flex-direction: column; align-items: center; gap: 8px; animation: cr-in .5s ease-out both; }
.cr-stage { position: relative; display: flex; flex-direction: column; align-items: center; width: 100%; max-width: 280px; }
.cr-plate {
  position: relative; z-index: 3; display: inline-flex; align-items: center; min-height: 40px; padding: 0 22px; margin-bottom: 6px;
  background: linear-gradient(180deg, var(--er-panel-2), var(--er-bg)); border: 2px solid var(--er-gold);
  font-family: var(--er-font-display); font-weight: 700; font-size: 20px; color: var(--er-gold-pale);
  box-shadow: var(--er-shadow-panel);
}
.cr-halo {
  position: absolute; left: 50%; top: 52%; width: 220px; height: 280px; transform: translate(-50%, -50%); border-radius: 50%;
  background: radial-gradient(closest-side, color-mix(in srgb, var(--er-gold) 40%, transparent), color-mix(in srgb, var(--er-gold) 12%, transparent) 55%, transparent);
  pointer-events: none;
}
.cr-fig { position: relative; z-index: 2; display: flex; justify-content: center; height: 260px; margin-bottom: -22px; }
.cr-img { height: 260px; width: auto; max-width: 100%; object-fit: contain; filter: drop-shadow(0 8px 10px rgba(0, 0, 0, .55)); transform-origin: 50% 92%; animation: cr-breathe 3.4s 1s ease-in-out infinite; }
.cr-img--sprite { width: 130px; object-fit: cover; }
.cr-img--head { width: 140px; height: 140px; margin-top: 90px; border-radius: 50%; }
.cr-pedestal { position: relative; z-index: 1; width: 72%; height: 64px; }
.cr-top { position: absolute; inset: 0 0 18px; clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%); background: linear-gradient(135deg, color-mix(in srgb, var(--er-gold) 32%, var(--er-panel-2)), var(--er-panel) 70%); }
.cr-top::after { content: ''; position: absolute; inset: 14% 18%; clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%); background: color-mix(in srgb, var(--er-gold) 22%, transparent); }
.cr-front { position: absolute; left: 0; right: 0; bottom: 0; height: 41px; clip-path: polygon(0 12%, 50% 56%, 100% 12%, 100% 44%, 50% 100%, 0 44%); background: linear-gradient(90deg, var(--er-bg), var(--er-panel-2) 50%, var(--er-bg)); }
.cr-line { margin: 0; font-size: 15px; color: var(--er-text-soft); text-align: center; }
.cr-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 4px; }
.cr-empty {
  display: grid; place-items: center; min-height: 300px; margin: 0; padding: 20px; text-align: center;
  color: var(--er-muted); border: 1px dashed var(--er-line);
}
@keyframes cr-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
@keyframes cr-breathe {
  0%, 100% { transform: scale(1, 1); }
  50% { transform: scale(1.012, 1.026) translateY(-2px); }
}
@media (prefers-reduced-motion: reduce) {
  .cr, .cr-img { animation: none; }
}
</style>
