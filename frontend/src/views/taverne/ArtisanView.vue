<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav current="ARTISAN:NORMAL" />
    <div class="tv-shell-content">
      <header class="av-head">
        <div class="av-kicker">
          <Kicker size="lg">Chaîne d’artisan · énigme du jour</Kicker>
          <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">Relie les objets par leurs recettes</h1>
        <p class="tv-intro">Quatre objets, trois maillons. Pour chaque maillon, nomme une ressource présente dans les recettes des deux objets voisins.</p>
      </header>

      <DailyPlay
        game="ARTISAN"
        slug="artisan"
        kind="resources"
        intro-title="Relie les quatre objets du jour"
        placeholder="Une ressource : blé, plume de Tofu…"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #intro-facts>
          <li><strong>Quatre objets</strong> jusqu’au niveau 100 : trois maillons à relier, dans l’ordre</li>
          <li>Toute ressource commune aux deux recettes compte ; un maillon fermé <strong>ne compte pas</strong> comme essai raté</li>
        </template>
        <template #start>
          <strong>Quelle ressource relie les deux premiers objets ?</strong> Elle doit entrer dans leurs deux recettes.
        </template>

        <template #board-top="{ view: v }">
          <FramePanel v-if="v.boardData" variant="gradient" class="av-board">
            <ol class="av-chain">
              <template v-for="(item, i) in v.boardData.items" :key="item.id">
                <li class="av-item">
                  <span class="av-ring">
                    <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="48" height="48" class="av-icon" placeholder />
                  </span>
                  <strong class="av-name">{{ item.name }}</strong>
                  <span v-if="jobOf(v, i)" class="av-job">{{ jobOf(v, i) }}</span>
                </li>
                <li v-if="i < v.boardData.links.length" class="av-link" :class="linkClass(v, i)">
                  <span class="av-line" aria-hidden="true" />
                  <span class="av-res">
                    <template v-if="v.boardData.links[i].found">
                      <DofusImage v-if="v.boardData.links[i].found.image" :src="serverImg(v.boardData.links[i].found.image)" alt="" width="32" height="32" class="av-res-icon" placeholder />
                      <span class="av-res-name">{{ v.boardData.links[i].found.name }}</span>
                      <span v-if="others(v.boardData.links[i])" class="av-res-hint">aussi : {{ others(v.boardData.links[i]) }}</span>
                      <span class="sr-only">: maillon {{ i + 1 }} fermé</span>
                    </template>
                    <template v-else-if="v.boardData.links[i].common">
                      <span class="av-res-name av-res-missed">{{ v.boardData.links[i].common.map((r) => r.name).join(', ') }}</span>
                      <span class="sr-only">: ressources communes du maillon {{ i + 1 }}, non trouvé</span>
                    </template>
                    <template v-else>
                      <span class="av-res-q" aria-hidden="true">{{ letterOf(v, i) || '?' }}</span>
                      <span v-if="qtyOf(v, i)" class="av-res-hint">{{ qtyOf(v, i) }}</span>
                      <span class="sr-only">maillon {{ i + 1 }} à trouver<template v-if="letterOf(v, i)">, commence par {{ letterOf(v, i) }}</template></span>
                    </template>
                  </span>
                </li>
              </template>
            </ol>
            <p v-if="currentLine(v)" class="av-current">{{ currentLine(v) }}</p>
          </FramePanel>
        </template>

        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" :step-labels="STEP_LABELS" />
        </template>

        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="av-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="av-answer-name">{{ answer?.name }}</p>
            <p class="tv-note">Toutes les ressources communes sont sur la chaîne.</p>
          </div>
        </template>

        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Comment ça marche ?</h2>
            <p class="tv-note av-text">Les maillons se ferment dans l’ordre, de gauche à droite.</p>
            <p class="tv-note av-text">Une ressource absente de l’une des deux recettes est un essai raté.</p>
            <p class="tv-note">Les indices montrent les métiers des objets, puis les quantités d’une ressource commune dans les deux recettes, puis sa première lettre.</p>
          </FramePanel>
        </template>
      </DailyPlay>
    </div>
  </div>
</template>

