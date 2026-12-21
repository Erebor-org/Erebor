<template>
  <div class="hp">
    <!-- Entraide (lot 09) : inviter ce membre à une de mes demandes, sauf sur ma propre fiche -->
    <div v-if="state === 'ready' && !mine && profile?.userId" class="hp-invite">
      <InviteMenu :member="{ userId: profile.userId, pseudo }" label="Inviter à ma demande" parchment />
    </div>
    <p v-if="state === 'loading'" class="hp-wait" role="status">Lecture du profil d'entraide…</p>
    <div v-else-if="state === 'error'" class="hp-empty" role="alert">
      <p class="hp-empty-title">Le profil d'entraide n'a pas pu être lu.</p>
      <button type="button" class="hp-btn" @click="$emit('retry')">Réessayer</button>
    </div>

    <div v-else-if="profile.empty" class="hp-empty">
      <template v-if="mine">
        <p class="hp-empty-title">Tu n'as pas encore complété ton profil d'entraide.</p>
        <p>Tes métiers, tes donjons et tes disponibilités apparaîtront ici pour toute la guilde. Compte une dizaine de minutes.</p>
        <RouterLink class="hp-btn hp-btn--ink" to="/profil/parcours">Commencer le parcours →</RouterLink>
      </template>
      <template v-else>
        <p class="hp-empty-title">{{ pseudo }} n'a pas encore complété son profil d'entraide.</p>
        <p>Ses personnages et son rang restent visibles dans l'onglet Registre. Les métiers, les donjons et les disponibilités apparaîtront ici une fois le parcours fait.</p>
        <RouterLink v-if="profile.canEdit && profile.characterId" class="hp-btn" :to="{ path: '/profil/parcours', query: { membre: profile.characterId } }">Remplir son parcours (table ronde) →</RouterLink>
      </template>
    </div>

    <template v-else>
      <section v-if="profile.characters.length" class="hp-sec" aria-labelledby="hp-played">
        <h3 id="hp-played" class="hp-h">Personnages joués</h3>
        <ul class="hp-played">
          <li v-for="c in profile.characters" :key="`${c.type}:${c.id}`" class="hp-played-row">
            <img :src="classIcon(c.class, c)" alt="" width="34" height="34" class="hp-face" />
            <span class="hp-who">
              <strong>{{ c.pseudo }}</strong>
              <span class="hp-soft"> · {{ classLabel(c.class) }}<template v-if="c.type === 'mule'"> · mule</template></span>
            </span>
            <span class="hp-level">{{ c.level ? `niv. ${c.level}` : 'niv. ?' }}</span>
            <span class="hp-elements">
              <template v-if="c.elements.length">
                <span v-for="code in c.elements" :key="code" class="hp-dot" :style="{ background: elementColor(code) }" aria-hidden="true"></span>
                <span>{{ c.elements.map((e) => labelOf(ELEMENTS, e)).join('/') }}</span>
              </template>
            </span>
            <!-- Lot 08.1 : le stuff mis en avant, avec son nom -->
            <a v-if="c.featuredStuff" :href="c.featuredStuff.url" class="hp-link" :title="`Dofusbook : ${c.featuredStuff.label}`" target="_blank" rel="noopener noreferrer nofollow">
              {{ c.featuredStuff.label }}<span aria-hidden="true"> ↗</span><span class="sr-only"> : stuff Dofusbook de {{ c.pseudo }} (nouvel onglet)</span>
            </a>
            <span v-else class="hp-link-none" aria-hidden="true"></span>
          </li>
        </ul>
      </section>

      <section v-if="profile.characters.length" class="hp-sec" aria-labelledby="hp-jobs">
        <h3 id="hp-jobs" class="hp-h">Métiers</h3>
        <dl class="hp-jobs">
          <div v-for="c in profile.characters" :key="`${c.type}:${c.id}`" class="hp-jobs-row">
            <dt>{{ c.pseudo }}</dt>
            <dd>
              <ul v-if="c.jobs.length" class="hp-chips">
                <li v-for="j in c.jobs" :key="j.jobId" class="hp-job">
                  <img :src="j.icon" alt="" width="26" height="26" loading="lazy" />
                  <span>{{ j.name }}</span>
                  <strong>{{ j.level }}</strong>
                </li>
              </ul>
              <em v-else class="hp-none">aucun métier</em>
            </dd>
          </div>
        </dl>
      </section>

      <section v-if="dungeonCount" class="hp-sec" aria-labelledby="hp-dungeons">
        <div class="hp-sec-head">
          <h3 id="hp-dungeons" class="hp-h">Donjons</h3>
          <button v-if="hasMoreDungeons" type="button" class="hp-btn hp-btn--sm" :aria-expanded="allDungeons ? 'true' : 'false'" @click="allDungeons = !allDungeons">
            {{ allDungeons ? 'Réduire' : 'Tout afficher' }}
          </button>
        </div>
        <div class="hp-cols">
          <div v-for="col in columns" :key="col.code" class="hp-col" :style="{ '--state': col.color }">
            <h4 class="hp-col-h">
              <span class="hp-col-icon"><StateIcon :icon="col.icon" :size="15" /></span>
              <span>{{ col.label }}</span>
              <span class="hp-count">({{ col.list.length }})</span>
            </h4>
            <ul v-if="col.list.length" class="hp-dlist">
              <li v-for="d in col.shown" :key="d.id" class="hp-dungeon">
                <img v-if="d.image" :src="d.image" alt="" width="30" height="30" loading="lazy" class="hp-boss" />
                <span v-else class="hp-boss hp-boss--none" aria-hidden="true"></span>
                <span class="hp-dlevel">{{ d.level }}</span>
                <span class="hp-dname">
                  {{ d.name }}
                  <span v-if="d.withExpedition" class="hp-expe">+ Expé<span class="sr-only">dition</span></span>
                </span>
              </li>
            </ul>
            <p v-else class="hp-none">aucun</p>
            <p v-if="col.hidden" class="hp-more">et {{ col.hidden }} {{ col.hidden > 1 ? 'autres' : 'autre' }}</p>
          </div>
        </div>
      </section>

      <section v-if="profile.achievementTargets.length" class="hp-sec" aria-labelledby="hp-targets">
        <h3 id="hp-targets" class="hp-h">Succès visés ({{ targetCount }})</h3>
        <div class="hp-targets">
          <div v-for="g in profile.achievementTargets" :key="g.dungeon.id" class="hp-target">
            <img v-if="g.dungeon.image" :src="g.dungeon.image" alt="" width="34" height="34" loading="lazy" class="hp-boss" />
            <span v-else class="hp-boss hp-boss--none" aria-hidden="true"></span>
            <div class="hp-target-body">
              <p class="hp-target-name"><strong>{{ g.dungeon.name }}</strong><span class="hp-soft"> · niv. {{ g.dungeon.level }}</span></p>
              <ul class="hp-chips">
                <li v-for="a in g.achievements" :key="a.id" class="hp-ach">
                  <button type="button" class="hp-ach-btn" :aria-describedby="`hp-ach-${a.id}`">{{ a.name }}</button>
                  <span :id="`hp-ach-${a.id}`" role="tooltip" class="hp-tip">{{ a.description || a.name }}</span>
                </li>
              </ul>
            </div>
          </div>
        </div>
        <p class="hp-hint">Survole ou sélectionne un succès pour lire son challenge.</p>
      </section>

      <div v-if="profile.availability.length || interests.length || roles.length" class="hp-two">
        <section v-if="profile.availability.length" class="hp-sec" aria-labelledby="hp-avail">
          <h3 id="hp-avail" class="hp-h">Disponibilités</h3>
          <table class="hp-grid">
            <caption class="sr-only">Créneaux où {{ mine ? 'tu joues' : `${pseudo} joue` }}</caption>
            <thead>
              <tr>
                <td></td>
                <th v-for="d in DAYS" :key="d.index" scope="col"><abbr :title="d.label">{{ d.short }}</abbr></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="s in SLOTS" :key="s.code">
                <th scope="row">{{ s.short }}</th>
                <td v-for="d in DAYS" :key="d.index" :class="{ 'is-on': slots.has(slotKey(d.index, s.code)) }">
                  <span class="sr-only">{{ slots.has(slotKey(d.index, s.code)) ? 'disponible' : 'non' }}</span>
                </td>
              </tr>
            </tbody>
          </table>
        </section>
        <div class="hp-stack">
          <section v-if="interests.length" class="hp-sec" aria-labelledby="hp-int">
            <h3 id="hp-int" class="hp-h">Envies</h3>
            <ul class="hp-chips"><li v-for="t in interests" :key="t" class="hp-tag">{{ t }}</li></ul>
          </section>
          <section v-if="roles.length" class="hp-sec" aria-labelledby="hp-role">
            <h3 id="hp-role" class="hp-h">Rôle en groupe</h3>
            <ul class="hp-chips"><li v-for="t in roles" :key="t" class="hp-tag">{{ t }}</li></ul>
          </section>
        </div>
      </div>

      <div v-if="offers.length || needs.length || profile.canHelpNote || profile.needHelpNote" class="hp-two">
        <section class="hp-box" aria-labelledby="hp-offer">
          <h3 id="hp-offer" class="hp-h">Peut aider pour</h3>
          <ul v-if="offers.length" class="hp-chips"><li v-for="t in offers" :key="t" class="hp-tag">{{ t }}</li></ul>
          <p v-else-if="!profile.canHelpNote" class="hp-none">rien d'indiqué</p>
          <p v-if="profile.canHelpNote" class="hp-note">« {{ profile.canHelpNote }} »</p>
        </section>
        <section class="hp-box hp-box--need" aria-labelledby="hp-need">
          <h3 id="hp-need" class="hp-h">Cherche de l'aide pour</h3>
          <ul v-if="needs.length" class="hp-chips"><li v-for="t in needs" :key="t" class="hp-tag">{{ t }}</li></ul>
          <p v-else-if="!profile.needHelpNote" class="hp-none">rien d'indiqué</p>
          <p v-if="profile.needHelpNote" class="hp-note">« {{ profile.needHelpNote }} »</p>
        </section>
      </div>
    </template>
  </div>
