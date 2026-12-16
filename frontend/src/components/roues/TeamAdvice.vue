<template>
  <section class="ta" aria-labelledby="ta-h">
    <h3 id="ta-h" class="ta-h">Conseils pour ton équipe</h3>
    <ul v-if="advice.length" class="ta-list">
      <li v-for="a in advice" :key="a.id" class="ta-item" :class="`ta-item--${a.type}`">
        <span class="ta-ico" aria-hidden="true">{{ ADVICE_TYPES[a.type].icon }}</span>
        <div class="ta-body">
          <p class="ta-text"><span class="sr-only">{{ ADVICE_TYPES[a.type].label }} : </span>{{ a.text }}</p>
          <p class="ta-src">Source : {{ a.source.label }}</p>
        </div>
      </li>
    </ul>
    <p v-else class="ta-none">Aucun conseil particulier pour cette équipe.</p>
  </section>
</template>

<script setup>
// Les conseils (spec 11, § 5.6) : synergie (✓, vert), vigilance (!, jaune), information (i,
// bleu). Chaque conseil affiche sa source : on ne présente pas une opinion comme un fait.
import { ADVICE_TYPES } from '@/utils/teamAdvice';

defineProps({ advice: { type: Array, required: true } });
</script>

<style scoped>
.ta { display: flex; flex-direction: column; gap: 8px; }
.ta-h { margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 17px; color: var(--er-gold-light); }
.ta-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
.ta-item {
  --ta-c: var(--er-state-partant);
  display: flex; gap: 10px; padding: 10px 12px; border: 1px solid color-mix(in srgb, var(--ta-c) 60%, transparent);
  background: color-mix(in srgb, var(--ta-c) 7%, var(--er-bg));
}
.ta-item--synergie { --ta-c: var(--er-role-soin); }
.ta-item--vigilance { --ta-c: var(--er-gold-light); }
.ta-ico {
  display: grid; place-items: center; flex: none; width: 24px; height: 24px; border-radius: 50%;
  font: 700 14px/1 var(--er-font-display); color: var(--er-on-gold); background: var(--ta-c);
}
.ta-body { display: flex; flex-direction: column; gap: 3px; min-width: 0; }
.ta-text { margin: 0; font-size: 15px; color: var(--er-text); }
.ta-src { margin: 0; font-size: 13px; color: var(--er-muted); }
.ta-none { margin: 0; font-size: 15px; color: var(--er-muted); }
.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }
@media (max-width: 760px) { .ta-list { grid-template-columns: 1fr; } }
</style>
