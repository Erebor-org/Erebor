<template>
  <div class="st">
    <p v-if="state === 'loading'" class="st-wait" role="status">Lecture de la Taverne…</p>
    <div v-else-if="state === 'error'" class="st-empty" role="alert">
      <p class="st-empty-title">La Taverne de {{ pseudo }} n’a pas pu être lue.</p>
      <button type="button" class="st-btn" @click="$emit('retry')">Réessayer</button>
    </div>
    <div v-else-if="!data?.card" class="st-empty">
      <p class="st-empty-title">{{ pseudo }} n’a pas encore de compte sur le site.</p>
      <p>La Renommée, les titres et les ornements arrivent quand le membre se connecte et joue à la Taverne.</p>
    </div>

    <template v-else>
      <div class="st-top">
        <StandingFigure
          tone="parchment"
          :pseudo="data.card.pseudo"
          :title="data.card.title || ''"
          :ornament="data.card.ornament"
          :skin="data.card.skin"
          :breed-id="data.card.breedId"
          :sex="data.card.sex"
          :width="250"
          :ornament-width="250"
          :figure-height="190"
          compact
        />
        <dl class="st-stats">
          <div>
            <dt>Renommée des jeux</dt>
            <dd>{{ fmt(data.renown.games) }}</dd>
            <p class="st-sub">dont {{ fmt(data.renown.gamesSeason) }} ce mois-ci</p>
          </div>
          <div>
            <dt>Renommée d’entraide</dt>
            <dd>{{ fmt(data.renown.help) }}</dd>
            <p class="st-sub">sorties confirmées</p>
          </div>
          <div>
            <dt>Série en cours</dt>
            <dd>{{ data.streak }} jour{{ data.streak > 1 ? 's' : '' }}</dd>
            <p class="st-sub">{{ data.daysPlayed }} jour{{ data.daysPlayed > 1 ? 's' : '' }} joué{{ data.daysPlayed > 1 ? 's' : '' }} en tout</p>
          </div>
          <div>
            <dt>Duels</dt>
            <dd class="st-soon">Bientôt</dd>
            <p class="st-sub">cote Elo par saison</p>
          </div>
        </dl>
      </div>

      <!-- Le palmarès (spec 10.1, § 11) : une ligne par podium de l'Ascension, pour toujours. -->
      <section v-if="data.palmares?.length" class="st-sec" aria-labelledby="st-palmares">
        <h3 id="st-palmares" class="st-h">Palmarès</h3>
        <ul class="st-palmares">
          <li v-for="p in data.palmares" :key="p.season" class="st-palmares-row">
            <ChampionCrown :rank="p.rank" :season="p.season" :size="22" />
            <span class="st-palmares-label">{{ p.label }}</span>
            <span class="st-sub">{{ fmt(p.renown) }} de Renommée</span>
          </li>
        </ul>
      </section>

      <section class="st-sec" aria-labelledby="st-curve">
        <h3 id="st-curve" class="st-h">Progression</h3>
        <ProgressChart v-if="data.curve.length > 1" :curve="data.curve" />
        <p v-else class="st-wait">La courbe se dessine après quelques jours de jeu.</p>
      </section>

      <section class="st-sec" aria-labelledby="st-rewards">
        <h3 id="st-rewards" class="st-h">Récompenses · {{ data.rewards.length }} sur {{ data.rewardsTotal }}</h3>
        <ul v-if="data.rewards.length" class="st-rewards">
          <li v-for="r in data.rewards" :key="r.code" class="st-reward">
            <span class="st-dot" :style="{ background: `var(--er-rarity-${r.rarity.toLowerCase()})` }" aria-hidden="true" />
            <span class="st-reward-name">{{ r.title || 'Ornement' }}</span>
            <span class="st-reward-meta">{{ r.rarityLabel }}<template v-if="r.pctLabel"> · {{ r.pctLabel }} de la guilde</template><template v-if="r.seasons > 1"> · ×{{ r.seasons }}</template></span>
          </li>
        </ul>
        <p v-else class="st-wait">Aucune récompense pour l’instant.</p>
        <RouterLink v-if="mine" to="/taverne/apparence" class="st-btn st-btn--ink">Changer mon apparence →</RouterLink>
      </section>
    </template>
  </div>
</template>

<script setup>
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
// L'onglet « Taverne » de la fiche (maquette N8) : le membre sur son socle, la plaque et
// l'ornement au-dessus de la tête, ses Renommées (jamais mélangées), sa série, sa courbe et ses
// récompenses avec leur rareté réelle. Aucun ID Discord ici.
import StandingFigure from '@/components/taverne/StandingFigure.vue';
import ProgressChart from '@/components/taverne/ProgressChart.vue';
import { fmt } from '@/utils/taverne';

defineProps({
  data: { type: Object, default: null },
  state: { type: String, default: 'loading' },
  pseudo: { type: String, default: '' },
  mine: { type: Boolean, default: false },
});
defineEmits(['retry']);
</script>

<style scoped>
.st { display: flex; flex-direction: column; gap: 18px; }
.st-wait { margin: 0; font-size: 16px; color: var(--er-ink-muted); }
.st-empty { display: flex; flex-direction: column; gap: 8px; padding: 16px; border: 1px dashed var(--er-parchment-line); color: var(--er-ink-soft); }
.st-empty p { margin: 0; }
.st-empty-title { font-size: 18px; color: var(--er-ink) !important; }
.st-top { display: grid; grid-template-columns: 250px minmax(0, 1fr); gap: 20px; align-items: end; }
.st-stats { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px 18px; margin: 0; }
.st-stats > div { padding-bottom: 10px; border-bottom: 1px solid var(--er-parchment-line); }
.st-stats dt { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }
.st-stats dd { margin: 2px 0 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-ink-red); font-variant-numeric: tabular-nums; }
.st-stats dd.st-soon { font-size: 20px; color: var(--er-ink-muted); }
.st-sub { margin: 0; font-size: 13px; color: var(--er-ink-muted); }
.st-sec { display: flex; flex-direction: column; gap: 8px; }
.st-h { margin: 0; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }
.st-rewards { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.st-reward { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-height: 38px; border-bottom: 1px solid var(--er-parchment-fold); }
.st-dot { width: 10px; height: 10px; border-radius: 50%; box-shadow: 0 0 0 1px var(--er-ink-soft); }
.st-reward-name { font-weight: 700; color: var(--er-ink); }
.st-reward-meta { font-size: 13px; color: var(--er-ink-muted); text-align: right; }
.st-btn {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  margin-top: 6px;
  padding: 0 16px;
  font-family: var(--er-font-display);
  font-size: 14px;
  color: var(--er-ink);
  background: transparent;
  border: 1px solid var(--er-ink-soft);
  text-decoration: none;
  cursor: pointer;
}
.st-btn--ink { color: var(--er-parchment); background: var(--er-ink-red); border-color: var(--er-ink-red); }
.st-btn:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
@media (max-width: 760px) {
  .st-top { grid-template-columns: 1fr; justify-items: center; }
  .st-stats { width: 100%; }
  .st-reward { grid-template-columns: 12px minmax(0, 1fr); }
  .st-reward-meta { grid-column: 2; text-align: left; }
}
.st-palmares { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.st-palmares-row { display: flex; align-items: center; gap: 10px; }
.st-palmares-label { font-weight: 700; color: var(--er-ink); }
</style>
