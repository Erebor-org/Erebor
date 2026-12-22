<template>
  <div class="ll">
    <ul v-if="links.length" class="ll-list">
      <li v-for="(l, i) in links" :key="l.id ?? `new-${i}-${l.url}`" class="ll-row">
        <SiteMark :site="l.site" class="ll-mark" />
        <div class="ll-what">
          <strong class="ll-site">{{ l.site === 'AUTRE' ? l.domain : l.siteName }}<small v-if="l.site === 'AUTRE'"> · Autre site</small></strong>
          <input
            :value="l.label"
            class="pf-input ll-label"
            maxlength="60"
            autocomplete="off"
            :aria-label="`Ce que c'est : ${l.site === 'AUTRE' ? l.domain : l.siteName}`"
            :aria-invalid="isLabelValid(l.label) ? 'false' : 'true'"
            @input="onLabel(i, $event.target.value)"
          />
          <p v-if="!isLabelValid(l.label)" class="pf-note ll-error">Dis ce que c'est (60 caractères au plus).</p>
        </div>
        <a :href="l.url" :title="l.url" class="ll-url" v-bind="EXTERNAL_LINK">{{ l.url.replace(/^https:\/\//i, '') }}<span class="pf-sr-only"> (nouvel onglet)</span></a>
        <button type="button" class="pf-btn pf-btn--sm ll-remove" :aria-label="`Retirer le lien ${l.label || l.domain}`" @click="onRemove(i)">✕</button>
      </li>
    </ul>
    <p v-else class="pf-note ll-none">{{ memberMode ? 'Aucun lien pour l’instant.' : 'Aucun lien pour l’instant. Ta collection, ton compte Dofusbook, tes skins…' }}</p>

    <form class="ll-add" @submit.prevent="onAdd">
      <label class="ll-kicker" :for="`${uid}-url`">Ajouter un lien</label>
      <div class="ll-add-row">
        <input
          :id="`${uid}-url`"
          v-model="draft"
          class="pf-input"
          inputmode="url"
          autocomplete="off"
          placeholder="https://…"
          :disabled="full"
          :aria-describedby="`${uid}-seen`"
        />
        <p :id="`${uid}-seen`" class="ll-seen" :class="{ 'is-ok': recognized.ok }" aria-live="polite">
          <template v-if="full">Six liens au plus : retire-en un pour en ajouter.</template>
          <template v-else-if="draft.trim()">
            <SiteMark v-if="recognized.ok" :site="recognized.site" small />
            {{ recognitionText(recognized) }}
          </template>
        </p>
        <ButtonRoyal type="submit" size="sm" :disabled="!canSubmit">Ajouter</ButtonRoyal>
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed, ref, useId } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import SiteMark from './SiteMark.vue';
import { me } from '@/services/profileApi';
import { useProfileEditor } from '@/composables/useProfileEditor';
import { EXTERNAL_LINK, recognitionText, recognizeLink } from '@/utils/linkSites';
import { addLink, canAddLink, isLabelValid, linksPayload, removeLink, renameLink } from '@/utils/stuffList';

// « Ma bibliothèque » (Mon profil, lot 08.1, maquette P5) : jusqu'à 6 liens vers Dofusbook,
// DofusCollection, Barbofus, DofusDB ou un autre site, reconnu en direct à partir du lien. Un lien
// ajouté prend un nom selon son site (« Ma collection »…), modifiable ensuite. Liste complète
// envoyée à chaque changement ; rien n'est chargé depuis ces sites.
const props = defineProps({
  saver: { type: Object, required: true },
  memberMode: { type: Boolean, default: false },
});

const uid = `ll-${useId()}`;
const editor = useProfileEditor();
const links = computed(() => editor.profile.value.links ?? []);
const full = computed(() => !canAddLink(links.value));

const draft = ref('');
const recognized = computed(() => recognizeLink(draft.value));
const canSubmit = computed(() => !full.value && recognized.value.ok);

function commit(list, delay) {
  const profile = editor.profile.value;
  profile.links = list;
  const payload = linksPayload(list);
  if (!payload) return;
  props.saver.queue('links', async () => {
    const result = await me.replaceLinks(payload);
    // Le serveur fait foi pour le site ; les noms en cours de frappe restent tels quels.
    result.links.forEach((l, i) => {
      const mine = profile.links[i];
      if (mine && mine.url === l.url) Object.assign(mine, { id: l.id, site: l.site, siteName: l.siteName, domain: l.domain });
    });
  }, delay);
}

const onLabel = (i, value) => commit(renameLink(links.value, i, value), 600);
const onRemove = (i) => commit(removeLink(links.value, i), 0);
function onAdd() {
  if (!canSubmit.value) return;
  commit(addLink(links.value, draft.value), 0);
  draft.value = '';
}

</script>

<style scoped>
.ll { display: flex; flex-direction: column; gap: 16px; }
.ll-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.ll-row {
  display: grid;
  grid-template-columns: auto minmax(170px, 240px) minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px 14px;
  padding: 10px 0;
  border-bottom: 1px solid var(--er-line-soft);
}
.ll-what { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.ll-site { font-size: 17px; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.ll-site small { font-size: 13px; font-weight: 400; color: var(--er-text-soft); }
.ll-label { width: 100%; min-height: 36px; padding-block: 4px; font-size: 15px; }
.ll-error { margin: 0; color: var(--er-gold-pale); }
.ll-url { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: 14px; color: var(--er-text-soft); text-decoration: underline; text-decoration-color: var(--er-line); }
.ll-url:hover { color: var(--er-gold-pale); }
.ll-url:focus-visible { outline: 2px solid var(--er-gold-light); outline-offset: 2px; }
.ll-remove { min-width: 40px; justify-content: center; }
.ll-none { margin: 0; }

.ll-add { display: flex; flex-direction: column; gap: 8px; }
.ll-kicker { font-family: var(--er-font-display); font-size: 13px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.ll-add-row { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 10px 14px; }
.ll-seen { display: flex; align-items: center; gap: 8px; max-width: 260px; min-height: 1.4em; margin: 0; font-size: 14px; color: var(--er-gold-pale); }
.ll-seen.is-ok { color: var(--er-el-air); }

@media (max-width: 640px) {
  .ll-row { grid-template-columns: auto minmax(0, 1fr) auto; }
  .ll-mark { align-self: start; margin-top: 2px; }
  .ll-url { grid-column: 2 / 4; grid-row: 2; }
  .ll-add-row { grid-template-columns: 1fr; }
  .ll-seen { max-width: none; }
}
</style>
