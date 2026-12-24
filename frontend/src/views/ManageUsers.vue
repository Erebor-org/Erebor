<template>
  <RegistreToolsLayout
    tool="users"
    :counts="loading ? {} : { users: users.length }"
    title="Utilisateurs"
    intro="Les comptes du site : leur rôle, qui fixe ce qu'ils peuvent faire, et le personnage qui les représente."
  >
    <div class="us">
      <!-- Lot 16 : ouvrir le site hors de la guilde. Coupé au départ ; le serveur applique tout de suite. -->
      <FramePanel variant="pierre" still class="us-legend" aria-labelledby="us-open-title">
        <h2 id="us-open-title" class="us-h2">Ouvrir le site hors de la guilde</h2>
        <p v-if="accessError" class="tool-error" role="alert">{{ accessError }} <button type="button" class="tool-btn tool-btn--sm" @click="loadAccess">Réessayer</button></p>
        <template v-for="s in ACCESS" v-else :key="s.key">
          <label class="us-switch">
            <input type="checkbox" role="switch" :checked="access?.[s.key] === true" :disabled="!access || savingAccess" @change="changeAccess(s, $event)" />
            <span><strong>{{ s.label }}</strong><span>{{ s.help }}</span></span>
          </label>
        </template>
        <p class="tool-note">Ouvert, ils ont leur fiche, leur compte, « Construis ton équipe » et la roue des nombres. Rien de la guilde. Fermé, ils voient la page « Ton personnage est prêt ».</p>
      </FramePanel>

      <div class="tool-bar">
        <input
          v-model="searchQuery"
          type="search"
          class="er-stone-in tool-input"
          placeholder="Compte ou personnage lié…"
          aria-label="Rechercher un compte ou un personnage lié"
        />
        <span class="tool-bar-count" aria-live="polite">{{ countLabel }}</span>
      </div>

      <div class="us-chips" role="group" aria-label="Filtrer par rôle">
        <button type="button" class="us-chip" :aria-pressed="selectedRole === null" @click="selectedRole = null">
          Tous <span class="tool-muted">{{ users.length }}</span>
        </button>
        <button
          v-for="r in roleOptions"
          :key="r.value"
          type="button"
          class="us-chip"
          :aria-pressed="selectedRole === r.value"
          @click="selectedRole = r.value"
        >
          <span class="us-dot" :style="{ background: r.color }" aria-hidden="true"></span>
          {{ r.label }} <span class="tool-muted">{{ roleCount(r.value) }}</span>
        </button>
        <button type="button" class="us-chip" :aria-pressed="selectedRole === ANIMATOR" @click="selectedRole = ANIMATOR">
          <span class="us-dot" :style="{ background: animatorOption.color }" aria-hidden="true"></span>
          Animateurs <span class="tool-muted">{{ users.filter((u) => u.animateur).length }}</span>
        </button>
      </div>

      <ToolTable
        label="Utilisateurs"
        :columns="columns"
        :rows="displayUsers"
        :loading="loading"
        :error="loadError"
        loading-text="Chargement des comptes…"
        :empty-text="users.length ? 'Aucun utilisateur ne correspond aux critères de recherche.' : 'Aucun utilisateur.'"
        @retry="load"
      >
        <template #cell-account="{ row }">
          <span class="us-account">
            <strong class="us-name">{{ row.username }}</strong>
            <span v-if="row.discord" class="us-discord-line" :title="discordTitle(row)">
              <span class="us-discord">
                <svg class="us-discord-icon" viewBox="0 0 24 24" width="14" height="14" aria-hidden="true" focusable="false"><path fill="currentColor" d="M20.3 4.4A19.6 19.6 0 0 0 15.4 3l-.6 1.3a18.2 18.2 0 0 0-5.6 0L8.6 3a19.5 19.5 0 0 0-4.9 1.4C.6 9 -.2 13.6.2 18.1a19.8 19.8 0 0 0 6 3l1.3-2.1a12.8 12.8 0 0 1-2-1l.5-.4a14 14 0 0 0 12 0l.5.4c-.6.4-1.3.7-2 1l1.3 2.1a19.7 19.7 0 0 0 6-3c.5-5.2-.8-9.7-3.5-13.7ZM8.3 15.3c-1.2 0-2.2-1.1-2.2-2.4s1-2.4 2.2-2.4 2.2 1.1 2.2 2.4-1 2.4-2.2 2.4Zm7.4 0c-1.2 0-2.2-1.1-2.2-2.4s1-2.4 2.2-2.4 2.2 1.1 2.2 2.4-1 2.4-2.2 2.4Z"/></svg>
                Discord relié
              </span>
              <span class="us-discord-name">{{ row.discord.username }}<template v-if="row.discord.inGuild === false"> · hors du serveur</template></span>
            </span>
          </span>
        </template>
        <template #cell-role="{ row }">
          <span class="us-role">
            <span class="us-dot" :style="{ background: roleColor(row.role) }" aria-hidden="true"></span>
            <ErSelect
              class="us-select"
              trigger-class="er-stone-in tool-input"
              :model-value="row.role"
              :disabled="savingId === row.id"
              :aria-label="`Rôle de ${row.username}`"
              :options="[...(row.role === 'ROLE_DAMS' ? [{ value: 'ROLE_DAMS', label: 'Dams', disabled: true }] : []), ...roleOptions]"
              @update:model-value="(v) => changeRole(row, v)"
            />
            <label class="us-animator" :title="animatorOption.help">
              <input
                type="checkbox"
                :checked="row.animateur"
                :disabled="savingId === row.id"
                :aria-label="`${row.username} anime les événements`"
                @change="changeAnimator(row, $event.target.checked)"
              />
              Animateur
            </label>
          </span>
        </template>
        <template #cell-character="{ row }">
          <span class="us-char" :class="{ 'is-none': !row.characterId }">
            <img v-if="linked(row)" :src="getClassIcon(linked(row).class, linked(row))" alt="" class="us-portrait" width="32" height="32" />
            <span v-else class="us-portrait us-portrait--none" aria-hidden="true">?</span>
            <ErSelect
              class="us-select"
              trigger-class="er-stone-in tool-input"
              :model-value="row.characterId ?? ''"
              :disabled="savingId === row.id"
              :aria-label="`Personnage lié à ${row.username}`"
              :options="characterOptions(row)"
              @update:model-value="(v) => changeCharacter(row, v)"
            />
          </span>
        </template>
        <template #cell-status="{ row }">
          <span class="us-status">
            <StatusPlate v-if="row.status" :status="row.status.key" short />
            <ErSelect
              v-if="row.status && (row.status.key !== 'MEMBRE' || row.forcedStatus)"
              class="us-select"
              trigger-class="er-stone-in tool-input"
              :model-value="row.forcedStatus ?? ''"
              :disabled="savingId === row.id"
              :aria-label="`Statut de ${row.username}`"
              :options="STATUS_OPTIONS"
              @update:model-value="(v) => changeStatus(row, v || null)"
            />
          </span>
        </template>
        <template #cell-actions="{ row }">
          <span class="us-actions">
            <button
              v-if="row.discord"
              type="button"
              class="tool-btn tool-btn--sm"
              :disabled="!row.hasPassword"
              :title="row.hasPassword ? '' : 'Compte créé par Discord, sans mot de passe : sans Discord, il ne pourrait plus se connecter.'"
              :aria-label="`Délier le Discord de ${row.username}`"
              @click="userToUnlink = row"
            >Délier</button>
            <button
              v-if="row.role !== 'ROLE_DAMS' || isDams"
              type="button"
              class="tool-btn tool-btn--sm"
              :aria-label="`Lien de réinitialisation du mot de passe de ${row.username}`"
              @click="openReset(row)"
            >Mot de passe</button>
            <button type="button" class="tool-btn tool-btn--sm" :aria-label="`Déconnecter ${row.username}`" @click="forceDisconnect(row)">Déconnecter</button>
            <button type="button" class="tool-btn tool-btn--sm tool-btn--danger" :aria-label="`Supprimer le compte ${row.username}`" @click="userToDelete = row">Supprimer</button>
          </span>
        </template>
      </ToolTable>

      <p v-if="users.length && !displayUsers.length" class="us-reset">
        <button type="button" class="tool-btn tool-btn--sm" @click="resetFilters">Réinitialiser les filtres</button>
      </p>

      <FramePanel variant="pierre" still class="us-legend" aria-labelledby="us-legend-title">
        <h2 id="us-legend-title" class="us-h2">Ce que permet chaque rôle</h2>
        <dl>
          <div v-for="r in roleOptions" :key="r.value">
            <dt><span class="us-dot" :style="{ background: r.color }" aria-hidden="true"></span>{{ r.label }}</dt>
            <dd>{{ r.help }}</dd>
          </div>
          <div>
            <dt><span class="us-dot" :style="{ background: animatorOption.color }" aria-hidden="true"></span>{{ animatorOption.label }}</dt>
            <dd>{{ animatorOption.help }}</dd>
          </div>
        </dl>
        <p class="tool-note">Un changement de rôle ou de personnage déconnecte le compte à sa prochaine requête.</p>
      </FramePanel>
    </div>

    <ToolConfirm
      :open="!!userToDelete"
      :title="userToDelete ? `Supprimer le compte ${userToDelete.username} ?` : ''"
      confirm-label="Supprimer"
      :busy="deleting"
      @cancel="userToDelete = null"
      @confirm="deleteUser"
    >
      <p>Cette action est irréversible et supprime toutes les données du compte.</p>
      <p>Le compte ne pourra plus se connecter. Son personnage reste dans le registre.</p>
    </ToolConfirm>

    <ToolConfirm
      :open="!!userToUnlink"
      :title="userToUnlink ? `Délier le Discord de ${userToUnlink.username} ?` : ''"
      confirm-label="Délier"
      :busy="unlinking"
      @cancel="userToUnlink = null"
      @confirm="unlinkDiscord"
    >
      <p>Le compte ne pourra plus se connecter avec Discord ({{ userToUnlink?.discord?.username }}). Il garde son identifiant et son mot de passe.</p>
      <p>Le membre pourra relier un Discord de nouveau depuis son profil.</p>
    </ToolConfirm>

    <!-- Mot de passe oublié (étape 6d) : le lien n'est montré qu'une fois. -->
    <RegistreDialog :open="!!resetUser" labelledby="us-reset-title" variant="pierre" @close="closeReset">
      <div class="us-reset-box">
        <h2 id="us-reset-title" class="us-reset-title">Mot de passe de {{ resetUser?.username }}</h2>
        <template v-if="!resetLink">
          <p>Un lien permet au membre de choisir un nouveau mot de passe sans l'ancien. Il sert une seule fois et vaut 24 heures ; en générer un nouveau annule le précédent.</p>
          <p v-if="resetUser?.discord">Ce compte est relié à Discord : le membre peut aussi se connecter avec Discord et changer son mot de passe depuis son profil, sans lien.</p>
          <p class="tool-note">La génération du lien est notée dans la chronique de son personnage, visible de la table ronde.</p>
          <div class="us-reset-foot">
            <button type="button" class="tool-btn" @click="closeReset">Annuler</button>
            <ButtonRoyal size="sm" :disabled="resetBusy" @click="issueReset">{{ resetBusy ? 'Génération…' : 'Générer le lien' }}</ButtonRoyal>
          </div>
        </template>
        <template v-else>
          <p>Envoie ce lien à <strong>{{ resetUser?.username }}</strong> en message privé sur Discord. Il ne sera plus affiché une fois cette fenêtre fermée.</p>
          <label class="tool-note" for="us-reset-link">Lien, valable jusqu'au {{ resetExpires }}</label>
          <input id="us-reset-link" class="er-stone-in tool-input us-reset-link" type="text" readonly :value="resetLink" @focus="$event.target.select()" />
          <p class="sr-only" aria-live="polite">{{ resetCopied ? 'Lien copié.' : '' }}</p>
          <div class="us-reset-foot">
            <button type="button" class="tool-btn" @click="copyReset">{{ resetCopied ? 'Copié ✓' : 'Copier le lien' }}</button>
            <ButtonRoyal size="sm" @click="closeReset">Fermer</ButtonRoyal>
          </div>
        </template>
      </div>
    </RegistreDialog>
  </RegistreToolsLayout>
