<template>
  <FramePanel as="section" variant="pierre" still class="lb" :aria-labelledby="headingId">
    <header class="lb-head">
      <h2 :id="headingId" class="rc-h2">Les meilleurs recruteurs</h2>
      <span class="rc-note">{{ months ? `sur ${months} mois` : 'depuis toujours' }}</span>
    </header>
    <p class="rc-note">Classés selon le nombre de leurs recrues restées plus de 2 mois.</p>

    <!-- Aucune recrue suivie n'a encore 2 mois : le classement serait une égalité à zéro -->
    <p v-if="notStarted" class="rc-empty">
      Le classement démarre le {{ longDate(since, 61) }} : il compte les recrues arrivées depuis le
      {{ longDate(since) }}, début du suivi des départs, une fois leurs 2 mois écoulés.
    </p>

    <!-- Périmètre restreint : seulement sa propre place, sans aucun autre nom -->
    <template v-else-if="restricted">
      <div v-if="mine" class="lb-mine">
        <Kicker>Ta place</Kicker>
        <strong class="lb-mine-pos er-carved">{{ ordinal(mine.position) }} sur {{ mine.totalRecruiters }}</strong>
        <span class="lb-mine-score">
          {{ mine.retention.d61.retained }} de tes recrues {{ mine.retention.d61.retained > 1 ? 'sont restées' : 'est restée' }} plus de 2 mois
        </span>
        <span v-if="mine.retention.d61.n" class="rc-note">sur {{ mine.retention.d61.n }} arrivées depuis plus de 2 mois</span>
      </div>
      <p v-else class="rc-empty">Pas encore de recrue sur la période.</p>
    </template>

    <template v-else>
      <p v-if="!entries.length" class="rc-empty">Aucun recruteur sur la période.</p>
      <template v-else>
        <ol class="lb-podium" aria-label="Podium">
          <li v-for="s in board.steps" :key="s.recruiterId" class="lb-step" :class="[`is-${s.medal}`, `is-${s.height}`]">
            <span class="lb-socket"><MemberPortrait :character-id="s.recruiterId" :pseudo="s.pseudo"><img :src="classIcon(s.class, s)" alt="" width="54" height="54" /></MemberPortrait></span>
            <strong class="lb-name">{{ s.pseudo }}</strong>
            <span class="lb-score">{{ s.retention.d61.retained }} restées / {{ s.retention.d61.n }}</span>
            <span class="lb-block" aria-hidden="true">{{ s.position }}</span>
            <span class="er-sr-only">{{ ordinal(s.position) }}</span>
          </li>
        </ol>
        <ol v-if="board.rest.length" class="lb-list" aria-label="Suite du classement">
          <li v-for="e in board.rest" :key="e.recruiterId" class="lb-row">
            <span class="lb-pos">{{ e.position }}</span>
            <MemberPortrait :character-id="e.recruiterId" :pseudo="e.pseudo"><img :src="classIcon(e.class, e)" alt="" width="32" height="32" class="rc-portrait" /></MemberPortrait>
            <span class="lb-row-name">{{ e.pseudo }}</span>
            <span class="lb-row-score" :aria-label="`${e.retention.d61.retained} restées sur ${e.retention.d61.n}`">{{ e.retention.d61.retained }} / {{ e.retention.d61.n }}</span>
          </li>
        </ol>
      </template>
    </template>
  </FramePanel>
</template>

<script setup>
// « Les meilleurs recruteurs » (spec 07) : podium des 3 premiers puis la liste, classés par
// recrues restées plus de 2 mois. En périmètre restreint le serveur n'envoie que sa propre ligne
// (entries = null) : on n'affiche que « Ta place ».
import MemberPortrait from '@/components/royaume/MemberPortrait.vue';
import { computed, useId } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import { classIcon } from '@/utils/classes';
import { longDate } from '@/utils/plainLanguage';
import { ordinal, podium } from '@/utils/recruitment';

