<template>
  <RegistreToolsLayout
    tool="portes"
    :counts="data ? { portes: data.requests.length } : {}"
    kicker="Outils · Enrôleurs et table ronde"
    title="Les portes de la Montagne"
    intro="Qui demande à entrer, qui voyage sur le site et cherche une guilde."
  >
    <RecruitTraveler v-if="recruiting" :key="recruiting.id" :traveler="recruiting" @close="recruiting = null" @done="recruited" />

    <div v-else class="dv">
      <div class="dv-tabs" role="tablist" aria-label="Les portes" @keydown.left.prevent="move(-1)" @keydown.right.prevent="move(1)">
        <button
          v-for="t in tabs"
          :id="`dv-tab-${t.key}`"
          :key="t.key"
          type="button"
          role="tab"
          class="dv-tab"
          :aria-selected="tab === t.key ? 'true' : 'false'"
          :tabindex="tab === t.key ? 0 : -1"
          aria-controls="dv-panel"
          @click="tab = t.key"
        >{{ t.label }}<template v-if="data"> ({{ t.count }})</template></button>
      </div>

      <div id="dv-panel" class="dv-panel" role="tabpanel" :aria-labelledby="`dv-tab-${tab}`">
        <p v-if="error" class="tool-error" role="alert">{{ error }} <button type="button" class="tool-btn tool-btn--sm" @click="load">Réessayer</button></p>
        <p v-else-if="!data" class="tool-note" role="status">On regarde qui est à la porte…</p>

        <!-- Demandes à vérifier -->
        <template v-else-if="tab === 'requests'">
          <FramePanel variant="pierre" still flush>
            <p v-if="!data.requests.length" class="dv-empty">Personne n'attend à la porte.</p>
            <ul v-else class="dv-list" aria-label="Demandes à vérifier">
              <DoorRow v-for="r in data.requests" :key="r.id" :character="r.character" :username="r.username" :discord="r.discord" :tone="r.kind === 'ANCIEN' ? 'silver' : 'gold'">
                <template #who><template v-if="r.sheets.length === 1"> · {{ sheetLine(r.sheets[0]) }}</template></template>
                <template #discord>{{ discordLine(r.discord, r.kind) }} · {{ ago(r.createdAt) }}</template>
                <template #actions>
                  <ButtonRoyal size="sm" :disabled="busy || r.blacklisted || !r.sheets.length || (r.sheets.length > 1 && !picks[r.id])" :aria-label="`Valider la demande de ${r.character.pseudo}`" @click="accept(r)">Valider</ButtonRoyal>
                  <button type="button" class="tool-btn" :disabled="busy" :aria-label="`Refuser la demande de ${r.character.pseudo}`" @click="refusing = r">Refuser</button>
                </template>
                <template v-if="r.blacklisted || r.sheets.length !== 1" #more>
                  <p v-if="r.blacklisted" class="tool-error">Ce personnage est sur la blacklist : la demande ne peut qu'être refusée.</p>
                  <p v-else-if="!r.sheets.length" class="tool-error">Un autre compte est déjà relié à cette fiche. Si ce n'est pas la bonne personne, la table ronde peut le délier.</p>
                  <div v-else class="tool-field">
                    <span>Le registre a {{ r.sheets.length }} fiches à ce pseudo : laquelle ?</span>
                    <ErSelect v-model="picks[r.id]" trigger-class="er-stone-in tool-input" :aria-label="`Fiche de ${r.character.pseudo}`" placeholder="Choisir la fiche" :options="r.sheets.map((s) => ({ value: s.id, label: `${s.rank}, ${sheetLine(s)}` }))" />
                  </div>
                </template>
              </DoorRow>
            </ul>
          </FramePanel>
          <p class="dv-note">Vérifie que la personne sur Discord est bien celle du registre. Avec le rôle <strong>membre</strong>, le compte est relié tout seul et n'attend pas ici ; le salon recrutement en est prévenu{{ canUnlink ? ', et tu peux délier' : ', et la table ronde peut délier' }}.</p>

          <section v-if="data.linked.length" class="dv-linked" aria-labelledby="dv-linked">
            <h2 id="dv-linked" class="dv-h2">Reliés ces 30 derniers jours</h2>
            <FramePanel variant="pierre" still flush>
              <ul class="dv-list">
                <DoorRow v-for="l in data.linked" :key="l.userId" :character="l.character" :username="l.username" :discord="l.discord" :tone="l.former ? 'silver' : 'gold'">
                  <template #who> · {{ l.former ? 'ancien membre' : 'membre' }}</template>
                  <template #discord>{{ l.by ? `demande validée par ${l.by}` : 'relié tout seul par son rôle Discord' }} · {{ ago(l.linkedAt) }}</template>
                  <template v-if="canUnlink" #actions>
                    <button type="button" class="tool-btn" :aria-label="`Délier le compte de ${l.character.pseudo}`" @click="unlinking = l">Délier</button>
                  </template>
                </DoorRow>
              </ul>
            </FramePanel>
          </section>
        </template>

        <!-- Voyageurs qui cherchent une guilde -->
        <template v-else-if="tab === 'travelers'">
          <FramePanel variant="pierre" still flush>
            <p v-if="!data.travelers.length" class="dv-empty">Aucun voyageur ne cherche une guilde pour l'instant.</p>
            <ul v-else class="dv-list" aria-label="Voyageurs qui cherchent une guilde">
              <DoorRow v-for="t in data.travelers" :key="t.id" :character="t" :username="t.username" :discord="t.discord" tone="bronze">
                <template #who><template v-if="t.level"> · niveau {{ t.level }}</template></template>
                <template #discord>{{ discordLine(t.discord) }}<template v-if="t.joinedSite"> · sur le site depuis le {{ dayLabel(t.joinedSite) }}</template></template>
                <template #actions>
                  <ButtonRoyal size="sm" :aria-label="`Recruter ${t.pseudo}`" @click="recruiting = t">Recruter</ButtonRoyal>
                  <button type="button" class="tool-btn" :aria-label="`Voir la fiche de ${t.pseudo}`" @click="viewing = t">Voir la fiche</button>
                </template>
              </DoorRow>
            </ul>
          </FramePanel>
          <p class="dv-note">Seuls les voyageurs de Tylezia qui ont coché « Je cherche une guilde ». Comparés à la blacklist avant d'apparaître ici.</p>
        </template>

        <!-- Amis -->
        <template v-else>
          <FramePanel variant="pierre" still flush>
            <p v-if="!data.friends.length" class="dv-empty">Aucun ami de la Montagne n'a de compte pour l'instant.</p>
            <ul v-else class="dv-list" aria-label="Amis de la Montagne">
              <DoorRow v-for="f in data.friends" :key="f.userId" :character="f.character" :username="f.username" :discord="f.discord" tone="silver">
                <template #who>{{ f.character ? ' · ' : '' }}{{ pastOf(f) }}</template>
                <template #discord>{{ discordLine(f.discord) }}<template v-if="f.forced"> · statut choisi par un Meneur</template></template>
                <template v-if="f.character" #actions>
                  <button type="button" class="tool-btn" :aria-label="`Voir la fiche de ${f.character.pseudo}`" @click="viewing = f.character">Voir la fiche</button>
                </template>
              </DoorRow>
            </ul>
          </FramePanel>
          <p class="dv-note">Les anciens membres, et ceux qui portent le rôle « ancien » sur Discord.</p>
        </template>
      </div>
    </div>

    <ToolConfirm :open="!!refusing" :title="`Refuser la demande de ${refusing?.character.pseudo ?? ''} ?`" confirm-label="Refuser" :busy="busy" @cancel="refusing = null" @confirm="refuse">
      <p>Son compte reste, sans fiche du registre. La page d'entrée lui dira que ce personnage n'a pas été reconnu.</p>
    </ToolConfirm>
    <ToolConfirm :open="!!unlinking" :title="`Délier le compte de ${unlinking?.character.pseudo ?? ''} ?`" confirm-label="Délier" :busy="busy" @cancel="unlinking = null" @confirm="unlink">
      <p>Le compte « {{ unlinking?.username }} » n'aura plus cette fiche. La fiche reste au registre, avec tout son historique.</p>
    </ToolConfirm>
    <OutsiderSheet :who="viewing" @close="viewing = null" />
  </RegistreToolsLayout>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import DoorRow from '@/components/portes/DoorRow.vue';
