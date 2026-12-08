<template>
  <div class="tb">
    <div class="tb-tabs" role="tablist" aria-label="Membres actifs ou archivés">
      <button
        v-for="t in tabs"
        :key="t.value"
        type="button"
        role="tab"
        class="tb-tab"
        :aria-selected="tab === t.value ? 'true' : 'false'"
        @click="$emit('update:tab', t.value)"
      >
        {{ t.label }} · {{ t.count }}
      </button>
      <div class="tb-tabs-end"><slot name="actions" /></div>
    </div>

    <div class="tb-row">
      <label class="tb-search er-stone-in">
        <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><circle cx="7" cy="7" r="5" class="tb-glass" /><path d="M11 11 L15 15" class="tb-glass" /></svg>
        <input
          type="search"
          :value="tab === 'active' ? filters.q : archivedQ"
          :placeholder="tab === 'active' ? 'Pseudo ou mule…' : 'Pseudo, recruteur ou rang…'"
          :aria-label="tab === 'active' ? 'Rechercher un pseudo, une mule, un recruteur ou un rang' : 'Rechercher parmi les archivés'"
          @input="tab === 'active' ? set('q', $event.target.value) : $emit('update:archivedQ', $event.target.value)"
        />
      </label>
      <template v-if="tab === 'active'">
        <select class="tb-select er-stone-in" :value="filters.cls" aria-label="Classe" @change="set('cls', $event.target.value)">
          <option value="">Toutes les classes</option>
          <option v-for="c in classOptions" :key="c.value" :value="c.value">{{ c.label }}</option>
        </select>
        <select class="tb-select er-stone-in" :value="filters.recruiter" aria-label="Recruteur" @change="set('recruiter', $event.target.value)">
          <option value="">Tous les recruteurs</option>
          <option v-for="r in recruiters" :key="r" :value="r">{{ r }}</option>
        </select>
        <select class="tb-select er-stone-in" :value="filters.sort" aria-label="Trier" @change="set('sort', $event.target.value)">
          <option v-for="s in sorts" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
      </template>
      <div class="tb-view" role="group" aria-label="Affichage">
        <button type="button" :aria-pressed="view === 'cards' ? 'true' : 'false'" @click="$emit('update:view', 'cards')">Fiches</button>
        <button type="button" :aria-pressed="view === 'table' ? 'true' : 'false'" @click="$emit('update:view', 'table')">Tableau</button>
      </div>
    </div>

    <template v-if="tab === 'active'">
      <div class="tb-row tb-row--quick">
        <button type="button" class="tb-toggle" :aria-pressed="String(filters.withMules)" @click="set('withMules', !filters.withMules)">Avec mules</button>
        <button v-if="canViewWarnings" type="button" class="tb-toggle" :aria-pressed="String(filters.warned)" @click="set('warned', !filters.warned)">Avertis</button>
        <button v-if="canSeeGhosts" type="button" class="tb-toggle" :aria-pressed="String(filters.ghosted)" @click="set('ghosted', !filters.ghosted)">Signalés fantômes</button>
        <button type="button" class="tb-toggle tb-toggle--more" :aria-expanded="String(open)" aria-controls="tb-advanced" @click="open = !open">
          {{ open ? 'Masquer les filtres avancés' : moreLabel }}
        </button>
        <span class="tb-found" role="status">{{ found }} membre{{ found > 1 ? 's' : '' }} trouvé{{ found > 1 ? 's' : '' }}</span>
      </div>

      <fieldset v-show="open" id="tb-advanced" class="tb-adv">
        <legend class="tb-adv-title">Filtres avancés</legend>
        <label class="tb-field">
          <span>Rang</span>
          <select class="er-stone-in" :value="filters.rank" @change="set('rank', $event.target.value)">
            <option value="">Tous les rangs</option>
            <option v-for="r in rankOptions" :key="r" :value="r">{{ r }}</option>
          </select>
        </label>
        <label class="tb-field">
          <span>Ancienneté</span>
          <select class="er-stone-in" :value="filters.tier" @change="set('tier', $event.target.value)">
            <option value="">Tous les paliers</option>
            <option v-for="t in tiers" :key="t.name" :value="t.name">{{ t.name }}</option>
          </select>
        </label>
        <div class="tb-field">
          <span id="tb-dates">Arrivée entre</span>
          <div class="tb-pair" aria-labelledby="tb-dates">
            <input type="date" class="er-stone-in" :value="filters.from" aria-label="Date d’arrivée, à partir du" @change="set('from', $event.target.value)" />
            <input type="date" class="er-stone-in" :value="filters.to" aria-label="Date d’arrivée, jusqu’au" @change="set('to', $event.target.value)" />
          </div>
        </div>
        <div v-for="r in ranges" :key="r.label" class="tb-field">
          <span>{{ r.label }}</span>
          <div class="tb-pair">
            <input type="number" min="0" inputmode="numeric" class="er-stone-in" placeholder="min" :value="filters[r.min] ?? ''" :aria-label="`${r.label}, minimum`" @input="setNumber(r.min, $event.target.value)" />
            <input type="number" min="0" inputmode="numeric" class="er-stone-in" placeholder="max" :value="filters[r.max] ?? ''" :aria-label="`${r.label}, maximum`" @input="setNumber(r.max, $event.target.value)" />
          </div>
        </div>
        <label class="tb-check">
          <input type="checkbox" :checked="filters.reverse" @change="set('reverse', $event.target.checked)" />
          Inverser l’ordre du tri
        </label>
      </fieldset>

      <div v-if="chips.length" class="tb-chips">
        <button v-for="c in chips" :key="c.label" type="button" class="tb-chip" :aria-label="`Retirer le filtre ${c.label}`" @click="$emit('clear', c.keys)">
          {{ c.label }} <span aria-hidden="true">×</span>
        </button>
        <button type="button" class="tb-clear" @click="$emit('clear-all')">Tout effacer</button>
      </div>
    </template>
    <p v-else class="tb-found" role="status">{{ found }} archivé{{ found > 1 ? 's' : '' }} trouvé{{ found > 1 ? 's' : '' }}</p>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue';
