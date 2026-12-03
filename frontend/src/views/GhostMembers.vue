<template>
  <div class="min-h-screen">
    <Notification ref="notificationRef" />

    <div class="container mx-auto px-4 py-8">
      <!-- Page Header -->
      <div class="text-center mb-10">
        <div class="inline-flex items-center gap-2.5">
          <h1 class="text-4xl md:text-5xl font-serif font-bold brand-gradient-text mb-4">Membres Fantômes</h1>
          <span class="gh-page-beta-tag">Bêta</span>
        </div>
        <div class="w-24 h-1 rounded-full mx-auto" style="background-image: linear-gradient(90deg, var(--primary), var(--accent));"></div>
        <p class="text-theme-text-muted mt-4">Repérer ensemble les membres présents dans la guilde mais absents de sa vie</p>
      </div>

      <!-- Manche du mois -->
      <div class="glass-card rounded-2xl p-5 mb-6">
        <div class="flex flex-col md:flex-row md:items-start gap-4 md:justify-between">
          <div>
            <p class="text-xs font-bold uppercase tracking-wide text-theme-text-muted mb-1">
              Manche {{ round ? ofMonth(round.openedAt) : '' }}
            </p>
            <p v-if="round" class="text-theme-text">
              Un membre est retenu comme inactif quand
              <strong class="text-theme-primary">{{ round.threshold }} lead{{ round.threshold > 1 ? 's' : '' }}</strong>
              l'ont signalé ({{ ruleLabel(round.thresholdPercent) }} des {{ round.eligibleVoters }} leads).
            </p>
            <p v-if="round" class="text-sm text-theme-text-muted mt-1">
              Chaque « vu actif » annule un signalement. La manche se termine d'elle-même le {{ longDate(round.closesOn) }}.
            </p>
          </div>

          <div v-if="canConfigure" class="flex flex-wrap items-center gap-3">
            <label class="text-sm text-theme-text-muted flex items-center gap-2">
              Seuil
              <select
                v-model.number="percentDraft"
                :disabled="isSubmittingThreshold"
                class="bg-theme-bg-muted border border-theme-border text-theme-text rounded-lg px-2.5 py-1.5 text-sm"
                @change="submitThreshold"
              >
                <option :value="33">un tiers des leads</option>
                <option :value="50">la moitié des leads</option>
                <option :value="67">deux tiers des leads</option>
              </select>
            </label>
            <button
              @click="showCloseModal = true"
              class="px-4 py-2.5 bg-theme-primary hover:bg-theme-primary-hover text-white font-semibold text-sm rounded-xl transition-all duration-200 shadow-sm hover:shadow-md whitespace-nowrap"
            >
              Clôturer maintenant
            </button>
          </div>
        </div>
      </div>

      <!-- Recherche / nomination -->
      <div class="glass-card rounded-2xl p-5 mb-6">
        <label class="block text-sm font-medium text-theme-text mb-2">Signaler un membre</label>
        <input
          type="text"
          v-model="nominateSearchQuery"
          placeholder="Rechercher un pseudo..."
          class="w-full bg-theme-bg-muted border border-theme-border text-theme-text rounded-xl px-3 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-theme-primary focus:border-theme-primary transition-all duration-200 mb-2"
        />
        <p class="text-xs text-theme-text-muted">
          Les recrues du dernier mois n'apparaissent pas : elles sont suivies dans « Recrues à surveiller » du dashboard recrutement.
        </p>
        <div v-if="nominateSearchQuery" class="gh-picklist mt-2">
          <button
            v-for="character in filteredCharactersToNominate"
            :key="character.id"
            type="button"
            @click="openVoteModal(character)"
            class="gh-pick-option"
          >
            <img :src="getClassIcon(character.class)" :alt="`Classe ${character.class}`" class="gh-pick-icon" />
            <span>{{ character.pseudo }} <span class="text-theme-text-muted">— {{ character.rank?.name }}</span></span>
          </button>
          <p v-if="filteredCharactersToNominate.length === 0" class="text-sm text-theme-text-muted px-2 py-3">Aucun membre correspondant</p>
        </div>
      </div>

      <!-- Membres signalés ce mois-ci -->
      <div v-if="nominees.length === 0" class="glass-card rounded-2xl text-center py-16 text-theme-text-muted">
        <p class="text-lg font-medium mb-1">Personne n'a été signalé ce mois-ci</p>
        <p class="text-sm">Utilisez la recherche ci-dessus, ou le bouton « Signaler comme fantôme » sur la page Membres</p>
      </div>

      <div v-else class="grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 gap-6">
        <div v-for="nominee in paginatedNominees" :key="nominee.id" class="glass-card gh-fiche rounded-2xl p-5">
          <span
            v-if="nominee.eligibleExclusion"
            class="gh-fiche-exclusion-pastille"
            :title="`Retenu ${nominee.flagsRecent} fois sur les ${exclusionRounds} dernières manches`"
          >
            ⚠️ à exclure ?
          </span>

          <div class="fiche-portrait-wrap">
            <span class="portrait-ring w-20 h-20">
              <img :src="getClassIcon(nominee.class)" :alt="`Classe ${nominee.class}`" />
            </span>
            <span class="fiche-rank-pill"><RankBadge :rank="nominee.rank" size="sm" /></span>
          </div>

          <h3 class="fiche-name">{{ nominee.pseudo }}</h3>

          <div class="fiche-tiles">
            <div class="fiche-tile">
              <span class="l">Recruteur</span>
              <span class="v">{{ nominee.recruiter?.pseudo || '—' }}</span>
            </div>
            <div class="fiche-tile">
              <span class="l">Mules</span>
              <span class="v">{{ nominee.mulesCount }}</span>
            </div>
            <button
              v-if="!nominee.hasVoted"
              @click="openVoteModal(nominee)"
              class="fiche-tile gh-vote-tile"
              :disabled="nominee.hasSeenActive"
              :title="nominee.hasSeenActive ? 'Vous avez indiqué l\'avoir vu actif' : 'Signaler ce membre'"
            >
              <span class="l">Signaler</span>
              <span class="v gh-vote-tile-value">👻</span>
            </button>
            <div v-else class="fiche-tile gh-vote-tile gh-vote-tile--active">
              <span class="l">Mon signalement</span>
              <span class="gh-my-vote-actions">
                <button type="button" @click="openVoteModal(nominee, myReason(nominee))">Modifier</button>
                <button type="button" @click="unvote(nominee)">Retirer</button>
              </span>
            </div>
          </div>

          <!-- Où en est-il par rapport au seuil -->
          <div class="w-full">
            <div class="gh-progress">
              <div
                class="gh-progress-fill"
                :class="{ 'gh-progress-fill--reached': isRetained(nominee) }"
                :style="{ width: progressPercent(nominee) + '%' }"
              ></div>
            </div>
            <p class="gh-progress-label">
              <template v-if="isRetained(nominee)">
                <span class="text-theme-primary font-semibold">Retenu comme inactif ce mois-ci</span>
              </template>
              <template v-else>
                {{ nominee.retained }} signalement{{ nominee.retained > 1 ? 's' : '' }} sur {{ round?.threshold }} nécessaires
              </template>
              <span v-if="nominee.seenActiveCount" class="block text-xs text-theme-text-muted">
                {{ nominee.voteCount }} signalement{{ nominee.voteCount > 1 ? 's' : '' }},
                {{ nominee.seenActiveCount }} lead{{ nominee.seenActiveCount > 1 ? 's l\'ont' : ' l\'a' }} vu actif
              </span>
            </p>
          </div>

          <div v-if="nominee.eligibleExclusion" class="gh-exclusion-banner w-full">
            <span>⚠️ Retenu {{ nominee.flagsRecent }} fois sur les {{ exclusionRounds }} derniers mois — à exclure ?</span>
            <button @click="openArchiveModal(nominee)" class="gh-exclusion-action">Archiver ce personnage</button>
          </div>

          <!-- Discussion entre leads, à leur rythme -->
          <div class="w-full gh-thread-wrap">
            <span class="gh-voters-label">Discussion</span>
            <GhostThread
              :thread="nominee.thread"
              :pseudo="nominee.pseudo"
              :has-voted="nominee.hasVoted"
              :has-seen-active="nominee.hasSeenActive"
              :can-moderate="canConfigure"
              :busy="busyIds.has(nominee.id)"
              @reply="(payload) => reply(nominee, payload)"
              @delete="(commentId) => deleteComment(nominee, commentId)"
            />
          </div>

          <button class="gh-history-toggle" @click="toggleHistory(nominee.id)">
            {{ expandedHistory[nominee.id] ? 'Masquer les mois précédents ▲' : 'Voir les mois précédents ▼' }}
          </button>

          <div v-if="expandedHistory[nominee.id]" class="gh-history w-full text-left">
            <p v-if="!historyByCharacter[nominee.id]" class="text-sm text-theme-text-muted">Chargement…</p>
            <p v-else-if="historyByCharacter[nominee.id].rounds.length === 0" class="text-sm text-theme-text-muted">
              Jamais signalé les mois précédents.
            </p>
            <div v-else class="space-y-3">
              <div v-for="pastRound in historyByCharacter[nominee.id].rounds" :key="pastRound.roundId" class="gh-history-row gh-history-row--stacked">
                <span class="gh-history-date">{{ monthName(pastRound.openedAt) }}</span>
                <span :class="pastRound.thresholdReached ? 'text-theme-primary font-semibold' : 'text-theme-text-muted'">
                  {{ pastRound.thresholdReached ? 'Retenu comme inactif' : 'Pas retenu' }}
                  ({{ pastRound.retained }} sur {{ pastRound.threshold }})
                </span>
                <ul class="gh-history-reasons">
                  <li v-for="(v, i) in pastRound.votes" :key="i"><strong>{{ v.author }}</strong> : {{ v.reason || 'sans motif' }}</li>
                </ul>
              </div>
            </div>
          </div>
        </div>
      </div>

      <Pagination :page="currentPage" :total-pages="totalPages" @update:page="currentPage = $event" />

      <!-- Registre : qui a déjà été signalé -->
      <div class="glass-card rounded-2xl p-5 mt-8 mb-6">
        <h2 class="text-lg font-serif font-bold text-theme-primary mb-1">Registre des membres signalés</h2>
        <p class="text-sm text-theme-text-muted mb-4">
          Tous les membres déjà signalés. « À exclure » : retenus au moins {{ exclusionFlags }} fois sur les {{ exclusionRounds }} derniers mois.
        </p>

        <div v-if="registry.length === 0" class="text-center py-8 text-theme-text-muted text-sm">
          Personne n'a encore été signalé.
        </div>
        <div v-else class="gh-registry">
          <div
            v-for="entry in registry"
            :key="entry.id"
            class="gh-registry-row"
            :class="{ 'gh-registry-row--archived': entry.isArchived }"
          >
            <img :src="getClassIcon(entry.class)" :alt="`Classe ${entry.class}`" class="gh-registry-icon" />

            <div class="gh-registry-identity">
              <span class="gh-registry-pseudo">{{ entry.pseudo }}</span>
              <RankBadge :rank="entry.rank" size="sm" />
            </div>

            <div class="gh-col">
              <span class="gh-col-label">{{ exclusionRounds }} derniers mois</span>
              <span class="gh-col-value" :class="{ 'gh-col-value--reached': entry.flagsRecent > 0 }">
                {{ entry.flagsRecent ? `retenu ${entry.flagsRecent} fois` : '—' }}
              </span>
            </div>

            <div class="gh-col">
              <span class="gh-col-label">Depuis toujours</span>
              <span class="gh-col-value">{{ entry.flagsTotal ? `${entry.flagsTotal} fois` : '—' }}</span>
            </div>

            <div class="gh-col">
              <span class="gh-col-label">Ce mois-ci</span>
              <span class="gh-col-value">{{ entry.currentRoundRetained ? `${entry.currentRoundRetained} signalement${entry.currentRoundRetained > 1 ? 's' : ''}` : '—' }}</span>
            </div>

            <div class="gh-registry-status">
              <span v-if="entry.isArchived" class="meta-chip">Déjà parti</span>
              <span v-else-if="entry.eligibleExclusion" class="gh-registry-badge gh-registry-badge--exclusion">⚠️ À exclure</span>
              <span v-else-if="entry.flagsRecent >= 1" class="gh-registry-badge gh-registry-badge--warning">À surveiller</span>
              <span v-else class="text-theme-text-muted text-xs">—</span>
            </div>

            <button
              v-if="entry.eligibleExclusion && !entry.isArchived"
              @click="openArchiveModal(entry)"
              class="gh-exclusion-action"
            >
              Archiver
            </button>
          </div>
        </div>
      </div>

      <!-- Manches précédentes -->
      <div class="glass-card rounded-2xl p-5 mb-6">
        <h2 class="text-lg font-serif font-bold text-theme-primary mb-1">Manches précédentes</h2>
        <p class="text-sm text-theme-text-muted mb-4">Qui a été retenu comme inactif, mois par mois.</p>

        <div v-if="closedRounds.length === 0" class="text-center py-8 text-theme-text-muted text-sm">
          Aucune manche terminée pour l'instant.
        </div>
        <div v-else class="space-y-2">
          <div v-for="closedRound in closedRounds" :key="closedRound.id" class="gh-round-row">
            <button class="gh-round-header" @click="toggleRoundExpand(closedRound.id)">
              <span class="font-semibold">{{ monthName(closedRound.openedAt) }}</span>
              <span class="text-theme-text-muted text-sm">
                {{ closedRound.nomineeCount }} membre{{ closedRound.nomineeCount > 1 ? 's' : '' }} signalé{{ closedRound.nomineeCount > 1 ? 's' : '' }}
                · {{ closedRound.reachedThresholdCount }} retenu{{ closedRound.reachedThresholdCount > 1 ? 's' : '' }}
                · terminée le {{ longDate(closedRound.closedAt) }}{{ closedRound.autoClosed ? ' (automatiquement)' : '' }}
              </span>
              <span class="gh-chevron">{{ expandedRounds[closedRound.id] ? '−' : '+' }}</span>
            </button>
            <div v-if="expandedRounds[closedRound.id]" class="gh-round-detail">
              <p v-if="closedRound.reachedThreshold.length === 0" class="text-sm text-theme-text-muted">Personne n'a été retenu ce mois-là.</p>
              <div v-else class="flex flex-wrap gap-2">
                <span v-for="c in closedRound.reachedThreshold" :key="c.characterId" class="meta-chip">{{ c.pseudo }}</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <VoteReasonModal
      :show="voteModal.show"
      :pseudo="voteModal.character?.pseudo || ''"
      :initial-reason="voteModal.initialReason"
      :busy="voteModal.busy"
      :error="voteModal.error"
      @submit="submitVote"
      @cancel="voteModal.show = false"
    />

    <ConfirmModal
      :show="showCloseModal"
      title="Clôturer la manche maintenant"
      :message="closeConfirmMessage"
      confirmText="Clôturer"
      :busy="isClosingRound"
      @confirm="confirmClose"
      @cancel="showCloseModal = false"
    />

    <ConfirmModal
      :show="showArchiveModal"
      title="Archiver ce personnage"
      :message="characterToArchive ? `Voulez-vous archiver ${characterToArchive.pseudo} ?` : ''"
      confirmText="Archiver"
      :busy="isArchiving"
      @confirm="confirmArchive"
      @cancel="showArchiveModal = false"
    />
  </div>