</template>

<script setup>
import ErSelect from '@/components/forms/ErSelect.vue';
import { computed, onMounted, ref } from 'vue';
import axios from '@/config/axios';
import RegistreToolsLayout from '@/components/registre/tools/RegistreToolsLayout.vue';
import ToolTable from '@/components/registre/tools/ToolTable.vue';
import ToolConfirm from '@/components/registre/tools/ToolConfirm.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import StatusPlate from '@/components/royaume/StatusPlate.vue';
import { statusOf } from '@/utils/memberStatus';
import RegistreDialog from '@/components/registre/RegistreDialog.vue';
import { useAuthStore } from '@/stores/authStore';
import { passwordReset } from '@/services/profileApi';
import { getClassIcon } from '@/config/classIcons';
import { useToasts } from '@/composables/useToasts';
import { apiError } from '@/services/registreApi';

// Utilisateurs (Meneurs) : rôle sur le site, personnage lié, Discord relié (lot 08 : badge et
// « Délier »), déconnexion forcée, suppression.
// ROLE_DAMS n'est pas proposé ; un compte Dams l'affiche tel quel. Endpoints inchangés.
// Lot 08, étape 6d : « Lien mot de passe » (mot de passe oublié). Le serveur réserve la
// génération aux Owners, et celle d'un compte Dams à un Dams.
const API_URL = import.meta.env.VITE_API_URL;

