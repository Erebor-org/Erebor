<template>
  <article class="cs" :aria-labelledby="`${uid}-name`">
    <header class="cs-head">
      <span class="pf-portrait"><img :src="classIcon(character.class, character)" alt="" /></span>
      <div class="cs-who">
        <strong :id="`${uid}-name`">{{ character.pseudo }}</strong>
        <span>{{ meta }}</span>
      </div>
      <span class="cs-count" :aria-label="`${stuffs.length} stuffs sur ${STUFFS_MAX}`">{{ stuffs.length }} / {{ STUFFS_MAX }}</span>
    </header>

    <ul v-if="stuffs.length" class="cs-list">
      <li v-for="(s, i) in stuffs" :key="s.id ?? `new-${i}-${s.url}`" class="cs-row">
        <SiteMark site="DOFUSBOOK" class="cs-mark" />
        <div class="cs-name">
          <input
            :id="`${uid}-label-${i}`"
            :value="s.label"
            class="pf-input"
            maxlength="60"
            autocomplete="off"
            :aria-label="`Nom du stuff ${i + 1} de ${character.pseudo}`"
            :aria-invalid="isLabelValid(s.label) ? 'false' : 'true'"
            @input="onLabel(i, $event.target.value)"
          />
          <p v-if="!isLabelValid(s.label)" class="pf-note cs-error">Donne-lui un nom (60 caractères au plus).</p>
        </div>
        <a :href="s.url" :title="s.url" class="cs-url" v-bind="EXTERNAL_LINK">{{ displayUrl(s.url) }}<span class="pf-sr-only"> (nouvel onglet)</span></a>
        <span v-if="s.featured" class="cs-badge">Principal</span>
        <button v-else type="button" class="pf-btn pf-btn--sm cs-feature" @click="onFeature(i)">
          Mettre en avant<span class="pf-sr-only"> {{ s.label }}</span>
        </button>
        <button type="button" class="pf-btn pf-btn--sm cs-remove" :aria-label="`Retirer le stuff ${s.label || i + 1}`" @click="onRemove(i)">✕</button>
      </li>
    </ul>

    <form v-if="adding" class="cs-add" @submit.prevent="onAdd">
      <label class="pf-label" :for="`${uid}-url`">Lien Dofusbook</label>
      <input :id="`${uid}-url`" ref="urlInput" v-model="draftUrl" class="pf-input" inputmode="url" autocomplete="off" placeholder="https://d-bk.net/fr/d/…" :aria-describedby="`${uid}-seen`" />
      <p :id="`${uid}-seen`" class="cs-seen" :class="{ 'is-ok': recognized.ok }" aria-live="polite">
        <template v-if="draftUrl.trim()">
          <SiteMark v-if="recognized.ok" site="DOFUSBOOK" small />
          {{ recognitionText(recognized) }}
        </template>
      </p>
      <label class="pf-label" :for="`${uid}-newlabel`">Son nom</label>
      <input :id="`${uid}-newlabel`" v-model="draftLabel" class="pf-input" maxlength="60" autocomplete="off" placeholder="PvM Air 200, XP sagesse…" />
      <div class="cs-add-actions">
        <button type="button" class="pf-btn pf-btn--sm" @click="closeAdd">Annuler</button>
        <ButtonRoyal type="submit" size="sm" :disabled="!canSubmit">Ajouter</ButtonRoyal>
      </div>
    </form>
    <button v-else-if="canAddStuff(stuffs)" type="button" class="cs-open" @click="openAdd">+ Ajouter un stuff Dofusbook<span class="pf-sr-only"> à {{ character.pseudo }}</span></button>
  </article>
</template>

<script setup>
import { computed, nextTick, ref, useId } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import SiteMark from './SiteMark.vue';
import { me } from '@/services/profileApi';
import { useProfileEditor } from '@/composables/useProfileEditor';
import { classIcon, classLabel } from '@/utils/classes';
import { EXTERNAL_LINK, STUFFS_MAX, recognitionText, recognizeStuff } from '@/utils/linkSites';
import { addStuff, canAddStuff, featureStuff, isLabelValid, removeStuff, renameStuff, stuffsPayload } from '@/utils/stuffList';

// Un personnage et ses stuffs, dans « Mes personnages et leurs stuffs » (Mon profil, lot 08.1,
// maquette P5) : jusqu'à 5 stuffs Dofusbook, un seul mis en avant (« Principal »). Chaque
// changement envoie la liste complète (600 ms pour un nom, aussitôt pour un clic) ; une ligne
// sans nom reste affichée et rien ne part. Le lien s'ouvre dans un nouvel onglet, jamais chargé ici.
const props = defineProps({
  character: { type: Object, required: true },
  saver: { type: Object, required: true },
});

const uid = `cs-${useId()}`;
const editor = useProfileEditor();
const target = () => editor.profile.value.characters.find((c) => c.type === props.character.type && c.id === props.character.id);
const stuffs = computed(() => props.character.stuffs ?? []);

const meta = computed(() => {
  const parts = [classLabel(props.character.class)];
  if (props.character.level) parts.push(`niveau ${props.character.level}`);
  parts.push(props.character.type === 'character' ? 'principal' : 'mule');
  return parts.join(' · ');
});

