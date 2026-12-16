<template>
  <div ref="root" class="ers" :class="{ 'is-open': open, 'is-disabled': disabled }">
    <button
      :id="id"
      ref="trigger"
      type="button"
      role="combobox"
      class="ers-trigger"
      :class="triggerClass"
      :disabled="disabled"
      aria-haspopup="listbox"
      :aria-expanded="open ? 'true' : 'false'"
      :aria-controls="listId"
      :aria-label="ariaLabel || undefined"
      :aria-labelledby="ariaLabelledby || undefined"
      :aria-activedescendant="open && !searchable && active >= 0 ? optionId(active) : undefined"
      :aria-invalid="invalid ? 'true' : undefined"
      @click="toggle"
      @keydown="onTriggerKey"
    >
      <span class="ers-value" :class="{ 'is-placeholder': !current }">{{ current ? current.label : placeholder }}</span>
      <span class="ers-caret" aria-hidden="true" />
    </button>
    <!-- Garde la validation native du formulaire (« required ») sans montrer de menu natif. -->
    <input
      v-if="required"
      class="ers-native"
      tabindex="-1"
      aria-hidden="true"
      :value="current ? String(current.value) : ''"
      required
      @invalid.prevent="onInvalid"
    />

    <Teleport :to="layer">
      <div
        v-if="open"
        ref="pop"
        class="ers-pop"
        :class="{ 'is-up': placement === 'up', 'ers-pop--parchment': tone === 'parchment' }"
        @keydown="onListKey"
      >
        <div v-if="searchable" class="ers-search">
          <input
            ref="searchInput"
            v-model="query"
            type="search"
            class="ers-search-input"
            placeholder="Chercher…"
            role="combobox"
            aria-autocomplete="list"
            aria-expanded="true"
            :aria-controls="listId"
            :aria-activedescendant="active >= 0 ? optionId(active) : undefined"
            :aria-label="`Chercher dans ${ariaLabel || 'la liste'}`"
          />
        </div>
        <ul :id="listId" ref="list" role="listbox" class="ers-list" :aria-label="ariaLabel || undefined" :aria-labelledby="ariaLabel ? undefined : ariaLabelledby || id || undefined">
          <template v-for="(opt, i) in visible" :key="`${opt.group ?? ''}-${String(opt.value)}`">
            <li v-if="opt.group && opt.group !== visible[i - 1]?.group" class="ers-group" role="presentation">{{ opt.group }}</li>
            <li
              :id="optionId(i)"
              role="option"
              class="ers-option"
              :class="{ 'is-active': i === active, 'is-selected': isSelected(opt) }"
              :aria-selected="isSelected(opt) ? 'true' : 'false'"
              :aria-disabled="opt.disabled ? 'true' : undefined"
              @pointerenter="active = i"
              @mousedown.prevent
              @click="choose(opt)"
            >
              <span class="ers-mark" aria-hidden="true" />
              <span class="ers-label">{{ opt.label }}<span v-if="opt.hint" class="ers-hint">{{ opt.hint }}</span></span>
            </li>
          </template>
          <li v-if="!visible.length" class="ers-empty" role="presentation">Aucun résultat</li>
        </ul>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
// Le menu déroulant du site (thème Royaume) : un bouton et une liste dessinés aux tokens, à la
// place du <select> natif dont la liste ouverte suit le système. Clavier comme un select
// (flèches, Début, Fin, Entrée, Échap, lettres), recherche au-delà de 12 options.
// La liste est téléportée dans <body> : un panneau à défilement ou à « overflow » ne la coupe pas.
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { layerTarget, placePopover, uid } from './popover';

const props = defineProps({
  modelValue: { type: [String, Number, Boolean, null], default: null },
  /** [{ value, label, disabled?, hint?, group? }] */
  options: { type: Array, default: () => [] },
  placeholder: { type: String, default: 'Choisir…' },
  id: { type: String, default: undefined },
  ariaLabel: { type: String, default: '' },
  ariaLabelledby: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  required: { type: Boolean, default: false },
  /** true / false, ou null : automatique au-delà de 12 options. */
  search: { type: Boolean, default: null },
  /** « parchment » sur les fiches du registre (papier clair, encre). */
  tone: { type: String, default: 'dark' },
  /** Classes du bouton (ex. « pf-select », « er-stone-in tool-input ») pour garder la taille d'origine. */
  triggerClass: { type: [String, Array, Object], default: 'pf-select' },
});
const emit = defineEmits(['update:modelValue', 'change']);

const root = ref(null);
const trigger = ref(null);
const pop = ref(null);
const list = ref(null);
const searchInput = ref(null);
const open = ref(false);
const active = ref(-1);
const query = ref('');
const invalid = ref(false);
const placement = ref('down');
const layer = ref('body');
const listId = uid('ers-list');