</template>

<script>
import axios from '@/config/axios';
import Notification from '@/components/NotificationCenter.vue';
import ConfirmModal from '@/components/ConfirmModal.vue';
import Pagination from '@/components/Pagination.vue';
import RankBadge from '@/components/RankBadge.vue';
import VoteReasonModal from '@/components/ghost/VoteReasonModal.vue';
import GhostThread from '@/components/ghost/GhostThread.vue';
import { getClassIcon } from '@/config/classIcons';
import { useAuthStore } from '@/stores/authStore';
import { parseLocalDate } from '@/utils/dashboardFormat';
import {
  fetchCurrentGhostRound,
  voteGhost,
  unvoteGhost,
  addGhostComment,
  deleteGhostComment,
  updateGhostThreshold,
  closeGhostRound,
  fetchGhostHistory,
  fetchGhostRegistry,
  fetchGhostRounds,
  ghostErrorMessage,
} from '@/services/ghostApi';

const API_URL = import.meta.env.VITE_API_URL;
// Même délai que le serveur (RecruitmentQueries::WATCH_DAYS) : les recrues plus jeunes ne se signalent pas.
const RECENT_RECRUIT_DAYS = 30;

export default {
  components: {
    Notification,
    ConfirmModal,
    Pagination,
    RankBadge,
    VoteReasonModal,
    GhostThread,
  },
  setup() {
    const authStore = useAuthStore();
    return { authStore };
  },
  data() {
    return {
      round: null,
      canConfigure: false,
      nominees: [],
      allCharacters: [],
      nominateSearchQuery: '',
      percentDraft: 50,
      isSubmittingThreshold: false,
      isClosingRound: false,
      isArchiving: false,
      showCloseModal: false,
      expandedHistory: {},
      historyByCharacter: {},
      showArchiveModal: false,
      characterToArchive: null,
      currentPage: 1,
      pageSize: 24,
      registry: [],
      closedRounds: [],
      expandedRounds: {},
      busyIds: new Set(),
      voteModal: { show: false, character: null, initialReason: '', busy: false, error: '' },
    };
  },
  computed: {
    exclusionFlags() {
      return this.round?.exclusionRule?.flags ?? 2;
    },
    exclusionRounds() {
      return this.round?.exclusionRule?.rounds ?? 3;
    },
    nominatedIds() {
      return new Set(this.nominees.map(n => n.id));
    },
    myCharacterId() {
      return this.authStore.user?.character?.id ?? this.authStore.user?.characterId ?? null;
    },
    filteredCharactersToNominate() {
      const query = this.nominateSearchQuery.trim().toLowerCase();
      const limit = new Date();
      limit.setDate(limit.getDate() - RECENT_RECRUIT_DAYS);
      return this.allCharacters
        .filter(c => !c.isArchived && !this.nominatedIds.has(c.id) && c.id !== this.myCharacterId)
        .filter(c => !c.createdAt || parseLocalDate(c.createdAt) <= limit)
        .filter(c => c.pseudo.toLowerCase().includes(query))
        .slice(0, 20);
    },
    totalPages() {
      return Math.max(1, Math.ceil(this.nominees.length / this.pageSize));
    },
    paginatedNominees() {
      const start = (this.currentPage - 1) * this.pageSize;
      return this.nominees.slice(start, start + this.pageSize);
    },
    closeConfirmMessage() {
      if (!this.round) return '';
      const retained = this.nominees.filter(n => this.isRetained(n));
      if (retained.length === 0) {
        return "Personne n'est retenu comme inactif pour l'instant. Une nouvelle manche démarrera aussitôt.";
      }
      const names = retained.map(n => n.pseudo).join(', ');
      return `${retained.length} membre(s) seront retenus comme inactifs pour cette manche : ${names}. Une nouvelle manche démarrera aussitôt.`;
    },
  },
  methods: {
    getClassIcon,
    // « novembre 2026 »
    monthName(dateString) {
      const d = parseLocalDate(dateString);
      return d ? new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' }).format(d) : '';
    },
    // « de novembre 2026 » / « d'octobre 2026 »
    ofMonth(dateString) {
      const m = this.monthName(dateString);
      return /^[aeiouy]/i.test(m) ? `d'${m}` : `de ${m}`;
    },
    longDate(dateString) {
      const d = parseLocalDate(dateString);
      if (!d) return '—';
      const month = new Intl.DateTimeFormat('fr-FR', { month: 'long' }).format(d);
      return `${d.getDate() === 1 ? '1er' : d.getDate()} ${month}`;
    },
    ruleLabel(percent) {
      return { 33: 'un tiers', 50: 'la moitié', 67: 'deux tiers' }[percent] || `${percent} %`;
    },
    isRetained(nominee) {
      return !!this.round && nominee.retained >= this.round.threshold;
    },
    progressPercent(nominee) {
      if (!this.round?.threshold) return 0;
      return Math.min(100, (nominee.retained / this.round.threshold) * 100);
    },
    myReason(nominee) {
      return nominee.thread.find(e => e.kind === 'vote' && e.mine)?.text || '';
    },
    notify(message, type) {
      this.$refs.notificationRef.showNotification(message, type);
    },
    upsertNominee(state) {
      if (!state || !state.thread) return;
      const index = this.nominees.findIndex(n => n.id === state.id);
      if (state.voteCount === 0) {
        if (index !== -1) this.nominees.splice(index, 1);
        return;
      }
      if (index === -1) this.nominees.unshift(state);
      else this.nominees[index] = state;
    },
    async fetchRound() {
      try {
        const data = await fetchCurrentGhostRound();
        this.round = data.round;
        this.nominees = data.nominees;
        this.canConfigure = data.canConfigure;
        this.percentDraft = data.round.thresholdPercent;
      } catch (error) {
        console.error('Error fetching ghost round:', error.response?.data || error.message);
        this.notify('Erreur lors du chargement de la manche en cours.', 'error');
      }
    },
    async fetchRegistry() {
      try {
        this.registry = await fetchGhostRegistry();
      } catch (error) {
        console.error('Error fetching ghost registry:', error.response?.data || error.message);
      }
    },
    async fetchClosedRounds() {
      try {
        this.closedRounds = await fetchGhostRounds();
      } catch (error) {
        console.error('Error fetching ghost rounds:', error.response?.data || error.message);
      }
    },
    toggleRoundExpand(roundId) {
      this.expandedRounds[roundId] = !this.expandedRounds[roundId];
    },
    async fetchCharacters() {
      try {
        const response = await axios.get(`${API_URL}/characters/`);
        this.allCharacters = response.data;
      } catch (error) {
        console.error('Error fetching characters:', error.response?.data || error.message);
      }
    },
    openVoteModal(character, initialReason = '') {
      this.voteModal = { show: true, character, initialReason, busy: false, error: '' };
    },
    async submitVote(reason) {
      const character = this.voteModal.character;
      this.voteModal.busy = true;
      this.voteModal.error = '';
      try {
        this.upsertNominee(await voteGhost(character.id, reason));
        this.voteModal.show = false;
        this.nominateSearchQuery = '';
        this.notify(this.voteModal.initialReason ? 'Signalement modifié.' : `${character.pseudo} signalé comme inactif.`);
        this.fetchRegistry();
      } catch (error) {
        this.voteModal.error = ghostErrorMessage(error, 'Le signalement n\'a pas pu être enregistré.');
      } finally {
        this.voteModal.busy = false;
      }
    },
    async unvote(nominee) {
      try {
        this.upsertNominee(await unvoteGhost(nominee.id));
        this.notify('Signalement retiré.');
        this.fetchRegistry();
      } catch (error) {
        this.notify(ghostErrorMessage(error, 'Erreur lors du retrait du signalement.'), 'error');
      }
    },
    async reply(nominee, { kind, body, done }) {
      this.busyIds = new Set(this.busyIds).add(nominee.id);
      try {
        this.upsertNominee(await addGhostComment(nominee.id, body, kind));
        done();
        if (kind === 'seen_active') this.notify('Merci : un signalement est annulé.');
      } catch (error) {
        this.notify(ghostErrorMessage(error, 'Le message n\'a pas pu être envoyé.'), 'error');
      } finally {
        const next = new Set(this.busyIds);
        next.delete(nominee.id);
        this.busyIds = next;
      }
    },
    async deleteComment(nominee, commentId) {
      try {
        this.upsertNominee(await deleteGhostComment(commentId));
      } catch (error) {
        this.notify(ghostErrorMessage(error, 'Le message n\'a pas pu être supprimé.'), 'error');
      }
    },
    async submitThreshold() {
      this.isSubmittingThreshold = true;
      try {
        this.round = await updateGhostThreshold(this.percentDraft);
        this.notify('Règle du seuil mise à jour.');
      } catch (error) {
        this.percentDraft = this.round?.thresholdPercent ?? 50;
        this.notify(ghostErrorMessage(error, 'Erreur lors de la mise à jour du seuil.'), 'error');
      } finally {
        this.isSubmittingThreshold = false;
      }
    },
    async confirmClose() {
      if (this.isClosingRound) return;
      this.isClosingRound = true;
      try {
        const result = await closeGhostRound(this.round?.id);
        this.round = result.newRound;
        this.nominees = [];
        this.expandedHistory = {};
        this.historyByCharacter = {};
        this.showCloseModal = false;
        const count = result.reachedThreshold.length;
        this.notify(count > 0
          ? `Manche clôturée : ${count} membre(s) retenu(s) comme inactif(s).`
          : "Manche clôturée : personne n'a été retenu.");
        await Promise.all([this.fetchRegistry(), this.fetchClosedRounds()]);
      } catch (error) {
        this.notify(ghostErrorMessage(error, 'Erreur lors de la clôture.'), 'error');
        if (error.response?.status === 409) {
          this.showCloseModal = false;
          await this.fetchRound();
        }
      } finally {
        this.isClosingRound = false;
      }
    },
    async toggleHistory(characterId) {
      this.expandedHistory[characterId] = !this.expandedHistory[characterId];
      if (this.expandedHistory[characterId] && !this.historyByCharacter[characterId]) {
        try {
          this.historyByCharacter[characterId] = await fetchGhostHistory(characterId);
        } catch (error) {
          console.error('Error fetching ghost history:', error.response?.data || error.message);
        }
      }
    },
    openArchiveModal(nominee) {
      this.characterToArchive = nominee;
      this.showArchiveModal = true;
    },
    async confirmArchive() {
      if (!this.characterToArchive || this.isArchiving) return;
      this.isArchiving = true;
      try {
        await axios.put(`${API_URL}/characters/${this.characterToArchive.id}/archive`, { isArchived: true });
        this.nominees = this.nominees.filter(n => n.id !== this.characterToArchive.id);
        const registryEntry = this.registry.find(entry => entry.id === this.characterToArchive.id);
        if (registryEntry) registryEntry.isArchived = true;
        this.notify(`${this.characterToArchive.pseudo} a bien été archivé.`);
      } catch (error) {
        console.error('Error archiving character:', error.response?.data || error.message);
        this.notify('Erreur lors de l\'archivage.', 'error');
      } finally {
        this.showArchiveModal = false;
        this.characterToArchive = null;
        this.isArchiving = false;
      }
    },
  },
  async mounted() {
    await this.fetchRound();
    await Promise.all([this.fetchCharacters(), this.fetchRegistry(), this.fetchClosedRounds()]);
  },
};
</script>

