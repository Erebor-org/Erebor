<template>
  <EventPanel id="equipes" :title="draw ? 'Les équipes tirées' : 'Les équipes'" :badge="badge">
    <p v-if="!teams.length" class="tp-empty">Aucune équipe pour l’instant. Crée la tienne !</p>
    <ul v-else class="tp-grid">
      <li v-for="t in teams" :key="t.id" class="tp-team" :class="{ 'is-mine': t.mine, 'is-winner': winners.has(t.id) }">
        <div class="tp-top">
          <h3 class="tp-name">{{ t.name }}<span v-if="t.mine" class="tv-sr-only"> (ton équipe)</span></h3>
          <span v-if="winners.has(t.id)" class="tp-pill tp-tone--green">Gagnante</span>
          <span v-else-if="open" class="tp-pill" :class="`tp-tone--${teamState(t).tone}`">{{ teamState(t).label }}</span>
        </div>
        <ul class="tp-members">
          <li v-for="m in t.members" :key="m.userId" class="tp-member">
            <PersonName :person="m" :laurels="laurels" />
            <span v-if="m.userId === t.captainUserId" class="tp-cap">Capitaine</span>
            <span v-if="loto" class="tp-prosp" :title="`Prospection déclarée : ${m.prospection ?? '—'}`">{{ m.prospection ?? '—' }}</span>
          </li>
        </ul>
        <p class="tp-line">{{ t.size }} / {{ event.teamMax }}<template v-if="open && !draw && t.open && t.state !== 'complete'"> · ouverte, rejoins-la depuis « Je participe »</template></p>
      </li>
    </ul>
    <p class="tp-note">
      <template v-if="draw">Tirées au sort parmi les présents, aussi équilibrées que possible.</template>
      <template v-else-if="open">De {{ event.teamMin }} à {{ event.teamMax }} par équipe. Une équipe sous le minimum à la clôture ne joue pas.</template>
      <template v-else>De {{ event.teamMin }} à {{ event.teamMax }} par équipe.</template>
      <template v-if="loto"> Le nombre à droite est la prospection déclarée : si le numéro tombe sur l’un des membres, toute l’équipe gagne.</template>
    </p>
  </EventPanel>
</template>

<script setup>
// Les équipes d'un événement (lot 12.1, R2) : à la place des participants, une carte par équipe
// (nom, état, membres, capitaine), la mienne en or. Ancre #equipes (bouton Discord « Annoncer les
// équipes »). En tirage, rien avant l'annonce (le serveur ne les envoie pas).
import { computed } from 'vue';
import EventPanel from '../EventPanel.vue';
import PersonName from '../PersonName.vue';
import { isDrawTeams, teamState } from '@/utils/eventsTeams';

const props = defineProps({
  event: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});
const teams = computed(() => [...(props.event.teams ?? [])].sort((a, b) => b.mine - a.mine));
const draw = computed(() => isDrawTeams(props.event));
const loto = computed(() => props.event.type === 'LOTO');
/** L'état d'une équipe (ouverte, sur invitation, il manque…) ne sert que pendant les inscriptions. */
const open = computed(() => props.event.moment === 'OPEN');
/** Le loto par équipes : l'équipe du numéro tiré gagne (en vert). */
const winners = computed(() => new Set((props.event.loto?.draws ?? []).flatMap((d) => d.winnerTeamIds ?? [])));
const badge = computed(() => {
  const n = props.event.teams?.length ?? 0;
  return !draw.value && props.event.capacity ? `${n} / ${props.event.capacity}` : String(n);
});
</script>

<style scoped>
.tp-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin: 0; padding: 0; list-style: none; }
.tp-team { display: flex; flex-direction: column; gap: 8px; padding: 12px 14px; border: 1px solid var(--er-line); background: color-mix(in srgb, var(--er-bg) 45%, transparent); }
.tp-team.is-mine { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.tp-team.is-winner { border-color: var(--er-el-air); background: color-mix(in srgb, var(--er-el-air) 10%, transparent); }
.tp-top { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
.tp-name { margin: 0; font-family: var(--er-font-display); font-size: 18px; font-weight: 700; color: var(--er-gold-pale); overflow-wrap: anywhere; }
.tp-pill { flex: none; padding: 2px 8px; border: 1px solid currentColor; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; white-space: nowrap; }
.tp-tone--green { color: var(--er-el-air); }
.tp-tone--gold { color: var(--er-gold-light); }
.tp-tone--red { color: var(--er-red-bright); }
.tp-members { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.tp-member { display: flex; align-items: center; gap: 8px; min-height: 40px; border-top: 1px solid var(--er-line-soft); font-weight: 700; color: var(--er-text); }
.tp-member > :first-child { flex: 1; min-width: 0; }
.tp-cap { padding: 1px 6px; border: 1px solid var(--er-gold); font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--er-gold-light); }
.tp-prosp { font-family: var(--er-font-display); font-size: 17px; color: var(--er-gold-pale); font-variant-numeric: tabular-nums; }
.tp-line { margin: 0; font-size: 13px; color: var(--er-muted); }
.tp-note, .tp-empty { margin: 0; font-size: 13px; color: var(--er-muted); }
.tp-empty { font-size: 15px; color: var(--er-text-soft); }
@media (max-width: 640px) {
  .tp-grid { grid-template-columns: minmax(0, 1fr); }
}
</style>
