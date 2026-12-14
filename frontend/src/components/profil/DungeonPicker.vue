<template>
  <div class="dp">
    <div class="dp-filters">
      <div class="dp-bands" role="group" aria-label="Tranche de niveau">
        <button
          v-for="b in LEVEL_BANDS"
          :key="b.key"
          type="button"
          :aria-pressed="band === b.key"
          @click="band = b.key"
        >{{ b.label }}</button>
      </div>
      <label class="dp-area">
        <span class="pf-sr-only">Zone</span>
        <select v-model="areaId" class="pf-select">
          <option value="">Toutes les zones</option>
          <option v-for="a in areas" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
        </select>
      </label>
      <label class="dp-search">
        <span class="pf-sr-only">Chercher un donjon</span>
        <input v-model="query" type="search" class="pf-input" placeholder="Chercher un donjon…" />
      </label>
    </div>

    <form class="dp-quick" @submit.prevent="quickFill">
      <label for="dp-quick-level">Aller vite : je suis partant pour tous les donjons jusqu'au niveau</label>
      <input id="dp-quick-level" v-model="quickLevel" class="pf-input pf-level" type="text" inputmode="numeric" maxlength="3" />
      <button type="submit" class="pf-btn pf-btn--sm" :disabled="parseLevel(quickLevel) === null">Cocher « partant »</button>
      <span class="pf-note">Ne remplace pas ce que tu as déjà coché.</span>
      <span v-if="quickNote" class="dp-quick-note" role="status">{{ quickNote }}</span>
    </form>

    <ul class="dp-legend">
      <li v-for="s in DUNGEON_STATES" :key="s.code" :style="{ '--state': s.color }">
        <span class="dp-legend-icon"><StateIcon :icon="s.icon" /></span>
        <span><strong>{{ s.label }} · {{ counts[s.code] }}</strong><br />{{ s.definition }}</span>
      </li>
    </ul>
    <p class="dp-meta pf-note">
      <span>Succès visés : <strong>{{ targetCount }}</strong> · le bouton « Succès » d'un donjon ouvre ses succès pour en cibler un ou plusieurs.</span>
      <span>{{ visible.length }} donjon{{ visible.length > 1 ? 's' : '' }} affiché{{ visible.length > 1 ? 's' : '' }} sur {{ dungeons.length }}</span>
    </p>

    <p v-if="loadError" class="pf-callout pf-callout--error" role="alert">{{ loadError }}</p>
    <p v-else-if="loading" class="pf-note">Chargement des donjons…</p>
    <p v-else-if="!dungeons.length" class="pf-note">Les donjons ne sont pas encore chargés sur le site : un Meneur doit lancer la synchronisation.</p>

    <div v-else class="dp-list" :class="{ 'dp-list--scroll': scroll }">
      <p v-if="!visible.length" class="pf-note dp-empty">Aucun donjon ne correspond à ces filtres.</p>
      <article v-for="d in visible" :key="d.id" class="dp-row" :class="{ 'dp-row--open': openId === d.id }">
        <div class="dp-main">
          <span class="dp-level" :aria-label="`Niveau ${d.level}`">{{ d.level }}</span>
          <img v-if="d.image" class="dp-img" :src="d.image" alt="" width="44" height="44" loading="lazy" />
          <span v-else class="dp-img dp-img--none" aria-hidden="true"></span>
          <div class="dp-name">
            <h4>{{ d.name }}</h4>
            <p>
              <span v-if="d.area">{{ d.area.name }}</span><span v-if="d.area && d.boss"> · </span><span v-if="d.boss">{{ d.boss.name }}</span>
            </p>
            <label v-if="d.hasExpedition" class="dp-expe" :class="{ 'dp-expe--off': !canExpedition(d) }">
              <input
                type="checkbox"
                :checked="Boolean(statuses[d.id]?.withExpedition)"
                :disabled="!canExpedition(d)"
                @change="toggleExpedition(d, $event.target.checked)"
              />
              Expédition
              <span v-if="!canExpedition(d)" class="pf-sr-only">(avec « Partant » ou « Je fais passer » seulement)</span>
            </label>
          </div>
          <div class="dp-states" role="group" :aria-label="`État pour ${d.name}`">
            <button
              v-for="s in DUNGEON_STATES"
              :key="s.code"
              type="button"
              class="dp-state"
              :style="{ '--state': s.color }"
              :aria-pressed="statuses[d.id]?.status === s.code"
              :aria-label="s.label"
              @click="setStatus(d, s.code)"
            >
              <StateIcon :icon="s.icon" />
              <span class="dp-state-long">{{ s.label }}</span><span class="dp-state-short">{{ s.short }}</span>
            </button>
          </div>
          <button
            v-if="d.achievementCount > 0"
            type="button"
            class="dp-ach-btn"
            :aria-expanded="openId === d.id"
            :aria-controls="`dp-ach-${d.id}`"
            @click="togglePanel(d)"
          >
            <StateIcon icon="trophy" />
            Succès
            <span v-if="targetsOf(d.id).length" class="dp-ach-pill">{{ targetsOf(d.id).length }}</span>
            <span class="dp-ach-count">{{ targetsOf(d.id).length ? `/ ${d.achievementCount}` : `(${d.achievementCount})` }}</span>
            <span aria-hidden="true">{{ openId === d.id ? '▴' : '▾' }}</span>
          </button>
        </div>

        <div v-if="openId === d.id" :id="`dp-ach-${d.id}`" class="dp-ach">
          <p class="pf-note">Coche les succès que tu vises : la guilde saura que tu cherches un groupe pour eux.</p>
          <p v-if="achievements[d.id] === 'error'" class="pf-callout pf-callout--error">Impossible de charger les succès de ce donjon.</p>
          <p v-else-if="!achievements[d.id]" class="pf-note">Chargement…</p>
          <ul v-else>
            <li v-for="a in achievements[d.id]" :key="a.id">
              <label>
                <input type="checkbox" :checked="targetsOf(d.id).includes(a.id)" @change="toggleTarget(d, a.id, $event.target.checked)" />
                <strong><img v-if="a.icon" :src="a.icon" alt="" width="24" height="24" loading="lazy" class="dp-ach-icon" />{{ a.name }}</strong>
                <span>{{ a.description }}</span>
              </label>
            </li>
          </ul>
        </div>
      </article>
    </div>
    <p class="pf-note dp-foot">
      Clique une deuxième fois sur un état pour l'enlever. La case Expédition n'apparaît que sur les donjons qui en ont une.
      Liste des donjons classiques de Dofus 3 (dofusdb).
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import StateIcon from './StateIcon.vue';
import { referentials, me } from '@/services/profileApi';
import { useProfileEditor } from '@/composables/useProfileEditor';
import {
  DUNGEON_STATES, EXPEDITION_STATES, LEVEL_BANDS, dungeonStatusMap, matchesDungeonFilters, parseLevel,
} from '@/utils/helpVocabulary';

