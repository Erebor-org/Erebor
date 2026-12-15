<template>
  <WheelPage
    title="La roue des membres"
    intro="Coche les participants, lance la roue : en élimination, chaque tirage retire un membre jusqu’au dernier debout ; en tirage direct, le premier tiré l’emporte."
    left-title="Les participants"
    right-title="Le tirage"
  >
    <!-- Le centre : la roue, le bouton, la ligne d'état, la révélation -->
    <div ref="stageRef" class="wv-stage" :class="{ 'is-full': fullscreen }">
      <p v-if="loading" class="wv-wait" role="status">Chargement des membres…</p>
      <div v-else-if="error" class="wv-wait" role="alert">
        <p>{{ error }}</p>
        <ButtonRoyal variant="secondary" size="sm" @click="fetchAll">Réessayer</ButtonRoyal>
      </div>
      <template v-else>
        <WheelStage3D
          :segments="w.segments.value"
          :highlight="w.highlight.value"
          :spin-request="w.spinRequest.value"
          :size="fullscreen ? 860 : 560"
          @done="w.onDone"
        />
        <div class="wv-launch">
          <span ref="launchRef" class="wv-launch-btn">
            <ButtonRoyal size="lg" :disabled="!w.canSpin.value" @click="launch">
              Lancer la roue <kbd class="wv-kbd">Espace</kbd>
            </ButtonRoyal>
          </span>
          <p class="wv-status" aria-live="polite">{{ w.status.value }}</p>
        </div>
        <WheelWinner
          v-if="revealOpen && w.winnerMember.value"
          :member="w.winnerMember.value"
          :kind="w.winner.value.kind"
          :modal="phone && !fullscreen"
          :burst="burst"
          @close="closeReveal"
          @again="again"
          @sheet="openSheet(w.winnerMember.value.characterId)"
        />
      </template>
    </div>

    <!-- À gauche : les participants -->
    <template #left-meta>
      <span class="wv-count">{{ checkedCount }} cochés sur {{ w.members.value.length }}</span>
    </template>
    <template #left>
      <label class="wv-label">
        Chercher un pseudo
        <span class="wv-search">
          <input v-model="search" class="wv-input er-stone-in" type="search" placeholder="Pseudo ou classe…" autocomplete="off" />
          <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2" /><path d="M16 16l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round" /></svg>
        </span>
      </label>
      <div class="wv-row">
        <ButtonRoyal variant="secondary" size="sm" :disabled="w.spinning.value" @click="w.checkAll">Tout cocher</ButtonRoyal>
        <ButtonRoyal variant="secondary" size="sm" :disabled="w.spinning.value" @click="w.uncheckAll">Tout décocher</ButtonRoyal>
      </div>
      <div v-if="w.ranks.value.length" class="wv-ranks">
        <span class="wv-tk">Cocher par rang</span>
        <div class="wv-chips">
          <button
            v-for="r in w.ranks.value"
            :key="r.id"
            type="button"
            class="wv-chip"
            :aria-pressed="String(w.rankOn(r.id))"
            :disabled="w.spinning.value || !w.rankCount(r.id)"
            @click="w.toggleRank(r.id)"
          >
            {{ r.name }} <span class="wv-chip-n">{{ w.rankCount(r.id) }}</span>
          </button>
        </div>
      </div>
      <SegmentedButtons v-model="view" :options="VIEWS" aria-label="Afficher" />
      <ul class="wv-list" aria-label="Les membres">
        <li v-for="m in rows" :key="m.characterId" class="wv-member" :class="{ 'is-on': isChecked(m), 'is-out': isOut(m) }">
          <input
            :id="`wv-m-${m.characterId}`"
            type="checkbox"
            class="wv-check"
            :checked="w.selected.has(m.characterId)"
            :disabled="isOut(m) || w.spinning.value"
            @change="w.toggle(m.characterId)"
          />
          <MemberPortrait :character-id="m.characterId" :pseudo="m.pseudo" :list="listIds">
            <TaverneHead :breed-id="m.breedId" :sex="m.sex" :cls="m.class" :pseudo="m.pseudo" />
          </MemberPortrait>
          <label :for="`wv-m-${m.characterId}`" class="wv-who">
            <strong>{{ m.pseudo }}<ChampionCrown v-if="m.crown" :rank="m.crown.rank" :season="m.crown.season" :size="15" /></strong>
            <span>{{ memberSub(m) }}</span>
          </label>
          <span v-if="isOut(m)" class="wv-out">{{ outLabel(outOrder(m)) }}</span>
        </li>
        <li v-if="!rows.length" class="wv-empty">
          {{ search.trim() ? `Personne ne correspond à « ${search.trim()} ».` : emptyText }}
        </li>
      </ul>
      <p class="wv-note">Ta sélection et les éliminations restent si tu recharges la page.</p>
    </template>

    <!-- À droite : le tirage -->
    <template #right>
      <SegmentedButtons :model-value="w.mode.value" :options="MODE_OPTIONS" aria-label="Mode de tirage" :disabled="w.spinning.value" @update:model-value="w.setMode" />
      <p class="wv-help">{{ w.mode.value === MODE_DIRECT ? 'Le tiré l’emporte ; personne ne quitte la roue.' : 'Chaque tirage retire un membre de la roue, jusqu’au dernier debout.' }}</p>
      <div class="wv-tools">
        <ButtonRoyal variant="secondary" size="sm" block :disabled="w.spinning.value || !w.eliminated.value.length" @click="w.undo">Annuler la dernière élimination</ButtonRoyal>
        <ButtonRoyal variant="secondary" size="sm" block :disabled="w.spinning.value" @click="resetAll">Remettre tout le monde en lice</ButtonRoyal>
        <ButtonRoyal v-if="canFullscreen" variant="secondary" size="sm" block @click="toggleFullscreen">{{ fullscreen ? 'Quitter le plein écran' : 'Plein écran (pour un stream)' }}</ButtonRoyal>
      </div>
      <WinnerCard v-if="w.winnerMember.value && !revealOpen" :member="w.winnerMember.value" :kind="w.winner.value.kind" @replay="openReveal" />
      <div class="wv-elims">
        <div class="wv-elims-head"><span class="wv-tk">Les éliminés</span><span class="wv-count">{{ w.eliminated.value.length }}</span></div>
        <ol v-if="w.eliminatedMembers.value.length" class="wv-elist">
          <li v-for="(m, i) in w.eliminatedMembers.value" :key="m.characterId">
            <span class="wv-eno">{{ i + 1 }}</span>
            <TaverneHead :breed-id="m.breedId" :sex="m.sex" :cls="m.class" :pseudo="m.pseudo" />
            <span class="wv-ename">{{ m.pseudo }}</span>
            <span v-if="i === w.eliminatedMembers.value.length - 1" class="wv-last">dernier</span>
          </li>
        </ol>
        <p v-else class="wv-note">Personne n’est encore sorti de la roue.</p>
      </div>
    </template>
  </WheelPage>