import { CLASS_KEYS, classLabel } from '@/utils/classes';
import { SORTS } from '@/utils/registre';

// Barre d'outils du registre : onglets actifs / archivés, recherche, classe, recruteur,
// tri, affichage ; bascules rapides ; filtres avancés (tous les filtres de l'ancienne page)
// et puces retirables. Les filtres sont modifiés par l'événement `set` (clé, valeur).
const props = defineProps({
  tab: { type: String, default: 'active' },
  view: { type: String, default: 'cards' },
  filters: { type: Object, required: true },
  archivedQ: { type: String, default: '' },
  chips: { type: Array, default: () => [] },
  counts: { type: Object, required: true }, // { active, archived }
  found: { type: Number, default: 0 },
  recruiters: { type: Array, default: () => [] },
  rankOptions: { type: Array, default: () => [] },
  tiers: { type: Array, default: () => [] },
  canViewWarnings: { type: Boolean, default: false },
  canSeeGhosts: { type: Boolean, default: false },
});
const emit = defineEmits(['update:tab', 'update:view', 'update:archivedQ', 'set', 'clear', 'clear-all']);

const open = ref(false);
const set = (key, value) => emit('set', key, value);
const setNumber = (key, value) => set(key, value === '' ? null : Math.max(0, Number(value)));

const tabs = computed(() => [
  { value: 'active', label: 'Actifs', count: props.counts.active },
  { value: 'archived', label: 'Archivés', count: props.counts.archived },
]);
const classOptions = CLASS_KEYS.map((k) => ({ value: k, label: classLabel(k) })).sort((a, b) => a.label.localeCompare(b.label, 'fr'));
const sorts = computed(() => SORTS.filter((s) => (s.needs !== 'warnings' || props.canViewWarnings) && (s.needs !== 'ghosts' || props.canSeeGhosts)));
const ranges = computed(() => [
  { label: 'Nombre de mules', min: 'mulesMin', max: 'mulesMax' },
  ...(props.canViewWarnings ? [{ label: 'Avertissements', min: 'warnMin', max: 'warnMax' }] : []),
  ...(props.canSeeGhosts ? [{ label: 'Signalements fantôme', min: 'ghostMin', max: 'ghostMax' }] : []),
]);
const moreLabel = computed(() => {
  const parts = ['rang', 'dates', 'nombre de mules'];
  if (props.canViewWarnings) parts.push('d’avertissements');
  return `Plus de filtres : ${parts.join(', ')}…`;
});
</script>

