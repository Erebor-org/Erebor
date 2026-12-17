<template>
  <FramePanel as="article" variant="pierre" flush still class="neh" aria-labelledby="neh-title">
    <EventIllustration class="neh-img" :illustration="event.illustration" :type="event.type" full eager :icon-size="72">
      <div class="neh-pill"><MomentPill :event="event" /></div>
    </EventIllustration>
    <div class="neh-body">
      <Kicker size="sm">Le prochain événement</Kicker>
      <h2 id="neh-title" class="neh-title">{{ event.title }}</h2>
      <div class="neh-chips"><TypeChip :type="event.type" /><TeamChip :event="event" /></div>
      <dl class="neh-facts">
        <div><dt>Quand</dt><dd>{{ when }}</dd></div>
        <div>
          <dt>Cagnotte</dt>
          <dd>
            <template v-if="event.pot.kamas"><span class="neh-pot"><KamasIcon :size="15" />{{ kamas(event.pot.kamas) }} kamas</span></template>
            <template v-else>À venir</template>
            <span v-if="items" class="neh-items"> + {{ items }} objet{{ items > 1 ? 's' : '' }}</span>
          </dd>
        </div>
        <div v-if="event.moment !== 'POLL'"><dt>{{ event.type === 'SKIN' ? 'Skins' : 'Inscrits' }}</dt><dd>{{ registered }}</dd></div>
      </dl>
      <EventCountdown v-if="deadline" :until="deadline.at" :now="now" :label="deadline.label" />
      <div v-if="people.length" class="neh-people">
        <AvatarStack :people="people" :max="6" :total="event.registered" />
      </div>
      <div class="neh-cta">
        <ButtonRoyal :to="`/evenements/${event.slug}`">{{ cta }}</ButtonRoyal>
      </div>
    </div>
  </FramePanel>
</template>

<script setup>
// Le prochain événement en grand (spec 12, § 9.1 ; maquette Q1) : illustration, pastille, type,
// quand, cagnotte, inscrits, compte à rebours de la clôture, avatars, « Voir et s'inscrire ».
import { computed } from 'vue';
import AvatarStack from '@/components/royaume/AvatarStack.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import EventCountdown from './EventCountdown.vue';
import EventIllustration from './EventIllustration.vue';
import KamasIcon from './KamasIcon.vue';
import MomentPill from './MomentPill.vue';
import TypeChip from './TypeChip.vue';
import TeamChip from './equipes/TeamChip.vue';
import { breedId } from '@/utils/classes';
import { classHead } from '@/utils/dofusAssets';
import { kamas, potItemsTotal, registeredText, whenText } from '@/utils/events';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});

const when = computed(() => whenText(props.event.startsAt, props.now));
const items = computed(() => potItemsTotal(props.event.pot));
const registered = computed(() => registeredText(props.event.registered, props.event.capacity));
const people = computed(() => props.event.registeredPreview.map((p) => ({
  id: p.userId, name: p.pseudo, image: classHead(breedId(p.class), p.sex ?? 0, 'small'),
})));

/** L'échéance qui compte : la fin du sondage, la clôture, ou le début. */
const deadline = computed(() => {
  const e = props.event;
  if (e.moment === 'POLL' && e.pollClosesAt) return { at: e.pollClosesAt, label: 'Le sondage se termine dans' };
  if (e.moment === 'OPEN' && e.registrationClosesAt) return { at: e.registrationClosesAt, label: e.type === 'SKIN' ? 'Le dépôt se termine dans' : 'Les inscriptions ferment dans' };
  if (e.moment === 'REGISTRATION_CLOSED' && e.startsAt) return { at: e.type === 'SKIN' ? e.skinVoteStartsAt : e.startsAt, label: e.type === 'SKIN' ? 'Le vote ouvre dans' : 'L’événement commence dans' };
  if (e.moment === 'LIVE' && e.type === 'SKIN' && e.skinVoteEndsAt) return { at: e.skinVoteEndsAt, label: 'Le vote se termine dans' };
  return null;
});

const cta = computed(() => {
  const e = props.event;
  if (e.moment === 'POLL') return 'Donner mes disponibilités';
  if (e.moment === 'OPEN' && !e.myRegistration) return e.type === 'SKIN' ? 'Voir et déposer mon skin' : 'Voir et s’inscrire';
  if (e.type === 'SKIN' && e.moment === 'LIVE') return 'Voir et voter';
  return 'Voir l’événement';
});
</script>

<style scoped>
.neh { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr); }
/* L'image suit la hauteur du texte (jamais l'inverse) : une illustration en hauteur ne gonfle plus le bloc. */
.neh-img { min-height: 240px; aspect-ratio: auto; }
.neh-img :deep(img) { position: absolute; inset: 0; }
.neh-pill { position: absolute; top: 12px; left: 12px; z-index: 1; }
.neh-body { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; padding: 22px 24px; }
.neh-chips { display: flex; flex-wrap: wrap; gap: 8px; }
.neh-title { margin: 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 700; line-height: 1.12; color: var(--er-gold-pale); }
.neh-facts { display: grid; gap: 6px; margin: 2px 0 0; }
.neh-facts div { display: grid; grid-template-columns: 88px 1fr; gap: 12px; align-items: baseline; }
.neh-facts dt { font-size: 12px; letter-spacing: .1em; text-transform: uppercase; color: var(--er-muted); }
.neh-facts dd { margin: 0; color: var(--er-text); }
.neh-pot { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; color: var(--er-gold-pale); }
.neh-items { font-size: 13px; color: var(--er-text-soft); }
.neh-cta { margin-top: 2px; }
@media (max-width: 900px) {
  .neh { grid-template-columns: 1fr; }
  .neh-img { min-height: 0; aspect-ratio: 21 / 9; }
  .neh-body { padding: 20px 18px; }
  .neh-title { font-size: 24px; }
}
</style>
