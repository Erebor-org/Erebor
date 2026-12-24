<template>
  <div class="cv">
    <div class="cv-top">
      <div class="cv-stage">
        <span class="cv-halo" aria-hidden="true" />
        <img :src="classFigure(character.class) || FALLBACK_FIGURE" alt="" class="cv-fig" :style="{ objectPosition: figurePosition(character) }" />
      </div>
      <div class="cv-id">
        <p class="cv-kicker">{{ status === 'AMI' ? 'Fiche d\'ami' : 'Fiche de voyage' }}</p>
        <p class="cv-pseudo">{{ character.pseudo?.trim() || 'Ton pseudo' }}</p>
        <p class="cv-class">{{ character.class ? classLabel(character.class) : 'Classe à choisir' }}<template v-if="character.level"> · niveau {{ character.level }}</template></p>
        <StatusPlate :status="status" ink />
      </div>
    </div>
    <dl class="cv-facts">
      <div v-if="period"><dt>En guilde</dt><dd>{{ period }}</dd></div>
      <div v-else-if="character.joinedSite"><dt>Sur le site depuis</dt><dd>{{ monthLabel(character.joinedSite) }}</dd></div>
      <div><dt>Serveur</dt><dd>{{ serverLabel(character.server) }}</dd></div>
      <div v-if="!period && character.seeksGuild !== undefined"><dt>Guilde</dt><dd>{{ character.seeksGuild ? 'en cherche une' : 'aucune' }}</dd></div>
      <div v-if="character.mules != null && !Array.isArray(character.mules)"><dt>Mules</dt><dd>{{ character.mules }}</dd></div>
      <slot name="facts" />
    </dl>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import StatusPlate from '@/components/royaume/StatusPlate.vue';
import { classFigure, classLabel, FALLBACK_FIGURE, figurePosition } from '@/utils/classes';
import { monthLabel, serverLabel } from '@/utils/memberStatus';

// La fiche d'un ami ou d'un voyageur, sur parchemin (V1, écran 2) : ni rang, ni date, ni enrôleur.
const props = defineProps({
  character: { type: Object, required: true },
  status: { type: String, default: 'VOYAGEUR' },
});
// Un ancien membre : son passé dans la guilde (`since`/`until` d'une fiche, dates du compte sinon).
const period = computed(() => {
  const since = props.character.since ?? props.character.recruitedAt;
  const until = props.character.until ?? props.character.archivedAt;
  if (!since) return '';
  return until ? `${monthLabel(since)} à ${monthLabel(until)}` : `dès ${monthLabel(since)}`;
});
</script>

<style scoped>
.cv {
  padding: 26px;
  color: var(--er-ink);
  background:
    radial-gradient(ellipse at 18% 12%, var(--er-parchment-light), transparent 55%),
    radial-gradient(ellipse at 85% 90%, var(--er-parchment-stain), transparent 50%),
    var(--er-parchment);
  clip-path: polygon(0 1%, 14% 0, 25% .8%, 52% 0, 66% 1%, 91% .3%, 100% 0, 99.3% 27%, 100% 61%, 99.4% 78%, 100% 100%, 74% 99.2%, 47% 100%, 19% 99.2%, 0 100%, .6% 66%, 0 31%);
}
.cv-top { display: flex; align-items: flex-end; gap: 16px; }
.cv-stage { position: relative; flex: none; display: flex; justify-content: center; width: 118px; height: 250px; }
.cv-halo { position: absolute; inset: 8% -20% 6%; border-radius: 50%; background: radial-gradient(ellipse, color-mix(in srgb, var(--er-ink-gold) 45%, transparent), transparent 70%); }
.cv-fig { position: relative; width: 112px; height: 250px; object-fit: cover; }
.cv-id { display: flex; flex: 1; flex-direction: column; align-items: flex-start; gap: 8px; min-width: 0; padding-bottom: 12px; }
.cv-id p { margin: 0; }
.cv-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .16em; text-transform: uppercase; color: var(--er-ink-soft); }
.cv-pseudo { font-family: var(--er-font-display); font-size: 27px; font-weight: 700; line-height: 1.1; overflow-wrap: anywhere; }
.cv-class { font-size: 17px; }
.cv-facts { margin: 14px 0 0; padding-top: 12px; border-top: 1px solid var(--er-parchment-line); }
.cv-facts :deep(div) { display: flex; justify-content: space-between; gap: 12px; padding: 3px 0; font-size: 16px; }
.cv-facts :deep(dt) { color: var(--er-ink-soft); }
.cv-facts :deep(dd) { margin: 0; }
</style>
