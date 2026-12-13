<template>
  <div ref="root" class="br" :class="[`br--cols-${columns}`, `br--flow-${flow}`]">
    <ul class="br-list" :aria-label="ariaLabel" :style="listStyle">
      <li v-for="item in items" :key="item.key" class="br-item">
        <component
          :is="interactive ? 'button' : 'div'"
          :type="interactive ? 'button' : undefined"
          :tabindex="interactive ? undefined : 0"
          class="br-row"
          :class="{ 'is-active': item.active, 'is-interactive': interactive, 'has-position': hasPositions }"
          :style="{ '--br-label': labelWidth }"
          :aria-pressed="interactive ? (item.active ? 'true' : 'false') : undefined"
          :aria-describedby="tipItem?.key === item.key ? tipId : undefined"
          @click="interactive && $emit('select', item)"
          @mouseenter="show(item, $event.currentTarget)"
          @mouseleave="hide"
          @focus="show(item, $event.currentTarget)"
          @blur="hide"
        >
          <span v-if="hasPositions" class="br-pos">{{ item.position }}</span>
          <span class="br-visual" aria-hidden="true">
            <img v-if="item.img" :src="item.img" alt="" class="br-img" :class="{ 'is-round': round }" />
            <span v-else-if="item.pill" class="br-pill">{{ item.pill }}</span>
          </span>
          <span class="br-label">
            <span class="br-name">{{ item.label }}</span>
            <span v-if="item.sub" class="br-sub">{{ item.sub }}</span>
          </span>
          <span class="br-track" aria-hidden="true">
            <span class="br-fill" :style="{ width: `${width(item)}%` }"></span>
          </span>
          <span class="br-value">
            <strong>{{ item.valueText ?? item.count }}</strong>
            <span v-if="item.pct !== undefined && item.pct !== null" class="br-pct">{{ item.pct }} %</span>
          </span>
        </component>
      </li>
    </ul>
    <ChartTooltip
      :id="tipId"
      :visible="!!tipItem"
      :title="tipItem?.tip?.title ?? tipItem?.label ?? ''"
      :lines="tipItem?.tip?.lines ?? []"
      :left="tipPos.left"
      :top="tipPos.top"
    />
  </div>
</template>

<script setup>
// Barres horizontales (spec 07) : visuel (logo, portrait, « B3 »), libellé, barre fine or aux bouts
// arrondis partant de la ligne de base, effectif et pourcentage écrits en couleur de texte.
// Bulle au survol et au focus clavier. interactive : chaque ligne est un bouton (filtre).
// Une barre fait max = 100 % de la piste ; le pourcentage, lui, est celui que fournit l'appelant.
import { computed, reactive, ref, useId } from 'vue';
import ChartTooltip from './ChartTooltip.vue';

const props = defineProps({
  /** [{ key, label, sub?, count, pct?, valueText?, img?, pill?, position?, active?, tip?: { title, lines } }] */
  items: { type: Array, required: true },
  ariaLabel: { type: String, required: true },
  interactive: { type: Boolean, default: false },
  columns: { type: Number, default: 1 },
  /** Deux colonnes : 'column' remplit la 1re colonne puis la 2e ; 'row' alterne. */
  flow: { type: String, default: 'column' },
  labelWidth: { type: String, default: '9rem' },
  round: { type: Boolean, default: true },
});
defineEmits(['select']);

const root = ref(null);
const tipId = `br-tip-${useId()}`;
const tipItem = ref(null);
const tipPos = reactive({ left: '0px', top: '0px' });

const max = computed(() => Math.max(1, ...props.items.map((i) => i.count)));
const hasPositions = computed(() => props.items.some((i) => i.position !== undefined));
const width = (item) => (100 * item.count) / max.value;
const listStyle = computed(() => (props.columns > 1 && props.flow === 'column'
  ? { gridTemplateRows: `repeat(${Math.ceil(props.items.length / props.columns)}, auto)` }
  : {}));

function show(item, el) {
  if (!item.tip || !root.value || !el) return;
  const box = root.value.getBoundingClientRect();
  const track = el.querySelector('.br-track')?.getBoundingClientRect() ?? el.getBoundingClientRect();
  const row = el.getBoundingClientRect();
  tipPos.left = `${Math.round(track.left - box.left + track.width / 2)}px`;
  tipPos.top = `${Math.round(row.top - box.top)}px`;
  tipItem.value = item;
}
function hide() {
  tipItem.value = null;
}
</script>

<style scoped>
.br { position: relative; }
.br-list {
  display: grid;
  gap: 2px 36px;
  margin: 0;
  padding: 0;
  list-style: none;
}
.br--cols-2 .br-list { grid-template-columns: repeat(2, minmax(0, 1fr)); }
.br--cols-2.br--flow-column .br-list { grid-auto-flow: column; }
.br-item { min-width: 0; }
.br-row {
  display: grid;
  grid-template-columns: 34px var(--br-label) minmax(0, 1fr) auto;
  align-items: center;
  gap: 12px;
  width: 100%;
  min-height: 44px;
  padding: 4px 8px;
  border: 0;
  background: transparent;
  color: var(--er-text);
  font: inherit;
  text-align: left;
}
.br-row.has-position { grid-template-columns: 22px 34px var(--br-label) minmax(0, 1fr) auto; }
.br-row.is-interactive { cursor: pointer; }
.br-row:hover,
.br-row:focus-visible { background: color-mix(in srgb, var(--er-gold) 9%, transparent); }
.br-row:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.br-row.is-active { background: color-mix(in srgb, var(--er-gold) 16%, transparent); box-shadow: inset 2px 0 0 var(--er-gold); }
.br-pos { font-family: var(--er-font-display); color: var(--er-gold-light); text-align: center; }
.br-visual { display: grid; place-items: center; width: 34px; height: 34px; }
.br-img { width: 34px; height: 34px; object-fit: contain; }
.br-img.is-round { border-radius: 50%; object-fit: cover; }
.br-pill {
  min-width: 34px;
  padding: 2px 0;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  font-family: var(--er-font-display);
  font-size: 13px;
  text-align: center;
  color: var(--er-gold-pale);
}
.br-label { display: flex; flex-direction: column; min-width: 0; line-height: 1.15; }
.br-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.br-sub { font-size: 12px; color: var(--er-faint); }
.br-track {
  height: 14px;
  background: rgba(0, 0, 0, .35);
  border-radius: 0 4px 4px 0;
  overflow: hidden;
}
.br-fill {
  display: block;
  height: 100%;
  min-width: 0;
  background: var(--er-chart-qty);
  border-radius: 0 4px 4px 0;
}
.br-value {
  min-width: 4.5rem;
  text-align: right;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}
.br-pct { margin-left: 6px; color: var(--er-faint); }

@media (max-width: 900px) {
  .br--cols-2 .br-list,
  .br--cols-2.br--flow-column .br-list { grid-template-columns: minmax(0, 1fr); grid-template-rows: none !important; grid-auto-flow: row; }
}
@media (max-width: 480px) {
  .br-row { gap: 8px; padding: 4px 2px; grid-template-columns: 30px minmax(0, 7rem) minmax(0, 1fr) auto; }
  .br-row.has-position { grid-template-columns: 16px 30px minmax(0, 6rem) minmax(0, 1fr) auto; }
  .br-visual, .br-img { width: 30px; height: 30px; }
  .br-value { min-width: 0; }
}
</style>