</template>

<script setup>
// La roue des membres (spec 11, § 4 ; maquette P1). Les données viennent de GET /roues/membres
// (scellé pendant Erebordle : App.vue montre alors l'avis). Le tirage est fait par
// useMemberWheel avant l'animation ; WheelStage3D ne fait que le montrer.
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import TaverneHead from '@/components/taverne/TaverneHead.vue';
import WheelPage from '@/components/roues/WheelPage.vue';
import WheelWinner from '@/components/roues/WheelWinner.vue';
import WinnerCard from '@/components/roues/WinnerCard.vue';
import { useMemberWheel } from '@/composables/useMemberWheel';
import { useWheelHotkey } from '@/composables/useWheelHotkey';
import { useWheelSave } from '@/composables/useWheelSave';
import { fetchWheelMembers } from '@/services/wheelApi';
import { useMemberSheetStore } from '@/stores/memberSheetStore';
import { isSealedError } from '@/utils/taverneSeal';
import { MODE_DIRECT, MODE_ELIMINATION, SAVE_KEY, matchesSearch, memberSub, outLabel, sanitizeSave } from '@/utils/wheelMembers';

// La scène Three.js n'est chargée qu'ici, à la demande.
const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const VIEWS = [
  { value: 'all', label: 'Tous' },
  { value: 'checked', label: 'Cochés' },
  { value: 'out', label: 'Éliminés' },
];
const MODE_OPTIONS = [
  { value: MODE_ELIMINATION, label: 'Élimination' },
  { value: MODE_DIRECT, label: 'Tirage direct' },
];

const store = useWheelSave(SAVE_KEY, { version: 1 });
const w = useMemberWheel({ persist: store.save });
const sheet = useMemberSheetStore();