// Les donjons du profil : filtres (tranche, zone, recherche), « Aller vite », trois états par
// donjon (bleu ✓, or ★, rose loupe ; un second clic retire l'état), case Expédition, et
// succès visés dans un panneau sous la ligne. Chaque changement part au serveur après un
// court délai (useSaver du parent), par lot.
const props = defineProps({
  saver: { type: Object, default: null },
  // Liste dans un cadre qui défile (grand écran) ; sur téléphone, la page défile.
  scroll: { type: Boolean, default: true },
});

const editor = useProfileEditor();
const profile = editor.profile;
const saver = props.saver ?? editor.saver;
const dungeons = ref([]);
const areas = ref([]);
const loading = ref(true);
const loadError = ref('');
const band = ref('all');
const areaId = ref('');
const query = ref('');
const quickLevel = ref('');
const quickNote = ref('');
const openId = ref(null);
const achievements = reactive({});

const statuses = reactive(Object.fromEntries(dungeonStatusMap(profile.value.dungeons)));
const targets = reactive(Object.fromEntries((profile.value.achievementTargets ?? []).map((g) => [g.dungeon.id, g.achievements.map((a) => a.id)])));
const dirty = new Map();

onMounted(async () => {
  try {
    const [list, zoneList] = await Promise.all([referentials.dungeons(), referentials.areas()]);
    dungeons.value = [...list].sort((a, b) => b.level - a.level || a.name.localeCompare(b.name));
    areas.value = zoneList;
  } catch {
    loadError.value = 'Impossible de charger la liste des donjons. Recharge la page.';
  } finally {
    loading.value = false;
  }
});