const roleOptions = [
  { value: 'ROLE_USER', label: 'Utilisateur', color: 'var(--er-muted)', help: 'Voit le registre, son personnage et ses mules.' },
  { value: 'ROLE_ADMIN', label: 'Enrôleur', color: 'var(--er-ember)', help: 'Inscrit et archive les membres ; blacklist, la Veille, archivage depuis le log.' },
  { value: 'ROLE_SUPER_ADMIN', label: 'Main du roi · Conseiller', color: 'var(--er-red-bright)', help: 'La table ronde : tout ce que fait l’enrôleur, plus les avertissements (lecture et ajout).' },
  { value: 'ROLE_OWNERS', label: 'Meneur', color: 'var(--er-gold)', help: 'Tout : rangs de fonction, utilisateurs, seuil de la Veille, modifier ou supprimer un avertissement.' },
];
const ROLE_ORDER = ['ROLE_DAMS', 'ROLE_OWNERS', 'ROLE_SUPER_ADMIN', 'ROLE_ADMIN'];
// Lot 12 : l'animateur des événements, une case à part qui s'ajoute au rôle principal. La table
// ronde et les Meneurs gèrent déjà les événements sans elle.
const ANIMATOR = 'ROLE_ANIMATEUR';
const animatorOption = { label: 'Animateur (case à part)', color: 'var(--er-gold-pale)', help: 'Crée et gère les événements de guilde : inscrits, cagnotte, tirage, résultats. N’ajoute aucun autre droit.' };

