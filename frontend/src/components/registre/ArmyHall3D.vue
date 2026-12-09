<template>
  <section ref="frame" class="ah" :class="{ 'is-ready': status === 'ready' }" aria-label="La salle de l'armée">
    <canvas
      v-show="status !== 'fallback'"
      ref="canvas"
      class="ah-canvas"
      :class="{ 'is-pointing': hoverIndex >= 0 }"
      role="img"
      :aria-label="canvasLabel"
      @pointermove="onPointerMove"
      @pointerleave="setHover(-1)"
      @click="onClick"
    />

    <div v-if="status === 'fallback'" class="ah-fallback">
      <img :src="fallbackImage" alt="" class="ah-fallback-img" />
      <p class="ah-fallback-text">La salle de l'armée ne peut pas s'afficher sur cet appareil. Tous les membres sont dans la liste ci-dessous.</p>
    </div>

    <template v-else>
      <!-- Étendards : étiquette sur une ligne au-dessus de la hampe, alignée vers le mur -->
      <div class="ah-layer" aria-hidden="true">
        <button
          v-for="(b, k) in bannerItems"
          :key="b.name"
          :ref="(el) => { bannerEls[k] = el; }"
          type="button"
          tabindex="-1"
          class="ah-banner"
          :class="[b.side > 0 ? 'ah-banner--right' : 'ah-banner--left', { 'is-on': activeTier === b.name, 'is-dim': activeTier && activeTier !== b.name }]"
          @click="$emit('toggle-tier', b.name)"
          @mouseenter="hoverBanner(k)"
          @mouseleave="hoverBanner(-1)"
        >
          <img :src="b.icon" alt="" width="18" height="18" />
          <span class="ah-banner-name">{{ b.name }}</span>
          <span class="ah-banner-count">{{ b.countText }}</span>
        </button>
        <span ref="tableEl" class="ah-poi">La table ronde</span>
        <span ref="enrolEl" class="ah-poi">Les enrôleurs · le registre</span>
      </div>

      <!-- Bulle de survol -->
      <div ref="tipEl" class="ah-tip" :class="{ 'is-on': !!tipMember }" aria-hidden="true">
        <template v-if="tipMember">
          <img :src="tipMember.icon" alt="" width="40" height="40" class="ah-tip-portrait" />
          <span class="ah-tip-body">
            <strong class="ah-tip-name">{{ tipMember.pseudo }}</strong>
            <span class="ah-tip-sub">{{ tipMember.classLabel }}<template v-if="tipMember.rank"> · {{ tipMember.rank.name }}</template></span>
            <span v-if="tipMember.title" class="ah-tip-title">
              <img v-if="titleLogo" :src="titleLogo" alt="" width="16" height="16" />{{ tipMember.title }}
            </span>
            <span class="ah-tip-sub">{{ tipMember.days !== null ? `Dans la guilde depuis ${formatDuration(tipMember.days)}` : '' }}</span>
            <span class="ah-tip-hint">Clique pour ouvrir sa fiche</span>
          </span>
        </template>
      </div>

      <p v-if="status === 'loading'" class="ah-loading" role="status">La salle s'éclaire…</p>

      <button v-if="!reducedMotion && status === 'ready'" type="button" class="ah-pause" @click="paused = !paused">
        {{ paused ? 'Reprendre l’animation' : 'Mettre en pause' }}
      </button>
    </template>
  </section>
</template>

<script setup>
import { computed, ref, shallowRef, watch } from 'vue';
import { useHall } from '@/composables/useHall';
import { ATLAS_CLASS_KEYS } from '@/utils/classes';
import { rankLogo } from '@/utils/rankTiers';
import { formatDuration } from '@/utils/seniority';
import { TIER_COUNT, toHallMembers } from '@/three/hallData';
import fallbackImage from '@/assets/members_bg.webp';

// La salle de l'armée (3D) : chaque membre actif est un personnage de sa classe dans le
// bataillon de son palier ; la table ronde au fond, les enrôleurs à l'entrée. Les filtres
// estompent les personnages ; survol : bulle ; clic : fiche. Caméra fixe. Tout ce qui est ici
// est aussi dans la liste en dessous (la salle n'est pas le seul accès).
const props = defineProps({
  members: { type: Array, required: true }, // membres actifs, ordre stable
  visibleIds: { type: Object, default: null }, // Set des ids retenus par les filtres, ou null
  tiers: { type: Array, required: true },
  activeTier: { type: String, default: '' },
  hoveredTier: { type: Number, default: -1 },
  selectedId: { type: [Number, String], default: null },
});
const emit = defineEmits(['open', 'toggle-tier', 'hover-tier']);

