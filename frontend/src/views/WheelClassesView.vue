<template>
  <WheelPage
    title="Construis ton équipe"
    intro="Du solo au B8 : garde les classes dont tu es sûr, laisse tes hésitations sur la roue, et elle tire le reste. Le bilan dit ce qui manque à ton équipe."
    :right-title="teamTitle(s.size)"
    layout="team"
    :fold="false"
    center-label="La roue"
  >
    <!-- 1 à 3 : la taille, les options, la composition, puis les étapes 2 et 3 -->
    <template #top>
      <FramePanel as="section" variant="pierre" still class="wt-setup" aria-label="Les réglages de l’équipe">
        <div class="wt-row">
          <div class="wt-field">
            <h2 class="wt-step"><span class="wt-no" aria-hidden="true">1</span> Combien de personnages ?</h2>
            <TeamSizePicker :size="s.size" :min-size="chosen" :disabled="t.spinning.value" @update:size="t.update((x) => resize(x, $event))" />
          </div>
          <div class="wt-opts">
            <label class="wt-check">
              <input type="checkbox" :checked="s.dupes" :disabled="t.spinning.value" @change="t.update((x) => setDupes(x, $event.target.checked))" />
              Une classe peut sortir plusieurs fois
            </label>
            <label class="wt-check">
              <input type="checkbox" :checked="s.drawElement" :disabled="t.spinning.value" @change="t.update((x) => ({ ...x, drawElement: $event.target.checked }))" />
              La roue tire aussi l’élément
            </label>
            <div v-if="s.size >= GOAL_FROM" class="wt-goal">
              <span class="wt-tk">But de l’équipe</span>
              <SegmentedButtons :model-value="s.goal" :options="GOALS" aria-label="But de l’équipe" :disabled="t.spinning.value" @update:model-value="t.update((x) => ({ ...x, goal: $event }))" />
              <span class="wt-help">{{ s.goal === 'farm' ? 'Des classes simples qui frappent fort ; les doublons sont bienvenus.' : 'Succès, donjons, quêtes, et de quoi jouer aussi à moins.' }}</span>
            </div>
          </div>
        </div>
        <TeamCompositionBar :slots="s.slots" :size="s.size" :disabled="t.spinning.value" @remove="t.update((x) => removeAt(x, $event))" />
        <div class="wt-steps">
          <TeamClassPicker ref="pickerRef" :slots="s.slots" :size="s.size" :dupes="s.dupes" :disabled="t.spinning.value" @add="t.choose" @info="openSheet" />
          <TeamWheelPool
            :mode="s.pool.mode"
            :keys="s.pool.keys"
            :slots="s.slots"
            :size="s.size"
            :dupes="s.dupes"
            :pool="t.pool.value"
            :disabled="t.spinning.value"
            @update:mode="t.update((x) => setPoolMode(x, $event))"
            @toggle="t.update((x) => togglePoolKey(x, $event))"
            @add-role="t.update((x) => addRoleToPool(x, $event))"
            @info="openSheet"
          />
        </div>
      </FramePanel>
    </template>

    <!-- 4 : la roue -->
    <h2 class="wt-step wt-step--wheel"><span class="wt-no" aria-hidden="true">4</span> La roue</h2>
    <WheelStage3D
      :segments="t.segments.value"
      :highlight="t.highlight.value"
      :spin-request="t.spinRequest.value"
      :size="480"
      @done="t.onDone"
    />
    <div class="wt-launch">
      <span ref="launchRef" class="wt-launch-btn">
        <ButtonRoyal size="lg" :disabled="!t.canDraw.value" @click="launch">
          {{ launchLabel }} <kbd v-if="!t.full.value" class="wt-kbd">Espace</kbd>
        </ButtonRoyal>
      </span>
      <ButtonRoyal v-if="left >= 2" variant="secondary" size="sm" :disabled="!t.canDraw.value" @click="t.chain">
        Enchaîner les {{ left }} tirages restants
      </ButtonRoyal>
      <p class="wt-status" aria-live="polite">{{ t.status.value }}</p>
    </div>
    <div class="wt-hist">
      <span class="wt-tk">Derniers tirages</span>
      <ol v-if="t.history.value.length" class="wt-chips">
        <li v-for="(h, i) in t.history.value" :key="i" class="wt-chip">
          <img :src="classIcon(h.key)" alt="" width="22" height="22" />{{ h.label }}
        </li>
      </ol>
      <p v-else class="wt-help">Aucun tirage pour l’instant.</p>
    </div>

    <!-- 5 et 6 : ton équipe et ses rôles -->
    <template #right-meta>
      <span class="wt-count">{{ s.slots.length }} / {{ s.size }}</span>
    </template>
    <template #right>
      <div class="wt-tools">
        <TeamLevelPicker :tier="s.tier" @update:tier="t.update((x) => setTier(x, $event))" />
        <div class="wt-tools-btns">
          <ButtonRoyal variant="secondary" size="sm" :disabled="t.spinning.value || !drawnCount" @click="t.update(clearDrawn)">Retirer tout ce qui a été tiré</ButtonRoyal>
          <ButtonRoyal variant="secondary" size="sm" :disabled="t.spinning.value || !s.slots.length" @click="t.update(clearAll)">Tout vider</ButtonRoyal>
        </div>
      </div>
      <p class="wt-help">Clique un élément pour le changer.</p>
      <div ref="cardsRef" class="wt-cards" :class="`wt-cards--${Math.min(s.size, 4)}`">
        <TeamSlotCard
          v-for="i in s.size"
          :key="`${i}-${s.slots[i - 1]?.cls ?? 'vide'}`"
          :seat="s.slots[i - 1] ?? null"
          :index="i - 1"
          :tier="s.tier"
          :drawing="t.drawingIndex.value === i - 1"
          :next="!t.spinning.value && i - 1 === s.slots.length"
          :fresh="t.last.value?.index === i - 1"
          :can-reroll="t.canReroll(i - 1)"
          :disabled="t.spinning.value"
          with-sheet
          @reroll="t.reroll(i - 1)"
          @remove="t.update((x) => removeAt(x, i - 1))"
          @toggle-sex="t.update((x) => toggleSex(x, i - 1))"
          @cycle-element="t.update((x) => cycleElement(x, i - 1))"
          @choose="pickerRef?.show()"
          @sheet="openSheet(s.slots[i - 1].cls)"
        />
      </div>
      <RoleCoverage :slots="s.slots" :size="s.size" :complete="t.full.value" />
    </template>

    <!-- Le bilan, une fois l'équipe complète -->
    <template #bottom>
      <TeamReport
        v-if="t.full.value"
        :report="report"
        :advice="advice"
        :profile="profile"
        :rerolls="s.rerolls"
        :can-reroll="(i) => t.canReroll(i)"
        :disabled="t.spinning.value"
        @reroll="(i, role) => t.reroll(i, role)"
      />
    </template>
  </WheelPage>
  <ClassSheet :class-key="sheetKey" @close="sheetKey = null" />