const { toast, toastError } = useToasts();

const users = ref([]);
const characters = ref([]);
const loading = ref(true);
const loadError = ref('');
const searchQuery = ref('');
const selectedRole = ref(null);
const savingId = ref(null);
const userToDelete = ref(null);
const deleting = ref(false);
const userToUnlink = ref(null);
const unlinking = ref(false);
const isDams = computed(() => useAuthStore().roles.includes('ROLE_DAMS'));

// ── Lien de réinitialisation du mot de passe ──
const resetUser = ref(null);
const resetLink = ref('');
const resetExpiresAt = ref(null);
const resetBusy = ref(false);
const resetCopied = ref(false);
const resetExpires = computed(() => (resetExpiresAt.value
  ? new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }).format(new Date(resetExpiresAt.value))
  : ''));

function openReset(user) {
  resetLink.value = '';
  resetCopied.value = false;
  resetUser.value = user;
}
function closeReset() {
  if (resetBusy.value) return;
  resetUser.value = null;
  resetLink.value = '';
}
async function issueReset() {
  if (!resetUser.value || resetBusy.value) return;
  resetBusy.value = true;
  try {
    const { url, expiresAt } = await passwordReset.issue(resetUser.value.id);
    resetLink.value = url;
    resetExpiresAt.value = expiresAt;
  } catch (error) {
    toastError(apiError(error, 'Le lien n’a pas pu être généré.'));
  } finally {
    resetBusy.value = false;
  }
}
async function copyReset() {
  try {
    await navigator.clipboard.writeText(resetLink.value);
    resetCopied.value = true;
  } catch {
    toastError('La copie a échoué : sélectionne le lien et copie-le à la main.');
  }
}

const columns = [
  { key: 'account', label: 'Compte', width: 'minmax(140px, 1fr)' },
  { key: 'status', label: 'Statut', width: 'minmax(130px, .7fr)' },
  { key: 'role', label: 'Rôle sur le site', width: 'minmax(190px, 1fr)' },
  { key: 'character', label: 'Personnage lié', width: 'minmax(200px, 1.1fr)' },
  { key: 'actions', label: '', width: '210px', align: 'right' },
];

