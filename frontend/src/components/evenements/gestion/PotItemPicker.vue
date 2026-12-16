<template>
  <div class="pip">
    <label :for="inputId" class="pf-label">Objets</label>
    <div class="pip-field">
      <input
        :id="inputId"
        v-model="query"
        type="text"
        class="pf-input pip-input"
        role="combobox"
        autocomplete="off"
        spellcheck="false"
        maxlength="80"
        placeholder="Chercher un objet du jeu : coiffe bou, wabbit…"
        :disabled="disabled || full"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="listId"
        :aria-activedescendant="active >= 0 ? `${listId}-${active}` : undefined"
        aria-autocomplete="list"
        :aria-describedby="`${inputId}-help`"
        @input="onInput"
        @keydown.down.prevent="move(1)"
        @keydown.up.prevent="move(-1)"
        @keydown.enter.prevent="chooseActive"
        @keydown.esc="close"
        @blur="onBlur"
      />
      <ul v-show="open" :id="listId" class="pip-list" role="listbox" aria-label="Objets du jeu">
        <li
          v-for="(option, i) in options"
          :id="`${listId}-${i}`"
          :key="option.key"
          role="option"
          class="pip-option"
          :class="{ 'is-active': i === active, 'pip-option--free': !option.id }"
          :aria-selected="i === active ? 'true' : 'false'"
          @mousedown.prevent="choose(option)"
        >
          <span class="pip-icon" aria-hidden="true">
            <DofusImage v-if="option.image" :src="serverImg(option.image)" alt="" width="32" height="32" placeholder />
            <span v-else class="pip-free">+</span>
          </span>
          <span class="pip-name">
            {{ option.id ? option.name : `Ajouter « ${option.name} » comme lot libre` }}
            <small v-if="option.type" class="pip-sub">{{ option.type }}</small>
          </span>
        </li>
      </ul>
    </div>
    <p :id="`${inputId}-help`" class="eg-help">
      {{ full ? `${MAX} objets au plus.` : 'Choisis un objet dans la liste, ou ajoute un lot libre (« Un tour en donjon »).' }}
    </p>

    <ul v-if="modelValue.length" class="pip-chosen" aria-label="Objets de la cagnotte">
      <li v-for="(item, i) in modelValue" :key="item.id ? `id-${item.id}` : `free-${i}`" class="pip-item">
        <span class="pip-frame" aria-hidden="true">
          <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="40" height="40" placeholder />
          <span v-else class="pip-free">★</span>
        </span>
        <span class="pip-name">
          <strong>{{ item.name }}</strong>
          <small class="pip-sub">{{ item.type || 'Lot libre' }}</small>
        </span>
        <label class="pip-qty">
          <span class="tv-sr-only">Quantité de {{ item.name }}</span>
          <span aria-hidden="true">×</span>
          <input
            type="number"
            min="1"
            :max="QUANTITY_MAX"
            step="1"
            class="pf-input pip-qty-input"
            :value="item.quantity"
            :disabled="disabled"
            @change="setQuantity(i, $event.target.value)"
          />
        </label>
        <button type="button" class="pf-btn pf-btn--sm pip-remove" :disabled="disabled" :aria-label="`Retirer ${item.name}`" @click="remove(i)">×</button>
      </li>
    </ul>
  </div>
</template>

<script setup>
// Les objets de la cagnotte, choisis comme dans les jeux de la Taverne : la liste vient du serveur
// (objets du jeu avec icône et type), un clic ajoute l'objet avec sa quantité. Un lot qui n'est
// pas un objet du jeu s'ajoute en texte libre.
import { computed, onBeforeUnmount, ref, useId } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { adminEvents } from '@/services/eventsApi';
import { serverImg } from '@/utils/taverne';

const MAX = 30;
const QUANTITY_MAX = 9999;

const props = defineProps({
  modelValue: { type: Array, required: true },
  disabled: { type: Boolean, default: false },
  search: { type: Function, default: (q) => adminEvents.items(q) },
});
const emit = defineEmits(['update:modelValue']);

const uid = useId();
const inputId = `pip-${uid}`;
const listId = `pip-list-${uid}`;
const query = ref('');
const results = ref([]);
const active = ref(-1);
const focusedOut = ref(true);
let timer = null;
let seq = 0;

const full = computed(() => props.modelValue.length >= MAX);
const options = computed(() => {
  const q = query.value.trim();
  if (q.length < 2) return [];
  const found = results.value.map((r) => ({ ...r, key: `id-${r.id}` }));
  return [...found, { id: null, name: q, type: null, image: null, key: 'free' }];
});
const open = computed(() => !focusedOut.value && options.value.length > 0);

