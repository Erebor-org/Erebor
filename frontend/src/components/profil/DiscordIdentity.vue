<template>
  <div class="did">
    <span class="did-avatar" aria-hidden="true">
      <img v-if="discord.avatarUrl" :src="discord.avatarUrl" alt="" referrerpolicy="no-referrer" />
      <DiscordMark v-else :size="22" />
    </span>
    <span class="did-text">
      <strong class="did-name">{{ discord.globalName || discord.username }}</strong>
      <span v-if="discord.globalName && discord.username" class="did-handle">@{{ discord.username }}</span>
      <span class="did-state">
        {{ state }}
      </span>
    </span>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import DiscordMark from './DiscordMark.vue';

// Le compte Discord relié : avatar (ou logo), nom, pseudo et présence sur le serveur.
const props = defineProps({
  discord: { type: Object, required: true },
  // false sur l'écran « Discord non relié » : on montre seulement la présence sur le serveur.
  linked: { type: Boolean, default: true },
});
const state = computed(() => {
  const guild = props.discord.inGuild === true ? 'membre du serveur ✓' : props.discord.inGuild === false ? 'hors du serveur de la guilde' : '';
  return [props.linked ? 'Discord relié' : '', guild].filter(Boolean).join(' · ');
});
</script>

<style scoped>
.did { display: flex; align-items: center; gap: 12px; min-width: 0; }
.did-avatar {
  flex: none;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  overflow: hidden;
  color: var(--er-on-discord);
  background: var(--er-discord);
  border-radius: 50%;
}
.did-avatar img { width: 100%; height: 100%; object-fit: cover; }
.did-text { display: flex; flex-direction: column; min-width: 0; line-height: 1.3; }
.did-name { font-size: 17px; color: var(--er-text); overflow-wrap: anywhere; }
.did-handle { font-size: 14px; color: var(--er-muted); overflow-wrap: anywhere; }
.did-state { font-size: 14px; color: var(--er-gold-light); }
</style>
