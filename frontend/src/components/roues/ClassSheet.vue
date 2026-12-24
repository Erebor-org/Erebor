<template>
  <Teleport to="body">
    <div v-if="info" class="csh-veil" @mousedown.self="close">
      <aside
        ref="dialogRef"
        class="csh"
        role="dialog"
        aria-modal="true"
        aria-labelledby="csh-title"
        tabindex="-1"
        @keydown="onKeydown"
      >
        <header class="csh-head">
          <img :src="classIcon(info.key)" alt="" width="72" height="72" class="csh-portrait" />
          <div class="csh-id">
            <h2 id="csh-title" ref="titleRef" class="csh-name" tabindex="-1">{{ info.label }}</h2>
            <p class="csh-title">{{ info.title }}</p>
            <ClassStars :stars="info.stars" />
            <ul class="csh-roles" aria-label="Rôles">
              <li v-for="r in info.roles" :key="r"><RoleBadge :role="r" size="sm" /></li>
            </ul>
          </div>
          <button type="button" class="csh-close" aria-label="Fermer la fiche" @click="close">✕</button>
        </header>

        <section class="csh-sec" aria-labelledby="csh-el">
          <h3 id="csh-el" class="csh-h">Les éléments</h3>
          <table class="csh-table">
            <thead>
              <tr>
                <th scope="col">Voie</th>
                <th scope="col">Ce qu’elle fait</th>
                <th scope="col">Leveling</th>
                <th scope="col">À 200</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="w in ways" :key="w.key">
                <th scope="row"><ElementChip :element="w.key" /></th>
                <td>{{ w.text }}</td>
                <td><span :aria-label="yesNoLabel(w.leveling)">{{ yesNo(w.leveling) }}</span></td>
                <td><span :aria-label="yesNoLabel(w.lvl200)">{{ yesNo(w.lvl200) }}</span></td>
              </tr>
            </tbody>
          </table>
          <p class="csh-multi">
            Multi-élément :
            <strong v-if="info.elements.multi !== null">{{ info.elements.multi }} / 4</strong>
            <strong v-else>à venir</strong>
          </p>
          <p class="csh-src">D’après le guide « Les éléments des classes » de Huzounet, résumé avec nos mots.</p>
        </section>

        <section v-if="auth.isMember" class="csh-sec" aria-labelledby="csh-guild">
          <h3 id="csh-guild" class="csh-h">Dans la guilde</h3>
          <p v-if="loading" class="csh-muted">Chargement…</p>
          <p v-else-if="error === 'sealed'" class="csh-muted">Les registres sont scellés le temps de ta partie d’Erebordle : reviens après.</p>
          <p v-else-if="error" class="csh-muted">Impossible de charger les membres pour l’instant.</p>
          <template v-else-if="guild">
            <p class="csh-count">{{ countText }}</p>
            <ul v-if="guild.stuffs.length" class="csh-stuffs">
              <li v-for="st in guild.stuffs" :key="st.url" class="csh-stuff">
                <span class="csh-stuff-who">{{ st.pseudo }}<span v-if="st.mule" class="csh-mule">mule</span></span>
                <span class="csh-stuff-what">{{ st.label }}</span>
                <a :href="st.url" target="_blank" rel="noopener noreferrer nofollow" class="csh-link">Dofusbook<span class="sr-only"> : {{ st.label }}, de {{ st.pseudo }} (nouvel onglet)</span></a>
              </li>
            </ul>
            <p v-else class="csh-muted">Aucun stuff partagé pour cette classe. Chacun met le sien en avant depuis Mon profil.</p>
          </template>
        </section>

        <section class="csh-sec" aria-labelledby="csh-more">
          <h3 id="csh-more" class="csh-h">Pour aller plus loin</h3>
          <ul class="csh-links">
            <li v-for="l in LINKS" :key="l.url">
              <a :href="l.url" target="_blank" rel="noopener noreferrer" class="csh-link">{{ l.label }}<span class="sr-only"> (nouvel onglet)</span></a>
              <span class="csh-muted"> · {{ l.hint }}</span>
            </li>
          </ul>
        </section>
      </aside>
    </div>
  </Teleport>
