<template>
  <ol class="st" aria-label="Les étapes du concours">
    <li v-for="s in steps" :key="s.key" class="st-step" :class="{ 'is-now': s.key === current, 'is-done': s.done }" :aria-current="s.key === current ? 'step' : undefined">
      <span class="st-dot" aria-hidden="true">{{ s.done ? '✓' : s.n }}</span>
      <span class="st-text">
        <strong>{{ s.label }}</strong>
        <span>{{ s.when }}</span>
      </span>
    </li>
  </ol>
</template>

<script setup>
// La frise du concours de skin (spec 12, § 9.4) : Dépôt · Vote · Résultats, avec les dates.
import { computed } from 'vue';
import { atText } from '@/utils/events';

const props = defineProps({
  event: { type: Object, required: true },
  now: { type: Date, required: true },
});

const current = computed(() => ({ OPEN: 'deposit', REGISTRATION_CLOSED: 'vote', LIVE: 'vote', RESULTS_PENDING: 'results', DONE: 'results' })[props.event.moment] ?? 'deposit');
const steps = computed(() => {
  const e = props.event;
  const order = ['deposit', 'vote', 'results'];
  const at = order.indexOf(current.value);
  return [
    { key: 'deposit', n: 1, label: 'Dépôt', when: e.registrationClosesAt ? `jusqu’au ${atText(e.registrationClosesAt, props.now)}` : '' },
    { key: 'vote', n: 2, label: 'Vote', when: e.skinVoteStartsAt ? `du ${atText(e.skinVoteStartsAt, props.now)} au ${atText(e.skinVoteEndsAt, props.now)}` : '' },
    { key: 'results', n: 3, label: 'Résultats', when: e.moment === 'DONE' ? 'publiés' : (e.resultsExpectedAt ? `vers le ${atText(e.resultsExpectedAt, props.now)}` : 'après le vote') },
  ].map((s, i) => ({ ...s, done: i < at || (s.key === 'results' && e.moment === 'DONE') }));
});
</script>

<style scoped>
.st { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 0; padding: 0; list-style: none; border: 1px solid var(--er-line); }
.st-step { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-right: 1px solid var(--er-line); color: var(--er-text-soft); }
.st-step:last-child { border-right: 0; }
.st-step.is-now { background: color-mix(in srgb, var(--er-gold) 14%, transparent); color: var(--er-text); }
.st-dot { display: grid; place-items: center; flex: none; width: 28px; height: 28px; border: 1px solid var(--er-gold); border-radius: 50%; font-weight: 700; color: var(--er-gold-pale); }
.st-step.is-now .st-dot, .st-step.is-done .st-dot { background: var(--er-gold); color: var(--er-on-gold); }
.st-text { display: flex; flex-direction: column; gap: 2px; font-size: 13px; }
.st-text strong { font-family: var(--er-font-display); font-size: 16px; color: var(--er-gold-pale); }
@media (max-width: 640px) {
  .st { grid-template-columns: 1fr; }
  .st-step { border-right: 0; border-bottom: 1px solid var(--er-line); }
  .st-step:last-child { border-bottom: 0; }
}
</style>
