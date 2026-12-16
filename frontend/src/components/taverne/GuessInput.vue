<template>
  <form class="gi" :class="{ 'gi--sticky': sticky }" @submit.prevent="submit()">
    <label :for="inputId" class="tv-label">Ton essai</label>
    <div class="gi-row">
      <div class="gi-field">
        <input
          :id="inputId"
          ref="input"
          v-model="text"
          type="text"
          class="gi-input"
          :role="isText ? undefined : 'combobox'"
          autocomplete="off"
          autocapitalize="off"
          spellcheck="false"
          maxlength="120"
          :placeholder="placeholder"
          :disabled="disabled"
          :aria-expanded="isText ? undefined : (open ? 'true' : 'false')"
          :aria-controls="isText ? undefined : listId"
          :aria-activedescendant="active >= 0 ? `${listId}-${active}` : undefined"
          :aria-autocomplete="isText ? undefined : 'list'"
          @input="onInput"
          @keydown.down.prevent="move(1)"
          @keydown.up.prevent="move(-1)"
          @keydown.esc="close"
          @blur="onBlur"
        />
        <ul v-if="!isText" v-show="open" :id="listId" class="gi-list" role="listbox" :aria-label="listLabel">
          <li
            v-for="(item, i) in items"
            :id="`${listId}-${i}`"
            :key="item.id"
            role="option"
            class="gi-option"
            :class="{ 'is-active': i === active }"
            :aria-selected="i === active ? 'true' : 'false'"
            :aria-label="optionLabel(item)"
            @mousedown.prevent="pick(item)"
          >
            <template v-if="kind === 'members'">
              <TaverneHead :breed-id="item.breedId" :sex="item.sex" :pseudo="item.name" />
              <span class="gi-name"><strong>{{ item.name }}</strong><small v-if="item.className" class="gi-sub">{{ item.className }}</small></span>
              <span class="gi-meta">
                <small v-if="item.arrival">Arrivée : {{ item.arrival }}</small>
                <small v-if="item.recruiter">Recruteur : <strong>{{ item.recruiter }}</strong></small>
              </span>
            </template>
            <template v-else>
              <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="32" height="32" class="gi-img" placeholder />
              <span class="gi-name">{{ item.name }}<small v-if="item.sub" class="gi-sub">{{ item.sub }}</small></span>
            </template>
          </li>
        </ul>
      </div>
      <button type="submit" class="gi-submit" :disabled="disabled || !text.trim()">{{ isText ? 'Proposer' : 'Valider' }}</button>
      <slot name="after" />
    </div>
    <p v-if="message" class="gi-msg" role="alert">{{ message }}</p>
  </form>
</template>

<script setup>
// La saisie d'un essai avec autocomplétion (spec 10, § 5) : la liste vient du serveur, limitée au
// vivier du niveau (Dofusdle Normal : les boss de donjon) ; pour Erebordle, le portrait de la classe
// du principal, le pseudo, la classe, le mois d'arrivée et le recruteur (spec 10.1, § 3, qui remplace
// la décision 8 « pseudo seul »). On envoie l'id choisi, ou le texte tapé : le serveur tranche.
// Sur téléphone, la saisie reste collée en bas de l'écran (maquette N9).
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import { taverne } from '@/services/taverneApi';
import { serverImg } from '@/utils/taverne';

const props = defineProps({
  // `text` : une saisie libre, sans liste (Panoplie, spec 10.1, § 4 : le serveur rapproche le nom).
  kind: { type: String, required: true, validator: (v) => ['monsters', 'wanted', 'members', 'fragment', 'items', 'resources', 'text'].includes(v) },
  level: { type: String, default: null },
  placeholder: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
  message: { type: String, default: '' },
  sticky: { type: Boolean, default: true },
});
const emit = defineEmits(['submit']);

const uid = useId();
const inputId = `gi-${uid}`;
const listId = `gi-list-${uid}`;
// Ce que lit un lecteur d'écran pour une suggestion (Erebordle : la sous-ligne et les infos à droite).
const optionLabel = (item) => (props.kind === 'members'
  ? [item.name, item.className, item.arrival && `arrivée en ${item.arrival}`, item.recruiter && `recruteur : ${item.recruiter}`].filter(Boolean).join(', ')
  : item.name);
const isText = computed(() => props.kind === 'text');
const listLabel = computed(() => ({ monsters: 'Monstres', wanted: 'Monstres recherchés', members: 'Membres', fragment: 'Boss et classes', items: 'Pièces de panoplie', resources: 'Ressources' }[props.kind]));