const visible = computed(() => dungeons.value.filter((d) => matchesDungeonFilters(d, { band: band.value, areaId: areaId.value || null, query: query.value })));
const counts = computed(() => {
  const c = { PARTANT: 0, CARRY: 0, CHERCHE: 0 };
  for (const s of Object.values(statuses)) c[s.status] += 1;
  return c;
});
const targetCount = computed(() => Object.values(targets).reduce((n, ids) => n + ids.length, 0));
const targetsOf = (id) => targets[id] ?? [];
const canExpedition = (d) => EXPEDITION_STATES.includes(statuses[d.id]?.status);

function markDirty(id) {
  const s = statuses[id];
  dirty.set(id, { dungeonId: id, status: s?.status ?? null, withExpedition: Boolean(s?.withExpedition) });
  saver.queue('dungeons', saveDungeons, 400);
}

async function saveDungeons() {
  const rows = [...dirty.values()];
  dirty.clear();
  if (!rows.length) return;
  try {
    const result = await me.updateDungeons(rows);
    profile.value.dungeons = result.dungeons;
  } catch (e) {
    // Rien n'est perdu : ces lignes repartiront au prochain envoi (sauf si elles ont changé depuis).
    for (const row of rows) if (!dirty.has(row.dungeonId)) dirty.set(row.dungeonId, row);
    throw e;
  }
}

function setStatus(d, code) {
  const current = statuses[d.id];
  if (current?.status === code) {
    delete statuses[d.id];
  } else {
    statuses[d.id] = { status: code, withExpedition: EXPEDITION_STATES.includes(code) ? Boolean(current?.withExpedition) : false };
  }
  markDirty(d.id);
}

function toggleExpedition(d, checked) {
  if (!canExpedition(d)) return;
  statuses[d.id] = { ...statuses[d.id], withExpedition: checked };
  markDirty(d.id);
}

function quickFill() {
  const max = parseLevel(quickLevel.value);
  if (max === null) return;
  let added = 0;
  for (const d of dungeons.value) {
    if (d.level <= max && !statuses[d.id]) {
      statuses[d.id] = { status: 'PARTANT', withExpedition: false };
      markDirty(d.id);
      added += 1;
    }
  }
  quickNote.value = added
    ? `${added} donjon${added > 1 ? 's' : ''} coché${added > 1 ? 's' : ''} « partant ».`
    : 'Rien à ajouter : ces donjons ont déjà un état.';
}

async function togglePanel(d) {
  openId.value = openId.value === d.id ? null : d.id;
  if (openId.value === d.id && (!achievements[d.id] || achievements[d.id] === 'error')) {
    try {
      achievements[d.id] = await referentials.achievements(d.id);
    } catch {
      achievements[d.id] = 'error';
    }
  }
}

function toggleTarget(d, achievementId, checked) {
  const set = new Set(targetsOf(d.id));
  checked ? set.add(achievementId) : set.delete(achievementId);
  targets[d.id] = [...set];
  saver.queue(`targets:${d.id}`, () => me.replaceTargets(d.id, [...(targets[d.id] ?? [])]), 400);
}