</template>

<script setup>
import { computed, ref, watch } from 'vue';
import StateIcon from '@/components/profil/StateIcon.vue';
import InviteMenu from '@/components/entraide/InviteMenu.vue';
import { classIcon, classLabel } from '@/utils/classes';
import { DAYS, ELEMENTS, SLOTS, TAGS, labelOf, slotKey } from '@/utils/helpVocabulary';

// L'onglet Entraide de la fiche du registre (lecture seule) : personnages joués, métiers,
// donjons par état, succès visés, disponibilités, envies, rôle et entraide. Les données
// viennent de GET /members/{id}/help-profile, chargées par la fiche.
const props = defineProps({
  profile: { type: Object, default: null },
  state: { type: String, default: 'loading' }, // loading | error | ready
  pseudo: { type: String, default: '' },
  mine: { type: Boolean, default: false },
});
defineEmits(['retry']);

const PER_COLUMN = 5;
// Ordre de la maquette : ce qu'il peut offrir d'abord.
const COLUMNS = [
  { code: 'CARRY', label: 'Peut faire passer', icon: 'star', color: 'var(--er-ink-carry)' },
  { code: 'PARTANT', label: 'Partant pour y aller', icon: 'check', color: 'var(--er-ink-partant)' },
  { code: 'CHERCHE', label: 'Cherche à faire', icon: 'search', color: 'var(--er-ink-cherche)' },
];

