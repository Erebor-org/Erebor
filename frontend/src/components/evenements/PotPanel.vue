<template>
  <EventPanel :id="`pot-${event.id}`" title="La cagnotte">
    <div class="pt-total">
      <KamasIcon :size="34" />
      <div>
        <p class="pt-amount">{{ event.pot.kamas ? kamas(event.pot.kamas) : '—' }}</p>
        <p class="pt-sub">kamas<template v-if="itemsCount">, plus {{ itemsCount }} objet{{ itemsCount > 1 ? 's' : '' }}</template></p>
      </div>
    </div>
    <ProgressBar v-if="progress !== null" :value="progress" label="Objectif de la cagnotte" :value-text="`${progress} % de ${kamas(event.pot.goal)} kamas`" />
    <p v-if="event.pot.goal" class="pt-note">Objectif : {{ kamas(event.pot.goal) }} kamas<template v-if="event.host"> · fixé par {{ event.host.pseudo }}</template></p>
    <p v-if="!event.pot.kamas && !itemsCount" class="pt-note">L’animateur annonce la cagnotte ici et sur #évènements dès qu’elle se remplit.</p>

    <div v-if="items.length" class="pt-block">
      <h3 class="pt-h3">Les objets</h3>
      <ul class="pt-items">
        <li v-for="(item, i) in items" :key="i" class="pt-item">
          <span class="pt-frame" aria-hidden="true">
            <DofusImage v-if="item.image" :src="serverImg(item.image)" alt="" width="40" height="40" placeholder />
            <span v-else class="pt-free">★</span>
          </span>
          <span class="pt-item-name">
            <strong>{{ item.name }}</strong>
            <small v-if="item.type">{{ item.type }}</small>
          </span>
          <span v-if="item.quantity > 1" class="pt-qty"><span class="tv-sr-only">quantité :</span> ×{{ item.quantity }}</span>
        </li>
      </ul>
    </div>

    <div v-if="event.pot.prizes?.length" class="pt-block">
      <h3 class="pt-h3">Répartition</h3>
      <ol class="pt-prizes">
        <li v-for="p in event.pot.prizes" :key="p.place" class="pt-prize">
          <span class="pt-place" :class="`pt-place--${p.place}`">{{ p.place }}</span>
          <span class="pt-prize-text">{{ prizeText(p) }}</span>
          <span class="pt-prize-kamas">{{ kamas(p.kamas) }}</span>
        </li>
      </ol>
    </div>
    <p v-if="event.pot.updatedAt" class="pt-note">Mise à jour {{ atText(event.pot.updatedAt, now) }}</p>
  </EventPanel>
</template>

<script setup>
// La cagnotte (spec 12, § 9.2) : le total saisi par l'animateur (décision du 16 décembre 2026 :
// pas de dons détaillés), les objets, l'objectif et la répartition par place.
import { computed } from 'vue';
import ProgressBar from '@/components/royaume/ProgressBar.vue';
import EventPanel from './EventPanel.vue';
import KamasIcon from './KamasIcon.vue';
import DofusImage from '@/components/dofus/DofusImage.vue';
import { atText, kamas, placeText, potItemsTotal, potProgress } from '@/utils/events';
import { serverImg } from '@/utils/taverne';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});
// Les objets du sélecteur (icône, type, quantité) ; une cagnotte saisie en texte libre arrive en lots libres.
const items = computed(() => props.event.pot.itemList
  ?? String(props.event.pot.items ?? '').split(/\n|,/).map((s) => s.trim()).filter(Boolean).map((name) => ({ name, quantity: 1 })));
const itemsCount = computed(() => potItemsTotal(props.event.pot));
const progress = computed(() => potProgress(props.event.pot));
const prizeText = (p) => {
  if (p.percent === 100 && props.event.pot.prizes.length === 1) return props.event.type === 'LOTO' ? 'Le gagnant remporte tout' : 'Le 1ᵉʳ remporte tout';
  return `${placeText(p.place)} : ${p.percent} %`;
};
</script>

<style scoped>
.pt-total { display: flex; align-items: center; gap: 14px; }
.pt-amount { margin: 0; font-family: var(--er-font-display); font-size: 34px; font-weight: 700; line-height: 1; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.pt-sub { margin: 4px 0 0; font-size: 13px; color: var(--er-text-soft); }
.pt-note { margin: 0; font-size: 13px; color: var(--er-muted); }
.pt-block { display: flex; flex-direction: column; gap: 6px; }
.pt-h3 { margin: 0; padding-bottom: 6px; border-bottom: 1px solid var(--er-line-soft); font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; color: var(--er-gold); }
.pt-items { display: flex; flex-direction: column; gap: 6px; margin: 0; padding: 0; list-style: none; }
.pt-item { display: grid; grid-template-columns: 48px minmax(0, 1fr) auto; align-items: center; gap: 10px; }
.pt-frame {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 48px;
  height: 48px;
  background: radial-gradient(circle at 50% 40%, color-mix(in srgb, var(--er-gold) 22%, transparent), transparent 70%), var(--er-panel-2);
  border: 1px solid color-mix(in srgb, var(--er-gold) 55%, transparent);
}
.pt-frame :deep(img) { width: 40px; height: 40px; object-fit: contain; }
.pt-free { font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold); }
.pt-item-name { display: flex; flex-direction: column; min-width: 0; }
.pt-item-name strong { font-size: 14px; font-weight: 600; color: var(--er-text); overflow-wrap: anywhere; }
.pt-item-name small { font-size: 12px; color: var(--er-muted); }
.pt-qty { font-family: var(--er-font-display); font-size: 16px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.pt-prizes { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
.pt-prize { display: grid; grid-template-columns: 24px 1fr auto; align-items: center; gap: 10px; font-size: 14px; }
.pt-place { display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; font-size: 12px; font-weight: 700; background: var(--er-panel-2); color: var(--er-text-soft); }
.pt-place--1 { background: var(--er-medal-gold); color: var(--er-on-gold); }
.pt-place--2 { background: var(--er-medal-silver); color: var(--er-on-gold); }
.pt-place--3 { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.pt-prize-kamas { font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
</style>
