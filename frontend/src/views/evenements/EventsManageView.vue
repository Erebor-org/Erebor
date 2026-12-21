<template>
  <div class="en-page em-page">
    <header class="em-header">
      <div>
        <Kicker size="lg">Animation · réservé aux animateurs et à la table ronde</Kicker>
        <h1 class="tv-h1 er-carved">Gérer les événements</h1>
      </div>
      <ButtonRoyal @click="startNew">+ Nouvel événement</ButtonRoyal>
    </header>

    <p v-if="loading && !list" class="tv-state">Chargement de la gestion…</p>
    <p v-else-if="listError" class="tv-error" role="alert">{{ listError }} <button type="button" class="tv-link" @click="loadList">Réessayer</button></p>

    <div v-else-if="list" class="em-layout">
      <!-- Sur un écran étroit, la liste devient un choix au-dessus de l'événement. -->
      <div class="em-picker">
        <label for="em-pick" class="pf-label">Événement</label>
        <ErSelect id="em-pick" :model-value="creating ? null : selectedId" :options="pickerOptions" :placeholder="creating ? 'Nouvel événement' : 'Choisir un événement'" @update:model-value="(id) => id && select(Number(id))" />
      </div>
      <div class="em-side">
        <ManageList :items="items" :selected-id="creating ? null : selectedId" :now="now" @select="select" />
        <ManageTypePoll :poll="list.typePoll" :ideas-unseen="list.ideasUnseen" @changed="loadList" />
      </div>

      <FramePanel as="section" variant="pierre" still class="em-main" aria-labelledby="em-title">
        <!-- Un nouvel événement : l'onglet Infos seul, jusqu'au premier enregistrement. -->
        <template v-if="creating">
          <h2 id="em-title" class="em-title">Nouvel événement</h2>
          <ManageInfos :detail="null" :members="members" @created="onCreated" />
        </template>

        <p v-else-if="!selectedId" class="eg-empty">Choisis un événement à gauche, ou crée-en un.</p>
        <p v-else-if="detailLoading && !detail" class="tv-state">Chargement de l’événement…</p>
        <p v-else-if="detailError" class="tv-error" role="alert">{{ detailError }}</p>

        <template v-else-if="detail">
          <div class="em-top">
            <div class="em-pills">
              <MomentPill :event="detail" />
              <TypeChip :type="detail.type" />
              <TeamChip :event="detail" />
            </div>
            <RouterLink :to="`/evenements/${detail.slug}`" class="tv-link em-public">Voir la page publique →</RouterLink>
          </div>
          <h2 id="em-title" class="em-title">{{ detail.title }}</h2>

          <div ref="tabsEl" class="em-tabs" role="tablist" aria-label="Gestion de l’événement">
            <button
              v-for="t in tabs"
              :id="`em-tab-${t.key}`"
              :key="t.key"
              type="button"
              role="tab"
              class="em-tab"
              :class="{ 'is-active': tab === t.key }"
              :aria-selected="tab === t.key ? 'true' : 'false'"
              :aria-controls="`em-panel-${t.key}`"
              @click="setTab(t.key)"
            >
              {{ t.label }}<span v-if="tabBadge(t.key)" class="em-tab-badge">{{ tabBadge(t.key) }}</span>
            </button>
          </div>

          <div :id="`em-panel-${tab}`" role="tabpanel" :aria-labelledby="`em-tab-${tab}`" class="em-panel">
            <ManageInfos v-if="tab === 'infos'" :key="`i-${detail.id}`" :detail="detail" :members="members" @update="onUpdate" @deleted="onDeleted" @go="setTab" />
            <ManagePoll v-else-if="tab === 'sondage'" :key="`p-${detail.id}`" :detail="detail" @update="onUpdate" />
            <ManageRegistrations v-else-if="tab === 'inscrits'" :key="`r-${detail.id}`" :detail="detail" :members="members" @update="onUpdate" />
            <ManageCourseSteps v-else-if="tab === 'parcours'" :key="`pa-${detail.id}`" :detail="detail" @go="setTab" />
            <ManageCourseLive v-else-if="tab === 'direct'" :key="`d-${detail.id}`" :detail="detail" @go="setTab" />
            <template v-else-if="tab === 'equipes'">
              <ManageTeamsFree v-if="detail.teamFormation === 'FREE'" :key="`e-${detail.id}`" :detail="detail" :now="now" @update="onUpdate" />
              <ManageTeamsDraw v-else :key="`e-${detail.id}`" :detail="detail" :now="now" @update="onUpdate" />
            </template>
            <ManagePot v-else-if="tab === 'cagnotte'" :key="`c-${detail.id}`" :detail="detail" @update="onUpdate" />
            <template v-else-if="tab === 'resultats'">
              <ManageResultsTeams v-if="detail.participation === 'TEAM'" :key="`s-${detail.id}`" :detail="detail" :before-publish="courseEnding" @update="onUpdate" />
              <ManageResults v-else :key="`s-${detail.id}`" :detail="detail" :before-publish="courseEnding" @update="onUpdate" />
              <ManageCourseEnding v-if="detail.type === 'ORIENTATION' && detail.status !== 'CANCELLED'" ref="endingRef" :key="`f-${detail.id}`" :detail="detail" />
            </template>
          </div>
        </template>
      </FramePanel>
    </div>
  </div>
