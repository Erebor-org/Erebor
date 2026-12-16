<template>
  <svg :width="size" :height="size" viewBox="0 0 24 24" aria-hidden="true" class="ri" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
    <!-- Dégâts : une épée -->
    <template v-if="role === 'degats'"><path d="M14.5 4H20v5.5L9 20.5 3.5 15z" /><path d="M6 12.5l5.5 5.5M4 20l2-2" /></template>
    <!-- Tank : un rempart -->
    <template v-else-if="role === 'tank'"><path d="M4 20V8h3V5h3v3h4V5h3v3h3v12z" /><path d="M10 20v-5h4v5" /></template>
    <!-- Protection : un bouclier -->
    <template v-else-if="role === 'protection'"><path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z" /></template>
    <!-- Soin : un cœur et une croix -->
    <template v-else-if="role === 'soin'"><path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z" /><path d="M12 9v6M9 12h6" /></template>
    <!-- Placement : des flèches -->
    <template v-else-if="role === 'placement'"><path d="M3 12h18M7 8l-4 4 4 4M17 8l4 4-4 4" /></template>
    <!-- Entrave : un cadenas -->
    <template v-else-if="role === 'entrave'"><rect x="5" y="11" width="14" height="9" /><path d="M8 11V8a4 4 0 018 0v3" /></template>
    <!-- Amélioration : une flèche montante -->
    <template v-else-if="role === 'amelioration'"><path d="M12 20V5M6 11l6-6 6 6M5 20h14" /></template>
    <!-- Invocation : une étincelle -->
    <template v-else><path d="M12 3v5M12 16v5M3 12h5M16 12h5M6 6l3 3M15 15l3 3M18 6l-3 3M9 15l-3 3" /></template>
  </svg>
</template>

<script setup>
// L'icône d'un rôle Ankama (spec 11, § 5.1). Décorative : le nom du rôle l'accompagne toujours.
defineProps({
  role: { type: String, required: true },
  size: { type: Number, default: 15 },
});
</script>

<style scoped>
.ri { flex: none; }
</style>