const activeIds = computed(() => new Set(characters.value.map((c) => c.id)));
const byId = computed(() => new Map(characters.value.map((c) => [c.id, c])));
const linked = (u) => (u.characterId ? byId.value.get(u.characterId) || (u.character?.id === u.characterId ? u.character : null) : null);
const roleColor = (role) => roleOptions.find((r) => r.value === role)?.color || 'var(--er-gold-pale)';
const roleCount = (role) => users.value.filter((u) => u.role === role).length;

const displayUsers = computed(() => {
  const q = searchQuery.value.trim().toLowerCase();
  return users.value.filter((u) => {
    if (selectedRole.value === ANIMATOR) {
      if (!u.animateur) return false;
    } else if (selectedRole.value && u.role !== selectedRole.value) return false;
    if (!q) return true;
    return u.username.toLowerCase().includes(q) || (linked(u)?.pseudo || '').toLowerCase().includes(q);
  });
});
const countLabel = computed(() => (displayUsers.value.length === users.value.length
  ? `${users.value.length} compte${users.value.length > 1 ? 's' : ''}`
  : `${displayUsers.value.length} sur ${users.value.length}`));

function discordTitle(user) {
  const d = user.discord;
  const where = d.inGuild === true ? 'sur le serveur Discord de la guilde'
    : d.inGuild === false ? 'pas sur le serveur Discord de la guilde'
      : 'présence sur le serveur non vérifiée';
  const when = d.checkedAt ? ` (vérifié le ${new Date(d.checkedAt).toLocaleDateString('fr-FR')})` : '';
  return `${d.globalName || d.username} · ID ${d.id} · ${where}${when}`;
}

async function unlinkDiscord() {
  const target = userToUnlink.value;
  if (!target || unlinking.value) return;
  unlinking.value = true;
  try {
    await axios.delete(`${API_URL}/admin/users/${target.id}/discord`);
    target.discord = null;
    toast(`Le Discord de ${target.username} est délié.`);
  } catch (error) {
    toastError(apiError(error, 'Le Discord n’a pas pu être délié.'));
  } finally {
    unlinking.value = false;
    userToUnlink.value = null;
  }
}

function resetFilters() {
  searchQuery.value = '';
  selectedRole.value = null;
}

async function load() {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await axios.get(`${API_URL}/admin/users`);
    users.value = data.map((u) => ({
      ...u,
      role: ROLE_ORDER.find((r) => u.roles.includes(r)) || 'ROLE_USER',
      animateur: u.roles.includes(ANIMATOR),
    }));
  } catch (error) {
    loadError.value = apiError(error, 'Les comptes n’ont pas pu être chargés.');
  } finally {
    loading.value = false;
  }
}
async function loadCharacters() {
  try {
    characters.value = (await axios.get(`${API_URL}/characters/`)).data
      .filter((c) => !c.isArchived)
      .sort((a, b) => a.pseudo.localeCompare(b.pseudo, 'fr', { sensitivity: 'base' }));
  } catch {
    characters.value = [];
  }
}

async function forceDisconnect(user, notify = true) {
  try {
    await axios.post(`${API_URL}/admin/users/${user.id}/disconnect`);
    if (notify) toast(`${user.username} a été déconnecté de force.`);
  } catch (error) {
    if (notify) toastError(apiError(error, 'La déconnexion forcée a échoué.'));
  }
}

async function changeRole(user, role) {
  const previous = user.role;
  user.role = role;
  savingId.value = user.id;
  try {
    await axios.put(`${API_URL}/admin/users/${user.id}`, { roles: rolesOf(user) });
    toast(`Rôle de ${user.username} mis à jour. Il sera déconnecté à la prochaine requête.`);
    await forceDisconnect(user, false);
  } catch (error) {
    user.role = previous; // le serveur a refusé : on remet l'affichage d'avant
    toastError(apiError(error, 'Le rôle n’a pas pu être mis à jour.'));
  } finally {
    savingId.value = null;
  }
}

/** Le rôle principal, plus la case Animateur : changer l'un ne doit jamais effacer l'autre. */
function rolesOf(user) {
  return user.animateur ? [user.role, ANIMATOR] : [user.role];
}