</template>

<script setup>
// La fiche d'une classe (spec 11, § 5.8) : un tiroir à droite (520 px), plein écran sur
// téléphone. Le focus va au titre, Échap et ✕ ferment et rendent le focus au bouton d'origine.
// « Dans la guilde » vient de GET /roues/classes/{breedId}/stuffs, gardé 5 minutes en mémoire ;
// pendant une partie d'Erebordle (423), un message remplace la liste. Les liens externes
// s'ouvrent dans un nouvel onglet, et rien de ces sites n'est chargé dans la page.
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import ClassStars from '@/components/roues/ClassStars.vue';
import ElementChip from '@/components/roues/ElementChip.vue';
import RoleBadge from '@/components/roues/RoleBadge.vue';
import { fetchClassStuffs } from '@/services/wheelApi';
import { WAY_KEYS, classInfo, wayAdvice } from '@/utils/classRoles';
import { classIcon } from '@/utils/classes';
import { useAuthStore } from '@/stores/authStore';

const props = defineProps({
  /** La classe ouverte, ou null pour fermer. */
  classKey: { type: String, default: null },
});
const emit = defineEmits(['close']);

const CACHE_MS = 5 * 60 * 1000;

/** Les pages générales : ces sites n'ont pas d'adresse stable par classe (vérifié le 16 décembre 2026). */
const LINKS = [
  { label: 'Duffus', url: 'https://duffus.fr/classes', hint: 'Classes & Sorts, d’après les données du jeu' },
  { label: 'Yusonara', url: 'https://yusonara.com/', hint: 'Guide de classe et Team Builder' },
  { label: 'Dofusbook', url: 'https://www.dofusbook.net/fr/', hint: 'des stuffs pour chaque classe' },
];

// Lot 16 : « Dans la guilde » n'est montré, et demandé au serveur, que pour un membre.
const auth = useAuthStore();
const dialogRef = ref(null);
const titleRef = ref(null);
const guild = ref(null);
const loading = ref(false);
const error = ref(null);
let opener = null;
let token = 0;

const info = computed(() => (props.classKey ? classInfo(props.classKey) : null));
const ways = computed(() => {
  const i = info.value;
  if (!i) return [];
  return WAY_KEYS.map((key) => ({ key, text: i.ways?.[key] ?? 'à venir', ...wayAdvice(i.key, key) }));
});
const countText = computed(() => {
  const n = guild.value?.count ?? 0;
  if (n === 0) return `Personne ne joue ${info.value.label} dans la guilde pour l’instant.`;
  return `${n} membre${n > 1 ? 's' : ''} ${n > 1 ? 'jouent' : 'joue'} ${info.value.label} (personnages et mules actifs).`;
});

const yesNo = (v) => (v === null ? 'à venir' : v ? 'oui' : '–');
const yesNoLabel = (v) => (v === null ? 'à venir' : v ? 'oui' : 'non');

async function load(breedId) {
  const hit = cache.get(breedId);
  if (hit && Date.now() - hit.at < CACHE_MS) {
    guild.value = hit.data;
    return;
  }
  const mine = ++token;
  loading.value = true;
  try {
    const data = await fetchClassStuffs(breedId);
    if (mine !== token) return;
    cache.set(breedId, { at: Date.now(), data });
    guild.value = data;
  } catch (e) {
    if (mine !== token) return;
    error.value = e?.response?.status === 423 ? 'sealed' : 'error';
  } finally {
    if (mine === token) loading.value = false;
  }
}

watch(() => props.classKey, async (key, before) => {
  guild.value = null;
  error.value = null;
  if (!key) return;
  if (!before) opener = document.activeElement;
  const i = classInfo(key);
  if (i?.breedId && auth.isMember) load(i.breedId);
  await nextTick();
  titleRef.value?.focus();
}, { immediate: true });

function close() {
  emit('close');
  const back = opener;
  opener = null;
  nextTick(() => back?.focus?.());
}

