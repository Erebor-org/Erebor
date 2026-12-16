<template>
  <article v-if="seat" class="tsc" :class="{ 'is-chosen': seat.chosen, 'is-drawing': drawing, 'is-new': fresh }" :aria-label="`Place ${index + 1} : ${info.label}`">
    <span class="tsc-no" aria-hidden="true">{{ index + 1 }}</span>
    <ClassFigure :class-key="seat.cls" :sex="seat.sex" :height="figHeight" class="tsc-fig" />
    <span class="tsc-badge" :class="{ 'is-drawn': !seat.chosen }">{{ seat.chosen ? 'Choisie' : 'Tirée' }}</span>
    <h4 class="tsc-name">{{ info.label }}</h4>
    <p class="tsc-title">{{ info.title }}</p>
    <ClassStars :stars="info.stars" />
    <div class="tsc-el">
      <ElementChip :element="element.key" interactive :class="{ 'is-flip': flip }" :disabled="disabled" @click="$emit('cycleElement')" />
      <span class="tsc-el-note">{{ element.note }}</span>
    </div>
    <ul class="tsc-roles" aria-label="Rôles">
      <li v-for="r in info.roles" :key="r"><RoleBadge :role="r" size="sm" /></li>
    </ul>
    <div class="tsc-actions">
      <button v-if="withSheet" type="button" class="tsc-btn" :aria-label="`Fiche du ${info.label}`" @click="$emit('sheet', $event)">Fiche</button>
      <button type="button" class="tsc-btn tsc-sex" :aria-label="`Changer d’apparence (${seat.sex === 1 ? 'femme' : 'homme'})`" title="Changer d’apparence" @click="$emit('toggleSex')">{{ seat.sex === 1 ? '♀' : '♂' }}</button>
      <button v-if="seat.chosen" type="button" class="tsc-btn" :disabled="disabled" @click="$emit('remove')">Retirer</button>
      <template v-else>
        <button type="button" class="tsc-btn" :disabled="disabled || !canReroll" @click="$emit('reroll')">Relancer</button>
        <button type="button" class="tsc-btn tsc-x" :disabled="disabled" :aria-label="`Vider la place ${index + 1}`" @click="$emit('remove')">✕</button>
      </template>
    </div>
  </article>
  <article v-else class="tsc tsc--empty" :class="{ 'is-next': next, 'is-drawing': drawing }" :aria-label="`Place ${index + 1} : à tirer`">
    <span class="tsc-no" aria-hidden="true">{{ index + 1 }}</span>
    <span class="tsc-q" aria-hidden="true">?</span>
    <p class="tsc-wait">Tirée par la roue</p>
    <button type="button" class="tsc-btn" :disabled="disabled" @click="$emit('choose', $event)">ou je la choisis</button>
  </article>
</template>

<script setup>
// Une place de l'équipe (spec 11, § 5.2) : le personnage en pied sur son socle (sexe tiré au
// tirage, ♂/♀ change l'affichage), la classe, son titre, ses étoiles, son élément (un clic passe
// au suivant), ses trois rôles, et « Relancer » ou « Retirer ». Une place vide montre un « ? ».
import { computed, ref, watch } from 'vue';
import ClassFigure from '@/components/roues/ClassFigure.vue';
import ClassStars from '@/components/roues/ClassStars.vue';
import ElementChip from '@/components/roues/ElementChip.vue';
import RoleBadge from '@/components/roues/RoleBadge.vue';
import { classInfo } from '@/utils/classRoles';
import { slotElement } from '@/utils/teamState';

const props = defineProps({
  seat: { type: Object, default: null },
  index: { type: Number, required: true },
  tier: { type: String, default: 'leveling' },
  /** La place est en cours de tirage (cerclée d'or). */
  drawing: { type: Boolean, default: false },
  /** La prochaine place à tirer (pointillés dorés qui pulsent). */
  next: { type: Boolean, default: false },
  /** Le personnage vient d'arriver (la pièce de l'élément se retourne). */
  fresh: { type: Boolean, default: false },
  canReroll: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  withSheet: { type: Boolean, default: true },
  figHeight: { type: Number, default: 150 },
});
defineEmits(['reroll', 'remove', 'toggleSex', 'cycleElement', 'sheet', 'choose']);

