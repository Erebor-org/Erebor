<template>
  <div class="ip">
    <div class="ip-current">
      <EventIllustration class="ip-preview" :illustration="modelValue" :type="type" :icon-size="34" />
      <div class="ip-buttons">
        <button type="button" class="pf-btn pf-btn--sm" :aria-expanded="String(open)" aria-controls="ip-library" @click="toggle">
          {{ open ? 'Fermer la bibliothèque' : 'Choisir dans le pack' }}
        </button>
        <label class="pf-btn pf-btn--sm ip-upload">
          Envoyer une image
          <input type="file" accept="image/png,image/jpeg,image/webp" class="tv-sr-only" :disabled="busy" @change="upload" />
        </label>
        <button v-if="modelValue" type="button" class="pf-link ip-clear" @click="$emit('update:modelValue', null)">Retirer</button>
      </div>
    </div>
    <p class="eg-help">Une illustration du jeu (© Ankama Games), ou ton image : PNG, JPG ou WebP, 8 Mo au plus, réencodée par le serveur.</p>
    <p class="eg-msg" :class="{ 'eg-msg--error': error }" aria-live="polite">{{ busy ? 'Envoi de l’image…' : error }}</p>

    <div v-if="open" id="ip-library" class="ip-library">
      <p v-if="loading" class="eg-help">Chargement du pack…</p>
      <p v-else-if="!library.length" class="eg-empty">Le pack d’illustrations n’est pas installé sur ce serveur : envoie une image.</p>
      <ul v-else class="ip-grid" aria-label="Les illustrations du pack">
        <li v-for="item in library" :key="item.value">
          <button
            type="button"
            class="ip-item"
            :class="{ 'is-current': modelValue?.value === item.value }"
            :aria-pressed="modelValue?.value === item.value ? 'true' : 'false'"
            :aria-label="`Illustration ${item.value.split('/').pop()}`"
            @click="pick(item)"
          >
            <img :src="item.url" alt="" loading="lazy" decoding="async" />
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>

<script setup>
// Le choix de l'illustration (spec 12, § 9.7) : la bibliothèque du pack (images/illustrations/) ou
// une image envoyée (POST /admin/media, vérifiée par son contenu et réencodée). La valeur est la
// vue d'illustration { kind, value, url, thumbUrl } ; `value` part dans l'enregistrement.
import { ref } from 'vue';
import EventIllustration from '../EventIllustration.vue';
import { adminEvents, eventsError } from '@/services/eventsApi';
import './gestion.css';

defineProps({
  modelValue: { type: Object, default: null },
  type: { type: String, default: 'AUTRE' },
});
const emit = defineEmits(['update:modelValue']);

const MAX_BYTES = 8 * 1024 * 1024;
const open = ref(false);
const loading = ref(false);
const library = ref([]);
const busy = ref(false);
const error = ref('');

async function toggle() {
  open.value = !open.value;
  if (open.value && !library.value.length) {
    loading.value = true;
    try {
      library.value = (await adminEvents.illustrations()).items;
    } catch (e) {
      error.value = eventsError(e);
    } finally {
      loading.value = false;
    }
  }
}

function pick(item) {
  emit('update:modelValue', { kind: 'pack', value: item.value, url: item.url, thumbUrl: item.url });
}

async function upload(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  error.value = '';
  if (file.size > MAX_BYTES) {
    error.value = 'L’image dépasse 8 Mo.';
    return;
  }
  busy.value = true;
  try {
    const r = await adminEvents.upload(file);
    emit('update:modelValue', { kind: 'media', value: r.illustration, url: r.url, thumbUrl: r.thumbUrl });
  } catch (err) {
    error.value = eventsError(err, 'L’image n’a pas pu être envoyée.');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.ip { display: flex; flex-direction: column; gap: 8px; }
.ip-current { display: flex; flex-wrap: wrap; align-items: center; gap: 14px; }
.ip-preview { width: 200px; aspect-ratio: 16 / 9; border: 1px solid var(--er-line); }
.ip-buttons { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.ip-upload { position: relative; }
.ip-upload:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.ip-upload:has(input:disabled) { opacity: .45; cursor: not-allowed; }
.ip-clear:disabled { opacity: .45; cursor: not-allowed; text-decoration: none; }
.ip-clear { font-size: 14px; }
.ip-library { max-height: 320px; overflow-y: auto; padding: 8px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.ip-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 6px; margin: 0; padding: 0; list-style: none; }
.ip-item { display: block; width: 100%; aspect-ratio: 16 / 9; padding: 0; overflow: hidden; background: var(--er-panel-2); border: 2px solid transparent; cursor: pointer; }
.ip-item img { display: block; width: 100%; height: 100%; object-fit: cover; }
.ip-item:hover { border-color: color-mix(in srgb, var(--er-gold) 60%, transparent); }
.ip-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.ip-item.is-current { border-color: var(--er-gold); }
</style>
