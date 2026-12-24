<template>
  <div class="tl-page">
    <div class="tl-main">
      <!-- Colonne des outils (≥ 1024 px) ; en dessous, une barre avec un sélecteur natif. -->
      <nav class="tl-nav" aria-label="Outils du registre">
        <RouterLink to="/membres" class="tl-back">← Le registre</RouterLink>

        <label class="tl-pick">
          <span class="tl-sr">Outil</span>
          <ErSelect trigger-class="er-stone-in tl-pick-select" aria-label="Outil" :model-value="current?.to" :options="tools.map((t) => ({ value: t.to, label: t.label, hint: allCounts[t.key] != null ? String(allCounts[t.key]) : undefined }))" @update:model-value="go" />
        </label>

        <FramePanel variant="pierre" still class="tl-rail">
          <span class="tl-rail-title">Outils du registre</span>
          <RouterLink
            v-for="t in tools"
            :key="t.key"
            :to="t.to"
            class="tl-rail-item"
            :class="{ 'is-current': t.key === tool }"
            :aria-current="t.key === tool ? 'page' : undefined"
          >
            <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" class="tl-rail-icon">
              <path :d="t.icon" />
            </svg>
            <span class="tl-rail-text">
              <strong>{{ t.label }}</strong>
              <span>{{ t.hint }}</span>
            </span>
            <span v-if="allCounts[t.key] != null" class="tl-count">{{ allCounts[t.key] }}</span>
          </RouterLink>
        </FramePanel>
        <p class="tl-rail-note">Chaque outil n'apparaît qu'aux rôles qui ont le droit de s'en servir. Le serveur vérifie toujours.</p>
      </nav>

      <section class="tl-content" :aria-labelledby="titleId">
        <header class="tl-head">
          <span class="tl-kicker">{{ kicker }}</span>
          <h1 :id="titleId" class="er-carved tl-title">
            {{ title }}
            <span v-if="badge" class="tl-badge">{{ badge }}</span>
          </h1>
          <p v-if="intro" class="tl-intro">{{ intro }}</p>
          <slot name="head" />
        </header>
        <slot />
      </section>
    </div>
    <RegistreToasts />
  </div>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import { toolsFor } from '@/utils/registreTools';
import { fetchToolCounts } from '@/services/registreApi';
import FramePanel from '@/components/royaume/FramePanel.vue';
import RegistreToasts from '@/components/registre/RegistreToasts.vue';
import './tools.css';

// Gabarit des outils du registre (spec 05 § 1) : colonne filtrée par rôle, retour au registre,
// en-tête de l'outil (kicker, titre gravé, phrase). Style outil : dense, sans 3D ni animation.
// Les compteurs viennent de GET /registre/outils/resume (filtré par rôle côté serveur) ; une page
// peut passer `counts` pour garder le sien à jour après une action. Sans compteur, rien ne s'affiche.
const props = defineProps({
  tool: { type: String, required: true },
  title: { type: String, required: true },
  kicker: { type: String, default: 'Outils du registre' },
  intro: { type: String, default: '' },
  badge: { type: String, default: '' },
  counts: { type: Object, default: () => ({}) },
});

const auth = useAuthStore();
const router = useRouter();
const tools = computed(() => toolsFor(auth.user?.roles || []));
const current = computed(() => tools.value.find((t) => t.key === props.tool));
const titleId = `tl-title-${props.tool}`;

const fetched = ref({});
const allCounts = computed(() => ({ ...fetched.value, ...props.counts }));
onMounted(async () => {
  if (!tools.value.length) return;
  try {
    fetched.value = await fetchToolCounts();
  } catch {
    fetched.value = {}; // compteurs facultatifs : l'outil reste utilisable
  }
});

function go(to) {
  if (to && to !== current.value?.to) router.push(to);
}
</script>

<style scoped>
.tl-page {
  min-height: 100%;
  background: var(--er-bg-glow), var(--er-bg);
  color: var(--er-text);
  font-family: var(--er-font-body);
  font-size: 16px;
}
[data-theme='royaume'] .tl-page {
  background: url('@/assets/textures/montagnes.webp') center -40px / 2400px auto no-repeat;
}
.tl-main {
  max-width: 1360px;
  margin: 0 auto;
  padding: 24px 40px 72px;
  display: grid;
  grid-template-columns: 290px minmax(0, 1fr);
  gap: 28px;
  align-items: start;
}

