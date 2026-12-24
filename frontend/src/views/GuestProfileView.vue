<template>
  <div class="gp">
    <CharacterForm
      v-if="editable"
      :key="character.id"
      v-model:draft="draft"
      editing
      :friend="status === 'AMI'"
      :busy="busy"
      :failure="failure"
      @submit="save"
    />
    <section v-else class="gp-sheet" aria-labelledby="gp-title">
      <Kicker size="lg">Mon profil</Kicker>
      <h1 id="gp-title" class="gp-title er-carved">{{ character?.pseudo || auth.user?.username }}</h1>
      <template v-if="character">
        <CharacterPreview class="gp-card" :character="character" :status="status" />
        <p class="gp-text">Cette fiche est celle du registre : un enrôleur peut la corriger.</p>
      </template>
      <p v-else class="gp-text">Un enrôleur vérifie ta demande. Ton personnage arrivera ici ensuite.</p>
    </section>

    <FramePanel as="section" variant="pierre" still class="gp-account" aria-labelledby="gp-account">
      <h2 id="gp-account" class="gp-h2">Compte et connexion</h2>
      <dl class="gp-facts">
        <div><dt>Identifiant du site</dt><dd>{{ auth.user?.username }}</dd></div>
        <div><dt>Mot de passe</dt><dd>{{ hasPassword ? 'défini' : 'aucun' }}</dd></div>
        <div><dt>Discord</dt><dd>{{ discordLinked ? 'relié' : 'non relié' }}</dd></div>
      </dl>
      <DiscordLinkButton v-if="!discordLinked" />
      <div class="gp-actions">
        <button type="button" class="pf-btn" @click="passwordOpen = true">{{ hasPassword ? 'Changer le mot de passe' : 'Définir un mot de passe' }}</button>
        <button v-if="discordLinked" type="button" class="pf-btn" :disabled="!hasPassword" :aria-describedby="hasPassword ? undefined : 'gp-unlink-hint'" @click="confirmUnlink = true">Délier Discord</button>
      </div>
      <p v-if="discordLinked && !hasPassword" id="gp-unlink-hint" class="pf-note">Définis d'abord un mot de passe : sans lui, tu ne pourrais plus te connecter une fois Discord délié.</p>
    </FramePanel>

    <PasswordDialog :open="passwordOpen" :has-password="hasPassword" :discord-linked="discordLinked" @close="passwordOpen = false" />
    <ToolConfirm :open="confirmUnlink" title="Délier ton Discord ?" confirm-label="Délier" :busy="busy" @cancel="confirmUnlink = false" @confirm="unlink">
      <p>Tu te connecteras avec ton identifiant et ton mot de passe. {{ status === 'AMI' ? 'Ton statut d\'ami vient de Discord : il peut changer.' : '' }}</p>
    </ToolConfirm>
    <RegistreToasts />
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import Kicker from '@/components/royaume/Kicker.vue';
import RegistreToasts from '@/components/registre/RegistreToasts.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import '@/components/registre/tools/tools.css';
import CharacterForm from '@/components/entree/CharacterForm.vue';
import CharacterPreview from '@/components/entree/CharacterPreview.vue';
import DiscordLinkButton from '@/components/profil/DiscordLinkButton.vue';
import PasswordDialog from '@/components/profil/PasswordDialog.vue';
import '@/components/profil/profil.css';
import '@/components/entree/entree.css';
import { useDiscordReturn } from '@/composables/useDiscordReturn';
import { useToasts } from '@/composables/useToasts';
import { entryApi } from '@/services/entryApi';
import { errorCode, errorMessage, me } from '@/services/profileApi';
import { useAuthStore } from '@/stores/authStore';

// « Mon profil » d'un ami ou d'un voyageur (lot 16) : son personnage et son compte, rien d'autre. Une
// fiche du registre (un ancien membre) se lit ici, mais seuls les enrôleurs la corrigent.
const auth = useAuthStore();
const { toast, toastError } = useToasts();
const readDiscordReturn = useDiscordReturn();
const character = computed(() => auth.user?.character ?? null);
const status = computed(() => auth.user?.status?.key ?? 'VOYAGEUR');
const editable = computed(() => character.value?.circle === 'EXTERIEUR');
const hasPassword = computed(() => Boolean(auth.user?.hasPassword));
const discordLinked = computed(() => Boolean(auth.user?.discordLinked));
const passwordOpen = ref(false);
const confirmUnlink = ref(false);
const busy = ref(false);
const failure = ref('');

const draftOf = (c) => ({
  pseudo: c?.pseudo ?? '', server: c?.server ?? 'TYLEZIA', class: c?.class ?? '', sex: c?.sex ?? null,
  level: c?.level ?? '', seeksGuild: Boolean(c?.seeksGuild), ankamaPseudo: c?.ankamaPseudo ?? '',
});
const draft = ref(draftOf(character.value));
// La copie gardée par le navigateur peut dater : la fiche relue remplace le brouillon à l'arrivée.
watch(() => character.value?.id, () => { draft.value = draftOf(character.value); });

async function save(fields) {
  if (busy.value) return;
  busy.value = true;
  failure.value = '';
  try {
    const { user } = await entryApi.update(fields);
    auth.patchUser(user);
    draft.value = draftOf(user.character);
    toast('Ton personnage est à jour.');
  } catch (e) {
    failure.value = errorCode(e) === 'pseudo_taken'
      ? `${e.response.data.error} Sur Tylezia, un pseudo n'appartient qu'à un joueur.`
      : errorMessage(e, 'Ton personnage n\'a pas pu être enregistré.');
  } finally {
    busy.value = false;
  }
}

async function unlink() {
  busy.value = true;
  try {
    await me.discordUnlink();
    toast('Discord délié de ton compte.');
    await auth.syncRoles({ force: true });
  } catch (e) {
    toastError(errorMessage(e, 'Discord n\'a pas pu être délié.'));
  } finally {
    busy.value = false;
    confirmUnlink.value = false;
  }
}

onMounted(async () => {
  readDiscordReturn();
  const before = JSON.stringify(draft.value);
  await auth.syncRoles();
  if (JSON.stringify(draft.value) === before) draft.value = draftOf(character.value);
});
</script>

<style scoped>
.gp { display: flex; flex-direction: column; gap: 28px; padding: 40px 24px 64px; }
.gp-sheet, .gp-account { width: 100%; max-width: 1240px; margin: 0 auto; }
.gp-sheet { display: flex; flex-direction: column; gap: 14px; }
.gp-title { margin: 0; font-family: var(--er-font-display); font-size: clamp(28px, 3.8vw, 40px); font-weight: 700; }
.gp-card { width: 100%; max-width: 440px; }
.gp-text { margin: 0; font-size: 17px; color: var(--er-text-soft); }
.gp-account.gp-account { display: flex; flex-direction: column; align-items: flex-start; gap: 16px; padding: 24px; }
.gp-h2 { margin: 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.gp-facts { width: 100%; max-width: 520px; margin: 0; }
.gp-facts div { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--er-line); font-size: 16px; }
.gp-facts dt { color: var(--er-text-soft); }
.gp-facts dd { margin: 0; color: var(--er-text); overflow-wrap: anywhere; }
.gp-actions { display: flex; flex-wrap: wrap; gap: 10px; }
@media (max-width: 640px) { .gp { padding: 24px 12px 48px; } .gp-account.gp-account { padding: 20px 14px; } }
</style>