const frame = ref(null);
const canvas = ref(null);
const tipEl = ref(null);
const tableEl = ref(null);
const enrolEl = ref(null);
const bannerEls = [];
const hoverIndex = ref(-1);
const bannerHover = ref(-1);
const paused = ref(false);

// La scène n'est recréée que si les personnages changent (pas pour un compteur d'avertissements).
const hallKey = computed(() => props.members.map((m) => `${m.id}:${m.classKey}:${m.tierIndex}:${m.rank?.name || ''}`).join('|'));
const hallMembers = shallowRef([]);
watch(hallKey, () => { hallMembers.value = toHallMembers(props.members, ATLAS_CLASS_KEYS); }, { immediate: true });

const { status, reducedMotion, api } = useHall(canvas, { members: hallMembers, observeRef: frame, onFrame: place });

const tipMember = computed(() => (hoverIndex.value >= 0 ? props.members[hoverIndex.value] : null));
const titleLogo = computed(() => (tipMember.value?.title ? rankLogo(tipMember.value.rank) : null));
const canvasLabel = computed(() => `La salle de l'armée : ${props.members.length} membres actifs rangés par palier d'ancienneté, la table ronde au fond et les enrôleurs à l'entrée. La liste des membres, sous la salle, donne les mêmes informations.`);

// Étendards : effectif du bataillon (hors table ronde et enrôleurs), « vus / total » sous filtre
const bannerItems = computed(() => {
  const roles = hallMembers.value;
  return props.tiers.slice(0, TIER_COUNT).map((t, k) => {
    let total = 0, seen = 0;
    props.members.forEach((m, i) => {
      if (roles[i]?.role || roles[i]?.tier !== k) return;
      total += 1;
      if (!props.visibleIds || props.visibleIds.has(m.id)) seen += 1;
    });
    const side = k % 2 ? 1 : -1;
    return { name: t.name, icon: rankLogo(t, k), side, countText: props.visibleIds ? `${seen} / ${total}` : String(total) };
  });
});

// États : membres (estompé, survolé, sélectionné) puis étendards (estompé, éclairé)
watch(
  () => [api.value, props.visibleIds, hoverIndex.value, props.selectedId, props.activeTier, props.hoveredTier, bannerHover.value],
  () => {
    if (!api.value) return;
    const n = props.members.length;
    const codes = new Float32Array(n + TIER_COUNT);
    props.members.forEach((m, i) => {
      let c = props.visibleIds && !props.visibleIds.has(m.id) ? 1 : 0;
      if (i === hoverIndex.value) c = 2;
      if (m.id === props.selectedId) c = 3;
      codes[i] = c;
    });
    props.tiers.slice(0, TIER_COUNT).forEach((t, k) => {
      let c = props.activeTier && props.activeTier !== t.name ? 1 : 0;
      if (props.hoveredTier === k || bannerHover.value === k) c = 2;
      codes[n + k] = c;
    });
    api.value.setStates(codes);
  },
  { immediate: true },
);
watch([api, paused], () => api.value?.setPaused(paused.value));

// Étiquettes HTML placées à chaque image, sans état réactif
let anchors = [];
function place(view) {
  anchors = view.anchors;
  const at = (el, p) => { if (el) el.style.transform = `translate(${p[0].toFixed(1)}px, ${p[1].toFixed(1)}px)`; };
  // étendards : l'étiquette reste dans le cadre (écran étroit), alignée vers le mur
  view.banners.forEach((p, k) => {
    const el = bannerEls[k];
    if (!el) return;
    const wd = el.offsetWidth, left = bannerItems.value[k]?.side < 0;
    const x = left ? Math.min(Math.max(p[0], wd + 4), view.width - 4) : Math.max(Math.min(p[0], view.width - wd - 4), 4);
    at(el, [x, Math.max(p[1], 36)]);
  });
  at(tableEl.value, view.pois.table);
  at(enrolEl.value, view.pois.enrol);
  const a = anchors[hoverIndex.value];
  if (a && tipEl.value) tipEl.value.style.transform = `translate(${a[0].toFixed(1)}px, ${a[2].toFixed(1)}px)`;
}

