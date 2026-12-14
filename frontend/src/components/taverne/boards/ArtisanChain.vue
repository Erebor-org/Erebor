<template>
  <FramePanel variant="gradient" class="av-board">
    <ol class="av-chain">
      <template v-for="(item, i) in view.boardData.items" :key="item.id">
        <li class="av-item">
          <span class="av-ring">
            <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="48" height="48" class="av-icon" placeholder />
          </span>
          <strong class="av-name">{{ item.name }}</strong>
          <span v-if="jobOf(view, i)" class="av-job">{{ jobOf(view, i) }}</span>
        </li>
        <li v-if="i < view.boardData.links.length" class="av-link" :class="linkClass(view, i)">
          <span class="av-line" aria-hidden="true" />
          <span class="av-res">
            <template v-if="view.boardData.links[i].found">
              <DofusImage v-if="view.boardData.links[i].found.image" :src="serverImg(view.boardData.links[i].found.image)" alt="" width="32" height="32" class="av-res-icon" placeholder />
              <span class="av-res-name">{{ view.boardData.links[i].found.name }}</span>
              <span v-if="others(view.boardData.links[i])" class="av-res-hint">aussi : {{ others(view.boardData.links[i]) }}</span>
              <span class="sr-only">: maillon {{ i + 1 }} fermé</span>
            </template>
            <template v-else-if="view.boardData.links[i].common">
              <span class="av-res-name av-res-missed">{{ view.boardData.links[i].common.map((r) => r.name).join(', ') }}</span>
              <span class="sr-only">: ressources communes du maillon {{ i + 1 }}, non trouvé</span>
            </template>
            <template v-else>
              <span class="av-res-q" aria-hidden="true">{{ letterOf(view, i) || '?' }}</span>
              <span v-if="qtyOf(view, i)" class="av-res-hint">{{ qtyOf(view, i) }}</span>
              <span class="sr-only">maillon {{ i + 1 }} à trouver<template v-if="letterOf(view, i)">, commence par {{ letterOf(view, i) }}</template></span>
            </template>
          </span>
        </li>
      </template>
    </ol>
    <p v-if="currentLine(view)" class="av-current">{{ currentLine(view) }}</p>
  </FramePanel>
</template>

<script setup>
// La chaîne de la Chaîne d'artisan (partie du jour et mode libre) : quatre objets, trois
// maillons. Le serveur dit les maillons fermés et le maillon en cours (boardData) ; les indices
// (métiers, quantités, lettres) s'inscrivent sur la chaîne.
import FramePanel from '@/components/royaume/FramePanel.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { isFinished, serverImg } from '@/utils/taverne';

defineProps({ view: { type: Object, required: true } });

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
</script>

<style scoped>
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
