<template>
  <div class="rt">
    <FramePanel as="section" variant="pierre" still class="rt-panel" :aria-labelledby="titleId">
      <header class="rt-head">
        <img :src="classIcon(draft.class, traveler)" alt="" class="rt-portrait" width="64" height="64" />
        <div>
          <h2 :id="titleId" ref="heading" class="rt-title" tabindex="-1">Recruter {{ traveler.pseudo }}</h2>
          <p class="rt-sub">Ce personnage existe déjà sur le site : tout ce qui est connu est repris.</p>
        </div>
      </header>
      <form class="rt-form" novalidate @submit.prevent="submit">
        <label class="tool-field">Pseudo<input v-model="draft.pseudo" class="er-stone-in tool-input" maxlength="255" autocomplete="off" /></label>
        <label class="tool-field">Pseudo Ankama<input v-model="draft.ankamaPseudo" class="er-stone-in tool-input" maxlength="255" autocomplete="off" /></label>
        <div class="tool-field"><span>Classe</span><ErSelect v-model="draft.class" trigger-class="er-stone-in tool-input" aria-label="Classe" :options="CLASS_KEYS.map((k) => ({ value: k, label: classLabel(k) }))" /></div>
        <div class="tool-field"><span>Enrôleur</span><ErSelect v-model="draft.recruiterId" trigger-class="er-stone-in tool-input" aria-label="Enrôleur" placeholder="Choisir un enrôleur" :options="recruiterOptions" /></div>
        <div class="tool-field"><span>Arrivée en guilde</span><ErDateField v-model="draft.recruitedAt" mode="date" trigger-class="er-stone-in tool-input" min="2000-01-01" :max="today" aria-label="Arrivée en guilde" /></div>
        <div class="tool-field"><span>Rang de départ</span><p class="rt-rank">{{ tier?.name ?? '…' }}</p></div>
        <label class="rt-check">
          <input v-model="confirmed" type="checkbox" />
          <span v-if="traveler.discord?.username">C'est bien la personne qui s'appelle <strong>{{ traveler.discord.username }}</strong> sur Discord : relier son compte</span>
          <span v-else>C'est bien la personne du compte <strong>{{ traveler.username }}</strong> : relier son compte</span>
        </label>
        <p v-if="listError" class="tool-error rt-wide" role="alert">{{ listError }}</p>
        <p v-if="error" class="tool-error rt-wide" role="alert">{{ error }}</p>
        <div class="rt-actions">
          <ButtonRoyal type="submit" :disabled="busy">{{ busy ? 'Inscription…' : 'L\'inscrire au registre' }}</ButtonRoyal>
          <button type="button" class="tool-btn" :disabled="busy" @click="$emit('close')">Annuler</button>
        </div>
      </form>
    </FramePanel>

    <div class="rt-change">
      <FramePanel variant="pierre" still class="rt-card">
        <span class="rt-card-top"><img :src="classIcon(traveler.class, traveler)" alt="" class="rt-mini rt-mini--bronze" width="56" height="56" /><span><strong>{{ traveler.pseudo }}</strong><span>{{ classLabel(traveler.class) }}</span></span></span>
        <StatusPlate status="VOYAGEUR" />
        <span class="rt-card-foot">Tylezia<template v-if="traveler.seeksGuild"> · cherche une guilde</template></span>
      </FramePanel>
      <span class="rt-arrow" role="img" aria-label="devient">→</span>
      <FramePanel variant="pierre" still class="rt-card">
        <span class="rt-card-top"><img :src="classIcon(draft.class, traveler)" alt="" class="rt-mini" width="56" height="56" /><span><strong>{{ draft.pseudo.trim() || traveler.pseudo }}</strong><span>{{ classLabel(draft.class) }}</span></span></span>
        <StatusPlate status="MEMBRE" :label="tier?.name ?? ''" />
        <span class="rt-card-foot">{{ recruiter ? `Enrôleur : ${recruiter.pseudo}` : 'Enrôleur à choisir' }} · {{ draft.recruitedAt === today ? 'aujourd\'hui' : dayLabel(draft.recruitedAt) }}</span>
      </FramePanel>
    </div>
    <p class="rt-note">
      Même personnage, même compte : ses titres, ses séries, ses métiers et ses stuffs restent. Ses points d'avant ne comptent pas dans les classements de la guilde.
      La même proposition s'affiche quand on inscrit un membre avec le pseudo d'un voyageur.
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref, useId } from 'vue';
import ErDateField from '@/components/forms/ErDateField.vue';
import ErSelect from '@/components/forms/ErSelect.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StatusPlate from '@/components/royaume/StatusPlate.vue';
import { doorsApi } from '@/services/doorsApi';
import { apiError, fetchRanks, fetchRecruiters } from '@/services/registreApi';
import { useAuthStore } from '@/stores/authStore';
import { CLASS_KEYS, classIcon, classLabel } from '@/utils/classes';
import { dayLabel } from '@/utils/doors';
import { classicRanks, seniorityDays, seniorityRankIndex } from '@/utils/seniority';

// Recruter un voyageur (maquette V4, écran 9) : la même ligne passe au registre, sans rien ressaisir.
// Le serveur refait tous les contrôles d'une inscription (blacklist, pseudo, date, enrôleur).
const props = defineProps({ traveler: { type: Object, required: true } });
const emit = defineEmits(['close', 'done']);

