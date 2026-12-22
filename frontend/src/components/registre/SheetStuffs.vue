<template>
  <div class="ss">
    <p v-if="state === 'loading'" class="ss-wait" role="status">Lecture des stuffs…</p>
    <div v-else-if="state === 'error'" class="ss-empty" role="alert">
      <p class="ss-empty-title">Les stuffs de {{ pseudo }} n’ont pas pu être lus.</p>
      <button type="button" class="ss-btn" @click="$emit('retry')">Réessayer</button>
    </div>
    <div v-else-if="!data || (!data.characters.length && !data.links.length)" class="ss-empty">
      <p class="ss-empty-title">{{ pseudo }} n’a pas encore partagé de stuff.</p>
      <RouterLink v-if="mine" class="ss-btn ss-btn--ink" to="/profil">Ajouter mes stuffs →</RouterLink>
    </div>

    <template v-else>
      <section v-for="c in data.characters" :key="`${c.type}:${c.id}`" class="ss-sec" :aria-labelledby="`ss-${c.type}-${c.id}`">
        <h3 :id="`ss-${c.type}-${c.id}`" class="ss-who">
          <img :src="classIcon(c.class, c)" alt="" width="30" height="30" class="ss-face" />
          <strong>{{ c.pseudo }}</strong>
          <span>{{ meta(c) }}</span>
        </h3>
        <ul class="ss-cards">
          <li v-for="s in c.stuffs" :key="s.id" class="ss-card" :class="{ 'is-featured': s.featured }">
            <a :href="s.url" class="ss-link" v-bind="EXTERNAL_LINK">
              <span class="ss-name">{{ s.label }}</span>
              <span class="ss-site">
                <span v-if="s.featured" class="ss-star">Mis en avant · </span>Dofusbook<span aria-hidden="true"> ↗</span>
              </span>
              <span class="ss-sr"> (nouvel onglet)</span>
            </a>
          </li>
        </ul>
      </section>

      <section v-if="data.links.length" class="ss-sec" aria-labelledby="ss-library">
        <h3 id="ss-library" class="ss-h">Sa bibliothèque</h3>
        <ul class="ss-cards">
          <li v-for="l in data.links" :key="l.id" class="ss-card">
            <a :href="l.url" class="ss-link" v-bind="EXTERNAL_LINK">
              <span class="ss-name ss-name--site">
                <SiteMark :site="l.site" parchment small />
                {{ l.site === 'AUTRE' ? l.domain : l.siteName }}
              </span>
              <span class="ss-site">{{ l.label }}<template v-if="l.site === 'AUTRE'"> · Autre site</template><span aria-hidden="true"> ↗</span></span>
              <span class="ss-sr"> (nouvel onglet)</span>
            </a>
          </li>
        </ul>
      </section>

      <p class="ss-note">Les liens s’ouvrent dans un nouvel onglet. Le site n’affiche ni n’importe le contenu des stuffs.</p>
    </template>
  </div>
</template>

<script setup>
import SiteMark from '@/components/profil/SiteMark.vue';
import { classIcon, classLabel } from '@/utils/classes';
import { EXTERNAL_LINK } from '@/utils/linkSites';

// L'onglet Stuffs de la fiche (lot 08.1, spec 08.1 § 4) : par personnage qui a au moins un stuff,
// ses stuffs en cartes (le mis en avant d'abord, souligné d'or), puis sa bibliothèque. Un nom, une
// icône locale et un lien nofollow : rien n'est chargé depuis ces sites.
defineProps({
  data: { type: Object, default: null },
  state: { type: String, default: 'loading' },
  pseudo: { type: String, required: true },
  mine: { type: Boolean, default: false },
});
defineEmits(['retry']);

function meta(c) {
  const parts = [classLabel(c.class)];
  if (c.level) parts.push(String(c.level));
  if (c.type === 'mule') parts.push('mule');
  return parts.join(' · ');
}
</script>

<style scoped>
.ss { display: flex; flex-direction: column; gap: 20px; }
.ss-wait { margin: 0; font-size: 16px; color: var(--er-ink-muted); }
.ss-empty { display: flex; flex-direction: column; align-items: flex-start; gap: 8px; padding: 18px 22px; border: 1px dashed var(--er-parchment-line); font-size: 16px; color: var(--er-ink-soft); }
.ss-empty p { margin: 0; }
.ss-empty-title { font-size: 18px; color: var(--er-ink) !important; }

.ss-btn { display: inline-flex; align-items: center; min-height: 40px; padding: 6px 14px; border: 1px solid var(--er-parchment-line); background: transparent; color: var(--er-ink); font: inherit; font-size: 15px; text-decoration: none; cursor: pointer; }
.ss-btn:hover { background: color-mix(in srgb, var(--er-ink-gold) 15%, transparent); }
.ss-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.ss-btn:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }

.ss-sec { display: flex; flex-direction: column; gap: 10px; }
.ss-who { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; margin: 0; font-size: 15px; font-weight: 400; color: var(--er-ink-soft); }
.ss-who strong { font-family: var(--er-font-display); font-size: 17px; font-weight: 600; color: var(--er-ink); }
.ss-face { width: 30px; height: 30px; border-radius: 50%; object-fit: cover; background: var(--er-ink); }
.ss-h { margin: 0; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }

.ss-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; margin: 0; padding: 0; list-style: none; }
.ss-card { display: flex; border: 1px solid var(--er-parchment-line); background: var(--er-parchment-light); }
.ss-card.is-featured { border-color: var(--er-ink-gold); box-shadow: inset 0 -3px 0 var(--er-ink-gold); }
.ss-link { flex: 1; display: flex; flex-direction: column; gap: 4px; min-height: 64px; padding: 10px 14px; color: var(--er-ink); text-decoration: none; }
.ss-link:hover { background: color-mix(in srgb, var(--er-ink-gold) 12%, transparent); }
.ss-link:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: -2px; }
.ss-name { font-size: 17px; font-weight: 700; overflow-wrap: anywhere; }
.ss-name--site { display: inline-flex; align-items: center; gap: 8px; }
.ss-site { font-size: 14px; color: var(--er-ink-muted); text-decoration: underline; text-decoration-color: var(--er-parchment-line); }
.ss-star { color: var(--er-ink-soft); font-weight: 700; }
.ss-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
.ss-note { margin: 0; font-size: 14px; color: var(--er-ink-muted); }

@media (max-width: 640px) {
  .ss-cards { grid-template-columns: 1fr; }
}
</style>