function setHover(i) {
  if (hoverIndex.value === i) return;
  hoverIndex.value = i;
  const a = anchors[i];
  if (a && tipEl.value) tipEl.value.style.transform = `translate(${a[0].toFixed(1)}px, ${a[2].toFixed(1)}px)`;
}
function hoverBanner(k) {
  bannerHover.value = k;
  emit('hover-tier', k);
}
const local = (e) => { const r = canvas.value.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
function onPointerMove(e) {
  if (!api.value || e.pointerType === 'touch') return;
  setHover(api.value.pick(...local(e)));
}
function onClick(e) {
  if (!api.value) return;
  const i = api.value.pick(...local(e), e.pointerType === 'touch' ? 24 : 15);
  if (i >= 0) emit('open', props.members[i]);
}
</script>

<style scoped>
.ah {
  position: relative;
  height: 720px;
  overflow: hidden;
  border: 1px solid var(--er-line);
  background: var(--er-bg);
  box-shadow: var(--er-shadow-panel);
}
.ah-canvas { display: block; width: 100%; height: 100%; }
.ah-canvas.is-pointing { cursor: pointer; }
.ah-layer { position: absolute; inset: 0; pointer-events: none; }
.ah-banner, .ah-poi {
  position: absolute;
  top: 0;
  left: 0;
  will-change: transform;
}
.ah-banner {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-top: -32px;
  padding: 3px 9px 3px 5px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 82%, transparent);
  color: var(--er-gold-light);
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .06em;
  white-space: nowrap;
  pointer-events: auto;
  cursor: pointer;
  transition: border-color .15s, opacity .15s;
}
.ah-banner--left { translate: -100% 0; }
.ah-banner:hover, .ah-banner.is-on { border-color: var(--er-gold); color: var(--er-gold-pale); }
.ah-banner.is-dim { opacity: .55; }
.ah-banner img { width: 18px; height: 18px; }
.ah-banner-count { font-family: var(--er-font-body); color: var(--er-muted); letter-spacing: 0; }
.ah-poi {
  translate: -50% -100%;
  padding: 2px 10px;
  border-top: 1px solid var(--er-gold);
  border-bottom: 1px solid var(--er-gold);
  background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  color: var(--er-gold-pale);
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .2em;
  text-transform: uppercase;
  white-space: nowrap;
}
.ah-tip {
  position: absolute;
  top: 0;
  left: 0;
  translate: -50% calc(-100% - 10px);
  display: flex;
  gap: 10px;
  min-width: 210px;
  max-width: 280px;
  padding: 10px 12px;
  border: 1px solid var(--er-gold);
  background: var(--er-panel);
  box-shadow: var(--er-shadow-panel);
  color: var(--er-text);
  pointer-events: none;
  opacity: 0;
  transition: opacity .12s;
  will-change: transform;
}
.ah-tip.is-on { opacity: 1; }
.ah-tip-portrait { flex: none; width: 40px; height: 40px; border-radius: 50%; border: 1px solid var(--er-gold); object-fit: cover; }
.ah-tip-body { display: flex; flex-direction: column; gap: 1px; min-width: 0; font-size: 13px; line-height: 1.35; }
.ah-tip-name { font-family: var(--er-font-display); font-size: 16px; }
.ah-tip-sub { color: var(--er-muted); }
.ah-tip-title { display: inline-flex; align-items: center; gap: 5px; color: var(--er-gold-pale); }
.ah-tip-hint { margin-top: 3px; font-size: 12px; color: var(--er-faint); }
.ah-loading {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  margin: 0;
  color: var(--er-muted);
  pointer-events: none;
}
.ah-pause {
  position: absolute;
  right: 14px;
  bottom: 14px;
  padding: 6px 12px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 80%, transparent);
  color: var(--er-gold-light);
  font-size: 13px;
  cursor: pointer;
}
.ah-pause:hover { border-color: var(--er-gold); }
.ah-pause:focus-visible, .ah-banner:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ah-fallback { position: relative; height: 100%; }
.ah-fallback-img { width: 100%; height: 100%; object-fit: cover; opacity: .55; }
.ah-fallback-text {
  position: absolute;
  left: 50%;
  bottom: 24px;
  translate: -50% 0;
  max-width: 520px;
  margin: 0;
  padding: 10px 16px;
  background: color-mix(in srgb, var(--er-bg) 80%, transparent);
  color: var(--er-text-soft);
  text-align: center;
}
@media (max-width: 767px) {
  .ah { height: 480px; }
  .ah-banner { font-size: 11px; padding: 2px 7px 2px 4px; }
  .ah-banner-name { display: none; }
  .ah-poi { font-size: 10px; letter-spacing: .12em; }
}
@media (prefers-reduced-motion: reduce) {
  .ah-tip, .ah-banner { transition: none; }
}
</style>
