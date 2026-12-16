<template>
  <div class="cf" :style="{ '--cf-h': `${height}px` }">
    <span class="cf-halo" aria-hidden="true" />
    <div class="cf-fig">
      <DofusImage v-if="packSrc" class="cf-img" :src="packSrc" :fallback="packFallback" :alt="alt" :height="height" />
      <img v-else-if="repoFigure" class="cf-img cf-img--sprite" :src="repoFigure" :alt="alt" :style="{ objectPosition: figurePosition({ sex }) }" />
      <img v-else class="cf-img cf-img--head" :src="classIcon(classKey, { sex })" :alt="alt" />
    </div>
    <span class="cf-pedestal" aria-hidden="true"><span class="cf-top" /><span class="cf-front" /></span>
  </div>
</template>

<script setup>
// Un personnage de classe en pied sur son socle, en fausse 3D (spec 11, § 5.2). La figure : la
// pose d'attente du pack (homme ou femme), sinon la figure du dépôt, sinon le portrait rond.
import { computed } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { BREED_IDS, classFigure, classIcon, classLabel, figurePosition } from '@/utils/classes';
import { classHead, idle } from '@/utils/dofusAssets';

const props = defineProps({
  classKey: { type: String, required: true },
  /** 0 homme, 1 femme. */
  sex: { type: Number, default: 0 },
  height: { type: Number, default: 150 },
});

const breed = computed(() => BREED_IDS[props.classKey]);
const packSrc = computed(() => idle(breed.value, props.sex, 0));
const packFallback = computed(() => [classHead(breed.value, props.sex, 'big'), classIcon(props.classKey, { sex: props.sex })].filter(Boolean));
const repoFigure = computed(() => classFigure(props.classKey));
const alt = computed(() => `${classLabel(props.classKey)}, en pied`);
</script>

<style scoped>
.cf { position: relative; display: flex; flex-direction: column; align-items: center; width: 100%; }
.cf-halo {
  position: absolute; left: 50%; top: 46%; width: 80%; height: 90%; transform: translate(-50%, -50%); border-radius: 50%;
  background: radial-gradient(closest-side, color-mix(in srgb, var(--er-gold) 30%, transparent), color-mix(in srgb, var(--er-gold) 8%, transparent) 55%, transparent);
  pointer-events: none;
}
.cf-fig { position: relative; z-index: 2; display: flex; justify-content: center; height: var(--cf-h); margin-bottom: calc(var(--cf-h) * -.09); }
.cf-img { height: var(--cf-h); width: auto; max-width: 100%; object-fit: contain; filter: drop-shadow(0 6px 8px rgba(0, 0, 0, .55)); }
.cf-img--sprite { width: calc(var(--cf-h) * .5); object-fit: cover; }
.cf-img--head { width: calc(var(--cf-h) * .6); height: calc(var(--cf-h) * .6); margin-top: calc(var(--cf-h) * .3); border-radius: 50%; }
.cf-pedestal { position: relative; z-index: 1; width: 72%; height: calc(var(--cf-h) * .24); }
.cf-top { position: absolute; inset: 0 0 28%; clip-path: polygon(50% 0, 100% 50%, 50% 100%, 0 50%); background: linear-gradient(135deg, color-mix(in srgb, var(--er-gold) 32%, var(--er-panel-2)), var(--er-panel) 70%); }
.cf-front { position: absolute; left: 0; right: 0; bottom: 0; height: 64%; clip-path: polygon(0 12%, 50% 56%, 100% 12%, 100% 44%, 50% 100%, 0 44%); background: linear-gradient(90deg, var(--er-bg), var(--er-panel-2) 50%, var(--er-bg)); }
</style>