</template>

<script setup>
// « Construis ton équipe » (spec 11, § 5 ; maquette P2), à la place de la roue des classes, sur
// la même route /roue/classes. Du solo au B8 : la taille, les classes choisies (étape 2), ce que
// la roue tire (étape 3), puis la roue tire chaque place restante. Le hasard reste à la roue :
// useTeamBuilder tire avant l'animation, et aucun personnage n'est choisi dans une liste.
// Pas d'appel au serveur : la page reste ouverte pendant une partie d'Erebordle.
import { computed, defineAsyncComponent, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import SegmentedButtons from '@/components/charts/SegmentedButtons.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ClassSheet from '@/components/roues/ClassSheet.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import RoleCoverage from '@/components/roues/RoleCoverage.vue';
import TeamClassPicker from '@/components/roues/TeamClassPicker.vue';
import TeamCompositionBar from '@/components/roues/TeamCompositionBar.vue';
import TeamLevelPicker from '@/components/roues/TeamLevelPicker.vue';
import TeamReport from '@/components/roues/TeamReport.vue';
import TeamSizePicker from '@/components/roues/TeamSizePicker.vue';
import TeamSlotCard from '@/components/roues/TeamSlotCard.vue';
import TeamWheelPool from '@/components/roues/TeamWheelPool.vue';
import WheelPage from '@/components/roues/WheelPage.vue';
import { useTeamBuilder } from '@/composables/useTeamBuilder';
import { useWheelHotkey } from '@/composables/useWheelHotkey';
import { classIcon } from '@/utils/classes';
import { adviceFor } from '@/utils/teamAdvice';
import { teamProfile } from '@/utils/teamProfile';
import { teamReport } from '@/utils/teamReport';
import {
  GOAL_FROM, addRoleToPool, chosenCount, clearAll, clearDrawn, cycleElement, remaining, removeAt, resize, setDupes,
  setPoolMode, setTier, teamTitle, toggleSex, togglePoolKey,
} from '@/utils/teamState';

// La scène Three.js n'est chargée qu'ici, à la demande.
const WheelStage3D = defineAsyncComponent(() => import('@/components/roues/WheelStage3D.vue'));

const GOALS = [
  { value: 'poly', label: 'Polyvalente' },
  { value: 'farm', label: 'Farm' },
];

const t = useTeamBuilder();
const s = computed(() => t.state.value);
const chosen = computed(() => chosenCount(s.value));
const drawnCount = computed(() => s.value.slots.length - chosen.value);
const left = computed(() => remaining(s.value));
const pickerRef = ref(null);
const launchRef = ref(null);
const cardsRef = ref(null);
/** La classe dont la fiche est ouverte (spec 11, § 5.8). */
const sheetKey = ref(null);
const openSheet = (key) => { sheetKey.value = key; };

const launchLabel = computed(() => {
  if (t.full.value) return 'L’équipe est complète';
  if (s.value.size === 1) return 'Tirer ton personnage';
  return `Tirer le personnage ${s.value.slots.length + 1} / ${s.value.size}`;
});

const report = computed(() => teamReport(s.value));
const advice = computed(() => (t.full.value ? adviceFor(s.value) : []));
const profile = computed(() => teamProfile(s.value.slots));

function launch() {
  t.draw();
}

// Le personnage arrivé est montré (sur téléphone, les cartes sont sous la roue).
watch(() => t.last.value, async (last) => {
  if (!last) return;
  await nextTick();
  cardsRef.value?.children?.[last.index]?.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' });
});

useWheelHotkey(launch, computed(() => t.canDraw.value && !pickerRef.value?.open && !sheetKey.value));
onBeforeUnmount(() => t.dispose());
</script>

<style scoped>
.wt-setup { display: flex; flex-direction: column; gap: 16px; padding: 20px; }
.wt-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 16px 28px; }
.wt-field { display: flex; flex-direction: column; gap: 8px; }
.wt-step { display: flex; align-items: center; gap: 10px; margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 18px; color: var(--er-gold-light); }
.wt-step--wheel { align-self: flex-start; }
.wt-no {
  display: grid; place-items: center; width: 28px; height: 28px; flex: none; font-size: 15px;
  color: var(--er-on-gold); background: var(--er-gold);
}
.wt-opts { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 22px; }
.wt-check { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; font-size: 15px; color: var(--er-text); cursor: pointer; }
.wt-check input { width: 18px; height: 18px; accent-color: var(--er-gold); }
.wt-goal { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; }
.wt-tk { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-gold-light); }
.wt-help { margin: 0; font-size: 14px; color: var(--er-muted); }
.wt-steps { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 22px; align-items: start; }