const allDungeons = ref(false);
watch(() => props.profile, () => { allDungeons.value = false; });

const columns = computed(() => COLUMNS.map((col) => {
  const list = props.profile?.dungeons?.[col.code] ?? [];
  const shown = allDungeons.value ? list : list.slice(0, PER_COLUMN);
  return { ...col, list, shown, hidden: list.length - shown.length };
}));
const dungeonCount = computed(() => columns.value.reduce((n, c) => n + c.list.length, 0));
const hasMoreDungeons = computed(() => columns.value.some((c) => c.list.length > PER_COLUMN));
const targetCount = computed(() => (props.profile?.achievementTargets ?? []).reduce((n, g) => n + g.achievements.length, 0));
const slots = computed(() => new Set((props.profile?.availability ?? []).map((a) => slotKey(a.day, a.slot))));

const labels = (kind) => (props.profile?.tags?.[kind] ?? []).map((code) => labelOf(TAGS[kind], code));
const interests = computed(() => labels('INTEREST'));
const roles = computed(() => labels('GROUP_ROLE'));
const offers = computed(() => labels('HELP_OFFER'));
const needs = computed(() => labels('HELP_NEED'));

const elementColor = (code) => ELEMENTS.find((e) => e.code === code)?.color;
</script>

<style scoped>
.hp-invite { display: flex; flex-direction: column; align-items: flex-start; margin-bottom: 16px; --im-indent: 0; }
.hp-invite :deep(.im-panel) { align-self: stretch; }
.hp { display: flex; flex-direction: column; gap: 22px; }
.hp-wait { margin: 0; font-size: 16px; color: var(--er-ink-muted); }
.hp-h { margin: 0 0 8px; font-family: var(--er-font-display); font-size: 13px; letter-spacing: .14em; text-transform: uppercase; color: var(--er-ink-soft); }
.hp-soft { color: var(--er-ink-soft); }
.hp-none { margin: 0; font-style: italic; color: var(--er-ink-muted); }
.hp-sec-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
.hp-sec-head .hp-h { margin: 0; }

