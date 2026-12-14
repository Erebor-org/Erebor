<template>
  <div class="en-page tv-shell">
    <TaverneGamesNav current="PANOPLIE:NORMAL" />
    <div class="tv-shell-content">
      <header class="pv-head">
        <div class="pv-kicker">
          <Kicker size="lg">Panoplie · énigme du jour</Kicker>
          <span v-if="view?.x2" class="tv-x2">Renommée ×2</span>
        </div>
        <h1 class="tv-h1 er-carved">Retrouve toutes les pièces</h1>
        <p class="tv-intro">Le nom d’une panoplie et ses emplacements vides. Chaque pièce trouvée remplit le sien ; seules les mauvaises pièces comptent.</p>
      </header>

      <DailyPlay
        game="PANOPLIE"
        slug="panoplie"
        kind="items"
        intro-title="Retrouve les pièces de la panoplie du jour"
        placeholder="Une pièce : coiffe, cape, anneau…"
        :swatches="false"
        start-on-play
        @update="onUpdate"
      >
        <template #intro-facts>
          <li>Une <strong>panoplie</strong> du niveau 100 à 200 : son nom et ses emplacements</li>
          <li>Une pièce trouvée <strong>ne compte pas</strong> comme essai raté</li>
        </template>
        <template #start>
          <strong>Quelles sont ses pièces ?</strong> Propose-les une à une. Une pièce juste remplit son emplacement.
        </template>

        <template #board-top="{ view: v }">
          <FramePanel v-if="v.boardData" variant="gradient" class="pv-board">
            <div class="pv-set">
              <h2 class="pv-set-name">{{ v.boardData.set }}</h2>
              <span class="tv-tag">{{ v.boardData.found }} / {{ v.boardData.total }} pièces</span>
            </div>
            <div class="pv-bar" role="img" :aria-label="`${v.boardData.found} pièces trouvées sur ${v.boardData.total}`">
              <span v-for="n in v.boardData.total" :key="n" :class="{ on: n <= v.boardData.found }" />
            </div>
            <ol class="pv-slots">
              <li
                v-for="(slot, i) in v.boardData.slots"
                :key="i"
                class="pv-slot"
                :class="{ 'is-found': slot && !slot.missed, 'is-missed': slot?.missed }"
              >
                <template v-if="slot">
                  <DofusImage v-if="slot.image" :src="serverImg(slot.image)" alt="" width="48" height="48" class="pv-icon" placeholder />
                  <span class="pv-type">{{ slot.type }}</span>
                  <strong class="pv-name">{{ slot.name }}</strong>
                  <span class="pv-mark">
                    <span aria-hidden="true">{{ slot.missed ? '×' : '✓' }}</span>
                    <span class="sr-only">{{ slot.missed ? 'pas trouvée' : 'trouvée' }}</span>
                  </span>
                </template>
                <template v-else>
                  <span class="pv-empty" aria-hidden="true">{{ letterOf(v, i) || '?' }}</span>
                  <span class="pv-type">{{ typeOf(v, i) || `Pièce ${i + 1}` }}</span>
                  <span class="sr-only">à trouver<template v-if="letterOf(v, i)"> : commence par {{ letterOf(v, i) }}</template></span>
                </template>
              </li>
            </ol>
          </FramePanel>
        </template>

        <template #board="{ view: v }">
          <GuessList :guesses="v.guesses" />
        </template>

        <template #answer="{ answer }">
          <DofusImage v-if="answer?.image" :src="serverImg(answer.image)" alt="" width="96" height="96" class="pv-answer-img" />
          <div>
            <Kicker size="sm">{{ endKicker }}</Kicker>
            <p class="pv-answer-name">{{ answer?.name }}</p>
            <p v-if="answer" class="tv-note">Niveau {{ answer.level }} · {{ answer.pieces?.length }} pièces, toutes sur le plateau.</p>
          </div>
        </template>

        <template #side>
          <FramePanel variant="gradient">
            <h2 class="tv-h2">Comment ça marche ?</h2>
            <p class="tv-note pv-text">La saisie propose les pièces de toutes les panoplies, sans celles d’apparat.</p>
            <p class="tv-note pv-text">Une mauvaise pièce est un essai raté. Une bonne remplit son emplacement et ne coûte rien.</p>
            <p class="tv-note">Les indices montrent le niveau des pièces, puis le type de chaque emplacement, puis la première lettre de chaque pièce.</p>
          </FramePanel>
        </template>
      </DailyPlay>
    </div>
  </div>
