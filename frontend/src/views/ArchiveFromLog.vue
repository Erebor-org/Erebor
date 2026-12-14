<template>
  <RegistreToolsLayout
    tool="archive"
    title="Archivage depuis le log"
    intro="Colle le message de départ du jeu : le registre retrouve les personnages et leurs mules, tu vérifies, puis tu archives."
  >
    <ol class="ar-steps" aria-label="Étapes">
      <li v-for="(s, i) in STEPS" :key="s.key" :class="{ 'is-current': step === s.key, 'is-done': i < stepIndex }" :aria-current="step === s.key ? 'step' : undefined">
        <button
          v-if="s.key === 'import' && step === 'preview'"
          type="button"
          class="ar-step-btn"
          @click="backToImport"
        >{{ i + 1 }}. {{ s.label }}</button>
        <span v-else>{{ i + 1 }}. {{ s.label }}<span v-if="i < stepIndex" aria-hidden="true"> ✓</span></span>
      </li>
    </ol>

    <!-- 1. Coller le log -->
    <FramePanel v-if="step === 'import'" variant="pierre" still class="ar-panel">
      <label class="tool-field" for="guild-log">Le message du jeu</label>
      <textarea
        id="guild-log"
        v-model="logText"
        rows="12"
        class="er-stone-in tool-input tool-input--mono"
        placeholder="[20:39] Red-Huissier ne fait plus partie de la guilde.&#10;[20:39] Worldeater ne fait plus partie de la guilde."
      />
      <p class="tool-note">
        Dans le jeu, ouvre l'onglet Guilde › Historique, sélectionne les lignes de départ, copie-les et colle-les ici.
        Les doublons sont ignorés.
      </p>
      <p v-if="errorMessage" class="tool-error" role="alert">{{ errorMessage }}</p>
      <div class="ar-actions">
        <ButtonRoyal size="sm" :disabled="!logText.trim() || isAnalyzing" @click="analyze">
          {{ isAnalyzing ? 'Analyse…' : 'Analyser les départs' }}
        </ButtonRoyal>
      </div>
    </FramePanel>

    <!-- 2. Vérifier -->
    <template v-else-if="step === 'preview' && analysis">
      <div class="ar-chips" aria-live="polite">
        <span class="tool-chip">{{ s.detectedCount }} pseudo{{ plural(s.detectedCount) }} détecté{{ plural(s.detectedCount) }}</span>
        <span class="tool-chip">{{ s.uniqueCount }} unique{{ plural(s.uniqueCount) }}<template v-if="s.duplicateCount"> ({{ s.duplicateCount }} doublon{{ plural(s.duplicateCount) }})</template></span>
        <span class="tool-chip ar-chip-go">{{ s.toArchiveCount }} à archiver</span>
        <span class="tool-chip">{{ s.alreadyArchivedCount }} déjà archivé{{ plural(s.alreadyArchivedCount) }}</span>
        <span class="tool-chip" :class="{ 'ar-chip-bad': s.notFoundCount }">{{ s.notFoundCount }} introuvable{{ plural(s.notFoundCount) }}</span>
      </div>

      <div class="ar-cols" :class="{ 'is-busy': isReanalyzing }" :aria-busy="isReanalyzing">
        <FramePanel variant="pierre" still class="ar-panel">
          <h2 class="ar-h2">À archiver · {{ toArchive.length }}</h2>
          <p class="tool-note">Les mules d'un personnage archivé sont archivées avec lui. Chaque ligne peut être retirée.</p>
          <p v-if="!toArchive.length" class="tool-muted">Personne à archiver.</p>
          <ul class="ar-list">
            <li v-for="g in groups" :key="g.item.key" class="ar-group">
              <ArchiveLogMemberCard :item="g.item" :rank="rankOf(g.item)" :mules="g.mules.length" removable @remove="removeItem" />
              <ArchiveLogMemberCard v-for="m in g.mules" :key="m.key" :item="m" nested removable @remove="removeItem" />
            </li>
          </ul>

          <div class="ar-add">
            <label class="tool-field" for="ar-add">Ajouter un personnage manuellement</label>
            <input
              id="ar-add"
              v-model="addQuery"
              type="search"
              class="er-stone-in tool-input"
              placeholder="Pseudo d'un personnage ou d'une mule (2 lettres au moins)"
              autocomplete="off"
            />
            <ul v-if="addQuery.trim().length >= 2" class="ar-suggest" aria-label="Suggestions">
              <li v-for="c in suggestions" :key="c.key">
                <button type="button" class="ar-suggest-btn" @click="addManual(c)">
                  <MemberCell :pseudo="c.pseudo" :cls="c.class" :who="c" :rank="c.type === 'character' ? c.rank : null">
                    <span class="tool-tag tool-tag--neutral">{{ c.type === 'mule' ? 'Mule' : 'Personnage' }}</span>
                    <span v-if="c.type === 'mule'">de {{ c.mainCharacterPseudo }}</span>
                  </MemberCell>
                  <span class="ar-suggest-add" aria-hidden="true">+ Ajouter</span>
                </button>
              </li>
              <li v-if="!suggestions.length" class="tool-muted ar-suggest-empty">
                {{ rosterLoaded ? 'Aucun résultat.' : 'Chargement du registre…' }}
              </li>
            </ul>
          </div>
        </FramePanel>

        <div class="ar-side">
          <FramePanel variant="pierre" still class="ar-panel">
            <h2 class="ar-h2">Déjà archivés · {{ alreadyArchived.length }}</h2>
            <p v-if="!alreadyArchived.length" class="tool-muted">Aucun.</p>
            <ul class="ar-list">
              <li v-for="i in alreadyArchived" :key="i.key"><ArchiveLogMemberCard :item="i" :rank="rankOf(i)" /></li>
            </ul>
          </FramePanel>
          <FramePanel variant="pierre" still class="ar-panel">
            <h2 class="ar-h2">Introuvables · {{ notFound.length }}</h2>
            <p class="tool-note">Aucune correspondance dans le registre : faute de frappe, ou personnage jamais inscrit.</p>
            <ul class="ar-list">
              <li v-for="i in notFound" :key="i.key"><ArchiveLogMemberCard :item="i" /></li>
            </ul>
            <button v-if="notFound.length" type="button" class="tool-btn ar-self-start" @click="copyNotFound">Copier les pseudos introuvables</button>
          </FramePanel>
        </div>
      </div>

      <FramePanel variant="pierre" still class="ar-bar">
        <p class="ar-bar-text">
          <strong>{{ summaryLine }}</strong>
          <span v-if="toArchive.length"> Ils restent consultables dans les archivés et peuvent être réintégrés à tout moment.</span>
        </p>
        <div class="ar-actions">
          <button type="button" class="tool-btn" @click="backToImport">Annuler</button>
          <ButtonRoyal variant="danger" size="sm" :disabled="!toArchive.length || isReanalyzing || isArchiving" @click="confirmOpen = true">
            Archiver les personnages
          </ButtonRoyal>
        </div>
      </FramePanel>
    </template>

    <!-- 3. Terminé -->
    <template v-else-if="step === 'done' && result">
      <FramePanel variant="pierre" still class="ar-panel ar-done">
        <span class="ar-seal" aria-hidden="true">✓</span>
        <h2 class="ar-h2">Archivage terminé</h2>
        <div class="ar-chips ar-chips--center">
          <span class="tool-chip">{{ result.summary.detectedCount }} pseudo{{ plural(result.summary.detectedCount) }} détecté{{ plural(result.summary.detectedCount) }}</span>
          <span class="tool-chip">{{ result.summary.uniqueCount }} unique{{ plural(result.summary.uniqueCount) }}</span>
          <span class="tool-chip ar-chip-go">{{ doneLine }}</span>
          <span class="tool-chip" :class="{ 'ar-chip-bad': result.summary.notFoundCount }">{{ result.summary.notFoundCount }} introuvable{{ plural(result.summary.notFoundCount) }}</span>
        </div>
        <ButtonRoyal size="sm" @click="reset">Nouvel archivage</ButtonRoyal>
      </FramePanel>
      <div class="ar-done-lists">
        <FramePanel v-for="l in doneLists" :key="l.key" variant="pierre" still class="ar-panel">
          <h2 class="ar-h2">{{ l.title }} · {{ l.items.length }}</h2>
          <p v-if="!l.items.length" class="tool-muted">Aucun.</p>
          <ul class="ar-list">
            <li v-for="i in l.items" :key="i.key"><ArchiveLogMemberCard :item="i" :rank="rankOf(i)" show-status /></li>
          </ul>
        </FramePanel>
      </div>
    </template>

    <ToolConfirm
      :open="confirmOpen"
      title="Confirmer l'archivage"
      confirm-label="Archiver les personnages"
      :busy="isArchiving"
      wide
      @cancel="confirmOpen = false"
      @confirm="execute"
    >
      <p>{{ confirmCount }}</p>
      <ul class="ar-confirm-list">
        <li v-for="i in toArchive" :key="i.key">
          <MemberCell :pseudo="i.pseudo" :cls="i.class" :who="i" :rank="i.type === 'character' ? rankOf(i) : null">
            <span class="tool-tag tool-tag--neutral">{{ i.type === 'mule' ? 'Mule' : 'Personnage' }}</span>
            <span v-if="i.type === 'mule' && i.mainCharacterPseudo">de {{ i.mainCharacterPseudo }}</span>
          </MemberCell>
        </li>
      </ul>
      <p class="tool-note">Ils restent consultables dans les membres archivés et pourront être réintégrés.</p>
    </ToolConfirm>
  </RegistreToolsLayout>