const input = ref(null);
const text = ref('');
const items = ref([]);
const active = ref(-1);
const open = computed(() => items.value.length > 0 && text.value.trim().length > 0);
let chosen = null;
let timer = null;
let seq = 0;

function onInput() {
  chosen = null;
  active.value = -1;
  clearTimeout(timer);
  const q = text.value.trim();
  if (isText.value || q.length < 1) {
    items.value = [];
    return;
  }
  timer = setTimeout(() => search(q), 180);
}

async function search(q) {
  const mine = ++seq;
  try {
    const data = await taverne.search(props.kind, q, props.kind === 'monsters' ? props.level : undefined);
    if (mine === seq) items.value = data.items || [];
  } catch {
    if (mine === seq) items.value = [];
  }
}

function move(step) {
  if (!items.value.length) return;
  active.value = (active.value + step + items.value.length) % items.value.length;
}

function pick(item) {
  chosen = item;
  text.value = item.name;
  items.value = [];
  submit();
}

function close() {
  items.value = [];
  active.value = -1;
}

function onBlur() {
  setTimeout(close, 120);
}

function submit() {
  if (props.disabled) return;
  if (active.value >= 0 && items.value[active.value] && !chosen) {
    pick(items.value[active.value]);
    return;
  }
  const value = chosen && chosen.name === text.value ? chosen.id : text.value.trim();
  if (value === '' || value === null) return;
  emit('submit', value);
}

/** Vide le champ (après un essai accepté) et lui rend le focus. */
function reset() {
  text.value = '';
  chosen = null;
  close();
  input.value?.focus();
}

watch(() => props.level, () => { close(); });
onBeforeUnmount(() => clearTimeout(timer));
defineExpose({ reset, focus: () => input.value?.focus() });
</script>

<style scoped>
.gi { display: flex; flex-direction: column; }
.gi-row { display: flex; gap: 10px; align-items: stretch; }
.gi-field { position: relative; flex: 1; min-width: 0; }
.gi-input {
  width: 100%;
  min-height: 52px;
  padding: 0 14px;
  font: inherit;
  font-size: 18px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  border: 1px solid var(--er-line);
  border-radius: 0;
}
.gi-input::placeholder { color: var(--er-faint); }
.gi-input:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.gi-submit {
  min-width: 112px;
  min-height: 52px;
  padding: 0 20px;
  font-family: var(--er-font-display);
  font-size: 17px;
  font-weight: 700;
  color: var(--er-on-gold);
  background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold));
  border: 1px solid var(--er-gold);
  cursor: pointer;
}
.gi-submit:disabled { opacity: .5; cursor: not-allowed; }
.gi-submit:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.gi-list {
  position: absolute;
  z-index: 20;
  top: calc(100% + 2px);
  left: 0;
  right: 0;
  max-height: 320px;
  margin: 0;
  padding: 4px 0;
  overflow-y: auto;
  list-style: none;
  background: var(--er-panel);
  border: 1px solid var(--er-gold);
  box-shadow: 0 18px 36px rgba(0, 0, 0, .5);
}
.gi-option { display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 4px 12px; font-size: 16px; color: var(--er-text); cursor: pointer; }
.gi-option.is-active, .gi-option:hover { background: var(--er-panel-2); color: var(--er-gold-pale); }
.gi-name { display: flex; flex-direction: column; min-width: 0; }
.gi-meta { margin-left: auto; display: flex; flex-direction: column; align-items: flex-end; gap: 1px; font-size: 13px; color: var(--er-muted); text-align: right; white-space: nowrap; }
.gi-meta strong { color: var(--er-text-soft); font-weight: 600; }
.gi-option.is-active .gi-meta strong, .gi-option:hover .gi-meta strong { color: var(--er-gold-pale); }
.gi-sub { font-size: 12px; color: var(--er-muted); }
.gi-img { width: 32px; height: 32px; object-fit: contain; }
.gi-msg { margin: 8px 0 0; font-size: 15px; color: var(--er-gold-pale); }

/* Téléphone : la saisie reste en bas de l'écran pendant qu'on lit la grille */
@media (max-width: 640px) {
  .gi--sticky {
    position: sticky;
    bottom: 0;
    z-index: 15;
    margin: 0 -16px;
    padding: 10px 16px 12px;
    background: var(--er-panel);
    border-top: 1px solid var(--er-line);
  }
  .gi-row { flex-wrap: wrap; }
  .gi-field { flex-basis: 100%; }
  .gi-submit { flex: 1; min-height: 46px; }
  .gi-list { top: auto; bottom: calc(100% + 2px); }
}
</style>