<style scoped>
.tb { display: flex; flex-direction: column; gap: 14px; }
.tb-tabs {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 28px;
  border-bottom: 1px solid var(--er-line);
}
.tb-tab {
  height: 48px;
  padding: 0;
  background: transparent;
  border: 0;
  border-bottom: 2px solid transparent;
  color: var(--er-muted);
  font-family: var(--er-font-display);
  font-size: 17px;
  letter-spacing: .06em;
  cursor: pointer;
}
.tb-tab[aria-selected='true'] { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.tb-tabs-end { margin-left: auto; display: flex; flex-wrap: wrap; gap: 8px; padding: 6px 0; }
.tb-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.tb-search {
  flex: 1 1 260px;
  display: flex;
  align-items: center;
  gap: 8px;
  height: 44px;
  padding: 0 12px;
}
.tb-search input {
  flex: 1;
  min-width: 0;
  background: transparent;
  border: 0;
  color: inherit;
  font: inherit;
  outline: none;
}
.tb-search input::placeholder { color: var(--er-faint); }
.tb-search:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.tb-glass { fill: none; stroke: var(--er-gold); stroke-width: 2; }
.tb-select { height: 44px; padding: 0 10px; font: inherit; max-width: 100%; }
.tb-view { display: flex; border: 1px solid color-mix(in srgb, var(--er-gold) 50%, transparent); }
.tb-view button {
  height: 42px;
  padding: 0 14px;
  background: transparent;
  border: 0;
  color: var(--er-text);
  font: inherit;
  cursor: pointer;
}
.tb-view button[aria-pressed='true'] { background: var(--er-red); color: var(--er-on-red); }
.tb-toggle {
  min-height: 36px;
  padding: 0 14px;
  background: transparent;
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  color: var(--er-text);
  font: inherit;
  font-size: 15px;
  cursor: pointer;
}
.tb-toggle[aria-pressed='true'] { background: color-mix(in srgb, var(--er-red) 60%, transparent); border-color: var(--er-gold); }
.tb-toggle--more { border-style: dashed; color: var(--er-muted); }
.tb-found { margin: 0 0 0 auto; color: var(--er-muted); }
.tb-adv {
  margin: 0;
  padding: 16px;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(220px, 100%), 1fr));
  gap: 14px 18px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-panel) 70%, transparent);
}
.tb-adv-title { padding: 0 6px; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold-light); }
.tb-field { display: flex; flex-direction: column; gap: 6px; font-size: 14px; color: var(--er-muted); }
.tb-field select, .tb-field input { height: 40px; padding: 0 10px; font: inherit; color: var(--er-text); min-width: 0; width: 100%; }
.tb-pair { display: flex; gap: 8px; }
.tb-check { display: flex; align-items: center; gap: 8px; align-self: end; min-height: 40px; color: var(--er-text); }
.tb-chips { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.tb-chip {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 32px;
  padding: 0 10px;
  background: color-mix(in srgb, var(--er-red) 45%, transparent);
  border: 1px solid var(--er-red-bright);
  color: var(--er-text);
  font: inherit;
  font-size: 14px;
  cursor: pointer;
}
.tb-clear {
  min-height: 32px;
  padding: 0 8px;
  background: transparent;
  border: 0;
  color: var(--er-gold-light);
  font: inherit;
  font-size: 14px;
  text-decoration: underline;
  cursor: pointer;
}
.tb button:focus-visible, .tb select:focus-visible, .tb-field input:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
</style>
