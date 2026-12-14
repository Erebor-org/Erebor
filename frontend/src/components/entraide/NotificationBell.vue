<template>
  <div class="nb">
    <button
      id="nav-btn-bell"
      type="button"
      class="nb-btn"
      :aria-label="unread ? `Notifications, ${unread} non lue${unread > 1 ? 's' : ''}` : 'Notifications'"
      aria-controls="nav-menu-bell"
      :aria-expanded="open ? 'true' : 'false'"
      aria-haspopup="true"
      @click="$emit('toggle')"
    >
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 8a6 6 0 1 1 12 0c0 7 3 9 3 9H3s3-2 3-9" />
        <path d="M10.3 21a1.94 1.94 0 0 0 3.4 0" />
      </svg>
      <span v-if="unread" class="nb-badge" aria-hidden="true">{{ unread > 99 ? '99+' : unread }}</span>
    </button>

    <div v-if="open" id="nav-menu-bell" class="nb-panel" role="region" aria-labelledby="nb-title">
      <div class="nb-head">
        <h2 id="nb-title" class="nb-title">Notifications</h2>
        <button v-if="unread" type="button" class="nb-all" :disabled="busy" @click="readAll">Tout marquer comme lu</button>
      </div>
      <p v-if="error && !items.length" class="nb-empty" role="alert">{{ error }}</p>
      <p v-else-if="!loaded" class="nb-empty" role="status">Lecture des notifications…</p>
      <p v-else-if="!items.length" class="nb-empty">Aucune notification pour l'instant. Tu seras prévenu ici des inscriptions, invitations et rappels de l'entraide.</p>
      <ul v-else class="nb-list">
        <li v-for="n in items" :key="n.id">
          <a :href="n.link || '#'" class="nb-item" :class="{ 'is-unread': !n.read }" @click.prevent="openItem(n)">
            <span class="nb-dot" aria-hidden="true"></span>
            <span class="nb-visual" aria-hidden="true">
              <img v-if="n.image" :src="n.image" alt="" loading="lazy" />
            </span>
            <span class="nb-text">
              <span class="nb-line">{{ n.text }}<span v-if="!n.read" class="pf-sr-only"> (non lue)</span></span>
              <span class="nb-ago">{{ ago(n.createdAt) }}</span>
            </span>
          </a>
        </li>
      </ul>
      <p class="nb-foot">Les notifications de plus de 30 jours sont effacées.</p>
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { notifications } from '@/services/entraideApi';
import { ago } from '@/utils/entraide';
import '@/components/profil/profil.css';

// La cloche de l'en-tête (spec 09, § 6) : badge des non lues, panneau des 20 dernières.
// Relue au chargement, toutes les 2 minutes tant que l'onglet est visible, au retour sur
// l'onglet et à l'ouverture du panneau (décision du 13 décembre 2026 : pas de temps réel).
// L'ouverture et la fermeture sont gérées par la barre (un seul menu ouvert à la fois).
const props = defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(['toggle', 'close']);

const REFRESH_MS = 2 * 60 * 1000;
const router = useRouter();
const unread = ref(0);
const items = ref([]);
const loaded = ref(false);
const error = ref('');
const busy = ref(false);

async function load() {
  try {
    const data = await notifications.list(20);
    unread.value = data.unread;
    items.value = data.items;
    error.value = '';
  } catch {
    error.value = 'Les notifications n’ont pas pu être lues.';
  } finally {
    loaded.value = true;
  }
}

let timer = null;
function onVisibility() {
  if (document.visibilityState === 'visible') load();
}
onMounted(() => {
  load();
  timer = setInterval(() => { if (document.visibilityState === 'visible') load(); }, REFRESH_MS);
  document.addEventListener('visibilitychange', onVisibility);
});
onBeforeUnmount(() => {
  clearInterval(timer);
  document.removeEventListener('visibilitychange', onVisibility);
});
watch(() => props.open, (open) => { if (open) load(); });