<script setup>
// Chaîne d'artisan (maquette N4) : quatre objets reliés par trois maillons. Le serveur dit les
// maillons fermés et le maillon en cours (boardData) ; les indices (métiers, quantités, lettres)
// s'inscrivent sur la chaîne.
import { computed, ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { isFinished, serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const STEP_LABELS = { 0: 'Maillon 1', 1: 'Maillon 2', 2: 'Maillon 3' };

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('ARTISAN', v);
}

// À la fin, un maillon fermé montre aussi les autres ressources communes.
const others = (link) => (link.common || []).filter((r) => r.id !== link.found?.id).map((r) => r.name).join(', ');
const hintOf = (v, kind) => (v?.hints || []).find((h) => h.kind === kind);
const jobOf = (v, i) => hintOf(v, 'jobs')?.jobs?.[i] || '';
const qtyOf = (v, i) => hintOf(v, 'quantities')?.quantities?.[i] || '';
const letterOf = (v, i) => hintOf(v, 'letters')?.letters?.[i] || '';
function linkClass(v, i) {
  const link = v.boardData.links[i];
  if (link.found) return 'is-found';
  if (link.common) return 'is-missed';
  return i === v.boardData.current && !isFinished(v.status) ? 'is-current' : '';
}
function currentLine(v) {
  if (isFinished(v.status)) return '';
  const k = v.boardData.current;
  const items = v.boardData.items;
  return `Maillon ${k + 1} sur 3 : une ressource des recettes de ${items[k].name} et de ${items[k + 1].name}.`;
}
const endKicker = computed(() => ({ GAGNEE: 'Chaîne complète !', PERDUE: 'Perdu : la chaîne', ABANDON: 'Abandon : la chaîne' }[view.value?.status] || ''));
</script>

<style scoped>
.av-head { display: flex; flex-direction: column; gap: 10px; }
.av-head .tv-intro { margin: 0; }
.av-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.av-board { display: flex; flex-direction: column; gap: 12px; padding: 16px; }
.av-chain { display: flex; align-items: flex-start; margin: 0; padding: 0; list-style: none; }
.av-item { display: flex; flex-direction: column; align-items: center; gap: 4px; flex: 0 0 112px; text-align: center; }
.av-ring {
  display: grid; place-items: center; width: 64px; height: 64px; border: 2px solid var(--er-gold);
  border-radius: 50%; background: var(--er-panel-2);
}
.av-icon { width: 44px; height: 44px; object-fit: contain; }
.av-name { font-size: 13px; line-height: 1.15; color: var(--er-text); }
.av-job { font-size: 12px; color: var(--er-muted); }
.av-link { position: relative; display: flex; flex: 1 1 0; flex-direction: column; align-items: center; min-width: 72px; padding-top: 22px; }
.av-line { width: 100%; height: 2px; background: color-mix(in srgb, var(--er-guess-bad) 60%, transparent); }
.av-link.is-found .av-line { background: var(--er-gold); }
.av-link.is-current .av-line { background: var(--er-gold-light); }
.av-res { display: flex; flex-direction: column; align-items: center; gap: 2px; margin-top: 6px; text-align: center; }
.av-res-icon { width: 32px; height: 32px; object-fit: contain; }
.av-res-name { font-size: 12px; font-weight: 600; color: var(--er-gold-pale); }
.av-res-missed { color: var(--er-text-soft); font-weight: 400; }
.av-res-q {
  display: grid; place-items: center; width: 32px; height: 32px; border: 1px dashed var(--er-line);
  font-family: var(--er-font-display); color: var(--er-gold-light);
}
.av-link.is-current .av-res-q { border: 1px solid var(--er-gold); }
.av-res-hint { font-size: 12px; color: var(--er-muted); }
.av-current { margin: 0; font-size: 15px; color: var(--er-text-soft); }
.av-text { margin-bottom: 8px; color: var(--er-text-soft); }
.av-answer-img { width: 96px; height: 96px; object-fit: contain; }
.av-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 700; color: var(--er-gold-pale); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

/* Sur téléphone, la chaîne se lit de haut en bas. */
@media (max-width: 640px) {
  .av-chain { flex-direction: column; align-items: stretch; }
  .av-item { flex-direction: row; flex-basis: auto; gap: 12px; text-align: left; }
  .av-item .av-job { margin-left: auto; }
  .av-link { flex-direction: row; gap: 12px; min-width: 0; padding: 4px 0 4px 31px; }
  .av-line { width: 2px; height: auto; align-self: stretch; min-height: 40px; }
  .av-res { flex-direction: row; gap: 8px; margin-top: 0; text-align: left; }
}
</style>
