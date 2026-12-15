<template>
  <div class="ac">
    <!-- La règle en 3 points, repliable (l'état replié est retenu dans le navigateur). -->
    <FramePanel variant="gradient" class="ac-rules">
      <div class="ac-rules-head">
        <h2 class="ac-rules-title">La règle</h2>
        <button type="button" class="ac-rules-toggle" :aria-expanded="rulesOpen ? 'true' : 'false'" :aria-controls="rulesId" @click="toggleRules">
          {{ rulesOpen ? 'Replier' : 'Afficher' }}
        </button>
      </div>
      <ol v-show="rulesOpen" :id="rulesId" class="ac-rules-list">
        <li><span class="ac-rules-n" aria-hidden="true">1</span><span>Quatre objets à fabriquer, à la suite. Entre deux voisins, un <strong>maillon</strong>.</span></li>
        <li><span class="ac-rules-n" aria-hidden="true">2</span><span>Pour chaque maillon, trouve la ressource qui <strong>entre dans les deux recettes</strong> : la case <span class="ac-q-inline">?</span> dorée.</span></li>
        <li><span class="ac-rules-n" aria-hidden="true">3</span><span>Une erreur te dit <strong>dans quelle recette</strong> est la ressource proposée : l’une, l’autre, ou aucune.</span></li>
      </ol>
    </FramePanel>

    <!-- La chaîne : les quatre objets, les maillons fermés, le maillon en cours en or. -->
    <ol class="ac-chain" aria-label="La chaîne">
      <template v-for="(item, i) in board.items" :key="item.id">
        <li class="ac-item">
          <span class="ac-ring">
            <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="48" height="48" class="ac-icon" placeholder />
          </span>
          <strong class="ac-name">{{ item.name }}</strong>
        </li>
        <li v-if="i < board.links.length" class="ac-link" :class="linkClass(i)">
          <span class="ac-line" aria-hidden="true" />
          <span class="ac-link-text">
            <template v-if="board.links[i].found">✓ {{ board.links[i].found.name }}<span class="sr-only"> : maillon {{ i + 1 }} fermé</span></template>
            <template v-else-if="board.links[i].common">{{ board.links[i].common.map((r) => r.name).join(', ') }}<span class="sr-only"> : maillon {{ i + 1 }} non trouvé</span></template>
            <template v-else-if="i === board.current && !finished">maillon en cours</template>
            <template v-else>à venir</template>
          </span>
          <span v-if="board.links[i].found && others(board.links[i])" class="ac-link-more">aussi : {{ others(board.links[i]) }}</span>
        </li>
      </template>
    </ol>

    <!-- Le maillon en cours : la question et les deux recettes côte à côte. -->
    <FramePanel variant="gradient" class="ac-current">
      <div class="ac-current-head">
        <h2 class="tv-h2">{{ finished ? `Le maillon ${board.current + 1}, en entier` : `Maillon ${board.current + 1} sur 3` }}</h2>
        <span v-if="!finished && linkMisses" class="tv-tag">{{ linkMisses }} essai{{ linkMisses > 1 ? 's' : '' }} raté{{ linkMisses > 1 ? 's' : '' }}</span>
      </div>
      <p v-if="!finished" class="ac-question">
        Quelle ressource sert à fabriquer <strong>{{ a.item.name }}</strong> <em>et</em> <strong>{{ b.item.name }}</strong> ?
        <span v-if="board.hard" class="ac-hard">Difficile : toutes les ressources sont cachées.</span>
      </p>
      <div class="ac-recipes">
        <section v-for="(recipe, r) in board.recipes" :key="recipe.item.id" class="ac-recipe" :aria-label="`Recette de ${recipe.item.name}`">
          <header class="ac-recipe-head">
            <DofusImage v-if="recipe.item.image" :src="serverImg(recipe.item.image)" alt="" width="40" height="40" class="ac-recipe-icon" placeholder />
            <span>
              <span class="ac-recipe-kicker">Recette · {{ recipe.item.job }}</span>
              <strong class="ac-recipe-name">{{ recipe.item.name }}</strong>
            </span>
          </header>
          <ul class="ac-ings">
            <li v-for="(ing, k) in recipe.ingredients" :key="k" class="ac-ing" :class="ingClass(ing)">
              <template v-if="ing.hidden">
                <span class="ac-q" aria-hidden="true">?</span>
                <span class="ac-ing-name">{{ HIDDEN_LABELS[ing.kind] }}</span>
              </template>
              <template v-else>
                <DofusImage v-if="ing.image" :src="serverImg(ing.image)" alt="" width="32" height="32" class="ac-ing-icon" placeholder />
                <span class="ac-ing-name">{{ ing.name }}<span v-if="ing.found" class="ac-ing-found"> · trouvée</span></span>
              </template>
              <span class="ac-qty" :aria-label="`quantité ${ing.qty}`">×{{ ing.qty }}</span>
            </li>
          </ul>
          <span v-if="r === 0" class="ac-arrow" aria-hidden="true">⟷</span>
        </section>
      </div>
    </FramePanel>
  </div>
</template>

<script setup>
// La Chaîne d'artisan rendue explicite (spec 10.1, § 5 ; maquette retours-chaine-artisan) : la
// règle en 3 points, la chaîne, et les deux recettes du maillon en cours. Le serveur masque les
// ressources qui ferment un maillon (ni nom, ni icône, ni id : seulement leur quantité et leur
// place) ; en mode libre Difficile, toutes. À la fin, il montre tout.
import { computed, ref, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { isFinished, serverImg } from '@/utils/taverne';

const props = defineProps({ view: { type: Object, required: true } });

const HIDDEN_LABELS = {
  common: 'Ressource commune à trouver',
  later: 'Gardée pour un maillon suivant',
  hidden: 'Ressource cachée',
};

const RULES_KEY = 'taverne.artisan.rules';
const rulesId = useId();
const rulesOpen = ref(readRules());
function readRules() {
  try {
    return localStorage.getItem(RULES_KEY) !== 'closed';
  } catch {
    return true;
  }
}
function toggleRules() {
  rulesOpen.value = !rulesOpen.value;
  try {
    localStorage.setItem(RULES_KEY, rulesOpen.value ? 'open' : 'closed');
  } catch {
    /* sans stockage, la règle reste ouverte à chaque visite */
  }
}

const board = computed(() => props.view.boardData);
const finished = computed(() => isFinished(props.view.status));
const a = computed(() => board.value.recipes[0]);
const b = computed(() => board.value.recipes[1]);
const linkMisses = computed(() => (props.view.guesses || []).filter((g) => g.guess.step === board.value.current && !g.guess.right).length);

// À la fin, un maillon fermé montre aussi les autres ressources communes.
const others = (link) => (link.common || []).filter((r) => r.id !== link.found?.id).map((r) => r.name).join(', ');
function linkClass(i) {
  const link = board.value.links[i];
  if (link.found) return 'is-found';
  if (link.common) return 'is-missed';
  return i === board.value.current && !finished.value ? 'is-current' : '';
}
const ingClass = (ing) => (ing.hidden ? `is-hidden is-${ing.kind}` : ing.found ? 'is-found' : '');
</script>

<style scoped>
.ac { display: flex; flex-direction: column; gap: 16px; }

.ac-rules { padding: 12px 16px; }
.ac-rules-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.ac-rules-title { margin: 0; font-family: var(--er-font-display); font-size: 14px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.ac-rules-toggle { min-height: 40px; padding: 0 12px; border: 1px solid var(--er-line); background: transparent; color: var(--er-text-soft); font-size: 14px; cursor: pointer; }
.ac-rules-toggle:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.ac-rules-list { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; margin: 10px 0 0; padding: 0; list-style: none; }
.ac-rules-list li { display: flex; gap: 10px; font-size: 15px; line-height: 1.45; color: var(--er-text-soft); }
.ac-rules-list strong { color: var(--er-text); }
.ac-rules-n { flex: none; font-family: var(--er-font-display); font-size: 28px; line-height: 1; color: var(--er-gold-light); }
.ac-q-inline { display: inline-grid; place-items: center; width: 20px; height: 20px; border: 1px dashed var(--er-gold); color: var(--er-gold-light); font-weight: 700; }

.ac-chain { display: flex; align-items: flex-start; margin: 0; padding: 0; list-style: none; }
.ac-item { display: flex; flex-direction: column; align-items: center; gap: 6px; flex: 0 0 108px; text-align: center; }
.ac-ring { display: grid; place-items: center; width: 64px; height: 64px; border: 2px solid var(--er-gold); border-radius: 50%; background: var(--er-panel-2); }
.ac-icon { width: 44px; height: 44px; object-fit: contain; }
.ac-name { font-size: 13px; line-height: 1.2; color: var(--er-text); }
.ac-link { display: flex; flex: 1 1 0; flex-direction: column; align-items: center; gap: 4px; min-width: 72px; padding-top: 30px; text-align: center; }
.ac-line { width: 100%; height: 3px; background: var(--er-line-soft); }
.ac-link.is-found .ac-line { background: var(--er-guess-good); }
.ac-link.is-current .ac-line { background: var(--er-gold-light); }
.ac-link.is-missed .ac-line { background: var(--er-guess-bad); }
.ac-link-text { font-size: 13px; color: var(--er-faint); }
.ac-link.is-found .ac-link-text { color: var(--er-text); }
.ac-link.is-current .ac-link-text { color: var(--er-gold-light); }
.ac-link-more { font-size: 12px; color: var(--er-muted); }

.ac-current { display: flex; flex-direction: column; gap: 12px; padding: 18px; }
.ac-current-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.ac-current-head .tv-h2 { margin: 0; }
.ac-question { margin: 0; font-size: 16px; color: var(--er-text-soft); }
.ac-question strong { color: var(--er-text); }
.ac-hard { display: block; margin-top: 4px; font-size: 14px; color: var(--er-gold-pale); }
.ac-recipes { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 48px; }
.ac-recipe { position: relative; display: flex; flex-direction: column; gap: 8px; padding: 12px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); }
.ac-recipe-head { display: flex; align-items: center; gap: 10px; }
.ac-recipe-icon { width: 40px; height: 40px; object-fit: contain; }
.ac-recipe-kicker { display: block; font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.ac-recipe-name { font-size: 16px; color: var(--er-text); }
.ac-arrow { position: absolute; top: 50%; right: -38px; transform: translateY(-50%); font-size: 26px; color: var(--er-gold-light); }
.ac-ings { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.ac-ing { display: grid; grid-template-columns: 32px minmax(0, 1fr) auto; align-items: center; gap: 10px; min-height: 48px; padding: 6px 10px; border: 1px solid var(--er-line-soft); background: var(--er-panel); }
.ac-ing-icon { width: 32px; height: 32px; object-fit: contain; }
.ac-ing-name { font-size: 15px; color: var(--er-text); }
.ac-ing-found { color: var(--er-guess-good); font-size: 13px; }
.ac-qty { font-size: 14px; font-weight: 700; color: var(--er-text-soft); }
.ac-q { display: grid; place-items: center; width: 32px; height: 32px; font-family: var(--er-font-display); font-weight: 700; color: var(--er-gold-light); }
.ac-ing.is-hidden { border-style: dashed; }
.ac-ing.is-common { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 9%, var(--er-panel)); }
.ac-ing.is-hidden .ac-ing-name { color: var(--er-muted); }
.ac-ing.is-common .ac-ing-name { color: var(--er-gold-pale); }
.ac-ing.is-found { border-color: color-mix(in srgb, var(--er-guess-good) 60%, transparent); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 900px) {
  .ac-rules-list { grid-template-columns: 1fr; gap: 8px; }
}
/* Sur téléphone : la chaîne se lit de haut en bas, les recettes l'une sous l'autre. */
@media (max-width: 640px) {
  .ac-chain { flex-direction: column; align-items: stretch; }
  .ac-item { flex-direction: row; flex-basis: auto; gap: 12px; text-align: left; }
  .ac-ring { width: 48px; height: 48px; }
  .ac-icon { width: 34px; height: 34px; }
  .ac-link { flex-direction: row; align-items: center; gap: 12px; min-width: 0; padding: 2px 0 2px 23px; text-align: left; }
  .ac-line { width: 3px; height: auto; align-self: stretch; min-height: 28px; }
  .ac-recipes { grid-template-columns: 1fr; gap: 28px; }
  .ac-arrow { top: auto; right: auto; bottom: -27px; left: 50%; transform: translateX(-50%) rotate(90deg); }
}
</style>