// « Aucune valeur » : null, undefined et '' se valent (l'option « Tous… » d'un filtre).
const same = (a, b) => String(a ?? '') === String(b ?? '');
const current = computed(() => props.options.find((o) => same(o.value, props.modelValue)) ?? null);
const searchable = computed(() => (props.search === null ? props.options.length > 12 : props.search));
const fold = (s) => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
const visible = computed(() => {
  const q = fold(query.value.trim());
  return q ? props.options.filter((o) => fold(o.label).includes(q) || fold(o.hint ?? '').includes(q)) : props.options;
});
const isSelected = (opt) => same(opt.value, props.modelValue);
const optionId = (i) => `${listId}-${i}`;

function place() {
  placement.value = placePopover(trigger.value, pop.value, { minWidth: 180, maxHeight: 320 });
}

function firstEnabled(from, step) {
  const n = visible.value.length;
  for (let i = from, k = 0; k < n; i += step, k += 1) {
    const j = ((i % n) + n) % n;
    if (!visible.value[j].disabled) return j;
  }
  return -1;
}

async function show() {
  if (props.disabled || open.value) return;
  query.value = '';
  open.value = true;
  const selected = visible.value.findIndex(isSelected);
  active.value = selected >= 0 ? selected : firstEnabled(0, 1);
  await nextTick();
  place();
  if (searchable.value) searchInput.value?.focus();
  scrollActive();
  window.addEventListener('scroll', onScroll, true);
  window.addEventListener('resize', place);
  document.addEventListener('pointerdown', onOutside, true);
}

function hide(focus = true) {
  if (!open.value) return;
  open.value = false;
  window.removeEventListener('scroll', onScroll, true);
  window.removeEventListener('resize', place);
  document.removeEventListener('pointerdown', onOutside, true);
  if (focus) trigger.value?.focus();
}

const toggle = () => (open.value ? hide() : show());

function choose(opt) {
  if (!opt || opt.disabled) return;
  invalid.value = false;
  if (!same(opt.value, props.modelValue)) {
    emit('update:modelValue', opt.value);
    emit('change', opt.value);
  }
  hide();
}

function scrollActive() {
  nextTick(() => list.value?.querySelector('.is-active')?.scrollIntoView?.({ block: 'nearest' }));
}

function move(step) {
  if (!visible.value.length) return;
  active.value = firstEnabled(active.value < 0 ? (step > 0 ? 0 : visible.value.length - 1) : active.value + step, step);
  scrollActive();
}

let typed = '';
let typedAt = 0;
function typeAhead(key) {
  const now = Date.now();
  typed = now - typedAt > 700 ? key : typed + key;
  typedAt = now;
  const q = fold(typed);
  const start = active.value + (typed.length === 1 ? 1 : 0);
  const n = visible.value.length;
  for (let k = 0; k < n; k += 1) {
    const j = (start + k) % n;
    if (!visible.value[j].disabled && fold(visible.value[j].label).startsWith(q)) {
      active.value = j;
      scrollActive();
      return true;
    }
  }
  return false;
}

function onTriggerKey(e) {
  const keys = { ArrowDown: 1, ArrowUp: -1 };
  if (!open.value) {
    if (e.key in keys || e.key === 'Enter' || e.key === ' ') {
      e.preventDefault();
      e.stopPropagation();
      show();
    } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) {
      // Comme un select fermé : une lettre choisit directement l'option suivante qui commence ainsi.
      const before = active.value;
      active.value = Math.max(0, props.options.findIndex(isSelected));
      if (typeAhead(e.key)) choose(visible.value[active.value]);
      else active.value = before;
    }
    return;
  }
  onListKey(e);
}

function onListKey(e) {
  const inSearch = e.target === searchInput.value;
  if (['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight', 'Home', 'End', 'Enter', ' '].includes(e.key)) e.stopPropagation();
  switch (e.key) {
    case 'ArrowDown': e.preventDefault(); move(1); break;
    case 'ArrowUp': e.preventDefault(); move(-1); break;
    case 'Home': if (!inSearch) { e.preventDefault(); active.value = firstEnabled(0, 1); scrollActive(); } break;
    case 'End': if (!inSearch) { e.preventDefault(); active.value = firstEnabled(visible.value.length - 1, -1); scrollActive(); } break;
    case 'Enter': e.preventDefault(); choose(visible.value[active.value]); break;
    case ' ': if (!inSearch) { e.preventDefault(); choose(visible.value[active.value]); } break;
    case 'Escape': e.preventDefault(); e.stopPropagation(); hide(); break;
    case 'Tab': hide(false); break;
    default:
      if (!inSearch && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) typeAhead(e.key);
  }
}

function onOutside(e) {
  if (root.value?.contains(e.target) || pop.value?.contains(e.target)) return;
  hide(false);
}
function onScroll(e) {
  if (pop.value?.contains(e.target)) return;
  place();
}
function onInvalid() {
  invalid.value = true;
  trigger.value?.focus();
}

watch(query, () => { active.value = firstEnabled(0, 1); nextTick(place); });
onMounted(() => { layer.value = layerTarget(root.value); });
watch(() => props.disabled, (d) => d && hide(false));
onBeforeUnmount(() => hide(false));

defineExpose({ focus: () => trigger.value?.focus(), open: show, close: hide });
</script>