const info = computed(() => classInfo(props.seat?.cls) ?? { label: '', title: '', stars: 0, roles: [] });
const element = computed(() => (props.seat ? slotElement(props.seat, props.tier) : { key: null, note: '' }));

// La pièce se retourne quand l'élément change (sauf au premier affichage).
const flip = ref(false);
watch(() => element.value.key, (k, old) => {
  if (old === undefined || k === old) return;
  flip.value = false;
  requestAnimationFrame(() => { flip.value = true; });
});
</script>

<style scoped>
.tsc {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 12px 10px 12px;
  border: 1px solid var(--er-line); background: linear-gradient(180deg, color-mix(in srgb, var(--er-panel-2) 80%, transparent), color-mix(in srgb, var(--er-bg) 80%, transparent));
  text-align: center; min-width: 0;
}
.tsc.is-chosen { border-color: var(--er-gold); }
.tsc.is-drawing { box-shadow: 0 0 0 2px var(--er-gold-light), 0 0 18px color-mix(in srgb, var(--er-gold) 45%, transparent); }
.tsc.is-new { animation: tsc-in .5s ease-out both; }
.tsc-no {
  position: absolute; top: 8px; left: 8px; display: grid; place-items: center; width: 26px; height: 26px; z-index: 3;
  font: 700 14px/1 var(--er-font-display); color: var(--er-on-gold); background: var(--er-gold);
}
.tsc-fig { margin-top: 4px; }
.tsc-badge { padding: 1px 8px; font-size: 12px; font-weight: 700; color: var(--er-on-gold); background: var(--er-gold-light); }
.tsc-badge.is-drawn { color: var(--er-text); background: color-mix(in srgb, var(--er-state-partant) 22%, var(--er-bg)); border: 1px solid var(--er-state-partant); }
.tsc-name { margin: 2px 0 0; font-family: var(--er-font-display); font-weight: 700; font-size: 19px; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.tsc-title { margin: -4px 0 0; font-size: 12px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.tsc-el { display: flex; flex-direction: column; align-items: center; gap: 2px; }
.tsc-el-note { font-size: 12px; color: var(--er-muted); }
.tsc-roles { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; justify-content: center; gap: 4px; }
.tsc-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px; margin-top: auto; padding-top: 4px; }
.tsc-btn {
  min-height: 40px; min-width: 40px; padding: 0 10px; font: inherit; font-size: 14px; color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent); border: 1px solid var(--er-line); cursor: pointer;
}
.tsc-btn:hover:not(:disabled) { border-color: var(--er-gold); color: var(--er-gold-pale); }
.tsc-btn:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.tsc-btn:disabled { cursor: not-allowed; opacity: .5; }
.tsc-sex { font-size: 16px; }
:deep(.is-flip) { animation: tsc-flip .45s ease-out; }

.tsc--empty { justify-content: center; min-height: 300px; border-style: dashed; border-color: color-mix(in srgb, var(--er-gold) 30%, transparent); background: color-mix(in srgb, var(--er-bg) 40%, transparent); }
.tsc--empty.is-next { border-color: var(--er-gold-light); animation: tsc-pulse 2.2s ease-in-out infinite; }
.tsc--empty:not(.is-next) { opacity: .7; }
.tsc-q { font: 700 56px/1 var(--er-font-display); color: color-mix(in srgb, var(--er-gold) 55%, transparent); }
.tsc-wait { margin: 0; font-size: 14px; color: var(--er-muted); }

@keyframes tsc-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
@keyframes tsc-flip { 0% { transform: rotateY(90deg); } 100% { transform: rotateY(0); } }
@keyframes tsc-pulse {
  0%, 100% { box-shadow: 0 0 0 0 color-mix(in srgb, var(--er-gold) 0%, transparent); }
  50% { box-shadow: 0 0 14px 0 color-mix(in srgb, var(--er-gold) 35%, transparent); }
}
@media (prefers-reduced-motion: reduce) {
  .tsc.is-new, :deep(.is-flip), .tsc--empty.is-next { animation: none; }
}
</style>
