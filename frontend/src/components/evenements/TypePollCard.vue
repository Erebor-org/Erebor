<template>
  <FramePanel as="section" variant="pierre" still class="tp" aria-labelledby="tp-title">
    <div class="tp-head">
      <h2 id="tp-title" class="tp-title">{{ poll ? poll.question : 'Et ensuite ?' }}</h2>
      <span v-if="poll" class="tp-total">{{ poll.total }} vote{{ poll.total > 1 ? 's' : '' }}</span>
    </div>
    <template v-if="poll">
      <p class="tp-sub">
        Vote pour le type du prochain événement. Un vote par membre,
        {{ poll.open ? `modifiable jusqu’au ${closes}` : 'le vote est clos' }}.
      </p>
      <ul class="tp-options">
        <li v-for="o in poll.options" :key="o.id">
          <button
            type="button"
            class="tp-option"
            :class="{ 'is-mine': poll.mine === o.id }"
            :aria-pressed="String(poll.mine === o.id)"
            :disabled="!poll.open || busy"
            @click="vote(o.id)"
          >
            <span class="tp-bar" :style="{ width: `${share(o.votes)}%` }" aria-hidden="true" />
            <span class="tp-label"><span v-if="poll.mine === o.id" aria-hidden="true">✓ </span>{{ o.label }}</span>
            <span class="tp-votes">{{ o.votes }}<span class="tv-sr-only"> vote{{ o.votes > 1 ? 's' : '' }}</span></span>
          </button>
        </li>
      </ul>
    </template>
    <p v-else class="tp-sub">Pas de vote en cours pour le prochain type. Une envie ? Propose-la aux animateurs.</p>

    <form v-if="ideaOpen" class="tp-idea" @submit.prevent="sendIdea">
      <label for="tp-idea-text" class="tp-idea-label">Ton idée d’événement</label>
      <textarea id="tp-idea-text" v-model="idea" rows="3" :maxlength="IDEA_MAX" placeholder="Un blind test des musiques du jeu, une course de Dragodindes…" />
      <div class="tp-idea-actions">
        <ButtonRoyal type="submit" size="sm" :disabled="busy || !idea.trim()">Envoyer</ButtonRoyal>
        <ButtonRoyal variant="secondary" size="sm" @click="ideaOpen = false">Annuler</ButtonRoyal>
      </div>
    </form>
    <ButtonRoyal v-else variant="secondary" size="sm" class="tp-propose" @click="openIdea">Proposer une idée</ButtonRoyal>
    <p class="tp-msg" :class="{ 'is-error': error }" aria-live="polite">{{ error || message }}</p>
  </FramePanel>
</template>

<script setup>
// Le vote du prochain type d'événement et la boîte à idées (spec 12, § 9.1). Un vote par membre,
// modifiable tant que le vote est ouvert ; le serveur compte et refuse au-delà.
import { computed, nextTick, ref } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import { eventsError, typePolls } from '@/services/eventsApi';
import { atText } from '@/utils/events';

const IDEA_MAX = 300;
const props = defineProps({ poll: { type: Object, default: null } });
const emit = defineEmits(['update:poll']);

const busy = ref(false);
const error = ref('');
const message = ref('');
const idea = ref('');
const ideaOpen = ref(false);
const closes = computed(() => atText(props.poll?.closesAt));
const share = (votes) => (props.poll?.total ? Math.round((votes / props.poll.total) * 100) : 0);

async function vote(optionId) {
  busy.value = true;
  error.value = '';
  message.value = '';
  try {
    const { poll } = await typePolls.vote(props.poll.id, optionId);
    emit('update:poll', poll);
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}

async function openIdea() {
  ideaOpen.value = true;
  message.value = '';
  await nextTick();
  document.getElementById('tp-idea-text')?.focus();
}

async function sendIdea() {
  busy.value = true;
  error.value = '';
  try {
    await typePolls.idea(idea.value.trim());
    idea.value = '';
    ideaOpen.value = false;
    message.value = 'Merci ! Ton idée est transmise aux animateurs.';
  } catch (e) {
    error.value = eventsError(e);
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.tp { display: flex; flex-direction: column; gap: 10px; }
.tp-head { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; }
.tp-title { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.tp-total { flex: none; padding: 2px 8px; border: 1px solid var(--er-line); font-size: 12px; color: var(--er-text-soft); }
.tp-sub { margin: 0; font-size: 14px; line-height: 1.5; color: var(--er-text-soft); }
.tp-options { display: grid; gap: 6px; margin: 4px 0 0; padding: 0; list-style: none; }
.tp-option {
  position: relative; display: flex; align-items: center; justify-content: space-between; gap: 10px; width: 100%; min-height: 42px; padding: 8px 12px;
  border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 60%, transparent); color: var(--er-text); font: inherit; font-size: 14px; text-align: left; cursor: pointer;
}
.tp-option:hover:not(:disabled), .tp-option:focus-visible { border-color: var(--er-gold); outline: none; }
.tp-option:disabled { cursor: default; }
.tp-option.is-mine { border-color: var(--er-gold); color: var(--er-gold-pale); }
.tp-bar { position: absolute; inset: 0 auto 0 0; background: color-mix(in srgb, var(--er-gold) 16%, transparent); transition: width .3s ease; }
.tp-label, .tp-votes { position: relative; }
.tp-votes { font-size: 12px; color: var(--er-muted); font-variant-numeric: tabular-nums; }
.tp-propose { align-self: flex-start; }
.tp-idea { display: grid; gap: 8px; }
.tp-idea-label { font-size: 13px; color: var(--er-text-soft); }
.tp-idea textarea { width: 100%; padding: 8px 10px; border: 1px solid var(--er-line); background: var(--er-bg); color: var(--er-text); font: inherit; resize: vertical; }
.tp-idea textarea:focus { outline: 2px solid var(--er-gold); outline-offset: -1px; }
.tp-idea-actions { display: flex; gap: 8px; }
.tp-msg { min-height: 0; margin: 0; font-size: 13px; color: var(--er-el-air); }
.tp-msg:empty { display: none; }
.tp-msg.is-error { color: var(--er-red-bright); }
@media (prefers-reduced-motion: reduce) { .tp-bar { transition: none; } }
</style>