</template>

<script setup>
import { computed, ref } from 'vue';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import MemberCell from '@/components/registre/tools/MemberCell.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ArchiveLogMemberCard from '@/components/ArchiveLogMemberCard.vue';
import { useToasts } from '@/composables/useToasts';
import { apiError } from '@/services/registreApi';
import { analyzeGuildLog, executeGuildLogArchive, fetchRosterForManualAdd } from '@/services/archiveLogService';

// Outil « Archivage depuis le log » (spec 05 § 4 et § 10), en 3 étapes. Logique et endpoints
// inchangés : /archive-log/analyze (lecture seule) puis /archive-log/execute (ROLE_ADMIN).
const STEPS = [
  { key: 'import', label: 'Coller le log' },
  { key: 'preview', label: 'Vérifier' },
  { key: 'done', label: 'Terminé' },
];
const { toast, toastError } = useToasts();

const step = ref('import');
const stepIndex = computed(() => STEPS.findIndex((x) => x.key === step.value));
const logText = ref('');
const analysis = ref(null);
const result = ref(null);
const errorMessage = ref('');
const isAnalyzing = ref(false);
const isReanalyzing = ref(false);
const isArchiving = ref(false);
const confirmOpen = ref(false);
const excludedKeys = ref([]);
const additionalKeys = ref([]);
const plural = (n) => (n > 1 ? 's' : '');