import RecruitTraveler from '@/components/portes/RecruitTraveler.vue';
import OutsiderSheet from '@/components/portes/OutsiderSheet.vue';
import { doorsApi } from '@/services/doorsApi';
import { apiError } from '@/services/registreApi';
import { useAuthStore } from '@/stores/authStore';
import { useToasts } from '@/composables/useToasts';
import { dayLabel, discordLine, sheetLine } from '@/utils/doors';
import { ago } from '@/utils/entraide';
import { monthLabel } from '@/utils/memberStatus';

// « Les portes de la Montagne » (lot 16, maquette V4) : les demandes à vérifier, les voyageurs qui
// cherchent une guilde, les amis. Enrôleurs et table ronde ; délier est réservé à la table ronde.
const auth = useAuthStore();
const { toast, toastError } = useToasts();
const canUnlink = computed(() => ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'].some((r) => auth.roles.includes(r)));

const data = ref(null);
const error = ref('');
const busy = ref(false);
const tab = ref('requests');
const picks = reactive({});
const recruiting = ref(null);
const refusing = ref(null);
const unlinking = ref(null);
const viewing = ref(null);

const tabs = computed(() => [
  { key: 'requests', label: 'Demandes à vérifier', count: data.value?.requests.length },
  { key: 'travelers', label: 'Voyageurs qui cherchent une guilde', count: data.value?.travelers.length },
  { key: 'friends', label: 'Amis de la Montagne', count: data.value?.friends.length },
]);
function move(step) {
  const i = tabs.value.findIndex((t) => t.key === tab.value);
  tab.value = tabs.value[(i + step + tabs.value.length) % tabs.value.length].key;
  nextTick(() => document.getElementById(`dv-tab-${tab.value}`)?.focus());
}
function pastOf(friend) {
  if (!friend.since) return 'jamais au registre';
  return friend.until ? `dans la guilde de ${monthLabel(friend.since)} à ${monthLabel(friend.until)}` : `dans la guilde dès ${monthLabel(friend.since)}`;
}

async function load() {
  error.value = '';
  try {
    data.value = await doorsApi.all();
  } catch (e) {
    error.value = apiError(e, 'La page n\'a pas pu être chargée.');
  }
}
/** Une action, puis la liste relue : quelqu'un d'autre a pu répondre entre-temps. */
async function act(call, success, done) {
  if (busy.value) return;
  busy.value = true;
  try {
    await call();
    toast(success);
  } catch (e) {
    toastError(apiError(e));
  } finally {
    done?.();
    busy.value = false;
  }
  await load();
}
const accept = (r) => act(() => doorsApi.accept(r.id, picks[r.id] ?? r.sheets[0].id), `${r.character.pseudo} : compte relié.`);
const refuse = () => act(() => doorsApi.refuse(refusing.value.id), `Demande de ${refusing.value.character.pseudo} refusée.`, () => { refusing.value = null; });
const unlink = () => act(() => doorsApi.unlink(unlinking.value.userId), `${unlinking.value.character.pseudo} : compte délié.`, () => { unlinking.value = null; });
function recruited({ pseudo, rank }) {
  recruiting.value = null;
  toast(`${pseudo} rejoint la guilde${rank ? ` (${rank})` : ''}.`);
  load();
}

onMounted(load);
</script>

<style scoped>
.dv, .dv-panel, .dv-linked { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
.dv-tabs { display: flex; flex-wrap: wrap; gap: 6px; border-bottom: 1px solid var(--er-line); }
.dv-tab { min-height: 48px; padding: 10px 16px; border: 1px solid var(--er-line); border-bottom: 0; border-top: 3px solid transparent; background: color-mix(in srgb, var(--er-bg) 45%, transparent); font-family: var(--er-font-display); font-size: 15px; letter-spacing: .04em; color: var(--er-muted); text-align: left; cursor: pointer; }
.dv-tab[aria-selected='true'] { border-top-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 18%, transparent); color: var(--er-gold-pale); }
.dv-tab:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.dv-list { margin: 0; padding: 6px 0; list-style: none; }
.dv-empty { margin: 0; padding: 32px 20px; text-align: center; font-size: 17px; color: var(--er-text-soft); }
.dv-note { margin: 0; padding: 12px 14px; font-size: 15px; line-height: 1.5; color: var(--er-text-soft); background: color-mix(in srgb, var(--er-bg) 45%, transparent); border-left: 3px solid var(--er-gold); }
.dv-note strong { color: var(--er-text); }
.dv-linked { margin-top: 12px; }
.dv-h2 { margin: 0; font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-gold-pale); }
@media (max-width: 640px) { .dv-tabs { flex-direction: column; border-bottom: 0; } .dv-tab { border-bottom: 1px solid var(--er-line); border-top-width: 1px; } .dv-tab[aria-selected='true'] { border-color: var(--er-gold); } }
</style>
