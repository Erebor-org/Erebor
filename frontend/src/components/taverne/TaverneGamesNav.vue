<template>
  <nav ref="navEl" class="tg-nav" aria-label="Les jeux de la Taverne">
    <RouterLink to="/taverne" class="tg-back">← La Taverne</RouterLink>

    <!-- Sous 1440 px : une bande de pastilles, l'état de chaque énigme en clair -->
    <div ref="stripEl" class="tg-strip" role="list">
      <RouterLink
        v-for="p in daily"
        :key="p.key"
        :to="p.to"
        role="listitem"
        class="tg-chip"
        :class="[`is-${p.tone}`, { 'is-current': p.key === current }]"
        :aria-current="p.key === current ? 'page' : undefined"
      >
        <strong>{{ p.name }}</strong><span>{{ p.state }}</span>
      </RouterLink>
      <span v-if="possible" class="tg-chip tg-chip--sum" role="listitem">Renommée {{ fmt(earned) }} / {{ fmt(possible) }}</span>
    </div>

    <!-- Dès 1440 px : la colonne, comme les outils du registre -->
    <FramePanel variant="pierre" still class="tg-rail">
      <span class="tg-rail-title">Énigmes du jour</span>
      <p v-if="!today && !error" class="tg-empty">Chargement…</p>
      <p v-else-if="error" class="tg-empty">État du jour indisponible.</p>
      <RouterLink
        v-for="p in daily"
        :key="p.key"
        :to="p.to"
        class="tg-item"
        :class="{ 'is-current': p.key === current }"
        :aria-current="p.key === current ? 'page' : undefined"
      >
        <span class="tg-item-text">
          <strong>{{ p.label }}</strong>
          <span>{{ p.sub }}<template v-if="p.x2"> · <em class="tg-x2">×2</em></template></span>
        </span>
        <span class="tg-state" :class="`is-${p.tone}`">{{ p.state }}</span>
      </RouterLink>
      <p v-if="upcoming.length" class="tg-soon"><span>Bientôt :</span> {{ upcoming.map((g) => g.label).join(', ') }}.</p>

      <div v-if="possible" class="tg-sum">
        <span class="tg-sum-line"><strong>{{ fmt(earned) }}</strong> / {{ fmt(possible) }} de Renommée aujourd’hui</span>
        <ProgressBar
          :value="(earned / possible) * 100"
          label="Renommée gagnée aujourd’hui"
          :value-text="`${fmt(earned)} sur ${fmt(possible)}`"
        />
      </div>
    </FramePanel>

    <FramePanel variant="pierre" still class="tg-rail">
      <span class="tg-rail-title">Mode libre · 90 s</span>
      <RouterLink
        v-for="f in free"
        :key="f.key"
        :to="f.to"
        class="tg-item"
        :class="{ 'is-current': f.key === current }"
        :aria-current="f.key === current ? 'page' : undefined"
      >
        <span class="tg-item-text"><strong>{{ f.label }}</strong><span>Records, sans Renommée</span></span>
      </RouterLink>
    </FramePanel>

    <FramePanel variant="pierre" still class="tg-rail">
      <span v-if="today?.sealed" class="tg-item is-soon" aria-disabled="true" title="Scellé pendant ta partie d’Erebordle">
        <span class="tg-item-text"><strong>Classements</strong><span>Scellés pendant Erebordle</span></span>
        <svg class="tg-lock" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 11 H18 V20 H6 Z M8.5 11 V8 A3.5 3.5 0 0 1 15.5 8 V11" /></svg>
      </span>
      <RouterLink v-else to="/taverne/classements" class="tg-item">
        <span class="tg-item-text"><strong>Classements</strong><span>Du jour, du mois, records</span></span>
      </RouterLink>
      <RouterLink to="/taverne/apparence" class="tg-item">
        <span class="tg-item-text"><strong>Apparence</strong><span>Titres et ornements</span></span>
      </RouterLink>
    </FramePanel>
  </nav>
