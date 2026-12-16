<template>
  <div class="en-page tv-page">
    <p v-if="loading && !me" class="tv-state">Chargement de ton apparence…</p>
    <p v-else-if="error" class="tv-error" role="alert">{{ error }} <button type="button" class="tv-link" @click="load">Réessayer</button></p>

    <div v-else-if="me" class="av-layout">
      <!-- À gauche : le personnage sur son socle, et la prévisualisation -->
      <section class="av-stage" aria-labelledby="av-title">
        <header>
          <Kicker size="lg">Mon profil</Kicker>
          <h1 id="av-title" class="tv-h1 er-carved">Apparence</h1>
        </header>
        <PedestalStage
          :pseudo="me.card.pseudo"
          :title="shownTitle"
          :ornament="shownOrnament"
          :skin="shown.skin"
          :breed-id="me.card.breedId"
          :sex="skinSex"
          :ornament-width="stageOrnamentWidth"
          :replay="trials"
        />
        <FramePanel variant="gradient" class="av-preview" aria-labelledby="av-preview-title">
          <Kicker id="av-preview-title" size="sm" class="av-preview-kicker">Prévisualisation</Kicker>
          <dl class="av-rows">
            <div class="av-row">
              <dt>Skin</dt>
              <dd>{{ skinName(shown.skin) }} <span v-if="trying.skin" class="av-trying">à l’essai</span></dd>
            </div>
            <div class="av-row">
              <dt>Titre</dt>
              <dd>
                <span :class="{ 'av-title': shownTitle }">{{ shownTitle ? `« ${shownTitle} »` : 'Aucun' }}</span>
                <span v-if="trying.title !== undefined" class="av-trying">à l’essai</span>
                <span v-else-if="fromRank.title" class="av-default">celui de ton rang</span>
              </dd>
              <button v-if="shown.titleCode && me.rankCode" type="button" class="tv-link" @click="remove('title')">Remettre celui du rang</button>
              <button v-else-if="shown.titleCode" type="button" class="tv-link" @click="remove('title')">Retirer</button>
            </div>
            <div class="av-row">
              <dt>Ornement</dt>
              <dd>
                {{ shownOrnamentName || 'Aucun' }}
                <span v-if="trying.ornament !== undefined" class="av-trying">à l’essai</span>
                <span v-else-if="fromRank.ornament" class="av-default">celui de ton rang</span>
              </dd>
              <button v-if="shown.ornamentCode && me.rankCode" type="button" class="tv-link" @click="remove('ornament')">Remettre celui du rang</button>
              <button v-else-if="shown.ornamentCode" type="button" class="tv-link" @click="remove('ornament')">Retirer</button>
            </div>
          </dl>
          <!-- À la sélection d'une récompense pas encore obtenue : comment la débloquer (spec 10.1, § 7). -->
          <section v-if="lockedTrial" class="av-unlock" aria-labelledby="av-unlock-title">
            <div class="av-unlock-head">
              <h2 id="av-unlock-title" class="av-unlock-name">{{ titleOf(lockedTrial.code) || 'Récompense cachée' }}</h2>
              <span class="av-unlock-tag">À débloquer</span>
            </div>
            <p class="av-unlock-rarity">
              <span class="av-unlock-dot" :style="{ background: `var(--er-rarity-${lockedTrial.rarity.toLowerCase()})` }" aria-hidden="true" />
              {{ lockedTrial.rarityLabel }}<template v-if="lockedTrial.pctLabel"> · obtenu par {{ lockedTrial.pctLabel }} de la guilde</template>
            </p>
            <div class="av-unlock-box">
              <Kicker size="sm">Comment le débloquer</Kicker>
              <p class="av-unlock-how">{{ lockedTrial.howTo }}</p>
              <ProgressBar
                v-if="lockedTrial.progress"
                :value="(lockedTrial.progress.have / lockedTrial.progress.need) * 100"
                :label="'Progression'"
                :value-text="`${fmt(lockedTrial.progress.have)} sur ${fmt(lockedTrial.progress.need)}`"
              />
              <p v-if="lockedTrial.progress || lockedTrial.best" class="tv-note av-unlock-note">
                <template v-if="lockedTrial.progress">{{ fmt(lockedTrial.progress.have) }} / {{ fmt(lockedTrial.progress.need) }}</template>
                <template v-if="lockedTrial.progress && lockedTrial.best"> · </template>
                <template v-if="lockedTrial.best">{{ lockedTrial.best }}</template>
              </p>
            </div>
            <div class="av-unlock-actions">
              <ButtonRoyal v-if="lockedTrial.cta" :to="lockedTrial.cta.to">{{ lockedTrial.cta.label }}</ButtonRoyal>
              <button
                v-if="!lockedTrial.secret"
                type="button"
                class="pf-btn av-follow"
                :aria-pressed="favorites.includes(lockedTrial.code) ? 'true' : 'false'"
                @click="toggleFavorite(lockedTrial)"
              >
                <span aria-hidden="true">{{ favorites.includes(lockedTrial.code) ? '★' : '☆' }}</span>
                {{ favorites.includes(lockedTrial.code) ? 'Suivie' : 'Suivre' }}
              </button>
            </div>
          </section>
          <div class="av-actions">
            <ButtonRoyal v-if="!hasTrial" block disabled>Clique sur une récompense pour l’essayer</ButtonRoyal>
            <ButtonRoyal v-else-if="trialOwned" block :disabled="busy" @click="equipTrial">Équiper</ButtonRoyal>
            <ButtonRoyal v-else block disabled>Récompense à obtenir</ButtonRoyal>
            <button type="button" class="pf-btn av-back" :disabled="!hasTrial" @click="revert">Revenir</button>
          </div>
          <p v-if="saveMessage" class="tv-note av-msg" role="status">{{ saveMessage }}</p>
        </FramePanel>
      </section>

      <!-- À droite : skins, titres, ornements -->
      <section class="av-list" aria-label="Skins, titres et ornements">
        <div class="av-tabs" role="tablist" aria-label="Catégorie">
          <button v-for="t in TABS" :key="t.key" type="button" role="tab" class="av-tab" :class="{ 'is-active': tab === t.key }" :aria-selected="tab === t.key ? 'true' : 'false'" @click="tab = t.key">
            {{ t.label }}
          </button>
        </div>

        <!-- Skins : les poses du jeu de la classe du principal -->
        <template v-if="tab === 'skins'">
          <p class="tv-note">Les apparences de ta classe ({{ className }}), en homme et en femme. Un clic pour essayer, un double clic pour équiper.</p>
          <p v-if="!me.skins.length" class="tv-state">Aucun skin n’est disponible pour l’instant (images du jeu absentes).</p>
          <ul v-else class="av-skins">
            <li v-for="s in me.skins" :key="s.code">
              <button
                type="button"
                class="av-skin"
                :class="{ 'is-trying': shown.skin === s.code, 'is-equipped': me.skin === s.code }"
                :aria-pressed="shown.skin === s.code ? 'true' : 'false'"
                :aria-label="`Essayer ${skinName(s.code)}${me.skin === s.code ? ' (équipé)' : ''}`"
                @click="trySkin(s.code)"
                @dblclick="equip({ skin: s.code })"
              >
                <DofusImage :src="skinImg(s.code)" alt="" height="150" />
                <span class="av-skin-name">{{ s.sex === 1 ? 'Femme' : 'Homme' }} · {{ s.n + 1 }}</span>
              </button>
            </li>
          </ul>
        </template>

        <template v-else>
          <div class="av-filters">
            <div>
              <span class="tv-label">Afficher</span>
              <div class="en-seg" role="group" aria-label="Afficher">
                <button v-for="f in FILTERS" :key="f.key" type="button" :aria-pressed="filter === f.key ? 'true' : 'false'" @click="filter = f.key">{{ f.label }}</button>
              </div>
            </div>
            <div>
              <span class="tv-label">Trier</span>
              <div class="en-seg" role="group" aria-label="Trier">
                <button type="button" :aria-pressed="sort === 'rarity' ? 'true' : 'false'" @click="sort = 'rarity'">Rareté ↓</button>
                <button type="button" :aria-pressed="sort === 'name' ? 'true' : 'false'" @click="sort = 'name'">Nom</button>
              </div>
            </div>
            <div>
              <span class="tv-label">Accord</span>
              <div class="en-seg" role="group" aria-label="Accord des titres">
                <button type="button" :aria-pressed="gender === 'M' ? 'true' : 'false'" @click="setGender('M')">Masculin</button>
                <button type="button" :aria-pressed="gender === 'F' ? 'true' : 'false'" @click="setGender('F')">Féminin</button>
              </div>
            </div>
            <label class="av-check">
              <input v-model="showPast" type="checkbox" />
              Montrer les récompenses des fêtes passées
            </label>
          </div>

          <p v-if="!groups.length" class="tv-state">Rien à montrer avec ces filtres.</p>
          <section v-for="g in groups" :key="g.category" class="av-group" :aria-labelledby="`av-g-${g.key}`">
            <h2 :id="`av-g-${g.key}`" class="av-group-title">
              <span class="av-diamond" aria-hidden="true" />{{ g.category }} <span class="av-count">{{ g.items.length }}</span>
              <span class="av-group-note">{{ CATEGORY_NOTES[g.category] || '' }}</span>
            </h2>
            <div class="av-grid">
              <RewardTile
                v-for="item in g.items"
                :key="item.code"
                :item="item"
                :kind="tab === 'ornaments' ? 'ornament' : 'title'"
                :pseudo="me.card.pseudo"
                :gender="gender"
                :trying="isTrying(item)"
                :equipped="isEquipped(item)"
                :favorite="favorites.includes(item.code)"
                @try="tryReward"
                @equip="equipReward"
                @favorite="toggleFavorite"
              />
            </div>
          </section>
        </template>
      </section>
    </div>
  </div>
