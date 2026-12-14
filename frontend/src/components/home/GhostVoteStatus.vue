<template>
  <DashCard :title="ghost ? `La Veille · manche ${ofMonth(ghost.openedAt)}` : 'La Veille'" :loading="loading">
    <template #icon>
      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 10h.01M15 10h.01M12 2a8 8 0 00-8 8v12l3-3 2.5 3L12 19l2.5 3L17 19l3 3V10a8 8 0 00-8-8z" /></svg>
    </template>
    <template #action>
      <RouterLink to="/veille" class="gs-link">Ouvrir la page →</RouterLink>
    </template>

    <p v-if="!ghost" class="dash-empty">Aucune manche en cours.</p>

    <template v-else>
      <!-- Les règles du mois, en clair -->
      <div class="gs-facts">
        <div class="gs-fact">
          <span class="gs-fact-label">Fin de la manche</span>
          <span class="gs-fact-value">{{ longDate(ghost.closesOn) }}</span>
          <span class="gs-fact-sub">{{ daysLeftText }}</span>
        </div>
        <div class="gs-fact">
          <span class="gs-fact-label">Pour être retenu</span>
          <span class="gs-fact-value">{{ ghost.threshold }} signalement{{ ghost.threshold > 1 ? 's' : '' }}</span>
          <span class="gs-fact-sub">{{ ruleLabel(ghost.thresholdPercent) }} des {{ ghost.eligibleVoters }} leads · un « vu jouer » en annule un</span>
        </div>
        <div class="gs-fact">
          <span class="gs-fact-label">Participation</span>
          <span class="gs-fact-value">{{ ghost.participants }} lead{{ ghost.participants > 1 ? 's' : '' }} sur {{ ghost.eligibleVoters }}</span>
          <PeopleDots :kept="ghost.participants" :total="ghost.eligibleVoters" size="sm" />
        </div>
      </div>

      <!-- Ce que l'on attend de moi -->
      <div class="gs-me" :class="meTone">
        <span class="gs-me-icon" aria-hidden="true">{{ meIcon }}</span>
        <span>{{ meSentence }}</span>
      </div>

      <!-- Qui est signalé ce mois-ci -->
      <h3 class="gs-heading">
        Signalés ce mois-ci · {{ ghost.nominees.length }}
        <template v-if="ghost.retainedCount"> · {{ ghost.retainedCount }} retenu{{ ghost.retainedCount > 1 ? 's' : '' }}</template>
      </h3>
      <p v-if="!ghost.nominees.length" class="dash-empty">Personne n'est signalé pour l'instant.</p>
      <ul v-else class="gs-list">
        <li v-for="n in ghost.nominees" :key="n.id">
          <RouterLink to="/veille" class="gs-row">
            <img :src="getClassIcon(n.class, n)" alt="" class="gs-icon" />
            <div class="gs-who">
              <span class="gs-name">
                {{ n.pseudo }}
                <span v-if="!n.iParticipated" class="gs-await">votre avis est attendu</span>
              </span>
              <span v-if="n.lastEntry" class="gs-last">
                <strong>{{ n.lastEntry.author }}</strong> {{ entryVerb(n.lastEntry.kind) }}
                <template v-if="n.lastEntry.text"> : « {{ n.lastEntry.text }} »</template>
                · {{ relativeDay(n.lastEntry.createdAt) }}
              </span>
            </div>
            <div class="gs-status">
              <span v-if="n.reached" class="gs-chip gs-chip--retained">Retenu</span>
              <span v-else class="gs-chip">{{ n.retained }} sur {{ ghost.threshold }}</span>
              <span class="gs-status-sub">
                <template v-if="n.seenActiveCount">👋 {{ n.seenActiveCount }} vu jouer · </template>
                💬 {{ n.messages }}
              </span>
            </div>
          </RouterLink>
        </li>
      </ul>

      <!-- Décisions à prendre -->
      <div v-if="ghost.toExclude.length" class="gs-exclude">
        <h3 class="gs-heading gs-heading--alert">⚠️ Exclusion à discuter · retenus {{ ghost.exclusionRule.flags }} fois sur les {{ ghost.exclusionRule.rounds }} derniers mois</h3>
        <div class="gs-exclude-list">
          <RouterLink v-for="m in ghost.toExclude" :key="m.id" to="/veille" class="gs-exclude-chip">
            <img :src="getClassIcon(m.class, m)" alt="" class="gs-icon gs-icon--sm" />
            {{ m.pseudo }}
          </RouterLink>
        </div>
      </div>
    </template>
  </DashCard>
</template>

<script setup>
import { computed } from 'vue';
import DashCard from './DashCard.vue';
import PeopleDots from './PeopleDots.vue';
import { getClassIcon } from '@/config/classIcons';
import { parseLocalDate, relativeDay } from '@/utils/dashboardFormat';

const props = defineProps({
  ghost: { type: Object, default: null },
  loading: { type: Boolean, default: false },
});

const monthFormatter = new Intl.DateTimeFormat('fr-FR', { month: 'long' });

function ofMonth(value) {
  const month = monthFormatter.format(parseLocalDate(value));
  return /^[aeiouy]/i.test(month) ? `d'${month}` : `de ${month}`;
}

function longDate(value) {
  const d = parseLocalDate(value);
  return `${d.getDate() === 1 ? '1er' : d.getDate()} ${monthFormatter.format(d)}`;
}

const ruleLabel = (percent) => ({ 33: 'un tiers', 50: 'la moitié', 67: 'deux tiers' }[percent] || `${percent} %`);
const entryVerb = (kind) => ({ vote: 'a signalé', comment: 'a répondu', seen_active: "l'a vu jouer" }[kind] || '');