</template>

<script setup>
// Colonne des jeux de la Taverne (14 déc. 2026, sur le modèle des outils du registre) : passer
// d'un jeu à l'autre sans repasser par la Taverne, avec l'état de chaque énigme du jour et la
// Renommée gagnée sur la Renommée possible. Les chiffres viennent de GET /taverne/today ; le
// serveur reste seul juge de chaque essai. Aucune réponse ici.
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { LEVELS, fmt } from '@/utils/taverne';

const props = defineProps({
  /** « DOFUSDLE:NORMAL », « DOFUSDLE:EXPERT », « EREBORDLE:NORMAL », « libre:DOFUSDLE »… */
  current: { type: String, default: '' },
});

const { today, error, load, puzzles, earned, possible } = useTaverneToday();
onMounted(() => load());

// Changer de jeu par la colonne ramène en haut : la page défile dans un conteneur de l'application,
// qui garde sinon sa position d'une page à l'autre.
const route = useRoute();
const navEl = ref(null);
function toTop() {
  let el = navEl.value?.parentElement;
  while (el && el !== document.body && !(el.scrollHeight > el.clientHeight && /(auto|scroll)/.test(getComputedStyle(el).overflowY))) el = el.parentElement;
  (el && el !== document.body ? el : window).scrollTo({ top: 0 });
}
onMounted(toTop); // d'un jeu à l'autre (nouvelle page)

// Dans la bande, la pastille de la page ouverte est toujours visible (la bande seule défile).
const stripEl = ref(null);
async function centerChip() {
  await nextTick();
  const chip = stripEl.value?.querySelector('[aria-current="page"]');
  const strip = stripEl.value;
  if (!chip || strip.scrollWidth <= strip.clientWidth) return;
  const c = chip.getBoundingClientRect();
  const r = strip.getBoundingClientRect();
  if (c.left < r.left || c.right > r.right) strip.scrollLeft += c.left - r.left - (r.width - c.width) / 2;
}
onMounted(centerChip);
watch([() => props.current, () => puzzles.value.length], centerChip);
watch(() => route.fullPath, toTop); // Normal ↔ Expert, jour ↔ libre (même page)

const STATES = {
  GAGNEE: ['Trouvé ✓', 'good'],
  PERDUE: ['Raté', 'bad'],
  ABANDON: ['Abandonné', 'bad'],
  EN_COURS: ['En cours', 'playing'],
};

function linkOf(p) {
  if (p.game === 'DOFUSDLE') return { path: '/taverne/dofusdle', query: p.level === 'EXPERT' ? { niveau: 'expert' } : {} };
  return { path: `/taverne/${p.slug}` };
}

const daily = computed(() => puzzles.value.map((p) => {
  const several = p.game === 'DOFUSDLE';
  const [word, tone] = STATES[p.status] || ['À jouer', 'todo'];
  const state = p.status === 'GAGNEE' && p.renown != null ? `${word} +${fmt(p.renown)}` : word;
  return {
    key: `${p.game}:${p.level}`,
    to: linkOf(p),
    label: p.label,
    sub: several ? LEVELS[p.level]?.label : 'Énigme du jour',
    name: several ? `${p.label} ${LEVELS[p.level]?.label}` : p.label,
    x2: p.x2,
    state,
    tone,
  };
}));

const upcoming = computed(() => (today.value?.games || []).filter((g) => !g.available));

const free = computed(() => (today.value?.games || []).filter((g) => g.available).map((g) => ({
  key: `libre:${g.game}`,
  label: g.label,
  to: { path: `/taverne/${g.slug}`, query: { mode: 'libre' } },
})));
</script>

<style scoped>
.tg-nav { position: sticky; top: 16px; display: flex; flex-direction: column; gap: 14px; }
.tg-back {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  min-height: 40px;
  padding: 0 14px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  color: var(--er-text);
  text-decoration: none;
  font-size: 15px;
}
.tg-back:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.tg-back:focus-visible, .tg-item:focus-visible, .tg-chip:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }

