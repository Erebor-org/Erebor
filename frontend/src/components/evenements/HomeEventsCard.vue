<template>
  <FramePanel as="article" variant="pierre" still class="hec" aria-labelledby="hec-title">
    <div class="hec-head">
      <h3 id="hec-title" class="hec-title">Événements</h3>
      <RouterLink to="/evenements" class="tv-link hec-all">Tous →</RouterLink>
    </div>

    <p v-if="failed" class="tv-note">Les événements n’ont pas pu être lus.</p>
    <p v-else-if="!data" class="tv-note">…</p>
    <template v-else>
      <RouterLink v-if="data.event" :to="`/evenements/${data.event.slug}`" class="hec-event">
        <EventIllustration class="hec-img" :illustration="data.event.illustration" :type="data.event.type" :icon-size="36">
          <div class="hec-badges"><MomentPill :event="data.event" /><TeamChip :event="data.event" short /></div>
        </EventIllustration>
        <div class="hec-body">
          <h4 class="hec-name">{{ data.event.title }}</h4>
          <p class="hec-date">{{ cardDateLine(data.event, now) }}</p>
          <p class="hec-foot">
            <span v-if="data.event.pot.kamas" class="hec-pot"><KamasIcon :size="15" />{{ kamas(data.event.pot.kamas) }}<span class="tv-sr-only"> kamas</span></span>
            <span v-else class="hec-pot hec-pot--none">Sans cagnotte</span>
            <span class="hec-when">{{ homeCountdown(data.event, now) }}</span>
          </p>
        </div>
      </RouterLink>
      <p v-else class="hec-empty">Aucun événement prévu pour l’instant. Vote pour le prochain type ou propose une idée sur la page des événements.</p>

      <ul v-if="actions.length" class="hec-actions" aria-label="Ce qui t’attend">
        <li v-for="(a, i) in actions" :key="`${a.kind}-${a.slug}`" class="hec-action" :class="{ 'is-first': i === 0 }">
          <EventTypeIcon :type="a.type" :size="22" class="hec-action-icon" />
          <span class="hec-action-text">
            <b>{{ a.title }}</b>
            <span>{{ a.line.text }}</span>
          </span>
          <ButtonRoyal :to="`/evenements/${a.slug}`" :variant="i === 0 ? 'primary' : 'secondary'" size="sm">{{ a.line.cta }}</ButtonRoyal>
        </li>
      </ul>
    </template>
  </FramePanel>
</template>

<script setup>
// La carte « Événements » de l'accueil (spec 12, § 9.6, maquette Q6), à la place de « Bientôt » :
// le prochain événement, puis au plus deux lignes d'action (voter, répondre au sondage,
// s'inscrire avant la clôture). Le serveur choisit et ordonne les actions.
import { computed, onMounted, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import EventIllustration from './EventIllustration.vue';
import EventTypeIcon from './EventTypeIcon.vue';
import KamasIcon from './KamasIcon.vue';
import MomentPill from './MomentPill.vue';
import TeamChip from './equipes/TeamChip.vue';
import { useNow } from '@/composables/useNow';
import { events } from '@/services/eventsApi';
import { actionLine, cardDateLine, homeCountdown, kamas } from '@/utils/events';
import '@/components/taverne/taverne.css';

const props = defineProps({
  /** Pour les tests : remplace l'appel à l'API. */
  fetcher: { type: Function, default: null },
});

const data = ref(null);
const failed = ref(false);
const now = useNow();

const actions = computed(() => (data.value?.actions ?? []).slice(0, 2).map((a) => ({ ...a, line: actionLine(a, now.value) })));

onMounted(async () => {
  try {
    data.value = await (props.fetcher ?? events.next)();
  } catch {
    failed.value = true;
  }
});
</script>

<style scoped>
.hec { display: flex; flex-direction: column; gap: 14px; padding: 22px 24px; }
.hec-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.hec-title { margin: 0; font-family: var(--er-font-display); font-size: 26px; font-weight: 600; color: var(--er-gold-pale); }
.hec-all { font-size: 14px; }
.hec-event { display: flex; flex-direction: column; border: 1px solid var(--er-line); background: var(--er-panel); color: inherit; text-decoration: none; transition: border-color .15s ease; }
.hec-event:hover, .hec-event:focus-visible { border-color: var(--er-gold); }
.hec-event:focus-visible { outline: 2px solid var(--er-gold); outline-offset: 2px; }
.hec-img { aspect-ratio: 16 / 6; }
.hec-img::after { content: ''; position: absolute; inset: auto 0 0; height: 45%; background: linear-gradient(transparent, var(--er-panel)); pointer-events: none; }
.hec-badges { position: absolute; inset: 10px 10px auto; z-index: 1; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px; }
.hec-body { display: flex; flex-direction: column; gap: 6px; padding: 10px 14px 14px; }
.hec-name { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; line-height: 1.2; color: var(--er-gold-pale); }
.hec-date { margin: 0; font-size: 14px; color: var(--er-text-soft); }
.hec-foot { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin: 4px 0 0; }
.hec-pot { display: inline-flex; align-items: center; gap: 6px; font-weight: 700; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.hec-pot--none { font-weight: 400; color: var(--er-faint); }
.hec-when { font-size: 13px; color: var(--er-el-air); }
.hec-empty { margin: 0; padding: 14px 16px; border: 1px dashed var(--er-line); font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.hec-actions { display: flex; flex-direction: column; gap: 8px; margin: 0; padding: 0; list-style: none; }
.hec-action { display: flex; align-items: center; gap: 12px; padding: 10px 12px; border: 1px solid var(--er-line); }
.hec-action.is-first { border-color: color-mix(in srgb, var(--er-gold) 60%, transparent); background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.hec-action-icon { flex: none; }
.hec-action-text { display: flex; flex-direction: column; gap: 2px; flex: 1; min-width: 0; font-size: 13px; color: var(--er-text-soft); }
.hec-action-text b { font-size: 15px; color: var(--er-text); overflow-wrap: anywhere; }
</style>
