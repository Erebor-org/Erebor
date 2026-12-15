<template>
  <FramePanel as="article" variant="pierre" still class="gn" :aria-labelledby="`gn-${nominee.id}`">
    <div class="gn-top">
      <MemberPortrait :character-id="nominee.id" :pseudo="nominee.pseudo"><img :src="getClassIcon(nominee.class, nominee)" alt="" class="gn-portrait" width="64" height="64" /></MemberPortrait>
      <div class="gn-id">
        <h3 :id="`gn-${nominee.id}`" class="gn-name">{{ nominee.pseudo }}</h3>
        <p class="gn-meta">
          <img v-if="rankImg" :src="rankImg" alt="" width="22" height="22" />
          <span>{{ nominee.rank?.name }}</span>
          <span v-if="seniority" class="tool-muted">· {{ seniority }}</span>
        </p>
        <p class="gn-meta tool-soft">
          Recruteur : {{ nominee.recruiter?.pseudo || '—' }} · {{ nominee.mulesCount }} mule{{ nominee.mulesCount > 1 ? 's' : '' }}
        </p>
      </div>
      <span v-if="nominee.eligibleExclusion" class="tool-tag tool-tag--red gn-flag" :title="`Retenu ${nominee.flagsRecent} fois sur les ${exclusionRounds} dernières manches`">
        ⚠️ exclusion à discuter
      </span>
    </div>

    <!-- Barre des signalements : retenus (signalements moins « vu jouer ») sur le seuil. -->
    <div class="gn-bar-wrap">
      <div
        class="gn-bar"
        role="meter"
        :aria-valuenow="nominee.retained"
        aria-valuemin="0"
        :aria-valuemax="threshold"
        :aria-label="`${nominee.retained} signalement(s) retenu(s) sur ${threshold}`"
      >
        <span class="gn-bar-fill" :class="{ 'is-reached': retained }" :style="{ width: `${percent}%` }"></span>
      </div>
      <span class="gn-bar-count" :class="{ 'is-reached': retained }">{{ nominee.retained }} / {{ threshold }}</span>
    </div>
    <p class="gn-state">
      <strong v-if="retained" class="gn-retained">Retenu par les leads ce mois-ci</strong>
      <template v-else>{{ nominee.retained }} signalement{{ plural(nominee.retained) }} sur {{ threshold }} nécessaires</template>
      <span v-if="nominee.voters.length" class="tool-soft"> · signalé par {{ nominee.voters.map((v) => v.pseudo).join(', ') }}</span>
    </p>
    <p v-if="nominee.seenActiveCount" class="gn-state tool-muted">
      {{ nominee.voteCount }} signalement{{ plural(nominee.voteCount) }},
      {{ nominee.seenActiveCount }} lead{{ nominee.seenActiveCount > 1 ? 's l’ont' : ' l’a' }} vu jouer
    </p>

    <div v-if="nominee.hasVoted" class="gn-mine">
      <span class="tool-field">Mon signalement</span>
      <p class="gn-mine-text">{{ myReason || 'Signalement enregistré avant l’ajout des motifs.' }}</p>
    </div>

    <div class="gn-actions">
      <template v-if="nominee.hasVoted">
        <button type="button" class="tool-btn tool-btn--sm" @click="$emit('vote', nominee, myReason)">Modifier</button>
        <button type="button" class="tool-btn tool-btn--sm" @click="$emit('unvote', nominee)">Retirer</button>
      </template>
      <button
        v-else
        type="button"
        class="tool-btn tool-btn--sm"
        :disabled="nominee.hasSeenActive"
        :title="nominee.hasSeenActive ? 'Tu as indiqué l’avoir vu jouer' : ''"
        @click="$emit('vote', nominee, '')"
      >Signaler, avec un motif</button>
      <button type="button" class="tool-btn tool-btn--sm" :aria-expanded="threadOpen" @click="threadOpen = !threadOpen">
        Discussion ({{ nominee.thread.length }})
      </button>
      <button type="button" class="tool-btn tool-btn--sm" :aria-expanded="historyOpen" @click="toggleHistory">
        Mois précédents
      </button>
      <ButtonRoyal v-if="nominee.eligibleExclusion" variant="danger" size="sm" @click="$emit('archive', nominee)">Archiver ce personnage</ButtonRoyal>
    </div>
    <p v-if="nominee.hasSeenActive && !nominee.hasVoted" class="tool-note">Tu as indiqué l’avoir vu jouer : tu ne peux plus le signaler ce mois-ci.</p>
    <p v-if="nominee.eligibleExclusion" class="gn-exclusion">
      ⚠️ Retenu {{ nominee.flagsRecent }} fois sur les {{ exclusionRounds }} derniers mois : exclusion à discuter.
    </p>

    <GhostThread
      v-if="threadOpen"
      :thread="nominee.thread"
      :pseudo="nominee.pseudo"
      :has-voted="nominee.hasVoted"
      :has-seen-active="nominee.hasSeenActive"
      :can-moderate="canModerate"
      :busy="busy"
      @reply="(payload) => $emit('reply', nominee, payload)"
      @delete="(id) => $emit('delete-comment', nominee, id)"
      @delete-vote="(entry) => $emit('delete-vote', nominee, entry)"
    />

    <div v-if="historyOpen" class="gn-history">
      <p v-if="historyError" class="tool-muted">
        L’historique n’a pas pu être chargé.
        <button type="button" class="tool-btn tool-btn--sm" @click="loadHistory">Réessayer</button>
      </p>
      <p v-else-if="!history" class="tool-muted">Chargement…</p>
      <p v-else-if="!history.rounds.length" class="tool-muted">Jamais signalé les mois précédents.</p>
      <ul v-else class="gn-history-list">
        <li v-for="r in history.rounds" :key="r.roundId">
          <strong>{{ monthName(r.openedAt) }}</strong>
          <span :class="r.thresholdReached ? 'gn-retained' : 'tool-muted'">
            {{ r.thresholdReached ? 'Retenu par les leads' : 'Pas retenu' }} ({{ r.retained }} sur {{ r.threshold }})
          </span>
          <ul class="gn-history-reasons">
            <li v-for="(v, i) in r.votes" :key="i"><strong>{{ v.author }}</strong> : {{ v.reason || 'sans motif' }}</li>
          </ul>
        </li>
      </ul>
    </div>
  </FramePanel>