.hp-empty {
  display: flex;
  flex-direction: column;
  align-items: flex-start;
  gap: 8px;
  padding: 18px 22px;
  border: 1px dashed var(--er-parchment-line);
  font-size: 16px;
  color: var(--er-ink-soft);
}
.hp-empty p { margin: 0; }
.hp-empty-title { font-size: 18px; color: var(--er-ink) !important; }

.hp-btn {
  display: inline-flex;
  align-items: center;
  min-height: 40px;
  padding: 6px 14px;
  border: 1px solid var(--er-parchment-line);
  background: transparent;
  color: var(--er-ink);
  font: inherit;
  font-size: 15px;
  text-decoration: none;
  cursor: pointer;
}
.hp-btn:hover { background: color-mix(in srgb, var(--er-ink-gold) 15%, transparent); }
.hp-btn--ink { background: var(--er-ink); border-color: var(--er-ink); color: var(--er-parchment); }
.hp-btn--ink:hover { background: var(--er-ink); filter: brightness(1.25); }
.hp-btn--sm { min-height: 36px; padding: 4px 12px; font-size: 14px; }

/* personnages joués */
.hp-played { list-style: none; margin: 0; padding: 0; }
.hp-played-row {
  display: grid;
  grid-template-columns: 34px minmax(0, 1fr) 74px minmax(90px, 130px) minmax(96px, 170px);
  align-items: center;
  gap: 10px;
  padding: 7px 0;
  border-bottom: 1px solid var(--er-parchment-line);
  font-size: 16px;
}
.hp-face { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; background: var(--er-ink); }
.hp-who { min-width: 0; overflow-wrap: anywhere; }
.hp-level { font-family: var(--er-font-display); font-weight: 700; color: var(--er-ink); text-transform: uppercase; font-size: 15px; }
.hp-elements { display: inline-flex; align-items: center; gap: 3px; font-size: 13px; color: var(--er-ink-soft); }
.hp-elements > span:last-child { margin-left: 4px; }
.hp-dot { width: 11px; height: 11px; border-radius: 50%; box-shadow: 0 0 0 1px rgba(58, 36, 20, .35); }
.hp-link { color: var(--er-ink-red); font-size: 15px; text-decoration: underline; overflow-wrap: anywhere; }
.hp-link:focus-visible, .hp-btn:focus-visible, .hp-ach-btn:focus-visible { outline: 2px solid var(--er-ink-red); outline-offset: 2px; }

/* métiers */
.hp-jobs { margin: 0; display: flex; flex-direction: column; gap: 8px; }
.hp-jobs-row { display: grid; grid-template-columns: 100px minmax(0, 1fr); align-items: center; gap: 10px; }
.hp-jobs-row dt { font-size: 15px; color: var(--er-ink-soft); overflow-wrap: anywhere; }
.hp-jobs-row dd { margin: 0; }
.hp-chips { list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; gap: 6px; }
.hp-job {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  padding: 4px 10px 4px 5px;
  border: 1px solid var(--er-parchment-line);
  background: var(--er-parchment-light);
  font-size: 15px;
}
.hp-job img { width: 26px; height: 26px; object-fit: contain; }
.hp-job strong { font-family: var(--er-font-display); }