async function readAll() {
  busy.value = true;
  try {
    const data = await notifications.read();
    unread.value = data.unread;
    items.value = items.value.map((n) => ({ ...n, read: true }));
  } catch {
    error.value = 'Les notifications n’ont pas pu être marquées comme lues.';
  } finally {
    busy.value = false;
  }
}

async function openItem(n) {
  if (!n.read) {
    n.read = true;
    unread.value = Math.max(0, unread.value - 1);
    notifications.read([n.id]).then((data) => { unread.value = data.unread; }).catch(() => {});
  }
  emit('close');
  if (n.link) router.push(n.link);
}
</script>

<style scoped>
.nb { position: relative; }
.nb-btn {
  position: relative;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.75rem;
  height: 2.75rem;
  color: var(--er-gold-light);
  background: transparent;
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.nb-btn:hover { color: var(--er-gold-pale); border-color: var(--er-gold); }
.nb-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.nb-badge {
  position: absolute;
  top: -8px;
  right: -8px;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  font-family: var(--er-font-body);
  font-size: 12px;
  font-weight: 700;
  line-height: 20px;
  text-align: center;
  color: var(--er-on-red);
  background: var(--er-red-bright);
  border-radius: 10px;
}
.nb-panel {
  position: absolute;
  top: calc(100% + 12px);
  right: 0;
  z-index: 50;
  width: min(460px, calc(100vw - 32px));
  max-height: min(620px, calc(100vh - 96px));
  overflow-y: auto;
  padding: 16px 16px 12px;
  font-family: var(--er-font-body);
  background-color: var(--er-panel);
  border: 1px solid var(--er-line);
  box-shadow: var(--er-shadow-panel);
}
/* Coins dorés, comme les menus de la barre */
.nb-panel::before,
.nb-panel::after { content: ''; position: absolute; width: 12px; height: 12px; border: solid var(--er-gold); pointer-events: none; }
.nb-panel::before { top: -1px; left: -1px; border-width: 2px 0 0 2px; }
.nb-panel::after { bottom: -1px; right: -1px; border-width: 0 2px 2px 0; }
.nb-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
.nb-title { margin: 0; font-family: var(--er-font-display); font-size: 18px; font-weight: 600; color: var(--er-gold-pale); }
.nb-all { min-height: 36px; padding: 0 4px; font: inherit; font-size: 14px; color: var(--er-gold-light); text-decoration: underline; text-underline-offset: 3px; background: none; border: 0; cursor: pointer; }
.nb-all:hover { color: var(--er-gold-pale); }
.nb-all:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.nb-list { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; }
.nb-item {
  display: grid;
  grid-template-columns: 10px 36px minmax(0, 1fr);
  align-items: center;
  gap: 10px;
  min-height: 56px;
  padding: 8px 10px;
  color: var(--er-text-soft);
  text-decoration: none;
  border-bottom: 1px solid var(--er-line-soft);
}
.nb-item.is-unread { color: var(--er-text); background: color-mix(in srgb, var(--er-panel-2) 70%, transparent); }
.nb-item:hover { background: var(--er-panel-2); }
.nb-item:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.nb-dot { width: 8px; height: 8px; border-radius: 50%; }
.nb-item.is-unread .nb-dot { background: var(--er-state-cherche); }
.nb-visual { display: grid; place-items: center; width: 36px; height: 36px; }
.nb-visual img { width: 100%; height: auto; aspect-ratio: 1; object-fit: contain; }
.nb-text { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.nb-line { font-size: 15px; line-height: 1.35; overflow-wrap: anywhere; }
.nb-ago { font-size: 13px; color: var(--er-muted); }
.nb-empty { margin: 8px 0 12px; font-size: 15px; line-height: 1.45; color: var(--er-text-soft); }
.nb-foot { margin: 10px 0 0; font-size: 13px; color: var(--er-faint); }

/* Mobile : le panneau prend la largeur de l'écran sous la barre. */
@media (max-width: 640px) {
  .nb-panel { position: fixed; top: 4.25rem; right: 8px; left: 8px; width: auto; max-height: calc(100vh - 5rem); }
}
</style>