const loading = ref(true);
const error = ref('');
const search = ref('');
const view = ref('all');
const revealOpen = ref(false);
const burst = ref(0);
const stageRef = ref(null);
const launchRef = ref(null);
const fullscreen = ref(false);
const phone = ref(false);
const canFullscreen = typeof document !== 'undefined' && Boolean(document.fullscreenEnabled);

async function fetchAll() {
  loading.value = true;
  error.value = '';
  try {
    const data = await fetchWheelMembers();
    const known = new Set((data?.members ?? []).map((m) => m.characterId));
    const raw = store.load();
    w.load(data, raw ? sanitizeSave(raw, known) : null);
  } catch (e) {
    // Scellé : l'intercepteur note le verrou et App.vue remplace la page par l'avis.
    if (!isSealedError(e)) error.value = 'Impossible de charger les membres. Vérifie ta connexion, puis réessaie.';
  } finally {
    loading.value = false;
  }
}

const outOrder = (m) => w.eliminated.value.indexOf(m.characterId) + 1;
const isOut = (m) => w.outSet.value.has(m.characterId);
const isChecked = (m) => w.selected.has(m.characterId) && !isOut(m);
const checkedCount = computed(() => w.members.value.filter(isChecked).length);
const rows = computed(() => w.members.value.filter((m) => {
  if (!matchesSearch(m, search.value)) return false;
  if (view.value === 'checked') return isChecked(m);
  if (view.value === 'out') return isOut(m);
  return true;
}));
const listIds = computed(() => rows.value.map((m) => m.characterId));
const emptyText = computed(() => {
  if (view.value === 'checked') return 'Personne n’est coché.';
  if (view.value === 'out') return 'Personne n’est encore sorti de la roue.';
  return 'Aucun membre actif.';
});

function launch() {
  if (revealOpen.value) return;
  w.spin();
}

// Un gagnant après un tirage : la révélation s'ouvre (tirage direct à chaque fois, élimination
// quand il n'en reste qu'un). Un gagnant effacé (sélection, annulation, remise en lice) la ferme.
watch(() => w.winner.value, (now) => {
  if (now) openReveal();
  else revealOpen.value = false;
});

function openReveal() {
  revealOpen.value = true;
  burst.value += 1;
}

async function closeReveal() {
  revealOpen.value = false;
  await nextTick();
  launchRef.value?.querySelector('button')?.focus();
}

function resetAll() {
  w.resetAll();
}

/** « Relancer » (direct) ou « Nouveau tirage » (élimination : tout le monde revient en lice). */
async function again() {
  const last = w.winner.value?.kind === 'last';
  await closeReveal();
  if (last) w.resetAll();
  else w.spin();
}

function openSheet(id) {
  sheet.open(id, { list: w.members.value.map((m) => m.characterId) });
}

async function toggleFullscreen() {
  try {
    if (document.fullscreenElement) await document.exitFullscreen();
    else await stageRef.value?.requestFullscreen();
  } catch {
    // Refusé par le navigateur : la page reste comme elle est.
  }
}
const onFullscreen = () => { fullscreen.value = document.fullscreenElement === stageRef.value && Boolean(stageRef.value); };

useWheelHotkey(launch, computed(() => !loading.value && !revealOpen.value));

let mq = null;
const onMq = () => { phone.value = Boolean(mq?.matches); };
onMounted(() => {
  fetchAll();
  mq = typeof window.matchMedia === 'function' ? window.matchMedia('(max-width: 767.98px)') : null;
  onMq();
  mq?.addEventListener?.('change', onMq);
  document.addEventListener('fullscreenchange', onFullscreen);
});
onBeforeUnmount(() => {
  w.dispose();
  mq?.removeEventListener?.('change', onMq);
  document.removeEventListener('fullscreenchange', onFullscreen);
});
</script>

<style scoped>
.wv-stage { position: relative; display: flex; flex-direction: column; align-items: center; gap: 14px; width: 100%; }
.wv-stage.is-full { justify-content: center; height: 100%; padding: 24px; background: var(--er-bg); }
.wv-wait { display: flex; flex-direction: column; align-items: center; gap: 12px; min-height: 320px; justify-content: center; margin: 0; color: var(--er-text-soft); text-align: center; }
.wv-wait p { margin: 0; }
.wv-launch { display: flex; flex-direction: column; align-items: center; gap: 8px; }
.wv-kbd {
  margin-left: 10px; padding: 1px 6px; font: 600 11px/1.6 var(--er-font-display); letter-spacing: .08em;
  border: 1px solid color-mix(in srgb, var(--er-on-gold) 45%, transparent); color: inherit; background: transparent;
}
.wv-status { margin: 0; min-height: 1.5em; font-size: 16px; color: var(--er-text-soft); text-align: center; }