<style scoped>
.gh-my-vote-actions {
  display: flex;
  gap: 0.5rem;
  justify-content: center;
  font-size: 0.75rem;
}

.gh-my-vote-actions button {
  text-decoration: underline;
  background: none;
  border: 0;
  color: inherit;
  cursor: pointer;
}

.gh-thread-wrap {
  margin-top: 0.25rem;
}

.gh-history-row--stacked {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 0.2rem;
}

.gh-history-reasons {
  margin: 0.2rem 0 0;
  padding-left: 1rem;
  font-size: 0.78rem;
  color: var(--text-muted);
  list-style: disc;
}

.gh-page-beta-tag {
  display: inline-flex;
  align-items: center;
  padding: 0.15rem 0.6rem;
  border-radius: 9999px;
  border: 1px solid rgba(var(--accent-rgb), 0.4);
  color: var(--accent);
  font-size: 0.7rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  white-space: nowrap;
  transform: translateY(-0.3rem);
}

.gh-picklist {
  max-height: 14rem;
  overflow-y: auto;
  border: 1px solid var(--border);
  border-radius: 0.65rem;
  padding: 0.35rem;
}
.gh-pick-option {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.6rem;
  padding: 0.5rem 0.6rem;
  border-radius: 0.5rem;
  font-size: 0.85rem;
  color: var(--text);
  text-align: left;
  transition: background-color 0.2s;
}
.gh-pick-option:hover {
  background-color: rgba(var(--primary-rgb), 0.08);
}
.gh-pick-icon {
  width: 1.75rem;
  height: 1.75rem;
  border-radius: 0.4rem;
  border: 1px solid var(--border);
  object-fit: cover;
  flex-shrink: 0;
}

