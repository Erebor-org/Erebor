<template>
  <section class="rc" aria-labelledby="rc-h">
    <h3 id="rc-h" class="rc-h">Les rôles de l’équipe</h3>
    <ul class="rc-list">
      <li v-for="r in rows" :key="r.key" class="rc-row" :class="{ 'is-none': !r.n, 'is-missing': r.missing }" :style="{ '--rc-c': r.color }">
        <span class="rc-name"><RoleIcon :role="r.key" :size="15" class="rc-ico" />{{ r.label }}</span>
        <span class="rc-bar" aria-hidden="true"><span class="rc-fill" :style="{ width: `${Math.min(100, (r.n / max) * 100)}%` }" /></span>
        <span class="rc-n">{{ r.missing ? 'manque' : `×${r.n}` }}</span>
      </li>
    </ul>
  </section>
</template>

<script setup>
// La couverture des rôles (spec 11, § 5.2, point 6), en direct : les 8 rôles avec leur compte et
// une petite barre. Un rôle absent est grisé ; une fois l'équipe complète, un rôle essentiel
// absent passe en rouge, en pointillés, avec le mot « manque ».
import { computed } from 'vue';
import RoleIcon from '@/components/roues/RoleIcon.vue';
import { ROLES, ROLE_KEYS } from '@/utils/classRoles';
import { essentialsFor, roleCounts } from '@/utils/teamReport';

const props = defineProps({
  slots: { type: Array, required: true },
  size: { type: Number, required: true },
  complete: { type: Boolean, default: false },
});

const max = computed(() => Math.max(3, props.size));
const rows = computed(() => {
  const counts = roleCounts(props.slots);
  // Un rôle est marqué « manque » s'il appartient à un essentiel que rien ne couvre.
  const missingRoles = new Set(
    essentialsFor(props.size)
      .filter((e) => !e.roles.some((r) => counts[r] > 0))
      .flatMap((e) => e.roles),
  );
  return ROLE_KEYS.map((key) => ({
    key,
    label: ROLES[key].label,
    color: ROLES[key].color,
    n: counts[key],
    missing: props.complete && missingRoles.has(key),
  }));
});
</script>

<style scoped>
.rc { display: flex; flex-direction: column; gap: 8px; }
.rc-h { margin: 0; font-family: var(--er-font-display); font-weight: 700; font-size: 17px; color: var(--er-gold-light); }
.rc-list { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 6px 18px; }
.rc-row { display: grid; grid-template-columns: 128px minmax(0, 1fr) 56px; align-items: center; gap: 8px; min-height: 28px; }
.rc-name { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; color: var(--er-text); }
.rc-ico { color: var(--rc-c); }
.rc-bar { height: 8px; background: color-mix(in srgb, var(--er-bg) 70%, transparent); border: 1px solid var(--er-line-soft); }
.rc-fill { display: block; height: 100%; background: var(--rc-c); }
.rc-n { font-size: 14px; font-weight: 700; color: var(--er-text-soft); text-align: right; }
.rc-row.is-none .rc-name, .rc-row.is-none .rc-n { color: var(--er-faint); }
.rc-row.is-none .rc-ico { color: var(--er-faint); }
.rc-row.is-missing .rc-bar { border: 1px dashed var(--er-state-cherche); }
.rc-row.is-missing .rc-n, .rc-row.is-missing .rc-name { color: var(--er-state-cherche); }
@media (max-width: 640px) {
  .rc-list { grid-template-columns: 1fr; }
}
</style>