.tg-rail { display: flex; flex-direction: column; gap: 4px; padding: 16px 12px 12px; }
.tg-rail-title {
  padding: 0 8px 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .22em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.tg-empty { margin: 0; padding: 4px 8px; font-size: 14px; color: var(--er-faint); }
.tg-item {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 48px;
  padding: 8px 8px 8px 9px;
  border-left: 3px solid transparent;
  color: var(--er-text-soft);
  text-decoration: none;
}
a.tg-item:hover { background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.tg-item.is-current {
  border-left-color: var(--er-gold);
  background: linear-gradient(90deg, color-mix(in srgb, var(--er-gold) 22%, transparent), color-mix(in srgb, var(--er-gold) 4%, transparent));
}
.tg-item.is-current strong { color: var(--er-gold-pale); }
.tg-item.is-soon { opacity: .55; cursor: default; }
.tg-item-text { flex: 1; display: flex; flex-direction: column; line-height: 1.25; min-width: 0; }
.tg-item-text strong { font-weight: 500; color: var(--er-text); }
.tg-item-text span { font-size: 13px; color: var(--er-faint); }
.tg-x2 { font-style: normal; font-weight: 700; color: var(--er-gold-light); }
.tg-lock { flex: none; fill: none; stroke: var(--er-gold); stroke-width: 1.8; stroke-linejoin: round; }

/* États : la couleur double toujours un mot (✓, Raté, En cours…) */
.tg-state, .tg-chip span {
  flex: none;
  padding: 2px 8px;
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
  border: 1px solid var(--er-line);
  color: var(--er-text-soft);
}
.is-good.tg-state, .tg-chip.is-good span { color: var(--er-on-red); background: var(--er-guess-good); border-color: var(--er-guess-good); }
.is-bad.tg-state, .tg-chip.is-bad span { color: var(--er-on-red); background: var(--er-guess-bad); border-color: var(--er-guess-bad); }
.is-playing.tg-state, .tg-chip.is-playing span { color: var(--er-on-gold); background: var(--er-gold); border-color: var(--er-gold); }
.tg-soon { margin: 6px 0 0; padding: 0 8px; font-size: 13px; line-height: 1.45; color: var(--er-faint); }
.tg-soon span { color: var(--er-gold-light); }

.tg-sum { display: flex; flex-direction: column; gap: 8px; margin-top: 10px; padding: 12px 8px 4px; border-top: 1px solid var(--er-line); }
.tg-sum-line { font-size: 14px; color: var(--er-text-soft); }
.tg-sum-line strong { font-size: 18px; color: var(--er-gold-pale); }

/* Bande mobile */
.tg-strip { display: none; }
@media (max-width: 1439px) {
  .tg-nav { position: static; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 10px 14px; }
  .tg-rail { display: none; }
  .tg-strip {
    display: flex;
    flex: 1 1 0;
    min-width: 0;
    gap: 8px;
    padding: 2px 0 6px;
    overflow-x: auto;
    scrollbar-width: none;
  }
  .tg-chip {
    flex: none;
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 44px;
    padding: 0 10px;
    border: 1px solid var(--er-line);
    background: color-mix(in srgb, var(--er-bg) 60%, transparent);
    color: var(--er-text);
    text-decoration: none;
    font-size: 14px;
  }
  .tg-chip strong { font-weight: 500; }
  .tg-chip.is-current { border-color: var(--er-gold); box-shadow: inset 0 0 0 1px var(--er-gold); }
  .tg-chip--sum { color: var(--er-gold-pale); font-weight: 600; }
}
@media (max-width: 760px) {
  .tg-nav { flex-direction: column; flex-wrap: nowrap; align-items: stretch; }
  .tg-back { align-self: flex-start; }
  .tg-strip { flex: none; margin: 0 -16px; padding: 2px 16px 6px; }
}
</style>