async function changeAnimator(user, checked) {
  user.animateur = checked;
  savingId.value = user.id;
  try {
    await axios.put(`${API_URL}/admin/users/${user.id}`, { roles: rolesOf(user) });
    toast(checked
      ? `${user.username} anime désormais les événements. Il sera déconnecté à la prochaine requête.`
      : `${user.username} n’anime plus les événements. Il sera déconnecté à la prochaine requête.`);
    await forceDisconnect(user, false);
  } catch (error) {
    user.animateur = !checked;
    toastError(apiError(error, 'Le rôle d’animateur n’a pas pu être mis à jour.'));
  } finally {
    savingId.value = null;
  }
}

/** Les choix du personnage lié : aucun, l'ancien s'il est archivé, puis les personnages actifs. */
function characterOptions(row) {
  return [
    { value: '', label: 'Aucun personnage lié' },
    ...(row.character && !activeIds.value.has(row.character.id) ? [{ value: row.character.id, label: `${row.character.pseudo} (${row.character.circle === 'EXTERIEUR' ? 'hors guilde' : 'archivé'})` }] : []),
    ...characters.value.map((c) => ({ value: c.id, label: c.pseudo })),
  ];
}

// ── Statut (lot 16) : calculé par le serveur, ou choisi ici ──
const STATUS_OPTIONS = [
  { value: '', label: 'Automatique' },
  { value: 'AMI', label: 'Choisi : Ami' },
  { value: 'VOYAGEUR', label: 'Choisi : Voyageur' },
];
async function changeStatus(user, forced) {
  const previous = user.forcedStatus;
  if (forced === previous) return;
  user.forcedStatus = forced;
  savingId.value = user.id;
  try {
    const { data } = await axios.put(`${API_URL}/admin/users/${user.id}`, { forcedStatus: forced });
    user.status = data.user.status;
    toast(`Statut de ${user.username} : ${statusOf(user.status.key).label}${forced ? '' : ' (automatique)'}.`);
  } catch (error) {
    user.forcedStatus = previous;
    toastError(apiError(error, 'Le statut n’a pas pu être changé.'));
  } finally {
    savingId.value = null;
  }
}

// ── Les deux réglages d'ouverture (lot 16) ──
const ACCESS = [
  { key: 'access.open_to_friends', label: 'Ouvrir aux amis', help: 'Les anciens membres et le rôle Discord «\u00a0ancien\u00a0».', done: ['Le site est ouvert aux amis.', 'Le site est fermé aux amis.'] },
  { key: 'access.open_to_travelers', label: 'Ouvrir aux voyageurs', help: 'Tous les autres comptes, dont ceux qui attendent la réponse d’un enrôleur.', done: ['Le site est ouvert aux voyageurs.', 'Le site est fermé aux voyageurs.'] },
];
const access = ref(null);
const accessError = ref('');
const savingAccess = ref(false);
async function loadAccess() {
  accessError.value = '';
  try {
    access.value = (await axios.get(`${API_URL}/admin/settings`)).data.settings;
  } catch (error) {
    accessError.value = apiError(error, 'Les réglages n’ont pas pu être lus.');
  }
}
async function changeAccess(setting, event) {
  const open = event.target.checked;
  savingAccess.value = true;
  try {
    access.value = (await axios.put(`${API_URL}/admin/settings`, { [setting.key]: open })).data.settings;
    toast(setting.done[open ? 0 : 1]);
  } catch (error) {
    event.target.checked = !open; // le serveur a refusé : la case reprend sa place
    toastError(apiError(error, 'Le réglage n’a pas pu être enregistré.'));
  } finally {
    savingAccess.value = false;
  }
}

async function changeCharacter(user, value) {
  const previous = user.characterId;
  const characterId = value === '' ? null : Number(value);
  user.characterId = characterId;
  savingId.value = user.id;
  try {
    await axios.put(`${API_URL}/admin/users/${user.id}`, { characterId });
    const name = characterId ? (byId.value.get(characterId)?.pseudo || user.character?.pseudo) : 'aucun';
    toast(`Personnage de ${user.username} : ${name}. Il sera déconnecté à la prochaine requête.`);
    await forceDisconnect(user, false);
  } catch (error) {
    user.characterId = previous;
    toastError(apiError(error, 'Le personnage n’a pas pu être mis à jour.'));
  } finally {
    savingId.value = null;
  }
}

