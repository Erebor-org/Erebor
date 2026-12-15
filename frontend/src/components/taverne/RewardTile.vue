<template>
  <article
    class="rt"
    :class="{ 'is-owned': item.owned, 'is-trying': trying, 'is-equipped': equipped, 'is-secret': item.secret }"
    :aria-labelledby="nameId"
    v-on="locked ? bubbleOn : {}"
  >
    <button
      type="button"
      class="rt-preview"
      :aria-pressed="trying ? 'true' : 'false'"
      :aria-label="previewLabel"
      :aria-disabled="item.secret ? 'true' : undefined"
      :aria-describedby="locked ? tipId : undefined"
      @pointerdown="locked && handlers.onPointerdown($event)"
      @click="!item.secret && $emit('try', item)"
      @dblclick="item.owned && $emit('equip', item)"
    >
      <span v-if="item.owned" class="rt-badge">{{ equipped ? 'Équipé' : 'Obtenu' }}</span>
      <svg v-else class="rt-lock" viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1" fill="none" stroke="currentColor" stroke-width="1.5" /><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
      <span class="rt-art">
        <span v-if="item.secret" class="rt-secret" aria-hidden="true">???</span>
        <DofusOrnament
          v-else-if="kind === 'ornament'"
          :asset-id="item.ornament"
          :pseudo="pseudo"
          :titre="titleText"
          :width="ornamentWidth"
          lazy
        />
        <DofusOrnament v-else :asset-id="null" :pseudo="pseudo" :titre="titleText" :width="ornamentWidth" />
      </span>
    </button>
    <button
      type="button"
      class="rt-star"
      :class="{ 'is-on': favorite }"
      :aria-pressed="favorite ? 'true' : 'false'"
      :aria-label="favorite ? `Retirer ${displayName} des favoris` : `Ajouter ${displayName} aux favoris`"
      @click="$emit('favorite', item)"
    >★</button>

    <h3 :id="nameId" class="rt-name">{{ displayName }}</h3>
    <p class="rt-line">
      <span class="rt-rarity"><span class="rt-dot" :style="{ background: `var(--er-rarity-${item.rarity.toLowerCase()})` }" aria-hidden="true" />{{ item.rarityLabel }}</span>
      <span v-if="item.progress" class="rt-progress-text">{{ fmt(item.progress.value) }} / {{ fmt(item.progress.target) }}</span>
      <span v-else-if="item.owned" class="rt-progress-text">{{ obtained }}</span>
    </p>
    <ProgressBar
      v-if="item.progress || item.owned"
      :value="item.owned ? 100 : (item.progress.value / item.progress.target) * 100"
      :label="`Progression : ${displayName}`"
      :value-text="item.owned ? 'Obtenu' : `${fmt(item.progress.value)} sur ${fmt(item.progress.target)}`"
    />
    <p v-if="!item.owned && item.condition" class="rt-cond">{{ item.condition }}</p>
    <p class="rt-pct">{{ item.pctLabel ? `Obtenu par ${item.pctLabel} de la guilde` : 'Rareté calculée chaque nuit' }}</p>

    <!-- Au survol, au focus et au toucher : comment la débloquer (spec 10.1, § 7). -->
    <div v-if="locked" :id="tipId" role="tooltip" class="rt-tip" :hidden="!open">
      <span class="rt-tip-kicker"><span aria-hidden="true">🔒</span> À débloquer</span>
      <p class="rt-tip-how">{{ item.howTo }}</p>
      <template v-if="item.progress">
        <ProgressBar
          :value="(item.progress.have / item.progress.need) * 100"
          :label="`Progression : ${displayName}`"
          :value-text="`${fmt(item.progress.have)} sur ${fmt(item.progress.need)}`"
        />
      </template>
      <p class="rt-tip-foot">
        <template v-if="item.progress">{{ fmt(item.progress.have) }} / {{ fmt(item.progress.need) }} · </template>{{ item.pctLabel ? `obtenu par ${item.pctLabel} de la guilde` : 'rareté calculée chaque nuit' }}
      </p>
    </div>
  </article>
</template>

<script setup>
// Une récompense de l'Apparence (maquette N7) : l'aperçu avec mon pseudo (ornement ou titre),
// le nom, la rareté réelle, la progression, la condition, l'étoile des favoris. Un clic essaie,
// un double clic équipe (si elle est obtenue). Les hauts faits cachés restent « ??? ».
import { computed, useId } from 'vue';
import { useBubble } from '@/composables/useBubble';
import DofusOrnament from '@/components/dofus/DofusOrnament.vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import { fmt } from '@/utils/taverne';

const props = defineProps({
  item: { type: Object, required: true },
  kind: { type: String, default: 'ornament', validator: (v) => ['ornament', 'title'].includes(v) },
  pseudo: { type: String, default: '' },
  gender: { type: String, default: 'M' },
  trying: { type: Boolean, default: false },
  equipped: { type: Boolean, default: false },
  favorite: { type: Boolean, default: false },
  ornamentWidth: { type: Number, default: 230 },
});
defineEmits(['try', 'equip', 'favorite']);