</template>

<script setup>
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, ref } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import GhostThread from '@/components/ghost/GhostThread.vue';
import { getClassIcon } from '@/config/classIcons';
import { getRankVisual } from '@/utils/rankTiers';
import { seniorityDays, formatDuration } from '@/utils/seniority';
import { parseLocalDate } from '@/utils/dashboardFormat';
import { fetchGhostHistory } from '@/services/ghostApi';

// Un membre signalé dans la manche en cours (spec 05 § 3) : identité, barre « n / seuil »,
// mon signalement, fil de discussion et historique des manches, chargé à la demande.
const props = defineProps({
  nominee: { type: Object, required: true },
  threshold: { type: Number, default: 0 },
  exclusionRounds: { type: Number, default: 3 },
  canModerate: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
});
defineEmits(['vote', 'unvote', 'reply', 'delete-comment', 'delete-vote', 'archive']);

const plural = (n) => (n > 1 ? 's' : '');
const rankImg = computed(() => (props.nominee.rank ? getRankVisual(props.nominee.rank).img : null));
const seniority = computed(() => {
  const d = seniorityDays(props.nominee.recruitedAt);
  return d == null ? '' : formatDuration(d);
});
const retained = computed(() => props.threshold > 0 && props.nominee.retained >= props.threshold);
const percent = computed(() => (props.threshold ? Math.min(100, (props.nominee.retained / props.threshold) * 100) : 0));
const myReason = computed(() => props.nominee.thread.find((e) => e.kind === 'vote' && e.mine)?.text || '');

const threadOpen = ref(false);
const historyOpen = ref(false);
const history = ref(null);
const historyError = ref(false);
async function loadHistory() {
  historyError.value = false;
  try {
    history.value = await fetchGhostHistory(props.nominee.id);
  } catch {
    historyError.value = true;
  }
}
function toggleHistory() {
  historyOpen.value = !historyOpen.value;
  if (historyOpen.value && !history.value) loadHistory();
}
function monthName(value) {
  const d = parseLocalDate(value);
  return d ? new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(d) : '';
}
</script>

<style scoped>
.gn { display: flex; flex-direction: column; gap: 10px; padding: 18px 20px; }
.gn-top { display: flex; gap: 14px; align-items: flex-start; }
.gn-portrait { flex: none; width: 64px; height: 64px; border-radius: 50%; border: 2px solid var(--er-gold); object-fit: cover; background: var(--er-panel-2); }
.gn-id { flex: 1; min-width: 0; }
.gn-name { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; }
.gn-meta { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin: 2px 0 0; font-size: 14px; }
.gn-flag { flex: none; }
.gn-bar-wrap { display: flex; align-items: center; gap: 10px; }
.gn-bar { flex: 1; height: 10px; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .35); }
.gn-bar-fill { display: block; height: 100%; background: linear-gradient(90deg, var(--er-red), var(--er-gold)); transition: width .25s; }
.gn-bar-fill.is-reached { background: var(--er-red-bright); }
.gn-bar-count { font-weight: 700; color: var(--er-gold-light); white-space: nowrap; }
.gn-bar-count.is-reached { color: var(--er-text); }
.gn-state { margin: 0; font-size: 15px; }
.gn-retained { color: var(--er-gold-pale); font-weight: 700; }
.gn-mine { display: flex; flex-direction: column; gap: 4px; padding: 10px 12px; border-left: 3px solid var(--er-red-bright); background: rgba(0, 0, 0, .22); }
.gn-mine-text { margin: 0; white-space: pre-line; }
.gn-actions { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
.gn-exclusion { margin: 0; padding: 8px 12px; border-left: 3px solid var(--er-red-bright); background: color-mix(in srgb, var(--er-red) 22%, transparent); font-size: 15px; }
.gn-history { padding-top: 6px; border-top: 1px solid var(--er-line-soft); }
.gn-history-list { display: flex; flex-direction: column; gap: 10px; margin: 0; padding: 0; list-style: none; }
.gn-history-list > li { display: flex; flex-direction: column; gap: 2px; }
.gn-history-list > li > strong { text-transform: capitalize; }
.gn-history-reasons { margin: 2px 0 0; padding-left: 18px; font-size: 14px; color: var(--er-text-soft); }
@media (prefers-reduced-motion: reduce) { .gn-bar-fill { transition: none; } }
@media (max-width: 600px) {
  .gn { padding: 16px 14px; }
  .gn-portrait { width: 52px; height: 52px; }
  .gn-actions > * { flex: 1 1 auto; }
}
</style>
