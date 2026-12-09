<template>
  <section class="cf" aria-label="Les classes de la guilde">
    <ul class="cf-list">
      <li v-for="c in items" :key="c.key">
        <button
          type="button"
          class="cf-item"
          :class="{ 'is-on': active === c.key, 'is-dim': active && active !== c.key }"
          :aria-pressed="active === c.key ? 'true' : 'false'"
          :aria-label="`${c.label} : ${c.count} membre${c.count > 1 ? 's' : ''}. Filtrer cette classe`"
          @click="$emit('toggle', c.key)"
        >
          <img :src="c.icon" alt="" width="52" height="52" class="cf-icon" loading="lazy" />
          <span class="cf-count">{{ c.count }}</span>
          <span class="cf-name">{{ c.label }}</span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed } from 'vue';
import { CLASS_KEYS, classIcon, classLabel } from '@/utils/classes';

// Frise des classes : un portrait rond par classe avec son effectif (membres actifs),
// triés par effectif. Un clic filtre la classe ; les autres portraits s'estompent.
// Bellaphone a un portrait provisoire en contour grisé ; une classe inconnue, le portrait générique.
const props = defineProps({
  members: { type: Array, required: true },
  active: { type: String, default: '' },
});
defineEmits(['toggle']);

const items = computed(() => {
  const counts = {};
  CLASS_KEYS.forEach((k) => { counts[k] = 0; });
  props.members.forEach((m) => { if (m.classKey) counts[m.classKey] = (counts[m.classKey] || 0) + 1; });
  return Object.entries(counts)
    .map(([key, count]) => ({ key, count, label: classLabel(key), icon: classIcon(key) }))
    .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label, 'fr'));
});
</script>

<style scoped>
.cf-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(76px, 1fr));
  gap: 10px 6px;
}
.cf-item {
  position: relative;
  width: 100%;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 4px 0;
  background: transparent;
  border: 0;
  color: var(--er-text-soft);
  font-family: var(--er-font-body);
  cursor: pointer;
  transition: opacity .2s, filter .2s;
}
.cf-icon {
  width: 52px;
  height: 52px;
  border-radius: 50%;
  border: 2px solid color-mix(in srgb, var(--er-gold) 60%, transparent);
  object-fit: cover;
  transition: transform .2s, border-color .2s;
}
.cf-item:hover .cf-icon, .cf-item.is-on .cf-icon { transform: translateY(-3px); border-color: var(--er-gold); }
.cf-item.is-on .cf-icon { box-shadow: 0 0 0 3px color-mix(in srgb, var(--er-red) 70%, transparent); }
.cf-item.is-dim { opacity: .42; filter: grayscale(.7); }
.cf-count {
  position: absolute;
  top: 0;
  right: calc(50% - 34px);
  min-width: 22px;
  height: 22px;
  padding: 0 5px;
  display: grid;
  place-items: center;
  border-radius: 11px;
  background: var(--er-panel);
  border: 1px solid var(--er-gold);
  font-size: 12px;
  font-weight: 700;
  color: var(--er-gold-pale);
}
.cf-name { font-size: 13px; }
.cf-item:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
@media (prefers-reduced-motion: reduce) {
  .cf-item, .cf-icon { transition: none; }
  .cf-item:hover .cf-icon, .cf-item.is-on .cf-icon { transform: none; }
}
</style>