// ── Registre (ajout manuel, rangs, nombre de mules) ────────────────────────
const roster = ref([]);
const rosterLoaded = ref(false);
const rosterByKey = computed(() => new Map(roster.value.map((r) => [r.key, r])));
async function loadRoster() {
  if (rosterLoaded.value) return;
  try {
    const characters = await fetchRosterForManualAdd();
    const flat = [];
    characters.forEach((c) => {
      flat.push({ key: `character:${c.id}`, pseudo: c.pseudo, class: c.class, type: 'character', isArchived: c.isArchived, rank: c.rank || null });
      (c.mules || []).forEach((m) => flat.push({
        key: `mule:${m.id}`, pseudo: m.pseudo, class: m.class, type: 'mule', isArchived: m.isArchived, mainCharacterPseudo: c.pseudo,
      }));
    });
    roster.value = flat;
    rosterLoaded.value = true;
  } catch {
    // Sans le registre, l'ajout manuel ne propose rien et les rangs ne s'affichent pas.
  }
}
const rankOf = (item) => rosterByKey.value.get(item.key)?.rank || null;

// ── Étape 2 ────────────────────────────────────────────────────────────────
const s = computed(() => analysis.value?.summary || {});
const items = computed(() => analysis.value?.items || []);
const toArchive = computed(() => items.value.filter((i) => i.status === 'to_archive'));
const alreadyArchived = computed(() => items.value.filter((i) => i.status === 'already_archived'));
const notFound = computed(() => items.value.filter((i) => i.status === 'not_found'));
const characterCount = computed(() => toArchive.value.filter((i) => i.type === 'character').length);
const muleCount = computed(() => toArchive.value.filter((i) => i.type === 'mule').length);