.wt-launch { display: flex; flex-direction: column; align-items: center; gap: 8px; max-width: 100%; }
.wt-launch-btn { max-width: 100%; }
.wt-launch-btn :deep(button) { max-width: 100%; white-space: normal; }
.wt-kbd {
  margin-left: 10px; padding: 1px 6px; font: 600 11px/1.6 var(--er-font-display); letter-spacing: .08em;
  border: 1px solid color-mix(in srgb, var(--er-on-gold) 45%, transparent); color: inherit; background: transparent;
}
.wt-status { margin: 0; min-height: 1.5em; font-size: 16px; color: var(--er-text-soft); text-align: center; }
.wt-hist { align-self: stretch; display: flex; flex-direction: column; gap: 6px; }
.wt-chips { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.wt-chip {
  display: inline-flex; align-items: center; gap: 6px; min-height: 32px; padding: 0 10px; font-size: 14px; color: var(--er-text);
  background: color-mix(in srgb, var(--er-bg) 60%, transparent); border: 1px solid var(--er-line);
}
.wt-chip img { width: 22px; height: 22px; border-radius: 50%; }
.wt-count {
  padding: 1px 8px; font-size: 13px; white-space: nowrap; color: var(--er-gold-pale);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent); border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
}
.wt-tools { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.wt-tools-btns { display: flex; flex-wrap: wrap; gap: 8px; }
.wt-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
.wt-cards--1 { grid-template-columns: minmax(0, 260px); }
.wt-cards--2 { grid-template-columns: repeat(2, minmax(0, 240px)); }
.wt-cards--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }

@media (max-width: 1279.98px) {
  .wt-cards, .wt-cards--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
}
@media (max-width: 1023.98px) {
  .wt-setup { padding: 14px; gap: 12px; }
  .wt-kbd { display: none; }
  .wt-steps { grid-template-columns: minmax(0, 1fr); }
  .wt-cards, .wt-cards--3, .wt-cards--2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