const nameId = `rt-${useId()}`;
const tipId = `rt-tip-${useId()}`;

// Une récompense pas encore obtenue a sa bulle « À débloquer » ; une cachée aussi (sa condition
// reste secrète : le serveur envoie la phrase du haut fait caché).
const locked = computed(() => !props.item.owned && !!props.item.howTo);
const { open, handlers } = useBubble();
const bubbleOn = {
  pointerenter: handlers.onPointerenter,
  pointerleave: handlers.onPointerleave,
  focusin: handlers.onFocusin,
  focusout: handlers.onFocusout,
  keydown: handlers.onKeydown,
};
const displayName = computed(() => (props.gender === 'F' ? props.item.titleF : props.item.titleM) || props.item.titleM || props.item.titleF || '???');
const titleText = computed(() => (props.item.hasTitle ? displayName.value : ''));
const previewLabel = computed(() => (props.item.secret
  ? 'Récompense cachée'
  : `Essayer ${displayName.value}${props.item.owned ? ' (double clic pour équiper)' : ''}`));
const obtained = computed(() => {
  if (!props.item.obtainedAt) return '';
  const d = new Date(props.item.obtainedAt);
  return d.toLocaleDateString('fr-FR', { month: 'short', year: 'numeric' });
});
</script>

<style scoped>
.rt {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 6px;
  padding: 10px 10px 12px;
  background: linear-gradient(160deg, var(--er-panel-2), var(--er-panel));
  border: 1px solid var(--er-line);
}
.rt.is-trying { border-color: var(--er-gold); box-shadow: 0 0 0 1px var(--er-gold), 0 0 24px color-mix(in srgb, var(--er-gold) 22%, transparent); }
.rt.is-equipped { border-color: var(--er-guess-good); }
.rt-preview {
  position: relative;
  display: grid;
  place-items: center;
  height: 190px;
  padding: 0;
  overflow: hidden;
  background: radial-gradient(ellipse at 50% 60%, color-mix(in srgb, var(--er-red) 30%, var(--er-panel)), var(--er-bg));
  border: 1px solid var(--er-line-soft);
  cursor: pointer;
}
.rt-preview:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.rt.is-secret .rt-preview { cursor: help; }
.rt-tip {
  position: absolute;
  top: 168px;
  left: 18px;
  right: 18px;
  z-index: 20;
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid var(--er-gold);
  background: var(--er-panel);
  box-shadow: 0 10px 30px rgba(0, 0, 0, .6);
}
.rt-tip[hidden] { display: none; }
.rt-tip-kicker { font-family: var(--er-font-display); font-size: 12px; letter-spacing: .2em; text-transform: uppercase; color: var(--er-gold-light); }
.rt-tip-how { margin: 0; font-size: 15px; line-height: 1.45; color: var(--er-text); }
.rt-tip-foot { margin: 0; font-size: 13px; color: var(--er-faint); }
.rt:not(.is-owned) .rt-art { filter: grayscale(.85) brightness(.7); }
.rt-art { display: grid; place-items: center; width: 100%; transform: scale(.92); }
.rt-secret { font-family: var(--er-font-display); font-size: 40px; color: var(--er-faint); }
.rt-badge {
  position: absolute;
  top: 8px;
  left: 8px;
  z-index: 2;
  padding: 2px 8px;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: .16em;
  text-transform: uppercase;
  color: var(--er-text);
  background: var(--er-bg);
  border: 1px solid var(--er-guess-good);
}
.rt-lock { position: absolute; top: 10px; left: 10px; z-index: 2; width: 14px; height: 14px; color: var(--er-faint); }
.rt-star {
  position: absolute;
  top: 12px;
  right: 12px;
  z-index: 3;
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  font-size: 18px;
  color: var(--er-faint);
  background: transparent;
  border: 0;
  cursor: pointer;
}
.rt-star.is-on { color: var(--er-gold-light); }
.rt-star:focus-visible { outline: 2px solid var(--ring); outline-offset: -4px; }
.rt-name { margin: 4px 0 0; font-family: var(--er-font-display); font-size: 17px; font-weight: 600; line-height: 1.2; color: var(--er-gold-pale); }
.rt-line { display: flex; justify-content: space-between; gap: 8px; margin: 0; font-size: 13px; }
.rt-rarity { display: inline-flex; align-items: center; gap: 6px; color: var(--er-text); }
.rt-dot { width: 9px; height: 9px; border-radius: 50%; }
.rt-progress-text { color: var(--er-muted); font-variant-numeric: tabular-nums; }
.rt-cond { margin: 0; font-size: 13px; color: var(--er-text-soft); }
.rt-pct { margin: 0; font-size: 12px; color: var(--er-faint); }
</style>