// Les mules à archiver sont rangées sous leur personnage quand il part aussi.
const groups = computed(() => {
  const chars = toArchive.value.filter((i) => i.type === 'character');
  const byMain = new Map(chars.map((c) => [c.pseudo, { item: c, mules: [] }]));
  const alone = [];
  toArchive.value.filter((i) => i.type === 'mule').forEach((m) => {
    const g = byMain.get(m.mainCharacterPseudo);
    if (g) g.mules.push(m); else alone.push({ item: m, mules: [] });
  });
  return [...byMain.values(), ...alone];
});

const summaryLine = computed(() => {
  const c = characterCount.value;
  const m = muleCount.value;
  if (!c && !m) return 'Rien à archiver.';
  if (!c) return `${m} mule${plural(m)} ser${m > 1 ? 'ont' : 'a'} archivée${plural(m)}.`;
  const who = `${c} personnage${plural(c)} ser${c > 1 ? 'ont' : 'a'} archivé${plural(c)}`;
  return m ? `${who}, avec ${m} mule${plural(m)}.` : `${who}.`;
});
const confirmCount = computed(() => {
  const c = characterCount.value;
  const m = muleCount.value;
  return `À archiver : ${[c && `${c} personnage${plural(c)}`, m && `${m} mule${plural(m)}`].filter(Boolean).join(' et ')}.`;
});

const addQuery = ref('');
const suggestions = computed(() => {
  const q = addQuery.value.trim().toLowerCase();
  if (q.length < 2) return [];
  const present = new Set(items.value.map((i) => i.key));
  return roster.value.filter((c) => !c.isArchived && !present.has(c.key) && c.pseudo.toLowerCase().includes(q)).slice(0, 8);
});

async function analyze() {
  errorMessage.value = '';
  isAnalyzing.value = true;
  loadRoster();
  try {
    analysis.value = await analyzeGuildLog(logText.value, excludedKeys.value, additionalKeys.value);
    step.value = 'preview';
  } catch (e) {
    errorMessage.value = apiError(e, 'Impossible d’analyser ce log. Vérifie le format et réessaie.');
  } finally {
    isAnalyzing.value = false;
  }
}
async function reanalyze() {
  isReanalyzing.value = true;
  try {
    analysis.value = await analyzeGuildLog(logText.value, excludedKeys.value, additionalKeys.value);
  } catch (e) {
    toastError(apiError(e, 'Impossible de mettre à jour la vérification.'));
  } finally {
    isReanalyzing.value = false;
  }
}
function addManual(c) {
  if (!additionalKeys.value.includes(c.key)) additionalKeys.value.push(c.key);
  addQuery.value = '';
  reanalyze();
}
function removeItem(item) {
  const i = additionalKeys.value.indexOf(item.key);
  // Ajouté à la main puis retiré : on annule l'ajout. Sinon on l'exclut (ses mules suivent).
  if (i !== -1) additionalKeys.value.splice(i, 1);
  else if (!excludedKeys.value.includes(item.key)) excludedKeys.value.push(item.key);
  reanalyze();
}
async function copyNotFound() {
  try {
    await navigator.clipboard.writeText(notFound.value.map((i) => i.pseudo || i.logPseudo).join('\n'));
    toast('Pseudos introuvables copiés dans le presse-papiers.');
  } catch {
    toastError('Impossible de copier les pseudos.');
  }
}

// Retour à l'étape 1 sans rien archiver : le texte collé est gardé (décision du 9 décembre 2026).
function backToImport() {
  step.value = 'import';
  analysis.value = null;
  excludedKeys.value = [];
  additionalKeys.value = [];
  addQuery.value = '';
  errorMessage.value = '';
}

// ── Étape 3 ────────────────────────────────────────────────────────────────
async function execute() {
  isArchiving.value = true;
  try {
    result.value = await executeGuildLogArchive(logText.value, excludedKeys.value, additionalKeys.value);
    confirmOpen.value = false;
    step.value = 'done';
    toast(`${result.value.summary.toArchiveCount} élément${plural(result.value.summary.toArchiveCount)} archivé${plural(result.value.summary.toArchiveCount)}.`);
  } catch (e) {
    toastError(apiError(e, 'L’archivage a échoué.'));
  } finally {
    isArchiving.value = false;
  }
}
const resultItems = computed(() => result.value?.items || []);
const doneLists = computed(() => [
  { key: 'archived', title: 'Archivés', items: resultItems.value.filter((i) => i.status === 'archived') },
  { key: 'already', title: 'Déjà archivés', items: resultItems.value.filter((i) => i.status === 'already_archived') },
  { key: 'notfound', title: 'Introuvables', items: resultItems.value.filter((i) => i.status === 'not_found') },
]);
const doneLine = computed(() => {
  const archived = doneLists.value[0].items;
  const c = archived.filter((i) => i.type === 'character').length;
  const m = archived.filter((i) => i.type === 'mule').length;
  return `${c} archivé${plural(c)}${m ? `, et ${m} mule${plural(m)}` : ''}`;
});
function reset() {
  backToImport();
  logText.value = '';
  result.value = null;
}
</script>

