<template>
  <FramePanel as="article" variant="gradient" :lift="meta.ready" class="dg" :class="{ 'dg--x2': game.x2, 'dg--soon': !meta.ready }" :aria-labelledby="titleId">
    <span v-if="game.x2" class="tv-x2 dg-x2">Renommée ×2</span>
    <div class="dg-head">
      <span class="dg-art" aria-hidden="true">
        <DofusImage v-if="art" :src="art" alt="" width="52" height="52" />
        <img v-else-if="game.game === 'EREBORDLE'" :src="logo" alt="" width="52" height="52" />
        <IsoIcon v-else name="scroll" :size="40" />
      </span>
      <div class="dg-titles">
        <h3 :id="titleId" class="dg-title">
          <RouterLink v-if="meta.ready" :to="meta.to" class="dg-link">{{ meta.label }}</RouterLink>
          <template v-else>{{ meta.label }}</template>
        </h3>
        <span class="dg-sub">{{ meta.sub }}</span>
      </div>
      <span class="dg-chevron" aria-hidden="true">›</span>
    </div>
    <p class="dg-blurb">{{ meta.blurb }}</p>

    <div class="dg-foot">
      <template v-if="!meta.ready">
        <span class="dg-status dg-status--soon">Bientôt</span>
      </template>
      <template v-else>
        <ul class="dg-statuses">
          <li v-for="p in game.puzzles" :key="p.level" class="dg-status" :class="statusClass(p)">
            {{ statusText(p) }}
          </li>
        </ul>
        <RouterLink v-if="meta.free !== false" :to="{ path: meta.to, query: { mode: 'libre' } }" class="tv-link dg-free">Mode libre →</RouterLink>
      </template>
    </div>
  </FramePanel>
</template>

<script setup>
// Une carte de jeu du jour (maquette N1) : illustration, statut de chaque énigme (à jouer, en
// cours, fait et score), le ×2 du jour, le lien vers le mode libre. Les jeux de la 10b sont
// annoncés « bientôt », sans lien.
import { computed, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import IsoIcon from '@/components/royaume/IsoIcon.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import logo from '@/assets/logo/logo-erebor-92.png';
import { GAMES, gameArt, isFinished } from '@/utils/taverne';

const props = defineProps({
  game: { type: Object, required: true },
});

const titleId = `dg-${useId()}`;
const meta = computed(() => {
  const m = GAMES[props.game.game] || { label: props.game.label, ready: false, blurb: '' };
  return { ...m, ready: m.ready && props.game.available !== false };
});
const art = computed(() => gameArt(props.game.game));

const MAX = { NORMAL: 50, EXPERT: 75 };
const levelName = (p) => (props.game.puzzles.length > 1 ? `${p.level === 'EXPERT' ? 'Expert' : 'Normal'} · ` : '');

function statusText(p) {
  const max = MAX[p.level] || 50;
  if (!p.ready) return `${levelName(p)}en préparation`;
  if (!p.status) return `${levelName(p)}à jouer · jusqu’à ${props.game.x2 ? max * 2 : max}`;
  if (p.status === 'EN_COURS') return `${levelName(p)}en cours`;
  if (p.status === 'GAGNEE') return `✓ ${levelName(p)}${p.score} / ${max}`;
  return `${levelName(p)}${p.status === 'ABANDON' ? 'abandonné' : 'perdu'} · 0`;
}
const statusClass = (p) => ({ 'is-done': isFinished(p.status), 'is-won': p.status === 'GAGNEE', 'is-playing': p.status === 'EN_COURS' });
</script>

<style scoped>
.dg { display: flex; flex-direction: column; gap: 12px; min-height: 250px; }
.dg--x2 { border-color: var(--er-gold); box-shadow: 0 0 0 1px var(--er-gold), 0 0 28px color-mix(in srgb, var(--er-gold) 22%, transparent); }
.dg--soon { opacity: .78; }
.dg-x2 { position: absolute; top: -13px; right: 14px; }
.dg-head { display: flex; align-items: center; gap: 14px; }
.dg-art {
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  flex: none;
  overflow: hidden;
  border-radius: 50%;
  background: radial-gradient(circle at 40% 35%, var(--er-panel-2), var(--er-bg));
  border: 1px solid var(--er-line);
}
.dg-art img { width: 52px; height: 52px; object-fit: contain; }
.dg-titles { display: flex; flex-direction: column; min-width: 0; }
.dg-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; line-height: 1.15; color: var(--er-gold-pale); }
.dg-link { color: inherit; text-decoration: none; }
.dg-link::after { content: ''; position: absolute; inset: 0; z-index: 1; }
.dg-link:focus-visible { outline: none; }
.dg:focus-within { outline: 2px solid var(--ring); outline-offset: 2px; }
.dg-sub { font-size: 14px; color: var(--er-muted); }
.dg-chevron { display: none; margin-left: auto; font-size: 22px; color: var(--er-gold-light); }
.dg-blurb { flex: 1; margin: 0; font-size: 15px; line-height: 1.5; color: var(--er-text-soft); }
.dg-foot { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 8px; }
.dg-statuses { display: flex; flex-wrap: wrap; gap: 6px; margin: 0; padding: 0; list-style: none; }
.dg-status {
  display: inline-flex;
  align-items: center;
  min-height: 28px;
  padding: 0 8px;
  font-size: 13px;
  color: var(--er-text);
  border: 1px solid var(--er-line);
}
.dg-status.is-won { border-color: var(--er-guess-good); background: color-mix(in srgb, var(--er-guess-good) 25%, transparent); }
.dg-status.is-playing { border-color: var(--er-gold); color: var(--er-gold-pale); }
.dg-status--soon { color: var(--er-muted); }
/* Le lien du mode libre passe au-dessus du lien de la carte */
.dg-free { position: relative; z-index: 2; }

/* Téléphone (maquette N9) : une ligne par jeu, sans le texte */
@media (max-width: 640px) {
  .dg { min-height: 0; gap: 8px; padding: 14px 16px; }
  .dg-blurb { display: none; }
  .dg-art { width: 48px; height: 48px; }
  .dg-art img { width: 40px; height: 40px; }
  .dg-title { font-size: 18px; }
  .dg-chevron { display: block; }
  .dg-x2 { top: -11px; }
}
</style>
