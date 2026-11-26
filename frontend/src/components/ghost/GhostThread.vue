<template>
  <div class="th">
    <ol class="th-list">
      <li v-for="entry in thread" :key="`${entry.kind}-${entry.id}`" class="th-entry" :class="`th-entry--${entry.kind}`">
        <img v-if="entry.author.class" :src="getClassIcon(entry.author.class)" alt="" class="th-avatar" />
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
              :aria-label="'Supprimer ce message'"
              @click="$emit('delete', entry.id)"
            >Supprimer</button>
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
        class="th-field"
        rows="2"
        maxlength="1000"
        :placeholder="`Répondre à propos de ${pseudo}…`"
        :aria-label="`Répondre à propos de ${pseudo}`"
      ></textarea>
      <div class="th-actions">
        <button
          v-if="!hasVoted && !hasSeenActive"
          type="button"
          class="th-btn th-btn--active"
          :disabled="busy"
          title="Annule un signalement : vous l'avez vu jouer ou participer récemment"
          @click="send('seen_active')"
        >👋 Je l'ai vu actif</button>
        <button type="submit" class="th-btn" :disabled="busy || draft.trim().length < 2">Répondre</button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue';
import { getClassIcon } from '@/config/classIcons';
import { relativeDay } from '@/utils/dashboardFormat';

const props = defineProps({
  thread: { type: Array, default: () => [] },
  pseudo: { type: String, default: '' },
  hasVoted: { type: Boolean, default: false },
  hasSeenActive: { type: Boolean, default: false },
  canModerate: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
});
const emit = defineEmits(['reply', 'delete']);

const draft = ref('');

function kindLabel(kind) {
  return { vote: 'a signalé', comment: 'a répondu', seen_active: "l'a vu actif 👋" }[kind] || '';
}

function send(kind) {
  const body = draft.value.trim() || (kind === 'seen_active' ? "Je l'ai vu actif récemment." : '');
  if (!body) return;
  emit('reply', { kind, body, done: () => { draft.value = ''; } });
}
</script>

<style scoped>
.th-list {
  display: flex;
  flex-direction: column;
  gap: 0.6rem;
  margin: 0 0 0.75rem;
  padding: 0 0.25rem 0 0;
  list-style: none;
  max-height: 18rem;
  overflow-y: auto;
  text-align: left;
}

.th-entry {
  display: flex;
  gap: 0.55rem;
}

.th-avatar {
  flex-shrink: 0;
  width: 1.6rem;
  height: 1.6rem;
  border-radius: 9999px;
  object-fit: cover;
}

.th-avatar--blank {
  background-color: var(--bg-muted);
}

.th-body {
  flex: 1;
  min-width: 0;
  padding: 0.45rem 0.65rem;
  border-radius: 0.6rem;
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
}

.th-entry--vote .th-body {
  border-left: 3px solid var(--primary);
}

.th-entry--seen_active .th-body {
  border-left: 3px solid var(--success);
  background-color: rgba(34, 197, 94, 0.06);
}

.th-head {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 0.35rem;
  margin: 0 0 0.15rem;
  font-size: 0.78rem;
  color: var(--text);
}

.th-kind,
.th-time {
  color: var(--text-muted);
}

.th-time {
  margin-left: auto;
  font-size: 0.7rem;
}

.th-delete {
  font-size: 0.68rem;
  color: var(--text-muted);
  background: none;
  border: 0;
  text-decoration: underline;
  cursor: pointer;
}

.th-text {
  margin: 0;
  font-size: 0.85rem;
  color: var(--text);
  white-space: pre-line;
  word-break: break-word;
}

.th-text--empty {
  font-style: italic;
  color: var(--text-muted);
}

.th-field {
  width: 100%;
  padding: 0.45rem 0.65rem;
  border-radius: 0.6rem;
  font-size: 0.85rem;
  color: var(--text);
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
  resize: vertical;
}

.th-field:focus {
  outline: none;
  border-color: var(--accent);
}

.th-actions {
  display: flex;
  justify-content: flex-end;
  gap: 0.4rem;
  margin-top: 0.4rem;
}

.th-btn {
  padding: 0.35rem 0.8rem;
  border-radius: 0.55rem;
  font-size: 0.8rem;
  font-weight: 600;
  color: var(--text);
  background-color: var(--card);
  border: 1px solid rgba(var(--accent-rgb), 0.35);
  cursor: pointer;
}

.th-btn--active {
  color: var(--success);
  border-color: rgba(34, 197, 94, 0.45);
}

.th-btn:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}
</style>
