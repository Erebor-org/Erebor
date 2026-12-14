<template>
  <figure class="wp" :class="{ 'is-solved': answer }">
    <div class="wp-paper">
      <p class="wp-title">Recherché</p>
      <p class="wp-sub">par la Taverne d’Erebor</p>

      <div class="wp-portrait" aria-hidden="true">
        <img v-if="answer?.image" :src="serverImg(answer.image)" alt="" class="wp-portrait-img" />
        <img v-else-if="silhouette" :src="silhouette" alt="" class="wp-portrait-img" />
        <span v-else class="wp-portrait-q">?</span>
      </div>

      <dl class="wp-facts">
        <div class="wp-fact">
          <dt>Vu dans</dt>
          <dd>
            <template v-if="data?.zones?.length">{{ data.zones.join(', ') }}<template v-if="data.moreZones"> (et {{ data.moreZones }} autre{{ data.moreZones > 1 ? 's' : '' }})</template></template>
            <template v-else>Zone inconnue</template>
          </dd>
        </div>
        <div class="wp-fact">
          <dt>Niveau</dt>
          <dd>{{ data?.level ?? '?' }}</dd>
        </div>
        <div class="wp-fact" :class="{ 'is-hidden': !family }">
          <dt>Famille</dt>
          <dd>{{ family || `après ${unlocks[0] ?? 4} essais ratés` }}</dd>
        </div>
        <div class="wp-fact" :class="{ 'is-hidden': !loot }">
          <dt>Butin</dt>
          <dd class="wp-loot">
            <template v-if="loot">
              <img v-if="loot.image" :src="serverImg(loot.image)" alt="" width="28" height="28" />
              {{ loot.value || loot.empty }}
            </template>
            <template v-else>après {{ unlocks[1] ?? 8 }} essais ratés</template>
          </dd>
        </div>
      </dl>
      <p class="wp-name">{{ answer ? answer.name : '— · —' }}</p>
      <span class="wp-seal" aria-hidden="true">E</span>
    </div>
    <figcaption class="sr-only">
      Avis de recherche : vu dans {{ data?.zones?.join(', ') || 'une zone inconnue' }}, niveau {{ data?.level ?? 'inconnu' }}.
    </figcaption>
  </figure>
</template>

<script setup>
// L'affiche de l'Avis de recherche (maquette N4), sans prime (décision du 14 décembre) : la zone
// et le niveau dès « Jouer », puis la famille et le butin quand leurs indices s'ouvrent ; la
// silhouette vient remplir le portrait. La réponse n'y est écrite qu'à la fin de la partie.
// Fausse 3D : un papier légèrement incliné (redressé si prefers-reduced-motion).
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { hintImage } from '@/services/taverneApi';
import { serverImg } from '@/utils/taverne';

const props = defineProps({
  data: { type: Object, default: null },
  hints: { type: Array, default: () => [] },
  unlocks: { type: Array, default: () => [] },
  answer: { type: Object, default: null },
});

const family = computed(() => props.hints.find((h) => h.kind === 'family')?.value || '');
const loot = computed(() => props.hints.find((h) => h.kind === 'item') || null);

// La silhouette, lue en blob comme dans les indices (la route demande la connexion).
const silhouette = ref(null);
const silhouetteSrc = computed(() => props.hints.find((h) => h.kind === 'silhouette')?.image || null);
watch(silhouetteSrc, async (src) => {
  if (!src || silhouette.value) return;
  try {
    silhouette.value = await hintImage(src);
  } catch {
    silhouette.value = null;
  }
}, { immediate: true });
onBeforeUnmount(() => silhouette.value && URL.revokeObjectURL(silhouette.value));
</script>

<style scoped>
.wp { display: flex; justify-content: center; margin: 0; perspective: 900px; }
.wp-paper {
  position: relative;
  width: min(100%, 380px);
  padding: 26px 26px 30px;
  color: var(--er-ink);
  text-align: center;
  background:
    radial-gradient(ellipse at 20% 15%, var(--er-parchment-light), transparent 55%),
    radial-gradient(circle at 85% 80%, var(--er-parchment-stain), transparent 40%),
    var(--er-parchment);
  box-shadow: 0 18px 30px rgba(0, 0, 0, .45), inset 0 0 0 1px var(--er-parchment-fold);
  transform: rotateX(4deg) rotateZ(-1.2deg);
  clip-path: polygon(0 1%, 6% 0, 14% 1.2%, 30% 0, 52% .8%, 70% 0, 88% 1%, 100% 0, 99.2% 30%, 100% 62%, 99% 100%, 76% 99.2%, 50% 100%, 24% 99%, 0 100%, .8% 64%, 0 33%);
}
.wp-title { margin: 0; font-family: var(--er-font-display); font-size: 40px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: var(--er-ink-red); }
.wp-sub { margin: 0 0 14px; font-size: 13px; font-style: italic; color: var(--er-ink-muted); }
.wp-portrait { display: grid; place-items: center; width: 150px; height: 150px; margin: 0 auto 16px; border: 2px solid var(--er-parchment-line); background: color-mix(in srgb, var(--er-ink) 6%, transparent); }
.wp-portrait-img { max-width: 130px; max-height: 130px; object-fit: contain; }
.wp-portrait-q { font-family: var(--er-font-display); font-size: 64px; color: var(--er-ink-soft); }
.wp-facts { display: flex; flex-direction: column; gap: 8px; margin: 0; text-align: left; }
.wp-fact { display: grid; grid-template-columns: 82px 1fr; gap: 10px; padding-bottom: 6px; border-bottom: 1px dashed var(--er-parchment-line); }
.wp-fact dt { font-size: 12px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: var(--er-ink-muted); }
.wp-fact dd { margin: 0; font-size: 16px; font-weight: 600; }
.wp-fact.is-hidden dd { font-weight: 400; font-style: italic; color: var(--er-ink-muted); }
.wp-loot { display: flex; align-items: center; gap: 8px; }
.wp-name { margin: 16px 0 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 700; letter-spacing: .06em; color: var(--er-ink); }
.wp-seal {
  position: absolute; right: 18px; bottom: 14px; display: grid; place-items: center; width: 44px; height: 44px; border-radius: 50%;
  font-family: var(--er-font-display); font-size: 20px; font-weight: 700; color: var(--er-wax-text); background: var(--er-wax);
  box-shadow: 0 2px 4px rgba(0, 0, 0, .35);
}
.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
@media (prefers-reduced-motion: reduce) {
  .wp-paper { transform: none; }
}
</style>