/* Colonne */
.tl-nav {
  position: sticky;
  top: 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}
.tl-back {
  align-self: flex-start;
  display: inline-flex;
  align-items: center;
  min-height: 40px;
  padding: 0 14px;
  border: 1px solid var(--er-line);
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  color: var(--er-text);
  text-decoration: none;
  font-size: 15px;
}
.tl-back:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.tl-pick { display: none; }
.tl-rail {
  display: flex;
  flex-direction: column;
  gap: 4px;
  padding: 18px 14px 14px;
}
.tl-rail-title {
  padding: 0 10px 8px;
  font-family: var(--er-font-display);
  font-size: 12px;
  letter-spacing: .22em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.tl-rail-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 10px 10px 9px;
  border-left: 3px solid transparent;
  color: var(--er-text-soft);
  text-decoration: none;
}
.tl-rail-item:hover { background: color-mix(in srgb, var(--er-gold) 8%, transparent); }
.tl-rail-item.is-current {
  border-left-color: var(--er-gold);
  background: linear-gradient(90deg, color-mix(in srgb, var(--er-gold) 22%, transparent), color-mix(in srgb, var(--er-gold) 4%, transparent));
}
.tl-rail-item.is-current strong { color: var(--er-gold-pale); }
.tl-rail-icon { flex: none; fill: none; stroke: var(--er-gold); stroke-width: 1.6; stroke-linejoin: round; stroke-linecap: round; }
.tl-rail-text { flex: 1; display: flex; flex-direction: column; line-height: 1.25; }
.tl-rail-text strong { font-weight: 500; color: var(--er-text); }
.tl-rail-text span { font-size: 13px; color: var(--er-faint); }
.tl-count {
  padding: 1px 8px;
  border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent);
  color: var(--er-gold-pale);
  font-size: 13px;
  white-space: nowrap;
}
.tl-rail-note { margin: 0; padding: 0 6px; font-size: 13px; color: var(--er-faint); }

/* Contenu */
.tl-content { display: flex; flex-direction: column; gap: 20px; min-width: 0; }
.tl-head { display: flex; flex-direction: column; gap: 8px; }
.tl-kicker {
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .28em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
.tl-title {
  margin: 0;
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: 44px;
  line-height: 1.08;
  text-wrap: balance;
}
.tl-badge {
  display: inline-block;
  vertical-align: middle;
  margin-left: 10px;
  padding: 2px 10px;
  border: 1px solid var(--er-gold);
  background: color-mix(in srgb, var(--er-gold) 18%, transparent);
  color: var(--er-gold-pale);
  -webkit-text-fill-color: var(--er-gold-pale);
  font-family: var(--er-font-body);
  font-size: 14px;
  font-weight: 700;
  letter-spacing: .08em;
  text-transform: uppercase;
}
.tl-intro { margin: 0; max-width: 760px; font-size: 18px; color: var(--er-text-soft); }

.tl-back:focus-visible, .tl-rail-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.tl-sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

/* Sous 1024 px : la colonne devient une barre (retour + sélecteur d'outil). */
@media (max-width: 1023px) {
  .tl-main { grid-template-columns: minmax(0, 1fr); gap: 18px; padding: 16px 20px 56px; }
  .tl-nav { position: static; flex-direction: row; flex-wrap: wrap; align-items: center; gap: 10px; }
  .tl-rail, .tl-rail-note { display: none; }
  .tl-pick { display: block; flex: 1; min-width: 200px; }
  :deep(.tl-pick-select) {
    width: 100%;
    height: 44px;
    padding: 0 12px;
    border: 1px solid color-mix(in srgb, var(--er-gold) 40%, transparent);
    color: var(--er-text);
    font: inherit;
  }
  .tl-title { font-size: 34px; }
  .tl-intro { font-size: 16px; }
}
@media (max-width: 480px) {
  .tl-main { padding: 12px 16px 48px; }
  .tl-title { font-size: 30px; }
}
</style>
