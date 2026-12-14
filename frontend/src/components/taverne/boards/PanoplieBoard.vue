<template>
  <FramePanel variant="gradient" class="pv-board">
    <div class="pv-set">
      <h2 class="pv-set-name">{{ view.boardData.set }}</h2>
      <span class="tv-tag">{{ view.boardData.found }} / {{ view.boardData.total }} pièces</span>
    </div>
    <div class="pv-bar" role="img" :aria-label="`${view.boardData.found} pièces trouvées sur ${view.boardData.total}`">
      <span v-for="n in view.boardData.total" :key="n" :class="{ on: n <= view.boardData.found }" />
    </div>
    <ol class="pv-slots">
      <li
        v-for="(slot, i) in view.boardData.slots"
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
          <span class="pv-empty" aria-hidden="true">{{ letterOf(view, i) || '?' }}</span>
          <span class="pv-type">{{ typeOf(view, i) || `Pièce ${i + 1}` }}</span>
          <span class="sr-only">à trouver<template v-if="letterOf(view, i)"> : commence par {{ letterOf(view, i) }}</template></span>
        </template>
      </li>
    </ol>
  </FramePanel>
</template>

<script setup>
// Le plateau de Panoplie (partie du jour et mode libre) : le nom de la panoplie, la barre des
// pièces et les emplacements ; les indices 2 et 3 (types, premières lettres) s'inscrivent dans
// les emplacements vides. Tout vient du serveur (boardData, hints).
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { serverImg } from '@/utils/taverne';

defineProps({ view: { type: Object, required: true } });

const hintOf = (v, kind) => (v?.hints || []).find((h) => h.kind === kind);
const typeOf = (v, i) => hintOf(v, 'slots')?.slots?.[i] || '';
const letterOf = (v, i) => hintOf(v, 'letters')?.letters?.[i] || '';
</script>

<style scoped>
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
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
</style>
