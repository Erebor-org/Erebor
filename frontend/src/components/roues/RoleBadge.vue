<template>
  <span class="rb" :class="`rb--${size}`" :style="{ '--rb-c': info.color }">
    <RoleIcon :role="role" :size="size === 'sm' ? 13 : 15" />
    <span class="rb-t">{{ info.label }}</span>
  </span>
</template>

<script setup>
// Un rôle Ankama en badge (spec 11, § 5.1) : icône et nom, jamais la couleur seule.
import { computed } from 'vue';
import RoleIcon from '@/components/roues/RoleIcon.vue';
import { ROLES } from '@/utils/classRoles';

const props = defineProps({
  role: { type: String, required: true },
  size: { type: String, default: 'md', validator: (v) => ['sm', 'md'].includes(v) },
});
const info = computed(() => ROLES[props.role] ?? { label: props.role, color: 'var(--er-muted)' });
</script>

<style scoped>
.rb {
  display: inline-flex; align-items: center; gap: 5px; min-height: 28px; padding: 0 8px;
  font-weight: 700; font-size: 13px; color: var(--rb-c); white-space: nowrap;
  border: 1px solid color-mix(in srgb, var(--rb-c) 70%, transparent);
  background: color-mix(in srgb, var(--rb-c) 10%, var(--er-bg));
}
.rb--sm { min-height: 24px; padding: 0 6px; font-size: 12px; gap: 4px; }
.rb-t { color: var(--er-text); }
</style>