</template>

<script setup>
// La gestion des événements (spec 12, § 9.7, maquette Q5) : page outil, réservée aux animateurs et
// à la table ronde. À gauche la liste et le vote du prochain type ; à droite cinq onglets. Le
// serveur vérifie EVENT_MANAGE à chaque appel ; ?evenement= et ?onglet= gardent la sélection.
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import MomentPill from '@/components/evenements/MomentPill.vue';
import TypeChip from '@/components/evenements/TypeChip.vue';
import ManageInfos from '@/components/evenements/gestion/ManageInfos.vue';
import ManageList from '@/components/evenements/gestion/ManageList.vue';
import ManagePoll from '@/components/evenements/gestion/ManagePoll.vue';
import ManagePot from '@/components/evenements/gestion/ManagePot.vue';
import ManageRegistrations from '@/components/evenements/gestion/ManageRegistrations.vue';
import ManageCourseEnding from '@/components/evenements/gestion/ManageCourseEnding.vue';
import ManageCourseLive from '@/components/evenements/gestion/ManageCourseLive.vue';
import ManageCourseSteps from '@/components/evenements/gestion/ManageCourseSteps.vue';
import ManageResults from '@/components/evenements/gestion/ManageResults.vue';
import ManageResultsTeams from '@/components/evenements/gestion/ManageResultsTeams.vue';
import ManageTypePoll from '@/components/evenements/gestion/ManageTypePoll.vue';
import ManageTeamsDraw from '@/components/evenements/gestion/ManageTeamsDraw.vue';
import ManageTeamsFree from '@/components/evenements/gestion/ManageTeamsFree.vue';
import TeamChip from '@/components/evenements/equipes/TeamChip.vue';
import { useNow } from '@/composables/useNow';
import { adminEvents, eventsError } from '@/services/eventsApi';
import { listLine, manageTabs, pendingBadge, sortManageList } from '@/utils/eventsManage';
import '@/components/entraide/entraide.css';
import '@/components/taverne/taverne.css';
import '@/components/profil/profil.css';

const route = useRoute();
const router = useRouter();
const now = useNow();

const list = ref(null);
const loading = ref(false);
const listError = ref('');
const members = ref([]);
const detail = ref(null);
const detailLoading = ref(false);
const detailError = ref('');

const selectedId = computed(() => {
  const id = Number(route.query.evenement);
  return Number.isInteger(id) && id > 0 ? id : null;
});
const items = computed(() => sortManageList(list.value?.items));
const pickerOptions = computed(() => items.value.map((item) => {
  const todo = pendingBadge(item);
  return { value: item.id, label: item.title, hint: `${listLine(item, now.value)}${todo ? ` · ${todo.label} à faire` : ''}` };
}));
const creating = computed(() => route.query.nouveau === '1');
const tabs = computed(() => manageTabs(detail.value));
// Course d'orientation : le message de fin s'enregistre avant la publication des résultats.
const endingRef = ref(null);
const courseEnding = computed(() => (detail.value?.type === 'ORIENTATION' ? () => endingRef.value?.save() : null));
const tab = computed(() => (tabs.value.some((t) => t.key === route.query.onglet) ? route.query.onglet : 'infos'));

