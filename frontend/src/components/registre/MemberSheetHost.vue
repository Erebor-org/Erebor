<template>
  <MemberSheet
    :member="member"
    :index="index"
    :total="total"
    :tiers="tiers"
    @close="sheet.close()"
    @prev="sheet.step(-1)"
    @next="sheet.step(1)"
    @select="sheet.open($event)"
    @add-mule="addMule"
  />

  <!-- Hors du registre, un lead garde son geste « Ajouter une mule » depuis la fiche. -->
  <MuleForm v-if="useOwn && canManage" :open="muleOpen" :main-member="muleMain" @close="muleOpen = false" @added="muleOpen = false" />

  <RegistreDialog :open="sealedOpen" labelledby="msh-sealed-title" @close="sheet.close()">
    <h2 id="msh-sealed-title" class="msh-title">{{ SEALED_TITLE }}</h2>
    <p class="msh-text">{{ SEALED_TEXT }} Les fiches reviennent dès qu’elle se termine.</p>
    <div class="msh-actions">
      <RouterLink :to="RESUME_PATH" class="msh-btn" @click="sheet.close()">Reprendre ma partie</RouterLink>
    </div>
  </RegistreDialog>
</template>

<script setup>
// L'hôte de la fiche de membre (spec 10.1, § 10), monté une fois dans App.vue : il montre l'unique
// MemberSheet pour le membre ouvert par le store (un clic sur un portrait, ou ?fiche=<id> dans
// l'adresse, sur n'importe quelle page), et lui prête ce qu'elle attend par REGISTRE_KEY :
// - dans le registre, ses données et ses gestes (rien ne change : précédent / suivant sur la liste
//   filtrée, actions des leads) ;
// - ailleurs, les siens, chargés à la première ouverture (GET /characters/, comme le registre).
// Les gestes de gestion restent vérifiés par le serveur. Pendant une partie d'Erebordle, les
// fiches sont scellées : un clic montre le message, pas la fiche. Un membre que le registre ne
// montre pas : rien ne s'ouvre.
import { computed, provide, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import MemberSheet from './MemberSheet.vue';
import MuleForm from './MuleForm.vue';
import RegistreDialog from './RegistreDialog.vue';
import { useMemberSheetStore } from '@/stores/memberSheetStore';
import { useAuthStore } from '@/stores/authStore';
import { useRegistre } from '@/composables/useRegistre';
import { REGISTRE_KEY, useRegistreActions } from '@/composables/useRegistreActions';
import { RESUME_PATH, SEALED_TEXT, SEALED_TITLE } from '@/utils/taverneSeal';

const sheet = useMemberSheetStore();
const auth = useAuthStore();
const route = useRoute();
const router = useRouter();

// Les données propres à l'hôte, créées à la première ouverture hors du registre.
const own = shallowRef(null);
function ownContext() {
  if (!own.value) {
    const reg = useRegistre();
    const actions = useRegistreActions({ refresh: reg.refresh, active: reg.active });
    own.value = { ...actions, ...reg };
    reg.load();
  }
  return own.value;
}

const sealed = computed(() => Boolean(auth.user?.sealed));
const useOwn = computed(() => !sheet.context);
// Hors du registre, la première ouverture charge les données (pas pendant une partie scellée).
watch(() => [sheet.id, sheet.context, sealed.value], () => {
  if (sheet.id !== null && !sheet.context && !sealed.value) ownContext();
}, { immediate: true });
const ctx = computed(() => sheet.context || own.value);
// MemberSheet et ses onglets lisent REGISTRE_KEY à la demande : on leur prête le contexte en cours.
provide(REGISTRE_KEY, new Proxy({}, {
  get: (_, key) => ctx.value?.[key],
  has: (_, key) => !!ctx.value && key in ctx.value,
}));

const canManage = computed(() => !!ctx.value?.canManage?.value);
const tiers = computed(() => ctx.value?.tiers?.value || []);
const member = computed(() => {
  if (sheet.id === null || sealed.value) return null;
  return ctx.value?.members?.value?.find((m) => m.id === sheet.id) || null;
});
const ids = computed(() => (member.value ? sheet.ids() : []));
const index = computed(() => ids.value.indexOf(sheet.id));
const total = computed(() => ids.value.length);
const sealedOpen = computed(() => sheet.id !== null && sealed.value);

// Un id inconnu une fois les données chargées (parti, archivé et caché…) : rien ne s'ouvre.
watch(() => [sheet.id, ctx.value?.loading?.value, ctx.value?.members?.value?.length], () => {
  if (sheet.id === null || sealed.value || !ctx.value || ctx.value.loading?.value) return;
  if (!member.value && ctx.value.members?.value?.length) sheet.close();
});

// L'adresse porte ?fiche=<characterId> (un lien partageable, sans changer de page).
watch(() => route.query.fiche, (v) => {
  const n = Number(v);
  if (Number.isInteger(n) && n > 0 && n !== sheet.id) sheet.open(n);
}, { immediate: true });
watch(() => sheet.id, (n) => {
  const current = route.query.fiche ? Number(route.query.fiche) : null;
  if (n === current) return;
  const query = { ...route.query };
  if (n === null) delete query.fiche;
  else query.fiche = String(n);
  router.replace({ query });
});

// « Ajouter une mule » : le registre a son formulaire ; ailleurs, celui de l'hôte.
const muleOpen = ref(false);
const muleMain = ref(null);
function addMule(m) {
  if (sheet.context?.onAddMule) {
    sheet.context.onAddMule(m);
    return;
  }
  muleMain.value = m && !m.isArchived ? m : null;
  muleOpen.value = true;
}
</script>

<style scoped>
.msh-title { margin: 0 0 8px; font-family: var(--er-font-display); font-size: 22px; color: var(--er-ink-red); }
.msh-text { margin: 0 0 14px; color: var(--er-ink); }
.msh-actions { display: flex; justify-content: flex-end; }
.msh-btn { display: inline-flex; align-items: center; min-height: 44px; padding: 0 16px; border: 1px solid var(--er-ink-gold); color: var(--er-ink); text-decoration: none; }
</style>