/* ---------- Carte façon fiche membre ---------- */
.gh-fiche {
  position: relative;
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
}

.gh-fiche-exclusion-pastille {
  position: absolute;
  top: 1rem;
  left: 1rem;
  background-color: var(--card);
  border: 1px solid var(--error);
  color: var(--error);
  border-radius: 9999px;
  padding: 0.2rem 0.55rem;
  font-size: 0.7rem;
  font-weight: 700;
  white-space: nowrap;
}

/* Reprend exactement le style des fiches de la page Membres (portrait-wrap/rank-pill/name
   sont scopés à MembersTable.vue, donc redéfinis ici à l'identique pour la cohérence visuelle) */
.fiche-portrait-wrap {
  position: relative;
  margin-bottom: 0.6rem;
}
.fiche-rank-pill {
  position: absolute;
  bottom: -0.5rem;
  left: 50%;
  transform: translateX(-50%);
  background-color: var(--card);
  border: 1px solid var(--border);
  border-radius: 9999px;
  padding: 0.2rem 0.65rem;
  white-space: nowrap;
}
.fiche-name {
  font-family: ui-serif, Georgia, Cambria, "Times New Roman", serif;
  font-weight: 700;
  font-size: 1.4rem;
  color: var(--primary);
  margin: 0.6rem 0 0.3rem;
}

