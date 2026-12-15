<template>
  <Teleport to="body" :disabled="!modal">
    <div class="ww" :class="{ 'ww--modal': modal }" @keydown="onKey">
      <div
        ref="boxRef"
        class="ww-box"
        role="dialog"
        :aria-modal="modal ? 'true' : 'false'"
        aria-labelledby="ww-name"
        aria-describedby="ww-sub"
      >
        <GoldSparkles :burst="burst" />
        <Kicker size="lg" class="ww-kicker">{{ kind === 'last' ? 'Le dernier debout' : 'Le sort a désigné' }}</Kicker>
        <StandingFigure
          class="ww-figure"
          :pseudo="member.pseudo"
          :title="look.title || ''"
          :ornament="look.ornament"
          :skin="look.skin"
          :breed-id="member.breedId"
          :sex="member.sex"
          :width="modal ? 280 : 300"
          :figure-height="modal ? 190 : 220"
          :ornament-width="modal ? 240 : 260"
          breathe
        />
        <h2 id="ww-name" ref="nameRef" class="ww-name er-carved" tabindex="-1">
          {{ member.pseudo }}
        </h2>
        <ChampionCrown v-if="member.crown" class="ww-crown" :rank="member.crown.rank" :season="member.crown.season" :size="22" />
        <p id="ww-sub" class="ww-sub">{{ sub }}</p>
        <p v-if="look.byDefault" class="ww-default">Aucun titre ni ornement équipé : on montre ceux de son rang.</p>
        <div class="ww-actions">
          <ButtonRoyal variant="secondary" size="sm" @click="$emit('sheet')">Voir sa fiche</ButtonRoyal>
          <ButtonRoyal variant="secondary" size="sm" @click="$emit('close')">Revoir la roue</ButtonRoyal>
          <ButtonRoyal size="sm" @click="$emit('again')">{{ kind === 'last' ? 'Nouveau tirage' : 'Relancer' }}</ButtonRoyal>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
// La révélation du gagnant (spec 11, § 4.5) : sur le bloc de la roue (pas une fenêtre de toute
// la page) ; sur téléphone, en plein écran (modal, téléportée dans <body>, jamais sous un parent
// à backdrop-filter). Le personnage debout sur son socle, la plaque, le titre et l'ornement
// au-dessus de la tête (StandingFigure), des paillettes d'or. Le focus va sur le pseudo ; Échap
// ferme ; la page rend le focus au bouton « Lancer ».
import { computed, nextTick, onMounted, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ChampionCrown from '@/components/royaume/ChampionCrown.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import StandingFigure from '@/components/taverne/StandingFigure.vue';
import GoldSparkles from '@/components/roues/GoldSparkles.vue';
import { memberLook, memberSub } from '@/utils/wheelMembers';

const props = defineProps({
  member: { type: Object, required: true },
  kind: { type: String, default: 'direct', validator: (v) => ['direct', 'last'].includes(v) },
  modal: { type: Boolean, default: false },
  burst: { type: Number, default: 0 },
});
const emit = defineEmits(['close', 'again', 'sheet']);

const look = computed(() => memberLook(props.member));
const sub = computed(() => memberSub(props.member));
const boxRef = ref(null);
const nameRef = ref(null);

onMounted(async () => {
  await nextTick();
  nameRef.value?.focus({ preventScroll: !props.modal });
});

function onKey(event) {
  if (event.key === 'Escape') {
    event.stopPropagation();
    emit('close');
    return;
  }
  // En plein écran (téléphone), Tab reste dans la révélation.
  if (event.key !== 'Tab' || !props.modal) return;
  const items = [...boxRef.value.querySelectorAll('button, a[href], [tabindex="0"]')];
  if (!items.length) return;
  const first = items[0];
  const last = items[items.length - 1];
  if (event.shiftKey && (document.activeElement === first || document.activeElement === nameRef.value)) {
    event.preventDefault();
    last.focus();
  } else if (!event.shiftKey && document.activeElement === last) {
    event.preventDefault();
    first.focus();
  }
}
</script>

<style scoped>
.ww {
  position: absolute; inset: 0; z-index: 5;
  display: flex; align-items: center; justify-content: center; padding: 16px;
  background: color-mix(in srgb, var(--er-bg) 78%, transparent);
  animation: ww-fade .25s ease-out both;
}
.ww--modal { position: fixed; z-index: 60; background: var(--er-overlay); padding: 0; }
.ww-box {
  position: relative; overflow: hidden;
  display: flex; flex-direction: column; align-items: center; gap: 6px;
  width: min(460px, 100%); padding: 22px 20px 20px; text-align: center;
  background: radial-gradient(ellipse 70% 55% at 50% 38%, color-mix(in srgb, var(--er-gold) 16%, transparent), transparent 70%), var(--er-panel);
  border: 1px solid var(--er-line);
  box-shadow: 0 24px 48px rgba(0, 0, 0, .6);
}
.ww--modal .ww-box { width: 100%; height: 100%; justify-content: center; border: 0; overflow-y: auto; }
.ww-kicker { color: var(--er-gold-light); }
.ww-figure { position: relative; z-index: 1; }
.ww-name { max-width: 100%; margin: 6px 0 0; font-family: var(--er-font-display); font-weight: 700; font-size: clamp(24px, 7vw, 34px); line-height: 1.1; overflow-wrap: anywhere; outline: none; }
.ww-name:focus-visible { outline: 2px solid var(--er-gold-pale); outline-offset: 4px; }
.ww-sub { margin: 0; color: var(--er-text-soft); font-size: 16px; }
.ww-default { margin: 2px 0 0; color: var(--er-muted); font-size: 14px; font-style: italic; }
.ww-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 8px; margin-top: 10px; position: relative; z-index: 4; }
@keyframes ww-fade { from { opacity: 0; } to { opacity: 1; } }
@media (prefers-reduced-motion: reduce) {
  .ww { animation: none; }
}
</style>
