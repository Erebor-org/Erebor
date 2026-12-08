<template>
  <div class="m3d" :class="{ 'm3d--visiting': visited >= 0, 'm3d--still': reducedMotion }">
    <div
      ref="stageRef"
      class="m3d-stage"
      :style="{ cursor: pointerOverMarker ? 'pointer' : 'default' }"
      @mousemove="onMove"
      @mouseleave="onLeave"
      @click="onClick"
    >
      <span v-for="(c, i) in cloudsBack" :key="`b${i}`" class="m3d-cloud m3d-cloud--back" :style="cloudStyle(c)" aria-hidden="true"></span>

      <canvas v-show="status !== 'fallback'" ref="canvasRef" class="m3d-canvas" role="img" :aria-label="sceneLabel"></canvas>
      <template v-if="status === 'fallback'">
        <img :src="fallbackSrc" class="m3d-fallback" :alt="sceneLabel" width="1440" height="900" />
        <p class="m3d-fallback-note">Ton navigateur n’affiche pas la 3D : une illustration prend le relais.</p>
      </template>

      <span v-for="(c, i) in cloudsFront" :key="`f${i}`" class="m3d-cloud m3d-cloud--front" :style="cloudStyle(c)" aria-hidden="true"></span>

      <!-- Étiquettes de la porte et de l'autel, placées à chaque image par onFrame -->
      <template v-if="status === 'ready'">
        <div v-for="(text, i) in poiLabels" :key="text" :ref="(el) => { poiRefs[i] = el; }" class="m3d-anchor is-on" aria-hidden="true">
          <span class="m3d-poi" :class="{ 'm3d-poi--side': i === 1 && atSummit }">{{ text }}</span>
        </div>
      </template>

      <!-- Étiquette « RANG · TOI », placée à chaque image par onFrame (ref, pas d'état réactif) -->
      <div v-if="currentIndex >= 0 && status === 'ready'" ref="labelRef" class="m3d-anchor" :class="{ 'is-on': labelOn }" aria-hidden="true">
        <div class="m3d-me">
          <span class="m3d-me-tag">{{ ranks[currentIndex]?.name }} · {{ meLabel }}</span>
          <svg width="18" height="22" viewBox="0 0 18 22"><path d="M9 1 L17 11 L9 21 L1 11 Z" class="m3d-me-diamond" /></svg>
        </div>
      </div>

      <!-- Bulle de survol -->
      <div v-if="status === 'ready'" ref="tipRef" class="m3d-anchor" :class="{ 'is-on': hovered >= 0 && visited < 0 }" aria-hidden="true">
        <div v-if="tip" class="m3d-tip">
          <span class="m3d-kicker"><img v-if="tip.icon" :src="tip.icon" alt="" class="m3d-icon" width="26" height="26" />{{ tip.kicker }}</span>
          <strong class="m3d-tip-name">{{ tip.name }}</strong>
          <span class="m3d-status" :class="`m3d-status--${tip.state}`">{{ tip.status }}</span>
          <span class="m3d-tip-cond">{{ tip.cond }}<template v-if="tip.count"> · {{ tip.count }}</template></span>
          <span class="m3d-tip-hint">Clique pour visiter ce palier</span>
        </div>
      </div>

      <button
        v-if="status === 'ready' && !reducedMotion"
        type="button"
        class="m3d-pause"
        :aria-pressed="paused ? 'true' : 'false'"
        @click.stop="paused = !paused"
      >
        {{ paused ? 'Animer la montagne' : 'Figer la montagne' }}
      </button>
    </div>

    <!-- Panneau de visite : marche aussi sans 3D (RankList le pilote) -->
    <aside v-if="visit" ref="panelRef" class="m3d-panel" tabindex="-1" :aria-labelledby="panelTitleId">
      <span class="m3d-kicker"><img v-if="visit.icon" :src="visit.icon" alt="" class="m3d-icon m3d-icon--lg" width="40" height="40" />{{ visit.kicker }}</span>
      <strong :id="panelTitleId" class="m3d-panel-name">{{ visit.name }}</strong>
      <span class="m3d-status" :class="`m3d-status--${visit.state}`">{{ visit.status }}</span>
      <span class="m3d-panel-cond">{{ visit.condLong }}</span>
      <div v-if="visit.count || visit.sample.length" class="m3d-panel-members">
        <span v-if="visit.count" class="m3d-panel-count">{{ visit.count }} sur ce palier<template v-if="visit.sample.length">, dont</template></span>
        <span v-if="visit.sample.length" class="m3d-panel-sample">
          <span v-for="name in visit.sample" :key="name" class="m3d-chip">{{ name }}</span>
        </span>
        <RouterLink v-if="visit.link" :to="visit.link" class="m3d-panel-link">Voir tous les {{ visit.plural }} dans le registre</RouterLink>
      </div>
      <div class="m3d-panel-nav">
        <ButtonRoyal variant="secondary" size="sm" :disabled="visited <= 0" @click="go(visited - 1)">← Descendre</ButtonRoyal>
        <ButtonRoyal variant="danger" size="sm" :disabled="visited >= ranks.length - 1" @click="go(visited + 1)">Monter →</ButtonRoyal>
      </div>
      <button type="button" class="m3d-panel-back" @click="endVisit">Revenir à la vue d’ensemble</button>
    </aside>
  </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import ButtonRoyal from './ButtonRoyal.vue';
import { useMountain } from '@/composables/useMountain';
import { formatRequiredDays, longCondition, pluralRank, tierState, tierStatus } from '@/utils/seniority';
import { rankLogo } from '@/utils/rankTiers';
import fallbackImage from '@/assets/montagne-secours.webp';

// Montagne d'Erebor en 3D (Three.js, chargé à la demande) avec tout l'habillage HTML :
// nuages, étiquettes de la porte et de l'autel, étiquette « toi », bulle de survol, panneau
// de visite, bouton pause et version de secours. La scène prend toute la largeur de son
// parent ; sa hauteur vient de --m3d-height (900 px par défaut) et --m3d-height-sm
// (520 px, écran étroit) ; les panneaux s'écartent du bord de --m3d-inset (8 px).
// Le survol et la visite se partagent avec RankList via v-model:hovered et v-model:visited. ranks : [{ id?, name, requiredDays, memberCount?, sample? }] triés par seuil.
const props = defineProps({
  ranks: { type: Array, required: true },
  currentIndex: { type: Number, default: -1 },
  days: { type: Number, default: null },
  hovered: { type: Number, default: -1 },
  visited: { type: Number, default: -1 },
  meLabel: { type: String, default: 'toi' },
  rankLink: { type: Function, default: (rank) => ({ path: '/membres', query: { anciennete: rank.name } }) },
  fallbackSrc: { type: String, default: fallbackImage },
  /** Affiche la version de secours même si WebGL est disponible (démo, tests). */
  forceFallback: { type: Boolean, default: false },
});
const emit = defineEmits(['update:hovered', 'update:visited']);

const stageRef = ref(null);
const canvasRef = ref(null);
const labelRef = ref(null);
const tipRef = ref(null);
const panelRef = ref(null);
const poiRefs = [];
const poiLabels = ['La porte d’Erebor', 'L’autel des légendes'];
const panelTitleId = `m3d-panel-${useId()}`;
const paused = ref(false);
const pointerOverMarker = ref(false);

// Positions écran des jalons : mises à jour à chaque image, sans réactivité.
const place = (el, p, dy) => { if (el && p) el.style.transform = `translate3d(${p[0].toFixed(1)}px, ${(p[1] - dy).toFixed(1)}px, 0)`; };
const onFrame = (markers, pois = []) => {
  pois.forEach((p, i) => place(poiRefs[i], p, 0));
  place(labelRef.value, markers[props.currentIndex], 16);
  if (props.hovered >= 0) place(tipRef.value, markers[props.hovered], 18);
};

const { status, reducedMotion, api } = useMountain(canvasRef, {
  currentRank: computed(() => props.currentIndex),
  observeRef: stageRef,
  onFrame,
  forceFallback: computed(() => props.forceFallback),
});

watch(() => props.hovered, (i) => api.value?.setHover(i));
watch(() => props.visited, (i) => api.value?.setVisit(i));
watch(paused, (b) => api.value?.setPaused(b));
watch(api, (m) => { if (m) { m.setHover(props.hovered); m.setVisit(props.visited); m.setPaused(paused.value); } });

// ---------- Textes ----------
const info = (i) => {
  const rank = props.ranks[i];
  if (!rank) return null;
  const count = rank.memberCount ?? null;
  return {
    kicker: `Palier ${i + 1} sur ${props.ranks.length}`,
    icon: rankLogo(rank, i),
    name: rank.name,
    state: tierState(i, props.currentIndex),
    status: tierStatus(i, props.currentIndex, props.ranks, props.days),
    cond: formatRequiredDays(rank.requiredDays),
    condLong: longCondition(rank, i),
    count: count === null ? '' : `${count} membre${count > 1 ? 's' : ''}`,
    sample: rank.sample || [],
    plural: pluralRank(rank.name),
    link: props.rankLink ? props.rankLink(rank, i) : null,
  };
};
const tip = computed(() => (props.hovered >= 0 ? info(props.hovered) : null));
const visit = computed(() => (props.visited >= 0 ? info(props.visited) : null));
const labelOn = computed(() => props.hovered !== props.currentIndex);
// Le membre est au sommet : son étiquette « toi » prend la place de celle de l'autel, qui passe à droite.
const atSummit = computed(() => props.currentIndex >= 0 && props.currentIndex === props.ranks.length - 1);
const sceneLabel = computed(() => {
  const n = props.ranks.length;
  const me = props.ranks[props.currentIndex];
  const base = `La montagne d’Erebor en 3D : un massif enneigé qui occupe toute la largeur. En bas, la grande porte d’Erebor brille ; un sentier doré grimpe en lacets jusqu’à l’autel des légendes, au sommet. ${n} paliers jalonnent le sentier, marqués par leur icône de rang`;
  return me ? `${base} ; ton palier, ${me.name}, est mis en avant.` : `${base}.`;
});

// ---------- Souris ----------
const local = (e) => {
  const r = stageRef.value.getBoundingClientRect();
  return { x: e.clientX - r.left, y: e.clientY - r.top, w: r.width, h: r.height };
};
const onMove = (e) => {
  const m = api.value;
  if (!m) return;
  const p = local(e);
  m.setPointer(p.x / p.w - 0.5, p.y / p.h - 0.5);
  const i = m.pickMarker(p.x, p.y);
  pointerOverMarker.value = i >= 0;
  if (i !== props.hovered) emit('update:hovered', i);
};
const onLeave = () => {
  api.value?.setPointer(0, 0);
  pointerOverMarker.value = false;
  if (props.hovered !== -1) emit('update:hovered', -1);
};
const onClick = (e) => {
  const m = api.value;
  if (!m) return;
  const p = local(e);
  const i = m.pickMarker(p.x, p.y);
  if (i >= 0) { emit('update:hovered', -1); emit('update:visited', i); }
};

// ---------- Visite : Échap et focus ----------
let returnFocus = null;
const go = (i) => emit('update:visited', Math.max(0, Math.min(props.ranks.length - 1, i)));
const endVisit = () => emit('update:visited', -1);
const onKey = (e) => { if (e.key === 'Escape') { e.preventDefault(); endVisit(); } };
watch(() => props.visited, async (now, before) => {
  if (now >= 0 && before < 0) {
    returnFocus = document.activeElement;
    window.addEventListener('keydown', onKey);
    await nextTick();
    panelRef.value?.focus();
  } else if (now < 0 && before >= 0) {
    window.removeEventListener('keydown', onKey);
    if (returnFocus?.isConnected) returnFocus.focus();
    returnFocus = null;
  }
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

// ---------- Nuages (positions de la maquette, en % de la scène 1440 × 900) ----------
const cloudsBack = [{ x: 30, y: 90, w: 340, h: 120, d: 16 }, { x: 430, y: 40, w: 340, h: 130, d: 19 }, { x: 560, y: 260, w: 220, h: 90, d: 14 }];
const cloudsFront = [{ x: -40, y: 470, w: 460, h: 150, d: 17 }, { x: 360, y: 500, w: 440, h: 140, d: 21 }, { x: 150, y: 560, w: 420, h: 110, d: 15 }];
const pct = (v, total) => `${((v / total) * 100).toFixed(2)}%`;
const cloudStyle = (c) => ({ left: pct(c.x, 1440), top: pct(c.y, 900), width: pct(c.w, 1440), height: pct(c.h, 900), animationDuration: `${c.d}s` });
</script>

<style scoped>
.m3d {
  --m3d-cloud: var(--er-text);
  --m3d-veil: color-mix(in srgb, var(--er-bg) 92%, transparent);
  /* Ciel de crépuscule derrière le canvas (maquette accueil v2). La scène reste une « fenêtre »
     sombre dans tous les thèmes : exception aux tokens prévue dans docs/design/tokens.md. */
  --m3d-sky:
    radial-gradient(ellipse 55% 45% at 72% 62%, rgba(214, 120, 70, 0.32), transparent 70%),
    linear-gradient(180deg, rgba(14, 8, 9, 0) 0%, rgba(40, 26, 44, 0.55) 30%, rgba(92, 48, 48, 0.5) 62%, rgba(14, 8, 9, 0) 100%);
  position: relative;
  width: 100%;
}
:global([data-mode='light']) .m3d { --m3d-cloud: var(--er-panel); }

.m3d-stage {
  position: relative;
  width: 100%;
  height: var(--m3d-height, 900px);
  overflow: hidden;
  user-select: none;
  background: var(--m3d-sky);
}
.m3d-canvas,
.m3d-fallback {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  display: block;
}
.m3d-fallback { object-fit: cover; }
.m3d-fallback-note {
  position: absolute;
  left: 0;
  right: 0;
  bottom: 8px;
  margin: 0;
  text-align: center;
  font-size: 14px;
  color: var(--er-muted);
}

/* Nuages HTML/CSS, derrière et devant le bas de l'île */
.m3d-cloud {
  position: absolute;
  border-radius: 50%;
  pointer-events: none;
  animation: m3d-drift ease-in-out infinite;
}
.m3d-cloud--back {
  background: radial-gradient(closest-side, color-mix(in srgb, var(--m3d-cloud) 16%, transparent), transparent);
  filter: blur(10px);
}
.m3d-cloud--front {
  background: radial-gradient(closest-side, color-mix(in srgb, var(--m3d-cloud) 30%, transparent), transparent);
  filter: blur(12px);
}
@keyframes m3d-drift {
  0%, 100% { transform: translateX(0); }
  50% { transform: translateX(40px); }
}

/* Ancres positionnées par onFrame */
.m3d-anchor {
  position: absolute;
  left: 0;
  top: 0;
  pointer-events: none;
  opacity: 0;
  transition: opacity 0.3s;
  will-change: transform;
}
.m3d-anchor.is-on { opacity: 1; }

.m3d-poi {
  display: block;
  transform: translate(-50%, -100%);
  padding: 3px 10px;
  background: var(--m3d-veil);
  border: 1px solid color-mix(in srgb, var(--er-gold) 70%, transparent);
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--er-gold-pale);
  white-space: nowrap;
}

.m3d-poi--side { transform: translate(78px, -50%); }

.m3d-me {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  transform: translate(-50%, -100%);
  animation: m3d-bob 2.4s ease-in-out infinite;
}
.m3d-me-tag {
  padding: 4px 10px;
  background: var(--m3d-veil);
  border: 1px solid var(--er-gold);
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: 0.15em;
  text-transform: uppercase;
  color: var(--er-gold-pale);
  white-space: nowrap;
}
.m3d-me-diamond { fill: var(--er-gold-light); stroke: var(--er-bg); stroke-width: 2; }
@keyframes m3d-bob {
  0%, 100% { transform: translate(-50%, -100%); }
  50% { transform: translate(-50%, calc(-100% - 7px)); }
}

.m3d-tip {
  transform: translate(-50%, -100%);
  width: 250px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 3px;
  background: var(--m3d-veil);
  border: 1px solid var(--er-gold);
  box-shadow: var(--er-shadow-panel);
  color: var(--er-text);
}
.m3d-kicker {
  display: flex;
  align-items: center;
  gap: 8px;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: 0.2em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.m3d-icon { flex: none; width: 26px; height: 26px; }
.m3d-icon--lg { width: 40px; height: 40px; }
.m3d-tip-name { font-family: var(--er-font-display); font-size: 19px; font-weight: 600; }
.m3d-tip-cond { font-size: 14px; color: var(--er-text-soft); }
.m3d-tip-hint { padding-top: 2px; font-size: 13px; color: var(--er-gold-light); }
.m3d-status { font-size: 14px; }
.m3d-status--done { color: var(--er-text-soft); }
.m3d-status--current { color: var(--er-gold-pale); }
.m3d-status--upcoming { color: var(--er-gold-light); }

.m3d-pause {
  position: absolute;
  right: var(--m3d-inset, 8px);
  bottom: 8px;
  min-height: 40px;
  padding: 0 14px;
  font-family: var(--er-font-body);
  font-size: 14px;
  color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 70%, transparent);
  border: 1px solid color-mix(in srgb, var(--er-gold) 50%, transparent);
  cursor: pointer;
}
.m3d-pause:hover { border-color: var(--er-gold); }
.m3d-pause:focus-visible,
.m3d-panel:focus-visible,
.m3d-panel-back:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}

/* Panneau de visite */
.m3d-panel {
  position: absolute;
  right: var(--m3d-inset, 8px);
  top: 8px;
  z-index: 2;
  width: 300px;
  padding: 20px;
  display: flex;
  flex-direction: column;
  gap: 10px;
  background: var(--m3d-veil);
  border: 1px solid var(--er-gold);
  box-shadow: var(--er-shadow-panel);
  color: var(--er-text);
}
.m3d-panel-name { font-family: var(--er-font-display); font-size: 26px; font-weight: 600; line-height: 1.1; }
.m3d-panel .m3d-status { font-size: 16px; }
.m3d-panel-cond { font-size: 15px; color: var(--er-text-soft); }
.m3d-panel-members {
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px 0;
  border-top: 1px solid var(--er-line-soft);
  border-bottom: 1px solid var(--er-line-soft);
}
.m3d-panel-count { font-size: 14px; color: var(--er-muted); }
.m3d-panel-sample { display: flex; flex-wrap: wrap; gap: 6px; }
.m3d-chip {
  padding: 2px 8px;
  font-size: 14px;
  border: 1px solid var(--er-line);
}
.m3d-panel-link { font-size: 14px; color: var(--er-gold-light); text-decoration: underline; text-underline-offset: 3px; }
.m3d-panel-link:hover { color: var(--er-gold-pale); }
.m3d-panel-nav { display: flex; gap: 8px; }
.m3d-panel-nav > * { flex: 1; }
.m3d-panel-back {
  min-height: 40px;
  font-family: var(--er-font-body);
  font-size: 14px;
  color: var(--er-gold-light);
  background: transparent;
  border: 0;
  cursor: pointer;
}
.m3d-panel-back:hover { color: var(--er-gold-pale); }

/* Écran étroit : le panneau passe sous la montagne */
@media (max-width: 767px) {
  .m3d-stage { height: var(--m3d-height-sm, 520px); }
}
@media (max-width: 640px) {
  /* Pas de place à droite du sommet : l'étiquette « toi » posée sur l'autel suffit */
  .m3d-poi--side { display: none; }
  .m3d-panel {
    position: relative;
    right: auto;
    top: auto;
    width: auto;
    margin-top: 8px;
  }
  .m3d-tip { width: 210px; }
}

@media (prefers-reduced-motion: reduce) {
  .m3d-cloud,
  .m3d-me { animation: none; }
  .m3d-anchor { transition: none; }
}
</style>