/* Tuiles de stats, identiques à celles de la fiche membre (scopées là-bas, redéfinies ici) */
.fiche-tiles {
  width: 100%;
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.5rem;
  margin-bottom: 0.85rem;
}
.fiche-tile {
  background-color: rgba(255, 255, 255, 0.02);
  border: 1px solid var(--border);
  border-radius: 0.85rem;
  padding: 0.55rem 0.5rem;
  text-align: center;
  transition: border-color 0.2s, background-color 0.2s;
}
.fiche-tile:hover {
  border-color: var(--primary);
  background-color: rgba(var(--primary-rgb), 0.05);
}
.fiche-tile .l {
  display: block;
  font-size: 0.62rem;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--text-muted);
}
.fiche-tile .v {
  display: block;
  font-family: ui-monospace, "SF Mono", Menlo, monospace;
  font-size: 0.85rem;
  font-weight: 700;
  color: var(--text);
  margin-top: 0.15rem;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Tuile de vote : même gabarit que les autres tuiles, juste cliquable et colorée selon l'état */
.gh-vote-tile {
  grid-column: span 2;
}
.gh-vote-tile--active {
  border-color: var(--primary);
  background-color: rgba(var(--primary-rgb), 0.1);
}
.gh-vote-tile--active .l,
.gh-vote-tile--active .v {
  color: var(--primary);
}
.gh-vote-tile-value {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.3rem;
}
.gh-vote-arrow {
  width: 0.85rem;
  height: 0.85rem;
  flex-shrink: 0;
}

/* ---------- Barre de progression vers le seuil ---------- */
.gh-progress {
  height: 0.45rem;
  border-radius: 9999px;
  background-color: var(--bg-muted);
  overflow: hidden;
}
.gh-progress-fill {
  height: 100%;
  background-image: linear-gradient(90deg, var(--primary), var(--accent));
  transition: width 0.3s;
}
.gh-progress-fill--reached {
  background-image: linear-gradient(90deg, var(--accent), var(--primary));
}
.gh-progress-label {
  margin-top: 0.35rem;
  font-size: 0.78rem;
  color: var(--text-muted);
  text-align: center;
}

/* ---------- Votants : toujours visibles, identifiables d'un coup d'œil ---------- */
.gh-voters-section {
  margin-top: 0.85rem;
  padding-top: 0.75rem;
  border-top: 1px dashed var(--border);
}
.gh-voters-label {
  display: block;
  font-size: 0.68rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--text-muted);
  margin-bottom: 0.45rem;
  text-align: center;
}
.gh-voters-list {
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
}
.gh-voters-list--center {
  justify-content: center;
}
.gh-voter-chip {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  padding: 0.25rem 0.65rem 0.25rem 0.25rem;
  border-radius: 9999px;
  background-color: rgba(var(--primary-rgb), 0.06);
  border: 1px solid var(--border);
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--text);
}
.gh-voter-icon {
  width: 1.3rem;
  height: 1.3rem;
  border-radius: 9999px;
  object-fit: cover;
  border: 1px solid var(--border);
  flex-shrink: 0;
}