// Le lien sans « https:// » : la fin est coupée par le CSS, il est complet au survol.
const displayUrl = (url) => url.replace(/^https:\/\//i, '');

function commit(list, delay) {
  const c = target();
  c.stuffs = list;
  const payload = stuffsPayload(list);
  if (!payload) return;
  props.saver.queue(`stuffs:${c.type}:${c.id}`, async () => {
    const result = await me.replaceStuffs(c.type, c.id, payload);
    // Les noms saisis restent tels quels à l'écran (on ne réécrit pas un champ en cours de frappe) :
    // seuls les identifiants et le lien mis en avant reviennent du serveur.
    result.stuffs.forEach((s, i) => {
      if (c.stuffs[i] && c.stuffs[i].url === s.url) c.stuffs[i].id = s.id;
    });
    c.dofusbookUrl = result.dofusbookUrl;
  }, delay);
}

const onLabel = (i, value) => commit(renameStuff(stuffs.value, i, value), 600);
const onFeature = (i) => commit(featureStuff(stuffs.value, i), 0);
const onRemove = (i) => commit(removeStuff(stuffs.value, i), 0);

// ── ajout ──
const adding = ref(false);
const draftUrl = ref('');
const draftLabel = ref('');
const urlInput = ref(null);
const recognized = computed(() => recognizeStuff(draftUrl.value));
const canSubmit = computed(() => recognized.value.ok && isLabelValid(draftLabel.value) && canAddStuff(stuffs.value));

async function openAdd() {
  adding.value = true;
  await nextTick();
  urlInput.value?.focus();
}
function closeAdd() {
  adding.value = false;
  draftUrl.value = '';
  draftLabel.value = '';
}
function onAdd() {
  if (!canSubmit.value) return;
  commit(addStuff(stuffs.value, { label: draftLabel.value, url: recognized.value.url }), 0);
  closeAdd();
}
</script>

<style scoped>
.cs { display: flex; flex-direction: column; gap: 12px; padding: 14px 16px; background: color-mix(in srgb, var(--er-bg) 55%, transparent); border: 1px solid var(--er-line-soft); }
.cs-head { display: flex; align-items: center; gap: 14px; }
.cs-who { flex: 1; display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.cs-who strong { font-family: var(--er-font-display); font-size: 19px; font-weight: 600; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.cs-who span { font-size: 14px; color: var(--er-text-soft); }
.cs-count { flex: none; padding: 2px 8px; font-size: 13px; color: var(--er-gold-light); border: 1px solid var(--er-line); }

.cs-list { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.cs-row {
  display: grid;
  grid-template-columns: auto minmax(140px, 220px) minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 10px 12px;
  padding: 10px 0;
  border-top: 1px solid var(--er-line-soft);
}
.cs-name { min-width: 0; }
.cs-name .pf-input { width: 100%; }
.cs-error { margin: 4px 0 0; color: var(--er-gold-pale); }
.cs-url { min-width: 0; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; font-size: 14px; color: var(--er-text-soft); text-decoration: underline; text-decoration-color: var(--er-line); }
.cs-url:hover { color: var(--er-gold-pale); }
.cs-url:focus-visible { outline: 2px solid var(--er-gold-light); outline-offset: 2px; }
.cs-badge { justify-self: end; padding: 3px 10px; font-size: 13px; color: var(--er-gold-pale); background: color-mix(in srgb, var(--er-gold) 18%, transparent); border: 1px solid var(--er-gold); border-radius: 999px; white-space: nowrap; }
.cs-feature { white-space: nowrap; }
.cs-remove { min-width: 40px; justify-content: center; }

.cs-open {
  align-self: flex-start;
  min-height: 40px;
  padding: 6px 14px;
  font: inherit;
  font-size: 15px;
  color: var(--er-gold-light);
  background: transparent;
  border: 1px dashed var(--er-line);
  cursor: pointer;
}
.cs-open:hover { color: var(--er-gold-pale); border-color: var(--er-gold); }
.cs-open:focus-visible { outline: 2px solid var(--er-gold-light); outline-offset: 2px; }

.cs-add { display: grid; grid-template-columns: auto minmax(0, 1fr); align-items: center; gap: 8px 12px; padding-top: 12px; border-top: 1px solid var(--er-line-soft); }
.cs-add .pf-label { margin: 0; }
.cs-seen { grid-column: 2; display: flex; align-items: center; gap: 8px; min-height: 1.4em; margin: 0; font-size: 14px; color: var(--er-gold-pale); }
.cs-seen.is-ok { color: var(--er-el-air); }
.cs-add-actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 10px; }

@media (max-width: 640px) {
  .cs-row { grid-template-columns: auto minmax(0, 1fr) auto; }
  .cs-name { grid-column: 2 / 4; }
  .cs-url { grid-column: 2 / 4; grid-row: 2; }
  .cs-mark { grid-row: 1 / 3; align-self: start; margin-top: 6px; }
  .cs-badge, .cs-feature { grid-column: 2; grid-row: 3; justify-self: start; }
  .cs-remove { grid-column: 3; grid-row: 3; }
  .cs-add { grid-template-columns: 1fr; }
  .cs-seen { grid-column: 1; }
}
</style>