const titleId = `rt-${useId()}`;
const auth = useAuthStore();
const heading = ref(null);
const pad = (n) => String(n).padStart(2, '0');
const now = new Date();
const today = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;

const draft = reactive({
  pseudo: props.traveler.pseudo, ankamaPseudo: props.traveler.ankamaPseudo ?? '', class: props.traveler.class,
  recruiterId: null, recruitedAt: today,
});
const confirmed = ref(false);
const busy = ref(false);
const error = ref('');
const listError = ref('');
const recruiters = ref([]);
const tiers = ref([]);

const recruiter = computed(() => recruiters.value.find((r) => r.id === draft.recruiterId) ?? null);
const recruiterOptions = computed(() => recruiters.value.map((r) => ({ value: r.id, label: r.id === auth.user?.characterId ? `${r.pseudo} (toi)` : r.pseudo })));
const tier = computed(() => tiers.value[seniorityRankIndex(seniorityDays(draft.recruitedAt), tiers.value)] ?? null);

onMounted(async () => {
  heading.value?.focus();
  fetchRanks().then((ranks) => { tiers.value = classicRanks(ranks); }).catch(() => {});
  try {
    recruiters.value = (await fetchRecruiters()).slice().sort((a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' }));
    if (recruiters.value.some((r) => r.id === auth.user?.characterId)) draft.recruiterId = auth.user.characterId;
  } catch (e) {
    listError.value = apiError(e, 'La liste des enrôleurs n\'a pas pu être lue.');
  }
});

async function submit() {
  if (busy.value) return;
  error.value = !draft.pseudo.trim() ? 'Écris le pseudo en jeu.'
    : !draft.ankamaPseudo.trim() ? 'Écris le pseudo Ankama.'
      : !draft.recruiterId ? 'Choisis l\'enrôleur.'
        : !draft.recruitedAt ? 'Choisis la date d\'arrivée.'
          : !confirmed.value ? 'Vérifie que c\'est bien cette personne, puis coche la case.'
            : '';
  if (error.value) return;
  busy.value = true;
  try {
    emit('done', await doorsApi.recruit(props.traveler.id, {
      pseudo: draft.pseudo.trim(), ankamaPseudo: draft.ankamaPseudo.trim(), class: draft.class,
      recruitedAt: draft.recruitedAt, recruiterId: draft.recruiterId, confirmed: true,
    }));
  } catch (e) {
    error.value = apiError(e, 'L\'inscription a échoué.');
  } finally {
    busy.value = false;
  }
}
</script>

<style scoped>
.rt { display: flex; flex-direction: column; gap: 18px; }
.rt-panel.rt-panel { padding: 28px; }
.rt-head { display: flex; align-items: center; gap: 14px; margin-bottom: 20px; }
.rt-portrait, .rt-mini { flex: none; border-radius: 50%; border: 2px solid var(--er-medal-gold); object-fit: cover; }
.rt-portrait { width: 64px; height: 64px; }
.rt-mini { width: 56px; height: 56px; }
.rt-mini--bronze { border-color: var(--er-medal-bronze); }
.rt-title { margin: 0; font-family: var(--er-font-display); font-size: 24px; font-weight: 600; color: var(--er-text); overflow-wrap: anywhere; outline: none; }
.rt-sub { margin: 2px 0 0; font-size: 16px; color: var(--er-text-soft); }
.rt-form { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px; }
.rt-rank { display: flex; align-items: center; min-height: 44px; margin: 0; font-family: var(--er-font-body); font-size: 16px; letter-spacing: 0; text-transform: none; color: var(--er-text); }
.rt-check { grid-column: 1 / -1; display: flex; align-items: center; gap: 10px; min-height: 44px; font-size: 16px; color: var(--er-text); cursor: pointer; }
.rt-check input { flex: none; width: 20px; height: 20px; accent-color: var(--er-gold); }
.rt-check input:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.rt-wide { grid-column: 1 / -1; }
.rt-actions { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.rt-change { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); gap: 24px; align-items: center; }
.rt-card.rt-card { display: flex; flex-direction: column; align-items: flex-start; gap: 14px; padding: 20px; }
.rt-card-top { display: flex; align-items: center; gap: 14px; min-width: 0; }
.rt-card-top > span { display: flex; flex-direction: column; min-width: 0; color: var(--er-text-soft); overflow-wrap: anywhere; }
.rt-card-top strong { font-family: var(--er-font-display); font-size: 20px; font-weight: 600; color: var(--er-text); }
.rt-card-foot { width: 100%; padding-top: 12px; border-top: 1px solid var(--er-line); font-size: 14px; color: var(--er-text-soft); }
.rt-arrow { font-size: 28px; color: var(--er-gold-light); }
.rt-note { margin: 0; padding: 12px 14px; font-size: 15px; line-height: 1.5; color: var(--er-text-soft); background: color-mix(in srgb, var(--er-bg) 45%, transparent); border-left: 3px solid var(--success); }
@media (max-width: 860px) {
  .rt-form { grid-template-columns: minmax(0, 1fr); }
  .rt-panel.rt-panel { padding: 22px 16px; }
  .rt-change { grid-template-columns: minmax(0, 1fr); gap: 10px; }
  .rt-arrow { justify-self: center; transform: rotate(90deg); }
  .rt-actions > * { flex: 1; }
}
</style>