.gh-history-toggle {
  margin-top: 0.6rem;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--accent);
}
.gh-history-toggle:hover {
  color: var(--primary);
}

.gh-exclusion-banner {
  margin-top: 0.6rem;
  padding: 0.6rem 0.85rem;
  border-radius: 0.65rem;
  background-color: rgba(var(--error-rgb, 220, 38, 38), 0.1);
  border: 1px solid rgba(var(--error-rgb, 220, 38, 38), 0.3);
  color: var(--error);
  font-size: 0.85rem;
  font-weight: 600;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;
  flex-wrap: wrap;
}
.gh-exclusion-action {
  padding: 0.35rem 0.75rem;
  border-radius: 0.5rem;
  background-color: var(--error);
  color: white;
  font-size: 0.78rem;
  font-weight: 600;
  white-space: nowrap;
}
.gh-exclusion-action:hover {
  opacity: 0.9;
}

.gh-history {
  margin-top: 0.5rem;
  padding-top: 0.6rem;
  border-top: 1px solid var(--border);
}
.gh-history-row {
  display: flex;
  flex-wrap: wrap;
  gap: 0.6rem;
  font-size: 0.82rem;
  color: var(--text);
}
.gh-history-date {
  font-weight: 600;
  color: var(--accent);
  min-width: 5.5rem;
}
.gh-history-voters {
  color: var(--text-muted);
}