defineExpose({ counts, targetCount });
</script>

<style scoped>
.dp { display: flex; flex-direction: column; gap: 14px; }
.dp-filters { display: grid; grid-template-columns: auto minmax(180px, 1fr) minmax(200px, 1.2fr); gap: 10px; }
.dp-bands { display: inline-flex; border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent); }
.dp-bands button {
  min-height: 44px;
  padding: 0 12px;
  font: inherit;
  font-size: 14px;
  color: var(--er-text);
  white-space: nowrap;
  background: transparent;
  border: 0;
  border-right: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.dp-bands button:last-child { border-right: 0; }
.dp-bands button:hover { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.dp-bands button:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.dp-bands button[aria-pressed='true'] { font-weight: 700; color: var(--er-on-gold); background: var(--er-gold); }

.dp-quick {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 12px;
  padding: 10px 14px;
  font-size: 15px;
  color: var(--er-text-soft);
  border: 1px dashed var(--er-line);
}
.dp-quick .pf-level { width: 80px; min-height: 40px; }
.dp-quick .pf-note { margin-left: auto; }
.dp-quick-note { flex-basis: 100%; font-size: 14px; color: var(--er-gold-light); }

.dp-legend { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin: 0; padding: 0; list-style: none; }
.dp-legend li {
  display: flex;
  gap: 8px;
  padding: 8px 12px;
  font-size: 14px;
  line-height: 1.4;
  color: var(--er-text-soft);
  background: color-mix(in srgb, var(--state) 10%, transparent);
  border-left: 4px solid var(--state);
}
.dp-legend strong { color: var(--er-text); }
.dp-legend-icon { color: var(--state); padding-top: 2px; }
.dp-meta { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 16px; }
.dp-meta strong { color: var(--er-text); }

.dp-list { border: 1px solid var(--er-line-soft); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.dp-list--scroll { max-height: 560px; overflow-y: auto; overscroll-behavior: contain; }
.dp-empty { padding: 18px; }
.dp-row { border-bottom: 1px solid var(--er-line-soft); content-visibility: auto; contain-intrinsic-size: auto 64px; }
.dp-row:last-child { border-bottom: 0; }
.dp-main { display: grid; grid-template-columns: 54px 44px minmax(0, 1fr) auto auto; align-items: center; gap: 12px; padding: 8px 12px; }
.dp-level {
  display: grid;
  place-items: center;
  height: 34px;
  font-family: var(--er-font-display);
  font-size: 16px;
  color: var(--er-gold-pale);
  border: 1px solid var(--er-line);
}
.dp-img { width: 44px; height: 44px; object-fit: contain; }
.dp-img--none { display: block; border-radius: 50%; background: var(--er-panel-2); }
.dp-name h4 { margin: 0; font-size: 17px; font-weight: 500; line-height: 1.2; color: var(--er-text); }
.dp-name p { margin: 2px 0 0; font-size: 13px; color: var(--er-faint); }
.dp-expe { display: inline-flex; align-items: center; gap: 6px; margin-top: 2px; font-size: 13px; color: var(--er-text-soft); cursor: pointer; }
.dp-expe input { width: 16px; height: 16px; accent-color: var(--er-gold); }
.dp-expe--off { color: var(--er-faint); cursor: not-allowed; }

.dp-states { display: inline-flex; border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent); }
.dp-state {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 11px;
  font: inherit;
  font-size: 14px;
  color: var(--er-text-soft);
  white-space: nowrap;
  background: transparent;
  border: 0;
  border-right: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.dp-state:last-child { border-right: 0; }
.dp-state svg { color: var(--state); }
.dp-state:hover { color: var(--er-text); background: color-mix(in srgb, var(--state) 14%, transparent); }
.dp-state:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.dp-state[aria-pressed='true'] { font-weight: 700; color: var(--er-on-state); background: var(--state); }
.dp-state[aria-pressed='true'] svg { color: var(--er-on-state); }
.dp-state-short { display: none; }

.dp-ach-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 10px;
  font: inherit;
  font-size: 14px;
  color: var(--er-text);
  white-space: nowrap;
  background: transparent;
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
  cursor: pointer;
}
.dp-ach-btn:hover { border-color: var(--er-gold); }
.dp-ach-btn:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.dp-ach-btn[aria-expanded='true'] { border-color: var(--er-state-cherche); }
.dp-ach-pill {
  min-width: 20px;
  padding: 0 5px;
  font-size: 13px;
  font-weight: 700;
  text-align: center;
  color: var(--er-on-state);
  background: var(--er-state-cherche);
}
.dp-ach-count { color: var(--er-faint); }

.dp-ach { margin: 0 12px 12px 122px; padding: 8px 12px; border-left: 3px solid var(--er-state-cherche); background: color-mix(in srgb, var(--er-state-cherche) 7%, transparent); }
.dp-ach ul { margin: 6px 0 0; padding: 0; list-style: none; }
.dp-ach label { display: grid; grid-template-columns: 22px 150px 1fr; gap: 10px; align-items: start; padding: 6px 0; font-size: 14px; color: var(--er-text-soft); cursor: pointer; }
.dp-ach input { width: 18px; height: 18px; margin-top: 2px; accent-color: var(--er-state-cherche); }
.dp-ach strong { color: var(--er-gold-pale); }
.dp-ach-icon { display: inline-block; width: 24px; height: 24px; margin-right: 6px; vertical-align: -6px; }
.dp-foot { margin-top: -4px; }

@media (max-width: 1100px) {
  .dp-filters { grid-template-columns: 1fr 1fr; }
  .dp-bands { grid-column: 1 / -1; overflow-x: auto; }
  .dp-main { grid-template-columns: 54px 44px minmax(0, 1fr) auto; }
  .dp-states { grid-column: 3 / -1; justify-self: start; }
  .dp-ach-btn { grid-column: 4; grid-row: 1; }
}
@media (max-width: 640px) {
  .dp-filters { grid-template-columns: minmax(0, 1fr); }
  .dp-bands { display: grid; grid-template-columns: repeat(3, 1fr); overflow: visible; }
  .dp-bands button { border-bottom: 1px solid var(--er-line-soft); }
  .dp-bands button:nth-child(3n) { border-right: 0; }
  .dp-bands button:nth-child(n + 4) { border-bottom: 0; }
  .dp-legend { grid-template-columns: 1fr; }
  .dp-quick .pf-note { margin-left: 0; }
  .dp-list--scroll { max-height: none; overflow: visible; }
  .dp-list { border: 0; background: none; display: flex; flex-direction: column; gap: 10px; }
  .dp-row { border: 1px solid var(--er-line-soft); background: color-mix(in srgb, var(--er-bg) 62%, transparent); }
  .dp-main { grid-template-columns: 40px minmax(0, 1fr) auto; gap: 8px 10px; padding: 10px; }
  .dp-level { grid-column: 1; grid-row: 1; height: 30px; font-size: 14px; }
  .dp-img { display: none; }
  .dp-name { grid-column: 2; grid-row: 1; }
  .dp-ach-btn { grid-column: 3; grid-row: 1; padding: 0 8px; }
  .dp-states { grid-column: 1 / -1; grid-row: 2; display: grid; grid-template-columns: repeat(3, 1fr); width: 100%; }
  .dp-state { min-height: 44px; padding: 0 4px; font-size: 13px; }
  .dp-state-long { display: none; }
  .dp-state-short { display: inline; }
  .dp-ach { margin: 0 10px 10px; }
  .dp-ach label { grid-template-columns: 22px 1fr; }
  .dp-ach label span { grid-column: 2; }
}
</style>