<style>
/* Hors `scoped` : la liste vit dans <body>. Préfixe `ers-`. */
.ers { position: relative; display: block; min-width: 0; }
:where(.ers-trigger, .erd-trigger) { font: inherit; color: inherit; }
.ers-trigger {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  text-align: left;
  cursor: pointer;
}
.ers-trigger:disabled { cursor: not-allowed; opacity: .55; }
.ers-trigger[aria-invalid='true'] { border-color: var(--er-red-bright); }
.ers-value { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.ers-value.is-placeholder { color: var(--er-faint); }
/* Le chevron : un petit losange ouvert, l'ornement du thème. */
.ers-caret {
  flex: none;
  width: 8px;
  height: 8px;
  margin: -4px 2px 0 0;
  border-right: 2px solid var(--er-gold);
  border-bottom: 2px solid var(--er-gold);
  transform: rotate(45deg);
  transition: transform .15s ease;
}
.ers.is-open .ers-caret { transform: rotate(-135deg); margin-top: 4px; }
.ers-native {
  position: absolute;
  left: 50%;
  bottom: 0;
  width: 1px;
  height: 1px;
  opacity: 0;
  pointer-events: none;
}

.ers-pop {
  position: fixed;
  z-index: 1200;
  display: flex;
  flex-direction: column;
  background: var(--er-panel);
  border: 1px solid var(--er-gold);
  box-shadow: 0 18px 40px rgba(0, 0, 0, .6), 0 0 0 1px rgba(0, 0, 0, .4);
  font-family: var(--er-font-body);
  color: var(--er-text);
}
[data-theme='royaume'] .ers-pop {
  background: linear-gradient(165deg, rgba(42, 21, 24, .97), rgba(23, 12, 14, .98)), var(--er-panel);
}
/* Les équerres dorées, signature des panneaux. */
.ers-pop::before,
.ers-pop::after {
  content: '';
  position: absolute;
  width: 10px;
  height: 10px;
  pointer-events: none;
  border-color: var(--er-gold-light);
  border-style: solid;
}
.ers-pop::before { top: -3px; left: -3px; border-width: 2px 0 0 2px; }
.ers-pop::after { bottom: -3px; right: -3px; border-width: 0 2px 2px 0; }
.ers-search { padding: 8px; border-bottom: 1px solid var(--er-line-soft); }
.ers-search-input {
  width: 100%;
  min-height: 38px;
  padding: 0 10px;
  font: inherit;
  font-size: 15px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  border: 1px solid var(--er-line);
  border-radius: 0;
}
.ers-search-input:focus-visible { outline: 2px solid var(--ring); outline-offset: 0; }
.ers-list { min-height: 0; margin: 0; padding: 4px 0; list-style: none; overflow-y: auto; overscroll-behavior: contain; }
.ers-group {
  padding: 10px 14px 4px;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: .2em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.ers-option {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 40px;
  padding: 6px 14px;
  font-size: 15px;
  line-height: 1.3;
  cursor: pointer;
}
.ers-option.is-active { background: var(--er-panel-2); box-shadow: inset 2px 0 0 var(--er-gold); }
.ers-option.is-selected { color: var(--er-gold-pale); }
.ers-option[aria-disabled='true'] { color: var(--er-faint); cursor: not-allowed; }
.ers-mark {
  flex: none;
  width: 8px;
  height: 8px;
  border: 1px solid var(--er-line);
  transform: rotate(45deg);
}
.ers-option.is-selected .ers-mark { background: var(--er-gold); border-color: var(--er-gold); }
.ers-label { flex: 1; min-width: 0; }
.ers-hint { display: block; font-size: 13px; color: var(--er-faint); }
.ers-empty { padding: 12px 14px; font-size: 14px; color: var(--er-faint); }
/* Sur le parchment des fiches : papier et encre, identiques dans tous les thèmes. */
.ers-pop--parchment,
[data-theme='royaume'] .ers-pop--parchment { background: var(--er-parchment); border-color: var(--er-parchment-line); color: var(--er-ink); box-shadow: 0 14px 30px rgba(0, 0, 0, .45); }
.ers-pop--parchment::before, .ers-pop--parchment::after { border-color: var(--er-ink-gold); }
.ers-pop--parchment .ers-option.is-active { background: var(--er-parchment-light); box-shadow: inset 2px 0 0 var(--er-ink-red); }
.ers-pop--parchment .ers-option.is-selected { color: var(--er-ink-red); font-weight: 700; }
.ers-pop--parchment .ers-mark { border-color: var(--er-parchment-line); }
.ers-pop--parchment .ers-option.is-selected .ers-mark { background: var(--er-ink-red); border-color: var(--er-ink-red); }
.ers-pop--parchment .ers-hint, .ers-pop--parchment .ers-empty { color: var(--er-ink-muted); }
.ers-pop--parchment .ers-group { color: var(--er-ink-gold); }
.ers-pop--parchment .ers-search { border-color: var(--er-parchment-line); }
.ers-pop--parchment .ers-search-input { background: var(--er-parchment-light); border-color: var(--er-parchment-line); color: var(--er-ink); }
@media (prefers-reduced-motion: reduce) {
  .ers-caret { transition: none; }
}
</style>
