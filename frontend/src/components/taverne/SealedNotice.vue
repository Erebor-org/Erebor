<template>
  <section class="sn" :class="{ 'sn--page': page }" role="status" aria-labelledby="sn-title">
    <div class="sn-seal" aria-hidden="true">
      <svg viewBox="0 0 24 24"><rect x="5" y="11" width="14" height="10" rx="1.5" fill="none" stroke="currentColor" stroke-width="2" /><path d="M8 11V8a4 4 0 0 1 8 0v3" fill="none" stroke="currentColor" stroke-width="2" /></svg>
    </div>
    <h2 id="sn-title" class="sn-title">{{ SEALED_TITLE }}</h2>
    <p class="sn-text">
      Le temps de ta partie d’Erebordle, le registre, les fiches, la Roue des membres, les statistiques,
      les classements et l’annuaire d’entraide restent fermés.
    </p>
    <p class="sn-text">Ils rouvrent dès que tu trouves, que tu abandonnes ou que le chrono s’arrête.</p>
    <div v-if="resume || $slots.actions" class="sn-actions">
      <RouterLink v-if="resume" :to="RESUME_PATH" class="sn-btn">Reprendre ma partie</RouterLink>
      <!-- D'autres issues selon la page (la roue des membres renvoie à la roue des classes) -->
      <slot name="actions" />
    </div>
  </section>
</template>

<script setup>
// L'avis « Les registres sont scellés » (maquette N3) : sur la page d'Erebordle, et à la place
// des pages qui montrent des membres pendant la partie. Le serveur scelle (423) : à l'ouverture,
// on relit /user/profile pour ne pas garder un verrou déjà tombé (partie finie dans un autre onglet).
import { onMounted } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { RESUME_PATH, SEALED_TITLE } from '@/utils/taverneSeal';

const props = defineProps({
  resume: { type: Boolean, default: true },
  page: { type: Boolean, default: false },
});

onMounted(() => {
  if (props.page) useAuthStore().syncRoles({ force: true });
});
</script>

<style scoped>
.sn {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  padding: 36px 28px 30px;
  text-align: center;
  color: var(--er-ink);
  background:
    radial-gradient(ellipse at 30% 20%, var(--er-parchment-light), transparent 60%),
    radial-gradient(ellipse at 80% 90%, var(--er-parchment-stain), transparent 55%),
    var(--er-parchment);
  box-shadow: inset 0 0 40px var(--er-parchment-fold), 0 20px 40px rgba(0, 0, 0, .4);
}
.sn--page { max-width: 560px; margin: 48px auto; }
.sn-seal {
  display: grid;
  place-items: center;
  width: 92px;
  height: 92px;
  margin-bottom: 6px;
  color: var(--er-wax-text);
  border-radius: 50%;
  background: var(--er-wax);
  box-shadow: 0 6px 14px rgba(60, 10, 15, .45), inset 0 -4px 8px rgba(0, 0, 0, .25);
}
.sn-seal svg { width: 38px; height: 38px; }
.sn-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 700; line-height: 1.25; color: var(--er-ink); }
.sn-text { margin: 0; font-size: 16px; line-height: 1.55; color: var(--er-ink-soft); }
.sn-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: 10px; }
.sn-btn,
.sn-actions :slotted(a) {
  display: inline-flex;
  align-items: center;
  min-height: 44px;
  margin-top: 6px;
  padding: 0 18px;
  font-size: 16px;
  color: var(--er-ink);
  text-decoration: none;
  border: 1px solid var(--er-parchment-line);
}
.sn-btn:hover,
.sn-actions :slotted(a:hover) { background: var(--er-parchment-light); }
.sn-btn:focus-visible,
.sn-actions :slotted(a:focus-visible) { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }
</style>
