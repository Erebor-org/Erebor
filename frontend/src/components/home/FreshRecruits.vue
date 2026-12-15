<template>
  <div>
    <p v-if="!recruits.length" class="dash-empty">Aucune recrue ces 30 derniers jours.</p>
    <ul v-else class="fresh-list" :style="maxHeight ? { maxHeight, overflowY: 'auto' } : undefined">
      <li v-for="r in recruits" :key="r.characterId" class="fresh-row">
        <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo"><img :src="getClassIcon(r.class, r)" alt="" class="fresh-icon" /></MemberPortrait>
        <div class="fresh-who">
          <span class="fresh-name">{{ r.pseudo }}</span>
          <span class="fresh-meta">{{ arrivedLabel(r.days) }}<template v-if="r.recruiter"> · par {{ r.recruiter }}</template></span>
        </div>
        <span v-if="r.warnings" class="fresh-flag fresh-flag--warn">⚠ {{ r.warnings }} avertissement{{ r.warnings > 1 ? 's' : '' }}</span>
        <span v-if="r.ghostVotes" class="fresh-flag fresh-flag--ghost">👁️ sous veille{{ r.ghostVotes > 1 ? ` · ${r.ghostVotes} signalements` : '' }}</span>
      </li>
    </ul>
  </div>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { getClassIcon } from '@/config/classIcons';
import { arrivedLabel } from '@/utils/plainLanguage';

// Recrues des 30 derniers jours avec leurs signaux (avertissements, signalements fantôme).
// Données réservées aux ROLE_ADMIN et plus : le serveur ne les envoie qu'à eux (clé `admin`).
defineProps({
  recruits: { type: Array, default: () => [] },
  maxHeight: { type: String, default: '' },
});
</script>

<style scoped>
.fresh-list {
  display: flex;
  flex-direction: column;
  gap: 0.55rem;
  margin: 0;
  padding: 0 0.25rem 0 0;
  list-style: none;
}

.fresh-row {
  display: flex;
  align-items: center;
  gap: 0.6rem;
}

.fresh-icon {
  width: 1.75rem;
  height: 1.75rem;
  border-radius: 9999px;
  object-fit: cover;
  flex-shrink: 0;
}

.fresh-who {
  display: flex;
  flex: 1;
  min-width: 0;
  flex-direction: column;
}

.fresh-name {
  font-size: 0.86rem;
  font-weight: 500;
  color: var(--text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.fresh-meta {
  font-size: 0.72rem;
  color: var(--text-muted);
}

.fresh-flag {
  flex-shrink: 0;
  padding: 0.1rem 0.5rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 600;
}

.fresh-flag--warn {
  color: var(--warning);
  background-color: rgba(var(--accent-rgb), 0.14);
}

.fresh-flag--ghost {
  color: var(--primary-text, var(--primary));
  background-color: rgba(var(--primary-rgb), 0.12);
}

.dash-empty {
  margin: 0;
  font-size: 0.85rem;
  color: var(--text-muted);
}
</style>
