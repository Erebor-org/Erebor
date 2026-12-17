<template>
  <EventPanel :id="`results-${event.id}`" title="Les résultats">
    <!-- Par équipes (lot 12.1, R2) : une ligne par équipe, ses membres et la part de chacun. -->
    <div v-if="byTeam" class="rs-wrap">
      <table class="rs">
        <caption class="tv-sr-only">Le classement des équipes de {{ event.title }}</caption>
        <thead>
          <tr>
            <th scope="col" class="rs-num">Place</th>
            <th scope="col">Équipe</th>
            <th v-if="event.countsForSeason" scope="col" class="rs-num">Points</th>
            <th scope="col" class="rs-num">Gains</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="g in teamRows.rows" :key="g.team.id" :class="{ 'is-me': g.people.some((r) => r.person.userId === myId), 'is-winner': g.place === 1 }">
            <td class="rs-num">
              <span v-if="g.place" class="rs-place" :class="`rs-place--${g.place}`">{{ placeText(g.place) }}</span>
              <span v-else class="rs-present">présente</span>
            </td>
            <td>
              <span class="rs-team">{{ g.team.name }}</span>
              <span class="rs-people">
                <span v-for="r in g.people" :key="r.person.userId" class="rs-person">
                  <PersonName :person="r.person" :laurels="laurels" :head="false" /><template v-if="r.kamasWon"> · {{ kamas(r.kamasWon) }}</template>
                </span>
              </span>
              <span v-if="g.note" class="rs-note rs-note--team">{{ g.note }}</span>
            </td>
            <td v-if="event.countsForSeason" class="rs-num rs-pts">{{ g.points }}<span class="rs-each"> chacun</span></td>
            <td class="rs-num">
              <span v-if="g.kamasWon" class="rs-kamas"><KamasIcon :size="13" />{{ kamas(g.kamasWon) }}</span>
              <span v-if="g.people[0]?.itemsWon" class="rs-items">{{ g.people[0].itemsWon }}</span>
              <span v-if="!g.kamasWon && !g.people[0]?.itemsWon" class="rs-none">—</span>
            </td>
          </tr>
          <tr v-for="(r, i) in teamRows.loose" :key="`l-${i}`" :class="{ 'is-me': r.person.userId === myId }">
            <td class="rs-num"><span class="rs-present">présent</span></td>
            <td><PersonName :person="r.person" :laurels="laurels" /> <span class="rs-present">sans équipe</span></td>
            <td v-if="event.countsForSeason" class="rs-num rs-pts">{{ r.points }}</td>
            <td class="rs-num"><span class="rs-none">—</span></td>
          </tr>
        </tbody>
      </table>
    </div>
    <div v-else class="rs-wrap">
      <table class="rs">
        <caption class="tv-sr-only">Le classement de {{ event.title }}</caption>
        <thead>
          <tr>
            <th scope="col" class="rs-num">Place</th>
            <th scope="col">Membre</th>
            <th v-if="event.countsForSeason" scope="col" class="rs-num">Points</th>
            <th scope="col" class="rs-num">Gains</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(r, i) in event.results" :key="i" :class="{ 'is-me': r.person.userId === myId, 'is-winner': r.place === 1 }">
            <td class="rs-num">
              <span v-if="r.place" class="rs-place" :class="`rs-place--${r.place}`">{{ placeText(r.place) }}</span>
              <span v-else class="rs-present">présent</span>
            </td>
            <td>
              <PersonName :person="r.person" :laurels="laurels" />
              <span v-if="r.note" class="rs-note">{{ r.note }}</span>
            </td>
            <td v-if="event.countsForSeason" class="rs-num rs-pts">{{ r.points }}</td>
            <td class="rs-num">
              <span v-if="r.kamasWon" class="rs-kamas"><KamasIcon :size="13" />{{ kamas(r.kamasWon) }}</span>
              <span v-if="r.itemsWon" class="rs-items">{{ r.itemsWon }}</span>
              <span v-if="!r.kamasWon && !r.itemsWon" class="rs-none">—</span>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
    <p v-if="byTeam" class="rs-foot">Les gains d’une équipe sont partagés à parts égales entre ses membres : la part de chacun suit son nom.</p>
    <p v-if="event.countsForSeason" class="rs-foot">
      Les points comptent pour la saison {{ event.season }}. <RouterLink to="/evenements/classement" class="tv-link">Voir le classement →</RouterLink>
    </p>
  </EventPanel>
</template>

<script setup>
// Les résultats publiés (spec 12, § 9.2) : places, points de la saison et gains remis.
import { computed } from 'vue';
import EventPanel from './EventPanel.vue';
import KamasIcon from './KamasIcon.vue';
import PersonName from './PersonName.vue';
import { kamas, placeText } from '@/utils/events';
import { teamResults } from '@/utils/eventsTeams';

const props = defineProps({
  event: { type: Object, required: true },
  laurels: { type: Array, default: () => [] },
});
const myId = computed(() => props.event.me?.character?.userId ?? null);
const byTeam = computed(() => props.event.participation === 'TEAM' && props.event.results.some((r) => r.team));
const teamRows = computed(() => teamResults(props.event.results));
</script>

<style scoped>
.rs-wrap { overflow-x: auto; }
.rs { width: 100%; border-collapse: collapse; font-size: 14px; }
.rs th { padding: 6px 8px; border-bottom: 1px solid var(--er-line); font-size: 12px; font-weight: 400; letter-spacing: .08em; text-transform: uppercase; color: var(--er-muted); text-align: left; }
.rs td { padding: 8px; border-bottom: 1px solid var(--er-line-soft); vertical-align: middle; }
.rs-num { text-align: right !important; white-space: nowrap; }
.rs tr.is-me td { background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.rs tr.is-winner td { background: color-mix(in srgb, var(--er-el-air) 10%, transparent); }
.rs-place { display: inline-block; min-width: 36px; padding: 2px 6px; font-weight: 700; text-align: center; background: var(--er-panel-2); color: var(--er-text); }
.rs-place--1 { background: var(--er-medal-gold); color: var(--er-on-gold); }
.rs-place--2 { background: var(--er-medal-silver); color: var(--er-on-gold); }
.rs-place--3 { background: var(--er-medal-bronze); color: var(--er-on-gold); }
.rs-present { font-size: 12px; color: var(--er-muted); }
.rs-pts { font-family: var(--er-font-display); font-weight: 700; color: var(--er-gold-pale); }
.rs-kamas { display: inline-flex; align-items: center; gap: 4px; font-weight: 700; color: var(--er-gold-pale); }
.rs-items { display: block; font-size: 12px; color: var(--er-text-soft); }
.rs-none { color: var(--er-faint); }
.rs-note { display: block; padding-left: 44px; font-size: 12px; color: var(--er-muted); }
.rs-team { display: block; font-family: var(--er-font-display); font-size: 16px; font-weight: 700; color: var(--er-gold-pale); }
.rs-people { display: flex; flex-wrap: wrap; gap: 2px 14px; font-size: 13px; color: var(--er-text-soft); }
.rs-person { display: inline-flex; align-items: center; }
.rs-note--team { padding-left: 0; }
.rs-each { display: block; font-family: var(--er-font-body); font-size: 11px; font-weight: 400; color: var(--er-muted); }
.rs-foot { margin: 0; font-size: 13px; color: var(--er-text-soft); }
</style>