function tabBadge(key) {
  const d = detail.value;
  if (!d) return '';
  if (key === 'inscrits') return String(d.registered + (d.waitlist || 0));
  if (key === 'resultats' && d.moment === 'RESULTS_PENDING') return '!';
  if (key === 'sondage' && d.poll?.slots?.length) return String(d.poll.slots.length);
  if (key === 'equipes' && d.toSettle) return '!';
  if (key === 'equipes' && d.teams) return String(d.teams.length);
  if (key === 'direct' && d.type === 'ORIENTATION' && d.moment === 'LIVE') return '●';
  return '';
}

async function loadList() {
  loading.value = true;
  listError.value = '';
  try {
    list.value = await adminEvents.list();
  } catch (e) {
    listError.value = eventsError(e, 'La gestion n’a pas pu être lue.');
  } finally {
    loading.value = false;
  }
}

async function loadDetail() {
  if (!selectedId.value) {
    detail.value = null;
    return;
  }
  detailLoading.value = true;
  detailError.value = '';
  try {
    detail.value = await adminEvents.detail(selectedId.value);
  } catch (e) {
    detail.value = null;
    detailError.value = eventsError(e, 'Cet événement n’a pas pu être lu.');
  } finally {
    detailLoading.value = false;
  }
}

function select(id) {
  router.replace({ query: { evenement: id, onglet: id === selectedId.value ? route.query.onglet : undefined } });
}
const tabsEl = ref(null);
async function setTab(key) {
  await router.replace({ query: { ...route.query, onglet: key === 'infos' ? undefined : key } });
  // Les onglets sont plus courts que la fiche : on ramène les onglets en vue s'ils en sont sortis.
  await nextTick();
  const top = tabsEl.value?.getBoundingClientRect().top;
  if (top !== undefined && top < 64) window.scrollBy({ top: top - 80 });
}
function startNew() {
  router.replace({ query: { nouveau: '1' } });
}

/** Un onglet a changé l'événement : on garde le détail renvoyé et on relit la liste. */
function onUpdate(next) {
  detail.value = next;
  loadList();
}
function onCreated(created) {
  detail.value = created;
  loadList();
  router.replace({ query: { evenement: created.id } });
}
async function onDeleted() {
  detail.value = null;
  await loadList();
  router.replace({ query: items.value.length ? { evenement: items.value[0].id } : {} });
}

onMounted(async () => {
  // La liste et l'événement demandé se chargent ensemble.
  if (selectedId.value) loadDetail();
  await loadList();
  // Sans choix dans l'adresse : le premier de la liste (ce qui attend une action).
  if (!selectedId.value && !creating.value && items.value.length) {
    router.replace({ query: { evenement: items.value[0].id } });
  }
  adminEvents.members().then((r) => { members.value = r.items; }).catch(() => { members.value = []; });
});
watch(selectedId, (id) => { if (id !== detail.value?.id) loadDetail(); });
</script>

<style scoped>
.em-page { max-width: 1440px; }
.em-header { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 16px 32px; margin-bottom: 22px; }
.em-layout { display: grid; grid-template-columns: 340px minmax(0, 1fr); gap: 22px; align-items: start; }
.em-picker { display: none; }
.em-side { display: flex; flex-direction: column; gap: 18px; min-width: 0; }
.em-main { display: flex; flex-direction: column; gap: 14px; padding: 22px 24px; min-width: 0; }
.em-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
.em-pills { display: flex; flex-wrap: wrap; gap: 8px; }
.em-public { font-size: 14px; }
.em-title { margin: 0; font-family: var(--er-font-display); font-size: 28px; font-weight: 600; line-height: 1.2; color: var(--er-gold-pale); }
.em-tabs { display: flex; flex-wrap: wrap; gap: 2px; border-bottom: 1px solid var(--er-line); }
.em-tab {
  display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 14px;
  font-family: var(--er-font-display); font-size: 15px; color: var(--er-text-soft);
  background: none; border: 0; border-bottom: 2px solid transparent; cursor: pointer;
}
.em-tab:hover { color: var(--er-text); }
.em-tab.is-active { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.em-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.em-tab-badge { padding: 0 6px; border: 1px solid var(--er-line); font-family: var(--er-font-body); font-size: 11px; color: var(--er-gold-light); }
.em-panel { padding-top: 6px; }
@media (max-width: 1000px) {
  .em-layout { grid-template-columns: minmax(0, 1fr); }
  .em-picker { display: block; }
  .em-side { order: 2; }
  .em-side :deep(.ml) { display: none; }
}
@media (max-width: 640px) {
  .em-main { padding: 18px 14px; }
  .em-tab { padding: 0 10px; font-size: 14px; }
}
</style>
