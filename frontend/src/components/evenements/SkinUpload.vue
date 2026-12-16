<template>
  <EventPanel :id="`skin-up-${event.id}`" :title="entry ? 'Mon skin' : 'Déposer mon skin'">
    <div v-if="entry" class="su-entry">
      <img :src="mediaUrl(entry.thumbUrl)" :alt="`Mon skin${entry.title ? ` : ${entry.title}` : ''}`" class="su-thumb" width="160" height="200" />
      <div class="su-entry-text">
        <p class="su-title">{{ entry.title || 'Sans nom' }}</p>
        <p class="su-note">Ton skin est dans la galerie. Tu peux le remplacer ou le retirer jusqu’à la fin du dépôt.</p>
      </div>
    </div>

    <form v-if="open" class="su-form" @submit.prevent="submit">
      <label
        class="su-drop"
        :class="{ 'is-over': over, 'has-file': file }"
        :for="`skin-file-${event.id}`"
        @dragover.prevent="over = true"
        @dragleave.prevent="over = false"
        @drop.prevent="onDrop"
      >
        <img v-if="preview" :src="preview" alt="" class="su-preview" />
        <span class="su-drop-text">
          <strong>{{ file ? file.name : (entry ? 'Remplacer la capture' : 'Glisse ta capture ici ou choisis-la') }}</strong>
          <span>PNG, JPG ou WebP, 8 Mo au plus. Une capture en jeu, ton personnage principal sur son décor.</span>
        </span>
        <input :id="`skin-file-${event.id}`" ref="inputRef" type="file" accept="image/png,image/jpeg,image/webp" class="tv-sr-only" @change="onPick" />
      </label>
      <label :for="`skin-title-${event.id}`" class="su-label">Nom du skin (facultatif)</label>
      <input :id="`skin-title-${event.id}`" v-model="title" type="text" :maxlength="TITLE_MAX" class="su-input" placeholder="Par exemple : Le gardien des Songes" />
      <div class="su-actions">
        <ButtonRoyal type="submit" :disabled="busy || !file">{{ entry ? 'Remplacer mon skin' : 'Déposer mon skin' }}</ButtonRoyal>
        <ButtonRoyal v-if="entry" variant="secondary" :disabled="busy" @click="withdraw">Retirer mon skin</ButtonRoyal>
      </div>
    </form>
    <p v-else-if="!entry" class="su-note">Le dépôt est clos.</p>
    <p class="su-msg" :class="{ 'is-error': error }" aria-live="polite">{{ error || message }}</p>
  </EventPanel>
</template>

<script setup>
// Le dépôt du concours de skin (spec 12, § 9.4) : une capture (PNG, JPG ou WebP, 8 Mo au plus),
// un nom facultatif. Le serveur vérifie le fichier par son contenu et le réencode : ici, on ne
// fait que prévenir les erreurs évidentes.
import { confirmAction } from '@/composables/useConfirm';
import { computed, onBeforeUnmount, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventPanel from './EventPanel.vue';
import { eventsError, skins } from '@/services/eventsApi';
import { mediaUrl } from '@/utils/events';

const TITLE_MAX = 60;
const MAX_BYTES = 8 * 1024 * 1024;
const TYPES = ['image/png', 'image/jpeg', 'image/webp'];

const props = defineProps({ event: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const busy = ref(false);
const error = ref('');
const message = ref('');
const file = ref(null);
const preview = ref(null);
const title = ref(props.event.skin?.myEntry?.title ?? '');
const over = ref(false);
const inputRef = ref(null);
const entry = computed(() => props.event.skin?.myEntry ?? null);
const open = computed(() => props.event.skin?.depositOpen);

function choose(f) {
  error.value = '';
  message.value = '';
  if (!f) return;
  if (!TYPES.includes(f.type)) { error.value = 'Choisis une image PNG, JPG ou WebP.'; return; }
  if (f.size > MAX_BYTES) { error.value = 'L’image dépasse 8 Mo : réduis-la ou fais une capture plus petite.'; return; }
  if (preview.value) URL.revokeObjectURL(preview.value);
  file.value = f;
  preview.value = URL.createObjectURL(f);
}
const onPick = (e) => choose(e.target.files?.[0]);
function onDrop(e) {
  over.value = false;
  choose(e.dataTransfer?.files?.[0]);
}

async function submit() {
  busy.value = true;
  error.value = '';
  try {
    await skins.submit(props.event.slug, file.value, title.value.trim() || null);
    message.value = entry.value ? 'Ton skin est remplacé.' : 'Ton skin est déposé. Bonne chance !';
    file.value = null;
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    if (inputRef.value) inputRef.value.value = '';
    emit('changed');
  } catch (e) {
    error.value = eventsError(e, 'L’image n’a pas pu être envoyée.');
  } finally {
    busy.value = false;
  }
}

async function withdraw() {
  if (!(await confirmAction({ title: 'Retirer ton skin du concours ?', body: 'Tu pourras en déposer un autre tant que le dépôt est ouvert.', confirmLabel: 'Retirer mon skin', danger: true }))) return;
  busy.value = true;
  error.value = '';
  try {
    await skins.withdraw(props.event.slug);
    message.value = 'Ton skin est retiré.';
    emit('changed');
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}

onBeforeUnmount(() => { if (preview.value) URL.revokeObjectURL(preview.value); });
</script>

<style scoped>
.su-entry { display: flex; gap: 14px; align-items: flex-start; }
.su-thumb { width: 120px; height: 150px; object-fit: cover; border: 1px solid var(--er-gold); }
.su-entry-text { display: flex; flex-direction: column; gap: 6px; }
.su-title { margin: 0; font-weight: 700; color: var(--er-gold-pale); }
.su-form { display: flex; flex-direction: column; gap: 8px; }
.su-drop { display: flex; align-items: center; gap: 14px; min-height: 96px; padding: 14px; border: 1px dashed var(--er-gold); background: color-mix(in srgb, var(--er-bg) 55%, transparent); cursor: pointer; }
.su-drop.is-over, .su-drop:focus-within { background: color-mix(in srgb, var(--er-gold) 12%, transparent); outline: 2px solid var(--er-gold); outline-offset: -2px; }
.su-preview { width: 64px; height: 80px; object-fit: cover; }
.su-drop-text { display: flex; flex-direction: column; gap: 4px; font-size: 13px; color: var(--er-text-soft); }
.su-drop-text strong { font-size: 15px; color: var(--er-text); word-break: break-all; }
.su-label { font-size: 13px; color: var(--er-text-soft); }
.su-input { min-height: 44px; padding: 6px 10px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; }
.su-input:focus { outline: 2px solid var(--er-gold); outline-offset: -1px; }
.su-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.su-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.su-msg { margin: 0; font-size: 14px; color: var(--er-el-air); }
.su-msg:empty { display: none; }
.su-msg.is-error { color: var(--er-red-bright); }
</style>