function onKeydown(e) {
  if (e.key === 'Escape') {
    e.preventDefault();
    close();
    return;
  }
  if (e.key !== 'Tab') return;
  const items = [...dialogRef.value.querySelectorAll('button:not([disabled]), [href]')];
  if (!items.length) return;
  const first = items[0];
  const last = items[items.length - 1];
  if (e.shiftKey && (document.activeElement === first || document.activeElement === titleRef.value)) { e.preventDefault(); last.focus(); }
  else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
}

onBeforeUnmount(() => { token += 1; });

defineExpose({ close });
</script>

<script>
// Le cache des fiches, partagé par toute la page : 5 minutes par classe.
const cache = new Map();

/** Pour les tests : vide le cache des fiches. */
export function clearClassSheetCache() {
  cache.clear();
}
</script>

<style scoped>
.csh-veil {
  position: fixed; inset: 0; z-index: 60; display: flex; justify-content: flex-end;
  background: var(--er-overlay);
}
.csh {
  position: relative; width: min(520px, 100%); height: 100%; overflow-y: auto; display: flex; flex-direction: column; gap: 20px;
  padding: 22px 22px 28px; color: var(--er-text);
  background: var(--er-panel); border-left: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  box-shadow: -18px 0 40px color-mix(in srgb, var(--er-bg) 70%, transparent);
}
.csh:focus { outline: none; }
.csh-head { display: flex; align-items: flex-start; gap: 14px; }
.csh-portrait { width: 72px; height: 72px; flex: none; border-radius: 50%; border: 2px solid var(--er-gold); }
.csh-id { flex: 1; display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.csh-name { margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 26px; color: var(--er-gold-light); }
.csh-name:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 2px; }
.csh-title { margin: 0; font-size: 14px; letter-spacing: .08em; text-transform: uppercase; color: var(--er-text-soft); }
.csh-roles { list-style: none; margin: 4px 0 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.csh-close {
  width: 44px; height: 44px; flex: none; font-size: 18px; color: var(--er-text); cursor: pointer;
  background: transparent; border: 1px solid var(--er-line);
}
.csh-close:hover, .csh-close:focus-visible { border-color: var(--er-gold); color: var(--er-gold-light); }
.csh-sec { display: flex; flex-direction: column; gap: 10px; }
.csh-h {
  margin: 0; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .16em; text-transform: uppercase;
  color: var(--er-gold-light); padding-bottom: 6px; border-bottom: 1px solid var(--er-line);
}
.csh-table { width: 100%; border-collapse: collapse; font-size: 14px; }
.csh-table th, .csh-table td { padding: 7px 6px; text-align: left; vertical-align: middle; border-bottom: 1px solid color-mix(in srgb, var(--er-line) 60%, transparent); }
.csh-table thead th { font-size: 12px; font-weight: 600; letter-spacing: .06em; color: var(--er-muted); }
.csh-table td:nth-child(3), .csh-table td:nth-child(4), .csh-table thead th:nth-child(3), .csh-table thead th:nth-child(4) { text-align: center; white-space: nowrap; }
.csh-multi { margin: 0; font-size: 15px; }
.csh-src, .csh-muted { margin: 0; font-size: 13px; color: var(--er-muted); }
.csh-count { margin: 0; font-size: 15px; }
.csh-stuffs, .csh-links { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.csh-stuff { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 4px 12px; font-size: 14px; }
.csh-stuff-who { font-weight: 600; overflow-wrap: anywhere; }
.csh-stuff-what { color: var(--er-text-soft); }
.csh-mule {
  margin-left: 6px; padding: 0 5px; font-size: 11px; font-weight: 500; letter-spacing: .06em; text-transform: uppercase;
  color: var(--er-muted); border: 1px solid var(--er-line);
}
.csh-link { color: var(--er-gold-light); text-decoration: underline; text-underline-offset: 3px; }
.csh-link:hover, .csh-link:focus-visible { color: var(--er-gold-pale); }

@media (max-width: 767.98px) {
  .csh { width: 100%; border-left: 0; padding: 16px 16px 24px; }
  .csh-stuff { grid-template-columns: minmax(0, 1fr) auto; }
  .csh-stuff-what { grid-column: 1; grid-row: 2; }
}
</style>