function onInput() {
  focusedOut.value = false;
  active.value = -1;
  clearTimeout(timer);
  const q = query.value.trim();
  if (q.length < 2) {
    results.value = [];
    return;
  }
  timer = setTimeout(() => runSearch(q), 180);
}

async function runSearch(q) {
  const mine = ++seq;
  try {
    const data = await props.search(q);
    if (mine === seq) results.value = data.items || [];
  } catch {
    if (mine === seq) results.value = [];
  }
}

function move(step) {
  focusedOut.value = false;
  if (!options.value.length) return;
  active.value = (active.value + step + options.value.length) % options.value.length;
}

function chooseActive() {
  const option = options.value[active.value >= 0 ? active.value : 0];
  if (option) choose(option);
}

/** Ajoute l'objet ; s'il y est déjà, sa quantité augmente. */
function choose(option) {
  const list = props.modelValue.map((i) => ({ ...i }));
  const same = list.find((i) => (option.id ? i.id === option.id : !i.id && i.name.toLowerCase() === option.name.toLowerCase()));
  if (same) same.quantity = Math.min(QUANTITY_MAX, same.quantity + 1);
  else if (list.length < MAX) list.push({ id: option.id, name: option.name, type: option.type, image: option.image, quantity: 1 });
  emit('update:modelValue', list);
  query.value = '';
  results.value = [];
  active.value = -1;
}

function setQuantity(index, value) {
  const n = Math.min(QUANTITY_MAX, Math.max(1, Math.trunc(Number(value)) || 1));
  emit('update:modelValue', props.modelValue.map((i, k) => (k === index ? { ...i, quantity: n } : i)));
}

function remove(index) {
  emit('update:modelValue', props.modelValue.filter((_, k) => k !== index));
}

function close() {
  focusedOut.value = true;
  active.value = -1;
}

function onBlur() {
  setTimeout(close, 120);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<style scoped>
.pip { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.pip-field { position: relative; }
.pip-input { width: 100%; }
.pip-list {
  position: absolute;
  z-index: 20;
  top: calc(100% + 2px);
  left: 0;
  right: 0;
  max-height: 340px;
  margin: 0;
  padding: 4px 0;
  overflow-y: auto;
  list-style: none;
  background: var(--er-panel);
  border: 1px solid var(--er-gold);
  box-shadow: 0 18px 36px rgba(0, 0, 0, .5);
}
.pip-option { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 4px 12px; color: var(--er-text); cursor: pointer; }
.pip-option.is-active, .pip-option:hover { background: var(--er-panel-2); color: var(--er-gold-pale); }
.pip-option--free { border-top: 1px solid var(--er-line-soft); color: var(--er-text-soft); }
.pip-icon { display: inline-flex; align-items: center; justify-content: center; flex: none; width: 32px; height: 32px; }
.pip-icon :deep(img) { width: 32px; height: 32px; object-fit: contain; }
.pip-free { display: inline-flex; align-items: center; justify-content: center; width: 100%; height: 100%; font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold); }
.pip-name { display: flex; flex-direction: column; min-width: 0; }
.pip-name strong { font-weight: 600; color: var(--er-text); overflow-wrap: anywhere; }
.pip-sub { font-size: 12px; color: var(--er-muted); }

.pip-chosen { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 8px; margin: 6px 0 0; padding: 0; list-style: none; }
.pip-item {
  display: grid;
  grid-template-columns: 48px minmax(0, 1fr) auto;
  grid-template-areas: "frame name remove" "frame qty remove";
  align-items: center;
  column-gap: 10px;
  row-gap: 4px;
  padding: 6px 8px;
  background: color-mix(in srgb, var(--er-bg) 60%, transparent);
  border: 1px solid var(--er-line);
}
.pip-frame {
  grid-area: frame;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  background: radial-gradient(circle at 50% 40%, color-mix(in srgb, var(--er-gold) 22%, transparent), transparent 70%), var(--er-panel-2);
  border: 1px solid color-mix(in srgb, var(--er-gold) 55%, transparent);
}
.pip-frame :deep(img) { width: 40px; height: 40px; object-fit: contain; }
.pip-item > .pip-name { grid-area: name; }
.pip-qty { grid-area: qty; display: inline-flex; align-items: center; gap: 4px; color: var(--er-muted); }
.pip-qty-input { width: 84px; min-height: 36px; text-align: right; font-variant-numeric: tabular-nums; }
.pip-remove { grid-area: remove; min-width: 40px; min-height: 40px; }
</style>