/* ---------- Registre global ---------- */
.gh-registry-row {
  display: flex;
  align-items: center;
  gap: 0.85rem;
  padding: 0.65rem 0;
  border-bottom: 1px solid var(--border);
  flex-wrap: wrap;
}
.gh-registry-row:last-child {
  border-bottom: none;
}
.gh-registry-row--archived {
  opacity: 0.55;
}
/* Colonnes du registre : libellé au-dessus de la valeur, largeur fixe pour qu'elles s'alignent d'une ligne à l'autre. */
.gh-col {
  display: flex;
  flex-direction: column;
  min-width: 8.5rem;
}
.gh-col-label {
  font-size: 0.66rem;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
  color: var(--text-muted);
}
.gh-col-value {
  font-size: 0.88rem;
  color: var(--text);
}
.gh-col-value--reached {
  font-weight: 700;
  color: var(--primary);
}
.gh-registry-identity {
  min-width: 10rem;
}
.gh-registry-status {
  margin-left: auto;
}

.gh-registry-icon {
  width: 2.1rem;
  height: 2.1rem;
  border-radius: 9999px;
  border: 1px solid var(--border);
  object-fit: cover;
  flex-shrink: 0;
}

.gh-registry-identity {
  min-width: 130px;
  display: flex;
  flex-direction: column;
  gap: 0.2rem;
}
.gh-registry-pseudo {
  font-weight: 700;
  color: var(--primary);
}