async function deleteUser() {
  const target = userToDelete.value;
  if (!target || deleting.value) return;
  deleting.value = true;
  try {
    await axios.delete(`${API_URL}/admin/users/${target.id}`);
    users.value = users.value.filter((u) => u.id !== target.id);
    toast(`Le compte ${target.username} a été supprimé.`);
    userToDelete.value = null;
  } catch (error) {
    toastError(apiError(error, 'La suppression a échoué.'));
    userToDelete.value = null;
  } finally {
    deleting.value = false;
  }
}

onMounted(() => Promise.all([load(), loadCharacters(), loadAccess()]));
</script>

<style scoped>
.us { display: flex; flex-direction: column; gap: 14px; }
.us-chips { display: flex; gap: 6px; flex-wrap: wrap; }
.us-chip { display: inline-flex; align-items: center; gap: 6px; min-height: 36px; padding: 4px 12px; border: 1px solid var(--er-line); background: rgba(0, 0, 0, .25); color: var(--er-text-soft); font: inherit; font-size: 14px; cursor: pointer; }
.us-chip[aria-pressed='true'] { border-color: var(--er-gold); color: var(--er-gold-pale); background: rgba(212, 175, 55, .12); }
.us-chip:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.us-dot { display: inline-block; flex: none; width: 10px; height: 10px; border-radius: 50%; }
.us-account { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.us-name { font-weight: 600; overflow-wrap: anywhere; }
.us-discord-line { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; min-width: 0; }
.us-discord { display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; padding: 1px 7px; border: 1px solid var(--er-line); font-size: 12px; color: var(--er-gold-pale); background: rgba(0, 0, 0, .25); }
.us-discord-icon { flex: none; }
.us-discord-name { font-size: 12px; color: var(--er-faint); overflow-wrap: anywhere; }
.us-role, .us-char { display: flex; align-items: center; gap: 8px; min-width: 0; }
.us-role { flex-wrap: wrap; }
.us-role .us-select { min-width: 140px; }
.us-animator { display: inline-flex; align-items: center; gap: 6px; min-height: 44px; padding: 0 4px; color: var(--er-text-soft); font-size: 14px; cursor: pointer; white-space: nowrap; }
.us-animator input { width: 18px; height: 18px; accent-color: var(--er-gold); }
.us-select { flex: 1; min-width: 0; }
.us-select :deep(.ers-trigger) { min-height: 36px; padding-top: 4px; padding-bottom: 4px; font-size: 14px; }
.us-portrait { flex: none; width: 32px; height: 32px; border-radius: 50%; border: 1px solid var(--er-line); object-fit: cover; }
.us-portrait--none { display: inline-flex; align-items: center; justify-content: center; color: var(--er-red-bright); font-weight: 700; }
.us-char.is-none .us-select :deep(.ers-trigger) { color: var(--er-red-bright); border-color: color-mix(in srgb, var(--er-red-bright) 55%, transparent); }
.us-status { display: flex; flex-direction: column; align-items: flex-start; gap: 6px; min-width: 0; }
.us-status .us-select { flex: none; width: 100%; }
.us-switch { display: flex; align-items: center; gap: 12px; min-height: 48px; cursor: pointer; }
.us-switch input { flex: none; width: 22px; height: 22px; accent-color: var(--er-gold); }
.us-switch input:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.us-switch > span { display: flex; flex-direction: column; line-height: 1.35; }
.us-switch span span { font-size: 15px; color: var(--er-text-soft); }
.us-actions { display: inline-flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
.us-reset { margin: 0; text-align: center; }
.us-reset-box { display: flex; flex-direction: column; gap: 12px; font-size: 16px; color: var(--er-text-soft); }
.us-reset-box p { margin: 0; }
.us-reset-title { margin: 0 40px 4px 0; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.us-reset-link { width: 100%; font-size: 14px; }
.us-reset-foot { display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; margin-top: 4px; }
.us-legend { display: flex; flex-direction: column; gap: 10px; padding: 18px 20px; }
.us-h2 { margin: 0; font-family: var(--er-font-display); font-size: 18px; font-weight: 600; color: var(--er-gold-pale); }
.us-legend dl { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 12px 20px; margin: 0; }
.us-legend dt { display: flex; align-items: center; gap: 8px; font-weight: 700; }
.us-legend dd { margin: 2px 0 0; color: var(--er-text-soft); font-size: 14px; }
</style>
