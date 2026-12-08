<template>
  <section class="sm" aria-label="Mules">
    <div class="sm-head">
      <h3 class="sm-h">Mules</h3>
      <button v-if="manage && !member.isArchived" type="button" class="sm-add" @click="$emit('add-mule')">+ Ajouter une mule</button>
    </div>

    <ul v-if="member.mules.length" class="sm-list">
      <li v-for="mule in member.mules" :key="mule.id" class="sm-row" :class="{ 'is-archived': mule.isArchived }">
        <img :src="mule.icon" alt="" width="30" height="30" class="sm-icon" />

        <form v-if="edit.id === mule.id && edit.field === 'pseudo'" class="sm-edit" @submit.prevent="saveRename(mule)">
          <label class="sr-only" :for="`mule-pseudo-${mule.id}`">Nouveau pseudo de {{ mule.pseudo }}</label>
          <input :id="`mule-pseudo-${mule.id}`" ref="renameInput" v-model="edit.value" class="sm-input" maxlength="255" autocomplete="off" @keydown.esc.stop.prevent="cancel" />
          <button type="submit" class="sm-btn sm-btn--ink" :disabled="!!renameError || busy">Valider</button>
          <button type="button" class="sm-btn" @click="cancel">Annuler</button>
          <p v-if="renameError" class="sm-error" role="alert">{{ renameError }}</p>
        </form>

        <span v-else class="sm-name">
          {{ mule.pseudo }}
          <span class="sm-sub">{{ mule.classLabel }}<template v-if="mule.isArchived"> · archivée</template></span>
        </span>

        <template v-if="manage && edit.id !== mule.id">
          <button
            v-if="mule.isArchived"
            type="button"
            class="sm-btn"
            :disabled="busy || member.isArchived"
            :title="member.isArchived ? 'Réintègre d’abord le personnage principal.' : ''"
            @click="restore(mule)"
          >Restaurer</button>
          <div v-else class="sm-menu">
            <button
              type="button"
              class="sm-more"
              :aria-expanded="menu === mule.id ? 'true' : 'false'"
              :aria-label="`Actions sur la mule ${mule.pseudo}`"
              @click="menu = menu === mule.id ? null : mule.id"
            >⋯</button>
            <ul v-if="menu === mule.id" class="sm-pop" role="menu" @keydown.esc.stop.prevent="menu = null">
              <li role="none"><button type="button" role="menuitem" @click="startRename(mule)">Renommer</button></li>
              <li role="none"><button type="button" role="menuitem" @click="startClass(mule)">Changer de classe</button></li>
              <li role="none"><button type="button" role="menuitem" @click="ask('switch', mule)">En faire le principal</button></li>
              <li role="none"><button type="button" role="menuitem" class="is-danger" @click="ask('muleOut', mule)">Archiver</button></li>
            </ul>
          </div>
        </template>

        <div v-if="edit.id === mule.id && edit.field === 'class'" class="sm-classes">
          <ClassPicker :model-value="mule.classKey" :label="`Classe de ${mule.pseudo}`" :disabled="busy" @update:model-value="(v) => saveClass(mule, v)" />
          <button type="button" class="sm-btn" @click="cancel">Annuler</button>
        </div>
      </li>
    </ul>
    <p v-else class="sm-empty">Aucune mule déclarée.</p>
  </section>
</template>

<script setup>
import { computed, inject, nextTick, reactive, ref, watch } from 'vue';
import ClassPicker from './ClassPicker.vue';
import { REGISTRE_KEY } from '@/composables/useRegistreActions';
import { pseudoOwner, pseudoTakenText } from '@/utils/registre';

// Mules de la fiche. Pour la gestion (ROLE_ADMIN) : menu « ⋯ » de chaque mule (renommer,
// changer de classe, en faire le principal, archiver) et « Restaurer » sur une mule archivée.
// Les gestes qui demandent confirmation remontent à la fiche (événement confirm).
const props = defineProps({
  member: { type: Object, required: true },
  manage: { type: Boolean, default: false },
});
const emit = defineEmits(['confirm', 'add-mule']);

const registre = inject(REGISTRE_KEY);
const menu = ref(null);
const busy = ref(false);
const edit = reactive({ id: null, field: '', value: '' });
const renameInput = ref(null);