const props = defineProps({
  entries: { type: Array, default: () => [] },
  mine: { type: Object, default: null },
  restricted: { type: Boolean, default: false },
  since: { type: String, default: null }, // début du suivi (AAAA-MM-JJ)
  months: { type: Number, default: 12 },
});

defineOptions({ name: 'RecruiterLeaderboard' });

const headingId = `lb-h-${useId()}`;
const board = computed(() => podium(props.entries));

// Personne n'a encore de recrue suivie arrivée depuis plus de 2 mois.
const notStarted = computed(() => {
  if (!props.since) return false;
  const rows = props.restricted ? (props.mine ? [props.mine] : []) : props.entries;
  return rows.length > 0 && rows.every((e) => !e.retention.d61.n);
});
</script>

<style scoped>
.lb { display: flex; flex-direction: column; gap: 10px; padding: 20px 22px; min-width: 0; }
.lb-head { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; }

/* Podium : 2e, 1er, 3e */
.lb-podium {
  display: flex;
  align-items: flex-end;
  gap: 12px;
  margin: 8px 0 0;
  padding: 0 4px;
  list-style: none;
}
.lb-step { --medal: var(--er-medal-gold); flex: 1; min-width: 0; display: flex; flex-direction: column; align-items: center; gap: 4px; text-align: center; }
.lb-step.is-silver { --medal: var(--er-medal-silver); }
.lb-step.is-bronze { --medal: var(--er-medal-bronze); }
.lb-socket {
  display: grid;
  place-items: center;
  width: 62px;
  height: 62px;
  border-radius: 50%;
  background: var(--er-bg);
  box-shadow: 0 0 0 2px var(--medal);
}
.lb-socket img { border-radius: 50%; }
.lb-name { max-width: 100%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 500; }
.lb-score { font-size: 13px; color: var(--er-faint); }
.lb-block {
  display: grid;
  place-items: center;
  width: 100%;
  margin-top: 4px;
  border: 1px solid var(--er-line-soft);
  border-top: 3px solid var(--medal);
  background: linear-gradient(180deg, color-mix(in srgb, var(--er-red) 30%, transparent), color-mix(in srgb, var(--er-bg) 85%, transparent));
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: 34px;
  color: var(--medal);
}
.lb-step.is-tall .lb-block { height: 130px; }
.lb-step.is-mid .lb-block { height: 96px; }
.lb-step.is-low .lb-block { height: 70px; }

.lb-list { margin: 0; padding: 0; list-style: none; }
.lb-row {
  display: grid;
  grid-template-columns: 1.6rem 32px minmax(0, 1fr) auto;
  align-items: center;
  gap: 10px;
  padding: 7px 0;
  border-bottom: 1px solid color-mix(in srgb, var(--er-gold) 12%, transparent);
}
.lb-pos { font-family: var(--er-font-display); font-size: 18px; color: var(--er-gold-light); }
.lb-row-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.lb-row-score { font-variant-numeric: tabular-nums; color: var(--er-text-soft); }

/* Ta place (périmètre restreint) */
.lb-mine {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  padding: 24px 16px;
  border: 1px solid var(--er-line-soft);
  background: color-mix(in srgb, var(--er-bg) 45%, transparent);
  text-align: center;
}
.lb-mine-pos { font-family: var(--er-font-display); font-weight: 700; font-size: 44px; line-height: 1.1; }
.lb-mine-score { font-size: 17px; }

@media (max-width: 520px) {
  .lb { padding: 16px 14px; }
  .lb-podium { gap: 6px; padding: 0; }
  .lb-socket { width: 50px; height: 50px; }
  .lb-socket img { width: 44px; height: 44px; }
  .lb-step.is-tall .lb-block { height: 100px; }
  .lb-step.is-mid .lb-block { height: 76px; }
  .lb-step.is-low .lb-block { height: 56px; }
}
</style>