<style scoped>
.ar-steps { display: flex; flex-wrap: wrap; gap: 8px 22px; margin: 0; padding: 0; list-style: none; font-family: var(--er-font-display); font-size: 14px; letter-spacing: .06em; color: var(--er-faint); }
.ar-steps li.is-current { color: var(--er-gold-pale); border-bottom: 2px solid var(--er-gold); padding-bottom: 2px; }
.ar-steps li.is-done { color: var(--er-gold-light); }
.ar-step-btn { padding: 0; border: 0; background: none; color: var(--er-gold-light); font: inherit; text-decoration: underline; cursor: pointer; }
.ar-step-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

.ar-panel { display: flex; flex-direction: column; gap: 12px; padding: 20px; }
.ar-h2 { margin: 0; font-family: var(--er-font-display); font-size: 18px; font-weight: 600; color: var(--er-text); }
.ar-actions { display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap; }
.ar-self-start { align-self: flex-start; }

.ar-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.ar-chips--center { justify-content: center; }
.ar-chip-go { border-color: var(--er-gold); color: var(--er-gold-pale); }
.ar-chip-bad { border-color: var(--er-red-bright); }

.ar-cols { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); gap: 18px; align-items: start; transition: opacity .15s; }
.ar-cols.is-busy { opacity: .5; pointer-events: none; }
.ar-side { display: flex; flex-direction: column; gap: 18px; }
.ar-list { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.ar-group { display: flex; flex-direction: column; gap: 4px; }

.ar-add { display: flex; flex-direction: column; gap: 8px; padding-top: 6px; border-top: 1px solid var(--er-line-soft); }
.ar-suggest { display: flex; flex-direction: column; gap: 4px; margin: 0; padding: 0; list-style: none; }
.ar-suggest-btn { display: flex; align-items: center; gap: 10px; width: 100%; padding: 6px 10px; border: 1px solid var(--er-line-soft); background: rgba(0, 0, 0, .2); color: inherit; font: inherit; text-align: left; cursor: pointer; }
.ar-suggest-btn > :first-child { flex: 1; min-width: 0; }
.ar-suggest-btn:hover { border-color: var(--er-gold); }
.ar-suggest-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 1px; }
.ar-suggest-add { color: var(--er-gold-light); font-size: 14px; white-space: nowrap; }
.ar-suggest-empty { padding: 6px 2px; }

.ar-bar { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; padding: 16px 20px; }
.ar-bar-text { margin: 0; flex: 1; min-width: 260px; }

.ar-done { align-items: center; text-align: center; padding: 28px 20px; }
.ar-seal {
  display: grid;
  place-items: center;
  width: 72px;
  height: 72px;
  border-radius: 50%;
  background: var(--er-wax);
  color: var(--er-wax-text);
  font-family: var(--er-font-display);
  font-size: 30px;
  font-weight: 700;
  box-shadow: 0 4px 10px rgba(40, 10, 10, .45), inset 0 0 0 5px rgba(0, 0, 0, .12);
}
.ar-done-lists { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; align-items: start; }

.ar-confirm-list { display: flex; flex-direction: column; gap: 6px; max-height: 50vh; overflow-y: auto; margin: 0; padding: 0; list-style: none; }

@media (prefers-reduced-motion: reduce) { .ar-cols { transition: none; } }
@media (max-width: 1100px) {
  .ar-cols, .ar-done-lists { grid-template-columns: minmax(0, 1fr); }
}
@media (max-width: 600px) {
  .ar-panel { padding: 16px 14px; }
  .ar-actions > * { flex: 1; }
}
</style>
