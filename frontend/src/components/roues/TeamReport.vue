<template>
  <FramePanel as="section" variant="pierre" still class="tr" aria-labelledby="tr-h">
    <header class="tr-head">
      <span class="tr-verdict" :class="`tr-verdict--${report.verdict}`">{{ report.verdictLabel }}</span>
      <h2 id="tr-h" class="tr-title">{{ report.title }}</h2>
      <span class="tr-rerolls">{{ rerolls }} relance{{ rerolls > 1 ? 's' : '' }}</span>
    </header>

    <div class="tr-cols">
      <section class="tr-col" aria-labelledby="tr-miss">
        <h3 id="tr-miss" class="tr-tk">Il manque</h3>
        <ul v-if="report.missing.length" class="tr-ul">
          <li v-for="m in report.missing" :key="m.key">{{ m.text }}</li>
        </ul>
        <p v-else class="tr-p">Rien : tous les rôles essentiels sont tenus.</p>
      </section>

      <section class="tr-col" aria-labelledby="tr-str">
        <h3 id="tr-str" class="tr-tk">Points forts</h3>
        <ul v-if="report.strengths.length" class="tr-ul">
          <li v-for="s in report.strengths" :key="s.role">{{ s.text }}</li>
        </ul>
        <p v-else class="tr-p">Polyvalence : chaque personnage apporte autre chose.</p>
      </section>

      <section class="tr-col" aria-labelledby="tr-you">
        <h3 id="tr-you" class="tr-tk">À toi de jouer</h3>
        <template v-if="report.missing.length">
          <p v-for="f in report.fillers" :key="f.key" class="tr-p">
            <template v-if="f.classes.length">Sur la roue, {{ joinFr(f.classes.map(classLabel)) }} {{ f.classes.length > 1 ? 'apporteraient' : 'apporterait' }} {{ f.label }}.</template>
            <template v-else>Aucune classe sur la roue n’apporte {{ f.label }} : remets-en une à l’étape 3<template v-if="f.suggest.length">, par exemple {{ joinFr(f.suggest.map(classLabel), 'ou') }}</template>.</template>
          </p>
          <ButtonRoyal v-if="report.oriented" size="sm" block :disabled="disabled" @click="$emit('reroll', report.oriented.index, report.oriented.role)">
            Relancer {{ report.oriented.label }} parmi les classes « {{ report.oriented.roleLabel }} »
          </ButtonRoyal>
        </template>
        <p v-else class="tr-p">Ton équipe est prête. Tu peux quand même relancer un personnage pour le plaisir.</p>
        <div v-if="report.rerollable.length" class="tr-again">
          <ButtonRoyal v-for="r in report.rerollable" :key="r.index" variant="secondary" size="sm" :disabled="disabled || !canReroll(r.index)" @click="$emit('reroll', r.index, null)">
            Relancer {{ r.label }}
          </ButtonRoyal>
        </div>
      </section>
    </div>

    <div class="tr-diff">
      <span class="tr-stars" role="img" :aria-label="`Difficulté moyenne : ${report.difficulty.avgText} sur 5`">
        <span v-for="i in 5" :key="i" aria-hidden="true" :class="{ 'is-on': i <= Math.round(report.difficulty.avg) }">★</span>
      </span>
      <strong>{{ report.difficulty.avgText }} / 5</strong>
      <span class="tr-word">Équipe {{ report.difficulty.word }}</span>
      <ul v-if="report.difficulty.alerts.length" class="tr-alerts">
        <li v-for="(a, i) in report.difficulty.alerts" :key="i">{{ a }}</li>
      </ul>
    </div>

    <div class="tr-more">
      <TeamAdvice :advice="advice" class="tr-advice" />
      <div class="tr-side">
        <TeamProfileMap :profile="profile" />
        <p v-if="report.elements.length" class="tr-els">
          <span class="tr-tk">Éléments</span>
          {{ report.elements.map((e) => `${e.label} ×${e.n}`).join(', ') }}
        </p>
      </div>
    </div>
  </FramePanel>
</template>

<script setup>
// Le bilan d'une équipe complète (spec 11, §§ 5.3 et 5.6) : le verdict et ce qui manque, les
// points forts, « À toi de jouer » (relance orientée vers le rôle manquant, relance des
// doublons tirés), la difficulté, les conseils sourcés, le profil et les éléments.
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import TeamAdvice from '@/components/roues/TeamAdvice.vue';
import TeamProfileMap from '@/components/roues/TeamProfileMap.vue';
import { classLabel } from '@/utils/classes';
import { joinFr } from '@/utils/teamReport';

defineProps({
  report: { type: Object, required: true },
  advice: { type: Array, required: true },
  profile: { type: Object, required: true },
  rerolls: { type: Number, default: 0 },
  canReroll: { type: Function, required: true },
  disabled: { type: Boolean, default: false },
});
defineEmits(['reroll']);
</script>

<style scoped>
.tr { display: flex; flex-direction: column; gap: 18px; padding: 22px; }
.tr-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.tr-verdict { padding: 4px 12px; font: 700 14px/1.4 var(--er-font-display); letter-spacing: .04em; color: var(--er-on-gold); }
.tr-verdict--ok { background: var(--er-role-soin); }
.tr-verdict--almost { background: var(--er-gold-light); }
.tr-verdict--bad { background: var(--er-state-cherche); color: var(--er-on-state); }
.tr-title { flex: 1; margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 26px; color: var(--er-gold-pale); }
.tr-rerolls { padding: 2px 10px; font-size: 14px; color: var(--er-text-soft); border: 1px solid var(--er-line); }
.tr-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
.tr-col { display: flex; flex-direction: column; gap: 8px; }
.tr-tk { margin: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.tr-ul { margin: 0; padding-left: 18px; display: flex; flex-direction: column; gap: 6px; font-size: 15px; color: var(--er-text); }
.tr-p { margin: 0; font-size: 15px; color: var(--er-text-soft); }
.tr-again { display: flex; flex-wrap: wrap; gap: 6px; }
.tr-diff {
  display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; padding: 12px 14px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 55%, transparent); font-size: 15px; color: var(--er-text);
}
.tr-stars { font-size: 17px; color: color-mix(in srgb, var(--er-gold) 28%, transparent); }
.tr-stars .is-on { color: var(--er-gold-light); }
.tr-word { color: var(--er-text-soft); }
.tr-alerts { flex-basis: 100%; margin: 0; padding-left: 18px; display: flex; flex-direction: column; gap: 4px; color: var(--er-gold-pale); }
.tr-more { display: grid; grid-template-columns: minmax(0, 1fr) 280px; gap: 22px; align-items: start; }
.tr-side { display: flex; flex-direction: column; gap: 10px; }
.tr-els { display: flex; flex-direction: column; gap: 4px; margin: 0; font-size: 15px; color: var(--er-text); }
@media (max-width: 1023.98px) {
  .tr { padding: 16px; }
  .tr-title { font-size: 21px; }
  .tr-cols, .tr-more { grid-template-columns: 1fr; }
}
</style>