</template>

<script setup>
// L'Apparence (maquette N7 ; spec 10, § 6) : le personnage sur son socle en vraie 3D, la plaque
// et l'ornement au-dessus de la tête ; onglets Skins, Titres, Ornements ; filtres, tri, accord ;
// un clic pour essayer, un double clic (ou « Équiper ») pour équiper ; étoile des favoris. Le
// serveur n'accepte que ce que le membre a obtenu, et les skins de la classe de son principal.
// Sans titre ni ornement équipé, on porte ceux de son rang d'ancienneté (me.rankCode), débloqués
// d'office ; la liste s'ouvre sur ce qui est obtenu.
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import PedestalStage from '@/components/taverne/PedestalStage.vue';
import RewardTile from '@/components/taverne/RewardTile.vue';
import { appearance, rewards, taverneError } from '@/services/taverneApi';
import { RARITY_ORDER, fmt, skinImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const TABS = [{ key: 'skins', label: 'Skins' }, { key: 'titles', label: 'Titres' }, { key: 'ornaments', label: 'Ornements' }];
const FILTERS = [{ key: 'all', label: 'Tout' }, { key: 'owned', label: 'Obtenus' }, { key: 'todo', label: 'À obtenir' }, { key: 'fav', label: '★ Favoris' }];
const CATEGORY_ORDER = ['Jeux', 'Classé', 'Assiduité', 'Entraide', 'Événements', 'Hauts faits', 'Saisonniers'];
const CATEGORY_NOTES = {
  Jeux: 'Renommée des jeux cumulée, jamais remise à zéro',
  Classé: 'Duels, cote Elo, podium du mois',
  Assiduité: 'Jours joués, séries, rangs',
  Entraide: 'Sorties réalisées en aidant',
  Événements: 'Podium et fidélité de la saison des événements',
  'Hauts faits': 'Certains restent cachés',
  Saisonniers: 'Énigmes spéciales des fêtes',
};

const me = ref(null);
const catalog = ref([]);
const loading = ref(true);
const error = ref('');
const busy = ref(false);
const saveMessage = ref('');

const tab = ref('ornaments');
const filter = ref('owned');
const sort = ref('rarity');
const showPast = ref(false);
const favorites = ref([]);

async function load() {
  loading.value = true;
  error.value = '';
  try {
    const [a, c] = await Promise.all([appearance.get(), rewards.catalog()]);
    me.value = a;
    favorites.value = a.favorites || [];
    catalog.value = c.items || [];
  } catch (e) {
    error.value = taverneError(e);
  } finally {
    loading.value = false;
  }
}
onMounted(load);

const byCode = computed(() => Object.fromEntries(catalog.value.map((i) => [i.code, i])));
const gender = computed(() => me.value?.titleGender || 'M');
const className = computed(() => {
  const c = me.value?.card?.class || '';
  return c.charAt(0).toUpperCase() + c.slice(1);
});

// L'essai en cours : undefined = rien d'essayé ; null = « retirer » à l'essai.
const trying = reactive({ skin: undefined, title: undefined, ornament: undefined });
// Chaque essai rejoue l’animation de l’ornement « à l’essai » (spec 10.1, § 6).
const trials = ref(0);
const hasTrial = computed(() => trying.skin !== undefined || trying.title !== undefined || trying.ornament !== undefined);
const shown = computed(() => ({
  skin: trying.skin !== undefined ? trying.skin : me.value?.skin,
  titleCode: trying.title !== undefined ? trying.title : me.value?.titleCode,
  ornamentCode: trying.ornament !== undefined ? trying.ornament : me.value?.ornamentCode,
}));
// Ce qui se porte vraiment : l'équipé (ou l'essai), sinon la récompense du rang d'ancienneté.
const worn = (code) => code || me.value?.rankCode || null;
const fromRank = computed(() => ({
  title: !shown.value.titleCode && !!me.value?.rankCode,
  ornament: !shown.value.ornamentCode && !!me.value?.rankCode,
}));
const titleOf = (code) => {
  const r = code ? byCode.value[code] : null;
  if (!r) return '';
  return (gender.value === 'F' ? r.titleF : r.titleM) || r.titleM || r.titleF || '';
};
const shownTitle = computed(() => titleOf(worn(shown.value.titleCode)));
const shownOrnament = computed(() => {
  const code = worn(shown.value.ornamentCode);
  return code ? byCode.value[code]?.ornament ?? null : null;
});
const shownOrnamentName = computed(() => titleOf(worn(shown.value.ornamentCode)));
const skinSex = computed(() => {
  const s = me.value?.skins?.find((x) => x.code === shown.value.skin);
  return s ? s.sex : (me.value?.card?.sex ?? 0);
});
// La récompense pas encore obtenue qu'on vient d'essayer (ornement, sinon titre).
const lockedTrial = computed(() => {
  const code = trying.ornament || trying.title;
  const item = code ? byCode.value[code] : null;
  return item && !item.owned && item.howTo ? item : null;
});
const trialOwned = computed(() => {
  if (trying.title && !byCode.value[trying.title]?.owned) return false;
  if (trying.ornament && !byCode.value[trying.ornament]?.owned) return false;
  return true;
});

function skinName(code) {
  const s = me.value?.skins?.find((x) => x.code === code);
  if (!s) return code ? 'Skin de base' : 'Aucun';
  return `${className.value} (${s.sex === 1 ? 'femme' : 'homme'}${s.n ? `, ${s.n + 1}` : ''})`;
}

function trySkin(code) {
  trying.skin = code === me.value.skin ? undefined : code;
  saveMessage.value = '';
}
function tryReward(item) {
  if (item.secret) return;
  saveMessage.value = '';
  trials.value += 1;
  if (tab.value === 'ornaments') {
    // Titre et ornement s'équipent à part, comme en jeu.
    trying.ornament = item.code === worn(me.value.ornamentCode) ? undefined : item.code;
  } else {
    trying.title = item.code === worn(me.value.titleCode) ? undefined : item.code;
  }
}
const isTrying = (item) => (tab.value === 'ornaments' ? worn(shown.value.ornamentCode) : worn(shown.value.titleCode)) === item.code;
const isEquipped = (item) => (tab.value === 'ornaments' ? worn(me.value.ornamentCode) : worn(me.value.titleCode)) === item.code;

function revert() {
  trying.skin = undefined;
  trying.title = undefined;
  trying.ornament = undefined;
}
function remove(what) {
  if (what === 'title') trying.title = null;
  else trying.ornament = null;
}

async function equip(body) {
  busy.value = true;
  saveMessage.value = '';
  try {
    me.value = await appearance.update(body);
    revert();
    saveMessage.value = 'Enregistré : ta fiche, ton profil et les classements montrent ta nouvelle apparence.';
  } catch (e) {
    saveMessage.value = taverneError(e);
  } finally {
    busy.value = false;
  }
}
function equipTrial() {
  const body = {};
  if (trying.skin !== undefined) body.skin = trying.skin;
  if (trying.title !== undefined) body.titleCode = trying.title;
  if (trying.ornament !== undefined) body.ornamentCode = trying.ornament;
  equip(body);
}
function equipReward(item) {
  if (!item.owned) return;
  if (tab.value === 'ornaments') equip({ ornamentCode: item.code });
  else equip({ titleCode: item.code });
}
const setGender = (g) => equip({ titleGender: g });

async function toggleFavorite(item) {
  const next = favorites.value.includes(item.code) ? favorites.value.filter((c) => c !== item.code) : [...favorites.value, item.code];
  const before = favorites.value;
  favorites.value = next;
  try {
    const res = await appearance.favorites(next);
    favorites.value = res.favorites || next;
  } catch (e) {
    favorites.value = before;
    saveMessage.value = taverneError(e);
  }
}

// La liste de l'onglet : titres (récompenses qui ont un titre) ou ornements, filtrée, triée,
// rangée par catégorie.
const groups = computed(() => {
  const list = catalog.value.filter((i) => {
    if (tab.value === 'titles' && !i.hasTitle && !i.secret) return false;
    if (tab.value === 'ornaments' && i.ornament == null && !i.secret) return false;
    // Les fêtes (Halouine, Nowel, Pwâk) ne se gagnent que pendant leur événement : masquées
    // par défaut si on ne les a pas. Le podium du mois (« seasonal ») reste toujours visible.
    if (!showPast.value && i.category === 'Saisonniers' && !i.owned) return false;
    if (filter.value === 'owned') return i.owned;
    if (filter.value === 'todo') return !i.owned;
    if (filter.value === 'fav') return favorites.value.includes(i.code);
    return true;
  });
  const name = (i) => ((gender.value === 'F' ? i.titleF : i.titleM) || '').toLowerCase();
  list.sort((a, b) => (sort.value === 'name'
    ? name(a).localeCompare(name(b), 'fr')
    : RARITY_ORDER.indexOf(a.rarity) - RARITY_ORDER.indexOf(b.rarity) || a.tier - b.tier));
  return CATEGORY_ORDER
    .map((category, i) => ({ category, key: i, items: list.filter((x) => x.category === category) }))
    .filter((g) => g.items.length);
});

// Ornement de la scène plus étroit sur téléphone.
const narrow = ref(false);
let mq = null;
const onMq = () => { narrow.value = mq.matches; };
onMounted(() => {
  mq = window.matchMedia('(max-width: 640px)');
  onMq();
  mq.addEventListener('change', onMq);
});
onBeforeUnmount(() => mq?.removeEventListener('change', onMq));
const stageOrnamentWidth = computed(() => (narrow.value ? 300 : 440));
</script>

<style scoped>
.av-layout { display: grid; grid-template-columns: minmax(320px, 520px) minmax(0, 1fr); gap: 36px; align-items: start; }
.av-stage { position: sticky; top: 12px; display: flex; flex-direction: column; gap: 10px; }
.av-preview { padding-top: 22px; }
.av-preview-kicker { position: absolute; top: -9px; left: 50%; padding: 0 10px; transform: translateX(-50%); background: var(--er-panel); }
.av-rows { display: flex; flex-direction: column; margin: 0 0 14px; }
.av-row { display: grid; grid-template-columns: 90px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-height: 44px; border-bottom: 1px solid var(--er-line-soft); }
.av-row dt { font-size: 15px; color: var(--er-muted); }
.av-row dd { margin: 0; font-size: 15px; font-weight: 700; color: var(--er-text); }
.av-default { margin-left: 6px; font-size: 13px; font-weight: 400; color: var(--er-muted); }
.av-title { color: var(--success); }
.av-trying { margin-left: 6px; font-family: var(--er-font-display); font-size: 11px; font-weight: 500; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.av-actions { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 10px; }
.av-back { min-height: 46px; }
.av-msg { margin-top: 10px; }
.av-list { display: flex; flex-direction: column; gap: 18px; min-width: 0; }
.av-tabs { display: flex; gap: 6px; border-bottom: 1px solid var(--er-line-soft); }
.av-tab { min-height: 50px; padding: 0 18px; font-family: var(--er-font-display); font-size: 22px; color: var(--er-text-soft); background: none; border: 0; border-bottom: 2px solid transparent; cursor: pointer; }
.av-tab.is-active { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.av-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.av-filters { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 16px 22px; }
.av-check { display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 15px; color: var(--er-text); cursor: pointer; }
.av-check input { width: 20px; height: 20px; accent-color: var(--er-gold); }
.av-group-title { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin: 0 0 12px; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-gold-pale); }
.av-diamond { width: 12px; height: 12px; transform: rotate(45deg); border: 2px solid var(--er-gold); }
.av-count { font-family: var(--er-font-body); font-size: 15px; color: var(--er-muted); }
.av-group-note { margin-left: auto; font-family: var(--er-font-body); font-size: 13px; font-weight: 400; color: var(--er-faint); }
.av-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 16px; }
.av-skins { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
.av-skin {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  width: 100%;
  padding: 10px 6px;
  background: radial-gradient(ellipse at 50% 70%, color-mix(in srgb, var(--er-red) 28%, var(--er-panel)), var(--er-bg));
  border: 1px solid var(--er-line);
  cursor: pointer;
}
.av-skin img { height: 150px; width: auto; object-fit: contain; }
.av-skin.is-trying { border-color: var(--er-gold); box-shadow: 0 0 0 1px var(--er-gold); }
.av-skin.is-equipped { border-color: var(--er-guess-good); }
.av-skin:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.av-skin-name { font-size: 13px; color: var(--er-text-soft); }
@media (max-width: 1100px) {
  .av-layout { grid-template-columns: minmax(0, 1fr); }
  .av-stage { position: static; }
}
@media (max-width: 640px) {
  .av-tab { flex: 1; padding: 0 8px; font-size: 17px; }
  .av-grid { grid-template-columns: repeat(auto-fill, minmax(160px, 1fr)); }
  .av-group-note { margin-left: 0; flex-basis: 100%; }
}
.av-unlock { display: flex; flex-direction: column; gap: 10px; margin: 4px 0 14px; padding: 14px; border: 1px solid var(--er-gold); background: color-mix(in srgb, var(--er-bg) 50%, transparent); }
.av-unlock-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
.av-unlock-name { margin: 0; font-family: var(--er-font-display); font-size: 22px; color: var(--er-gold-pale); }
.av-unlock-tag { padding: 2px 8px; border: 1px solid var(--er-red-bright); font-size: 12px; letter-spacing: .12em; text-transform: uppercase; color: var(--er-text); background: color-mix(in srgb, var(--er-red) 35%, transparent); }
.av-unlock-rarity { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 14px; color: var(--er-gold-light); }
.av-unlock-dot { width: 9px; height: 9px; border-radius: 50%; }
.av-unlock-box { display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--er-line); }
.av-unlock-how { margin: 0; font-size: 16px; line-height: 1.45; color: var(--er-text); }
.av-unlock-note { margin: 0; }
.av-unlock-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.av-follow { display: inline-flex; align-items: center; gap: 6px; }
</style>