</template>

<script setup>
// Panoplie (maquette N4) : le nom d'une panoplie et ses emplacements. Le serveur dit quelles
// pièces sont trouvées (boardData) ; les indices 2 et 3 (types, premières lettres) s'inscrivent
// dans les emplacements vides.
import { computed, ref } from 'vue';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import DailyPlay from '@/components/taverne/DailyPlay.vue';
import GuessList from '@/components/taverne/GuessList.vue';
import TaverneGamesNav from '@/components/taverne/TaverneGamesNav.vue';
import { useTaverneToday } from '@/composables/useTaverneToday';
import { serverImg } from '@/utils/taverne';
import '@/components/taverne/taverne.css';

const view = ref(null);
const { patchDaily } = useTaverneToday();
function onUpdate(v) {
  view.value = v;
  if (v) patchDaily('PANOPLIE', v);
}

const hintOf = (v, kind) => (v?.hints || []).find((h) => h.kind === kind);
const typeOf = (v, i) => hintOf(v, 'slots')?.slots?.[i] || '';
const letterOf = (v, i) => hintOf(v, 'letters')?.letters?.[i] || '';
const endKicker = computed(() => ({ GAGNEE: 'Panoplie complète !', PERDUE: 'Perdu : c’était', ABANDON: 'Abandon : c’était' }[view.value?.status] || ''));
</script>

<style scoped>
.pv-head { display: flex; flex-direction: column; gap: 10px; }
.pv-head .tv-intro { margin: 0; }
.pv-kicker { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.pv-board { display: flex; flex-direction: column; gap: 12px; padding: 16px; }
.pv-set { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 8px; }
.pv-set-name { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 700; color: var(--er-gold-pale); }
.pv-bar { display: flex; gap: 4px; }
.pv-bar span { flex: 1; height: 8px; background: color-mix(in srgb, var(--er-gold) 18%, transparent); }
.pv-bar span.on { background: var(--er-gold); }
.pv-slots { display: grid; grid-template-columns: repeat(auto-fill, minmax(118px, 1fr)); gap: 8px; margin: 0; padding: 0; list-style: none; }
.pv-slot {
  position: relative; display: flex; flex-direction: column; align-items: center; gap: 4px; min-height: 112px;
  padding: 10px 6px; border: 1px solid var(--er-line); background: var(--er-panel-2); text-align: center;
}
.pv-slot.is-found { border-color: var(--er-guess-good); background: color-mix(in srgb, var(--er-guess-good) 12%, transparent); }
.pv-slot.is-missed { border-color: var(--er-guess-bad); background: color-mix(in srgb, var(--er-guess-bad) 10%, transparent); }
.pv-slot.is-missed .pv-icon, .pv-slot.is-missed .pv-name { opacity: 0.7; }
.pv-icon { width: 48px; height: 48px; object-fit: contain; }
.pv-empty {
  display: grid; place-items: center; width: 48px; height: 48px; border: 1px dashed var(--er-line);
  font-family: var(--er-font-display); font-size: 22px; color: var(--er-gold-light);
}
.pv-type { font-size: 12px; color: var(--er-muted); }
.pv-name { font-size: 13px; line-height: 1.15; color: var(--er-text); }
.pv-mark { position: absolute; top: 4px; right: 6px; font-size: 15px; font-weight: 700; color: var(--er-gold-pale); }
.pv-text { margin-bottom: 8px; color: var(--er-text-soft); }
.pv-answer-img { width: 96px; height: 96px; object-fit: contain; }
.pv-answer-name { margin: 2px 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; color: var(--er-gold-pale); }
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>