watch(() => props.member.id, () => { cancel(); menu.value = null; });

function cancel() { Object.assign(edit, { id: null, field: '', value: '' }); }
async function startRename(mule) {
  menu.value = null;
  Object.assign(edit, { id: mule.id, field: 'pseudo', value: mule.pseudo });
  await nextTick();
  renameInput.value?.[0]?.focus();
}
function startClass(mule) {
  menu.value = null;
  Object.assign(edit, { id: mule.id, field: 'class', value: '' });
}
function ask(kind, mule) {
  menu.value = null;
  emit('confirm', { kind, mule });
}

const renameError = computed(() => {
  if (edit.field !== 'pseudo') return '';
  if (!edit.value.trim()) return 'Le pseudo ne peut pas être vide.';
  return pseudoTakenText(pseudoOwner(edit.value, registre.members.value, { mule: edit.id }));
});

async function act(call) {
  busy.value = true;
  try { return await call(); } finally { busy.value = false; }
}
async function saveRename(mule) {
  const value = edit.value.trim();
  if (renameError.value) return;
  if (value === mule.pseudo) { cancel(); return; }
  if (await act(() => registre.renameMule(props.member, mule, value))) cancel();
}
async function saveClass(mule, cls) {
  if (cls === mule.classKey) { cancel(); return; }
  if (await act(() => registre.changeMuleClass(props.member, mule, cls))) cancel();
}
const restore = (mule) => act(() => registre.restoreMule(props.member, mule));
</script>

<style scoped>
.sm-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
.sm-h { margin: 0; font-family: var(--er-font-display); font-size: 14px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }
.sm-add { padding: 0; border: 0; background: none; color: var(--er-ink-red); font: inherit; font-size: 15px; text-decoration: underline; cursor: pointer; }
.sm-list { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; }
.sm-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 6px 0;
  border-bottom: 1px dashed var(--er-parchment-line);
}
.sm-row:last-child { border-bottom: 0; }
.sm-icon { width: 30px; height: 30px; border-radius: 50%; }
.sm-row.is-archived .sm-icon { filter: grayscale(1); opacity: .55; }
.sm-row.is-archived .sm-name { color: var(--er-ink-muted); }
.sm-name { flex: 1; min-width: 0; font-size: 16px; }
.sm-sub { margin-left: 6px; font-size: 14px; color: var(--er-ink-muted); }
.sm-edit { flex: 1; display: flex; flex-wrap: wrap; align-items: center; gap: 6px; }
.sm-input {
  flex: 1;
  min-width: 140px;
  padding: 5px 8px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font: inherit;
}
.sm-error { flex-basis: 100%; margin: 0; font-size: 14px; color: var(--er-ink-red); }
.sm-btn {
  padding: 4px 10px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.sm-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.sm-btn:disabled { opacity: .45; cursor: default; }
.sm-menu { position: relative; }
.sm-more {
  width: 32px;
  height: 28px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font-size: 18px;
  line-height: 1;
  cursor: pointer;
}
.sm-pop {
  position: absolute;
  right: 0;
  top: calc(100% + 4px);
  z-index: 3;
  min-width: 200px;
  list-style: none;
  margin: 0;
  padding: 4px 0;
  background: var(--er-parchment);
  border: 1px solid var(--er-parchment-line);
  box-shadow: 0 8px 18px rgba(20, 12, 6, .35);
}
.sm-pop button {
  width: 100%;
  padding: 7px 14px;
  border: 0;
  background: none;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  text-align: left;
  cursor: pointer;
}
.sm-pop button:hover { background: color-mix(in srgb, var(--er-ink-gold) 16%, transparent); }
.sm-pop .is-danger { color: var(--er-ink-red); }
.sm-classes { flex-basis: 100%; display: flex; flex-direction: column; align-items: flex-start; gap: 6px; }
.sm-classes > :first-child { align-self: stretch; }
.sm-empty { margin: 0; font-style: italic; color: var(--er-ink-muted); }
.sm-add:focus-visible, .sm-btn:focus-visible, .sm-more:focus-visible, .sm-pop button:focus-visible, .sm-input:focus-visible {
  outline: 2px solid var(--er-ink-red);
  outline-offset: 2px;
}
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>