.wv-count { font-size: 14px; color: var(--er-muted); white-space: nowrap; }
.wv-label { display: flex; flex-direction: column; gap: 6px; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.wv-search { position: relative; display: block; }
.wv-search svg { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); color: var(--er-faint); pointer-events: none; }
.wv-input { width: 100%; min-height: 44px; padding: 0 40px 0 12px; font: inherit; font-family: var(--er-font-body, inherit); font-size: 16px; letter-spacing: 0; text-transform: none; }
.wv-input::placeholder { color: var(--er-faint); }
.wv-row { display: flex; flex-wrap: wrap; gap: 8px; }
.wv-tk { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.wv-ranks { display: flex; flex-direction: column; gap: 8px; }
.wv-chips { display: flex; flex-wrap: wrap; gap: 6px; }
.wv-chip {
  display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 0 10px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  color: var(--er-text-soft); font: inherit; font-size: 14px; cursor: pointer;
}
.wv-chip:hover:not(:disabled) { border-color: var(--er-gold); color: var(--er-gold-pale); }
.wv-chip[aria-pressed='true'] { background: color-mix(in srgb, var(--er-gold) 26%, transparent); border-color: var(--er-gold); color: var(--er-gold-pale); }
.wv-chip:disabled { opacity: .5; cursor: not-allowed; }
.wv-chip-n { font-size: 12px; color: var(--er-muted); }
.wv-chip[aria-pressed='true'] .wv-chip-n { color: var(--er-gold-pale); }

.wv-list { list-style: none; margin: 0; padding: 0; max-height: 520px; overflow-y: auto; display: flex; flex-direction: column; gap: 2px; }
.wv-member {
  display: grid; grid-template-columns: auto auto minmax(0, 1fr) auto; align-items: center; gap: 10px;
  min-height: 48px; padding: 4px 8px; border-left: 3px solid transparent;
}
.wv-member:hover { background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.wv-member.is-on { border-left-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 6%, transparent); }
.wv-member.is-out .wv-who strong, .wv-member.is-out .wv-who span { text-decoration: line-through; color: var(--er-faint); }
.wv-check { width: 20px; height: 20px; accent-color: var(--er-gold); cursor: pointer; }
.wv-check:disabled { cursor: not-allowed; }
.wv-who { display: flex; flex-direction: column; min-width: 0; cursor: pointer; }
.wv-who strong { display: inline-flex; align-items: center; gap: 5px; font-weight: 600; color: var(--er-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wv-who span { font-size: 13px; color: var(--er-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wv-out { padding: 1px 7px; font-size: 12px; border: 1px solid var(--er-line); color: var(--er-muted); white-space: nowrap; }
.wv-empty { padding: 12px 8px; color: var(--er-muted); }
.wv-note { margin: 0; font-size: 13px; color: var(--er-muted); }

.wv-help { margin: 0; font-size: 14px; color: var(--er-text-soft); }
.wv-tools { display: flex; flex-direction: column; gap: 8px; }
/* Colonne étroite : les libellés longs passent à la ligne plutôt que de déborder. */
.wv-tools :deep(.btn-royal) { white-space: normal; text-align: center; padding: 6px 12px; line-height: 1.25; letter-spacing: .03em; }
.wv-elims { display: flex; flex-direction: column; gap: 8px; }
.wv-elims-head { display: flex; justify-content: space-between; align-items: baseline; }
.wv-elist { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; max-height: 320px; overflow-y: auto; }
.wv-elist li { display: flex; align-items: center; gap: 8px; min-height: 40px; }
.wv-eno { width: 22px; text-align: right; font-family: var(--er-font-display); color: var(--er-gold-light); }
.wv-ename { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.wv-last { padding: 1px 7px; font-size: 12px; border: 1px solid var(--er-gold); color: var(--er-gold-pale); }

@media (max-width: 1023.98px) {
  .wv-list { max-height: 420px; }
}
</style>