const daysLeftText = computed(() => {
  const d = props.ghost?.daysLeft ?? 0;
  if (d <= 1) return 'dernier jour pour donner son avis';
  return `encore ${d} jours pour donner son avis`;
});

// Ce que la carte demande à l'utilisateur, du plus urgent au plus calme.
const meState = computed(() => {
  const g = props.ghost;
  if (!g) return 'idle';
  if (g.awaitingMyOpinion > 0) return 'await';
  if (g.nominees.length && g.myVotes > 0) return 'voted';
  if (g.nominees.length) return 'done';
  return 'idle';
});

const meSentence = computed(() => {
  const g = props.ghost;
  switch (meState.value) {
    case 'await':
      return `Votre avis est attendu sur ${g.awaitingMyOpinion} membre${g.awaitingMyOpinion > 1 ? 's' : ''} : signalez-le, répondez dans la discussion ou indiquez l'avoir vu joutif.`;
    case 'voted':
      return `Vous avez signalé ${g.myVotes} membre${g.myVotes > 1 ? 's' : ''} ce mois-ci et donné votre avis sur tous les autres.`;
    case 'done':
      return 'Vous avez donné votre avis sur tous les membres signalés. Merci !';
    default:
      return "Personne n'est signalé : si un membre ne donne plus signe de vie, mettez-le sous veille depuis la page Veille ou sa fiche dans le registre.";
  }
});
const meIcon = computed(() => ({ await: '✋', voted: '✅', done: '✅', idle: '👀' }[meState.value]));
const meTone = computed(() => `gs-me--${meState.value}`);
</script>

<style scoped>
.gs-link {
  color: var(--link);
  font-weight: 500;
}

.gs-facts {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1rem;
  margin-bottom: 1rem;
}

.gs-fact {
  display: flex;
  flex-direction: column;
  gap: 0.15rem;
}

.gs-fact-label {
  font-family: ui-serif, Georgia, serif;
  font-size: 0.66rem;
  font-weight: 700;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--accent);
}

.gs-fact-value {
  font-size: 1.05rem;
  font-weight: 700;
  color: var(--text);
}

.gs-fact-sub {
  font-size: 0.75rem;
  color: var(--text-muted);
}

.gs-me {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  margin-bottom: 1rem;
  padding: 0.7rem 0.9rem;
  border-radius: 0.75rem;
  font-size: 0.88rem;
  color: var(--text);
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
}

.gs-me--await {
  background-color: rgba(var(--accent-rgb), 0.12);
  border-color: rgba(var(--accent-rgb), 0.45);
  font-weight: 600;
}

.gs-me--voted,
.gs-me--done {
  background-color: rgba(34, 197, 94, 0.08);
  border-color: rgba(34, 197, 94, 0.3);
}

.gs-me-icon {
  font-size: 1.05rem;
  line-height: 1.2;
}

.gs-heading {
  margin: 0 0 0.5rem;
  font-family: ui-monospace, "SF Mono", Menlo, monospace;
  font-size: 0.66rem;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--text-muted);
}

.gs-heading--alert {
  color: var(--primary);
}

.gs-list {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
  margin: 0 0 1rem;
  padding: 0 0.25rem 0 0;
  list-style: none;
  max-height: 18rem;
  overflow-y: auto;
}

.gs-row {
  display: flex;
  align-items: center;
  gap: 0.7rem;
  padding: 0.5rem 0.6rem;
  border-radius: 0.6rem;
  transition: background-color 0.2s;
}

.gs-row:hover {
  background-color: rgba(var(--accent-rgb), 0.07);
}

.gs-icon {
  width: 1.9rem;
  height: 1.9rem;
  border-radius: 9999px;
  object-fit: cover;
  flex-shrink: 0;
}

.gs-icon--sm {
  width: 1.3rem;
  height: 1.3rem;
}

.gs-who {
  display: flex;
  flex: 1;
  min-width: 0;
  flex-direction: column;
}

.gs-name {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.9rem;
  font-weight: 600;
  color: var(--text);
}

.gs-await {
  padding: 0 0.45rem;
  border-radius: 9999px;
  font-size: 0.68rem;
  font-weight: 600;
  color: var(--accent);
  background-color: rgba(var(--accent-rgb), 0.14);
}

.gs-last {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
  font-size: 0.75rem;
  color: var(--text-muted);
}

.gs-status {
  display: flex;
  flex-shrink: 0;
  flex-direction: column;
  align-items: flex-end;
  gap: 0.15rem;
}

.gs-chip {
  padding: 0.1rem 0.55rem;
  border-radius: 9999px;
  font-size: 0.75rem;
  font-weight: 700;
  color: var(--text);
  background-color: var(--bg-muted);
  border: 1px solid var(--border);
  white-space: nowrap;
}

.gs-chip--retained {
  color: #fff;
  background-color: var(--primary);
  border-color: var(--primary);
}

.gs-status-sub {
  font-size: 0.7rem;
  color: var(--text-muted);
  white-space: nowrap;
}

.gs-exclude {
  padding-top: 0.75rem;
  border-top: 1px solid rgba(var(--primary-rgb), 0.2);
}

.gs-exclude-list {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}

.gs-exclude-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.2rem 0.65rem 0.2rem 0.25rem;
  border-radius: 9999px;
  font-size: 0.82rem;
  font-weight: 600;
  color: var(--primary);
  background-color: rgba(var(--primary-rgb), 0.1);
  border: 1px solid rgba(var(--primary-rgb), 0.3);
}

.dash-empty {
  margin: 0 0 0.75rem;
  font-size: 0.85rem;
  color: var(--text-muted);
}

@media (max-width: 768px) {
  .gs-facts {
    grid-template-columns: 1fr;
    gap: 0.6rem;
  }
}
</style>
