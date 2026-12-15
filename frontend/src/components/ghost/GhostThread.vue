<template>
  <div class="th">
    <ol class="th-list">
      <li v-for="entry in thread" :key="`${entry.kind}-${entry.id}`" class="th-entry" :class="`th-entry--${entry.kind}`">
        <MemberPortrait v-if="entry.author.class" :character-id="entry.author.characterId" :pseudo="entry.author.pseudo"><img :src="getClassIcon(entry.author.class, entry.author)" alt="" class="th-avatar" /></MemberPortrait>
        <span v-else class="th-avatar th-avatar--blank"></span>
        <div class="th-body">
          <p class="th-head">
            <strong>{{ entry.author.pseudo }}</strong>
            <span class="th-kind">{{ kindLabel(entry.kind) }}</span>
            <time class="th-time" :datetime="entry.createdAt">{{ relativeDay(entry.createdAt) }}</time>
            <button
              v-if="entry.kind !== 'vote' && (entry.mine || canModerate)"
              type="button"
              class="th-delete"
              :aria-label="`Supprimer le message de ${entry.author.pseudo}`"
              @click="$emit('delete', entry.id)"
            >Supprimer</button>
            <button
              v-else-if="entry.kind === 'vote' && !entry.mine && canModerate"
              type="button"
              class="th-delete"
              :aria-label="`Supprimer le signalement de ${entry.author.pseudo}`"
              @click="$emit('delete-vote', entry)"
            >Supprimer le signalement</button>
          </p>
          <p v-if="entry.text" class="th-text">{{ entry.text }}</p>
          <p v-else class="th-text th-text--empty">Signalement enregistré avant l'ajout des motifs.</p>
        </div>
      </li>
    </ol>

    <!-- Répondre à son rythme : pas besoin d'être connecté en même temps que les autres leads -->
    <form class="th-reply" @submit.prevent="send('comment')">
      <textarea
        v-model="draft"
        class="er-stone-in tool-input"
        rows="2"
        maxlength="1000"
        :placeholder="`Répondre à propos de ${pseudo}…`"
        :aria-label="`Répondre à propos de ${pseudo}`"
      ></textarea>
      <div class="th-actions">
        <button
          v-if="!hasVoted && !hasSeenActive"
          type="button"
          class="tool-btn tool-btn--sm"
          :disabled="busy"
          title="Annule un signalement : tu l'as vu jouer ou participer récemment"
          @click="send('seen_active')"
        >👋 Je l'ai vu jouer</button>
        <button type="submit" class="tool-btn tool-btn--sm" :disabled="busy || draft.trim().length < 2">Répondre</button>
      </div>
    </form>
  </div>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { ref } from 'vue';
import { getClassIcon } from '@/config/classIcons';
import { relativeDay } from '@/utils/dashboardFormat';

// Fil de discussion d'un membre sous veille : signalements, réponses, « vu jouer ». L'auteur
// supprime son message ; le Meneur (`canModerate`) supprime les messages et les signalements
// des autres (la confirmation est posée par la page).
defineProps({
  thread: { type: Array, default: () => [] },
  pseudo: { type: String, default: '' },
  hasVoted: { type: Boolean, default: false },
  hasSeenActive: { type: Boolean, default: false },
  canModerate: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
});
const emit = defineEmits(['reply', 'delete', 'delete-vote']);

const draft = ref('');

function kindLabel(kind) {
  return { vote: 'a signalé', comment: 'a répondu', seen_active: "l'a vu jouer 👋" }[kind] || '';
}

function send(kind) {
  const body = draft.value.trim() || (kind === 'seen_active' ? "Je l'ai vu jouer récemment." : '');
  if (!body) return;
  emit('reply', { kind, body, done: () => { draft.value = ''; } });
}
</script>

<style scoped>
.th { display: flex; flex-direction: column; gap: 10px; }
.th-list { display: flex; flex-direction: column; gap: 8px; max-height: 18rem; overflow-y: auto; margin: 0; padding: 0; list-style: none; }
.th-entry { display: flex; gap: 10px; padding: 8px 10px; border-left: 3px solid var(--er-line); background: rgba(0, 0, 0, .22); }
.th-entry--vote { border-left-color: var(--er-red-bright); }
.th-entry--seen_active { border-left-color: var(--er-gold); }
.th-avatar { flex: none; width: 28px; height: 28px; border-radius: 50%; border: 1px solid var(--er-line); object-fit: cover; }
.th-avatar--blank { display: inline-block; background: var(--er-panel-2); }
.th-body { flex: 1; min-width: 0; }
.th-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 8px; margin: 0; font-size: 14px; }
.th-kind { color: var(--er-muted); }
.th-time { color: var(--er-faint); font-size: 13px; }
.th-delete { margin-left: auto; padding: 0 2px; border: 0; background: none; color: var(--er-gold-light); font: inherit; font-size: 13px; text-decoration: underline; cursor: pointer; }
.th-delete:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.th-text { margin: 2px 0 0; white-space: pre-line; overflow-wrap: anywhere; }
.th-text--empty { color: var(--er-faint); font-style: italic; }
.th-reply { display: flex; flex-direction: column; gap: 8px; }
.th-actions { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; }
</style>