/* donjons */
.hp-cols { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
.hp-col { padding: 10px 12px; border: 1px solid var(--er-parchment-line); background: var(--er-parchment-light); }
.hp-col-h {
  display: flex;
  align-items: center;
  gap: 7px;
  margin: 0 0 8px;
  padding-bottom: 6px;
  border-bottom: 2px solid var(--state);
  font-family: var(--er-font-display);
  font-size: 13px;
  letter-spacing: .06em;
  text-transform: uppercase;
  color: var(--er-ink);
}
.hp-col-icon { flex: none; display: grid; place-items: center; width: 22px; height: 22px; border-radius: 50%; background: var(--state); color: var(--er-parchment); }
.hp-count { margin-left: auto; font-family: var(--er-font-body); color: var(--er-ink-soft); }
.hp-dlist { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 6px; }
.hp-dungeon { display: grid; grid-template-columns: 30px 30px minmax(0, 1fr); align-items: center; gap: 6px; font-size: 14px; line-height: 1.3; }
.hp-boss { width: 30px; height: 30px; object-fit: contain; }
.hp-boss--none { display: block; border-radius: 50%; background: var(--er-parchment-fold); }
.hp-dlevel { font-size: 13px; color: var(--er-ink-soft); }
.hp-dname { color: var(--er-ink); }
.hp-expe { display: inline-block; margin-left: 4px; padding: 0 4px; border: 1px solid var(--er-ink-red); font-size: 11px; color: var(--er-ink-red); white-space: nowrap; }
.hp-more { margin: 6px 0 0; font-size: 13px; color: var(--er-ink-soft); }

/* succès visés */
.hp-targets { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.hp-target {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, var(--er-ink-cherche) 45%, transparent);
  background: color-mix(in srgb, var(--er-ink-cherche) 7%, transparent);
}
.hp-target .hp-boss { width: 34px; height: 34px; }
.hp-target-body { min-width: 0; }
.hp-target-name { margin: 0 0 6px; font-size: 15px; }
.hp-ach-btn {
  min-height: 32px;
  padding: 3px 10px;
  border: 1px solid var(--er-ink-cherche);
  background: var(--er-parchment-light);
  color: var(--er-ink);
  font: inherit;
  font-size: 14px;
  cursor: help;
}
.hp-tip {
  /* ancrée au cadre du donjon (pleine largeur) : jamais hors de la fiche, même sur téléphone */
  position: absolute;
  z-index: 3;
  left: 8px;
  right: 8px;
  bottom: calc(100% + 4px);
  padding: 6px 9px;
  background: var(--er-ink);
  color: var(--er-parchment);
  font-size: 13px;
  line-height: 1.35;
  box-shadow: 0 6px 14px rgba(20, 12, 6, .35);
  display: none;
  pointer-events: none;
}
.hp-ach-btn:hover + .hp-tip, .hp-ach-btn:focus + .hp-tip { display: block; }
.hp-hint { margin: 6px 0 0; font-size: 13px; color: var(--er-ink-muted); }

/* disponibilités, envies, entraide */
.hp-two { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; align-items: start; }
.hp-stack { display: flex; flex-direction: column; gap: 16px; }
.hp-grid { border-collapse: separate; border-spacing: 3px; font-size: 12px; color: var(--er-ink-soft); }
.hp-grid th { font-weight: 400; text-align: left; padding-right: 4px; }
.hp-grid thead th { text-align: center; font-family: var(--er-font-display); letter-spacing: .06em; text-transform: uppercase; }
.hp-grid abbr { text-decoration: none; }
.hp-grid tbody td { width: 34px; height: 20px; border: 1px solid var(--er-parchment-line); background: var(--er-parchment-light); }
.hp-grid td.is-on { background: var(--er-ink-red); border-color: var(--er-ink-red); }
.hp-tag { padding: 5px 10px; border: 1px solid var(--er-parchment-line); background: var(--er-parchment-light); font-size: 15px; color: var(--er-ink); }
.hp-box { padding: 12px 14px; border: 1px solid var(--er-parchment-line); background: color-mix(in srgb, var(--er-ink-gold) 9%, transparent); }
.hp-box--need { background: color-mix(in srgb, var(--er-ink-cherche) 9%, transparent); }
.hp-box--need .hp-h { color: var(--er-ink-red); }
.hp-note { margin: 10px 0 0; font-style: italic; font-size: 15px; color: var(--er-ink-soft); overflow-wrap: anywhere; }

.sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }

@media (max-width: 760px) {
  .hp-played-row { grid-template-columns: 34px minmax(0, 1fr) auto; row-gap: 2px; }
  .hp-elements { grid-column: 2; }
  .hp-link, .hp-link-none { grid-column: 3; justify-self: end; }
  .hp-jobs-row { grid-template-columns: 1fr; gap: 4px; }
  .hp-cols, .hp-targets, .hp-two { grid-template-columns: minmax(0, 1fr); }
  .hp-grid tbody td { width: auto; min-width: 26px; }
  .hp-grid { width: 100%; }
}
</style>