.gh-registry-status {
  margin-left: auto;
}

.gh-registry-badge {
  display: inline-block;
  padding: 0.25rem 0.6rem;
  border-radius: 9999px;
  font-size: 0.72rem;
  font-weight: 700;
  white-space: nowrap;
}
.gh-registry-badge--exclusion {
  background-color: rgba(var(--error-rgb, 220, 38, 38), 0.12);
  color: var(--error);
  border: 1px solid rgba(var(--error-rgb, 220, 38, 38), 0.3);
}
.gh-registry-badge--warning {
  background-color: rgba(var(--accent-rgb), 0.14);
  color: var(--accent);
  border: 1px solid rgba(var(--accent-rgb), 0.35);
}

/* ---------- Historique des rounds ---------- */
.gh-round-row {
  border: 1px solid var(--border);
  border-radius: 0.75rem;
  overflow: hidden;
}
.gh-round-header {
  width: 100%;
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 0.75rem 1rem;
  text-align: left;
  transition: background-color 0.2s;
}
.gh-round-header:hover {
  background-color: rgba(var(--primary-rgb), 0.05);
}
.gh-round-header .gh-chevron {
  margin-left: auto;
}
.gh-round-detail {
  padding: 0 1rem 0.85rem;
  border-top: 1px solid var(--border);
  padding-top: 0.65rem;
}
</style>
