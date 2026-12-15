<template>
  <FramePanel as="section" variant="pierre" still class="wl" :aria-labelledby="headingId">
    <header class="wl-head">
      <h2 :id="headingId" class="rc-h2">Recrues à surveiller</h2>
      <span class="rc-badge" :aria-label="`${items.length} à surveiller`">{{ items.length }}</span>
    </header>
    <p class="rc-note">Recrues {{ days === 30 ? 'du dernier mois' : `des ${days} derniers jours` }} qui ont déjà un avertissement ou des signalements à la Veille.</p>

    <p v-if="!items.length" class="rc-empty">Aucune recrue à surveiller. 👍</p>
    <ul v-else class="wl-list">
      <li v-for="r in items" :key="r.characterId" class="wl-card">
        <MemberPortrait :character-id="r.characterId" :pseudo="r.pseudo"><img :src="classIcon(r.class, r)" alt="" width="44" height="44" class="rc-portrait" /></MemberPortrait>
        <div class="wl-body">
          <p class="wl-who">
            <strong>{{ r.pseudo }}</strong>
            <span> · {{ arrivedLabel(r.days) }}<template v-if="r.recruiter"> · recruté par {{ r.recruiter }}</template></span>
          </p>
          <p class="wl-tags">
            <span v-if="r.warnings" class="rc-tag rc-tag--red">{{ r.warnings }} avertissement{{ r.warnings > 1 ? 's' : '' }}</span>
            <span v-if="r.ghostVotes" class="rc-tag rc-tag--gold">{{ r.ghostVotes }} signalement{{ r.ghostVotes > 1 ? 's' : '' }} à la Veille</span>
          </p>
          <p v-if="r.lastWarning" class="wl-warning">« {{ r.lastWarning }} »</p>
        </div>
      </li>
    </ul>
  </FramePanel>
</template>

<script setup>
// « Recrues à surveiller » (spec 07) : les recrues récentes qui ont un avertissement ou sont
// signalées à la Veille. Le motif de veille n'est pas renvoyé par l'API : seul le dernier
// avertissement est cité.
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import { classIcon } from '@/utils/classes';
import { arrivedLabel } from '@/utils/plainLanguage';

defineProps({
  items: { type: Array, default: () => [] },
  days: { type: Number, default: 30 },
});

defineOptions({ name: 'RecruitWatchlist' });

const headingId = `wl-h-${useId()}`;
</script>

<style scoped>
.wl { display: flex; flex-direction: column; gap: 12px; padding: 20px 22px; min-width: 0; }
.wl-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.wl-list { margin: 0; padding: 0; list-style: none; display: flex; flex-direction: column; gap: 10px; }
.wl-card {
  display: grid;
  grid-template-columns: 44px minmax(0, 1fr);
  gap: 12px;
  padding: 12px 14px;
  border: 1px solid var(--er-line-soft);
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
}
.wl-body { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.wl-body p { margin: 0; }
.wl-who strong { font-weight: 500; font-size: 17px; }
.wl-who span { font-size: 14px; color: var(--er-muted); }
.wl-tags { display: flex; flex-wrap: wrap; gap: 6px; }
.wl-warning { font-size: 14px; color: var(--er-text-soft); overflow-wrap: anywhere; }
@media (max-width: 520px) { .wl { padding: 16px 14px; } }
</style>
