<template>
  <div class="rp">
    <FramePanel as="section" variant="pierre" still class="rp-card" aria-labelledby="rp-title">
      <Kicker size="sm">{{ activeTab === 'login' ? 'Connexion' : 'Inscription' }}</Kicker>
      <h1 id="rp-title" class="rp-title er-carved">{{ activeTab === 'login' ? 'Entrer dans Erebor' : 'Rejoindre le registre' }}</h1>

      <div class="rp-tabs" role="tablist" aria-label="Connexion ou inscription">
        <button
          id="rp-tab-login"
          type="button"
          role="tab"
          :aria-selected="activeTab === 'login'"
          aria-controls="rp-panel"
          @click="setTab('login')"
        >
          Connexion
        </button>
        <button
          id="rp-tab-register"
          type="button"
          role="tab"
          :aria-selected="activeTab === 'register'"
          aria-controls="rp-panel"
          @click="setTab('register')"
        >
          S'inscrire
        </button>
      </div>

      <div id="rp-panel" role="tabpanel" :aria-labelledby="activeTab === 'login' ? 'rp-tab-login' : 'rp-tab-register'">
        <a :href="discordUrl" class="pf-discord rp-discord">
          <DiscordMark :size="22" />
          {{ activeTab === 'login' ? 'Se connecter avec Discord' : 'Créer mon compte avec Discord' }}
        </a>
        <p class="rp-sep"><span>ou avec ton identifiant</span></p>

        <!-- Connexion -->
        <form v-if="activeTab === 'login'" class="rp-form" novalidate @submit.prevent="login">
          <p v-if="loginError" class="pf-callout pf-callout--error" role="alert">{{ loginError }}</p>
          <div>
            <label class="pf-label" for="rp-login-user">Identifiant</label>
            <input id="rp-login-user" v-model="loginForm.pseudo" class="pf-input" type="text" autocomplete="username" required />
          </div>
          <div>
            <label class="pf-label" for="rp-login-pw">Mot de passe</label>
            <div class="rp-pw">
              <input id="rp-login-pw" v-model="loginForm.password" class="pf-input" :type="showPassword ? 'text' : 'password'" autocomplete="current-password" required />
              <button type="button" class="rp-eye" :aria-pressed="showPassword ? 'true' : 'false'" aria-label="Afficher le mot de passe" @click="showPassword = !showPassword">
                <EyeIcon :open="showPassword" />
              </button>
            </div>
          </div>
          <p class="rp-forgot"><RouterLink class="pf-link" to="/mot-de-passe-oublie">Mot de passe oublié ?</RouterLink></p>
          <ButtonRoyal type="submit" class="rp-submit" :disabled="authStore.isLoading">
            {{ authStore.isLoading ? 'Connexion en cours…' : 'Se connecter' }}
          </ButtonRoyal>
          <p class="rp-foot">
            Pas encore de compte ? <button type="button" class="pf-link" @click="setTab('register')">S'inscrire</button> · ou passe par Discord.
          </p>
        </form>

        <!-- Inscription par identifiant et mot de passe -->
        <form v-else class="rp-form" novalidate @submit.prevent="register">
          <p v-if="errorMessage" class="pf-callout pf-callout--error" role="alert">{{ errorMessage }}</p>
          <p v-if="successMessage" class="pf-callout" role="status">{{ successMessage }}</p>
          <div>
            <span id="rp-char-label" class="pf-label">Ton personnage principal</span>
            <div v-if="selectedCharacter && !showCharacterList" class="rp-chosen">
              <span class="pf-portrait pf-portrait--sm"><img :src="classIcon(selectedCharacter.class, selectedCharacter)" alt="" /></span>
              <span class="rp-chosen-name">{{ selectedCharacter.pseudo }} <small>{{ classLabel(selectedCharacter.class) }}</small></span>
              <button type="button" class="pf-btn pf-btn--sm" @click="showCharacterList = true">Modifier</button>
            </div>
            <CharacterChoice
              v-else
              :characters="characters"
              :loading="charactersLoading"
              :model-value="form.characterId"
              @update:model-value="selectCharacter"
            />
          </div>
          <div>
            <label class="pf-label" for="rp-reg-user">Identifiant du site</label>
            <input id="rp-reg-user" v-model="form.pseudo" class="pf-input" type="text" autocomplete="username" aria-describedby="rp-reg-user-note" />
            <p id="rp-reg-user-note" class="pf-note">Au moins 3 caractères. C'est lui que tu taperas pour te connecter.</p>
          </div>
          <div>
            <label class="pf-label" for="rp-reg-pw">Mot de passe</label>
            <div class="rp-pw">
              <input id="rp-reg-pw" v-model="form.password" class="pf-input" :type="showPassword ? 'text' : 'password'" autocomplete="new-password" />
              <button type="button" class="rp-eye" :aria-pressed="showPassword ? 'true' : 'false'" aria-label="Afficher le mot de passe" @click="showPassword = !showPassword">
                <EyeIcon :open="showPassword" />
              </button>
            </div>
          </div>
          <div>
            <label class="pf-label" for="rp-reg-confirm">Confirme le mot de passe</label>
            <input
              id="rp-reg-confirm"
              v-model="form.confirmPassword"
              class="pf-input"
              :type="showPassword ? 'text' : 'password'"
              autocomplete="new-password"
              :aria-invalid="form.confirmPassword !== '' && !passwordsMatch ? 'true' : 'false'"
            />
            <p v-if="form.confirmPassword !== ''" class="pf-note" :class="passwordsMatch ? 'rp-ok' : 'rp-ko'" aria-live="polite">
              {{ passwordsMatch ? '✓ Les mots de passe correspondent.' : 'Les mots de passe ne correspondent pas.' }}
            </p>
          </div>
          <ButtonRoyal type="submit" class="rp-submit" :disabled="registering">{{ registering ? 'Inscription…' : 'Créer mon compte' }}</ButtonRoyal>
          <p class="rp-foot">
            Ton personnage n'apparaît pas ? Un enrôleur doit d'abord t'inscrire au registre : demande-le dans le salon recrutement.
          </p>
        </form>

        <p class="pf-note rp-privacy">
          Avec Discord, le site lit seulement ton pseudo, ton identifiant et ta présence sur le serveur de la guilde. Jamais ton e-mail ni tes messages.
        </p>
      </div>
    </FramePanel>
  </div>
</template>

<script setup>
import { computed, h, onMounted, ref } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import axios from '@/config/axios';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DiscordMark from '@/components/profil/DiscordMark.vue';
import CharacterChoice from '@/components/profil/CharacterChoice.vue';
import '@/components/profil/profil.css';
import { discordAuth, errorCode } from '@/services/profileApi';
import { classIcon, classLabel } from '@/utils/classes';

// Connexion et inscription (lot 08, maquette L5) : Discord en premier, l'identifiant et le mot
// de passe juste dessous. L'inscription classique reste possible, avec les mêmes contrôles.

const API_URL = import.meta.env.VITE_API_URL;
const authStore = useAuthStore();
const discordUrl = discordAuth.loginUrl();

const EyeIcon = (props) => h('svg', { viewBox: '0 0 24 24', width: 20, height: 20, fill: 'none', stroke: 'currentColor', 'stroke-width': 1.8, 'aria-hidden': 'true' },
  props.open
    ? [h('path', { d: 'M3 3l18 18M10.6 10.6a2 2 0 0 0 2.8 2.8M9.4 5.2A9.6 9.6 0 0 1 12 5c4 0 7.5 2.5 9.5 7a13 13 0 0 1-2.6 3.8M6.1 6.1A13 13 0 0 0 2.5 12c2 4.5 5.5 7 9.5 7a9.6 9.6 0 0 0 4.3-1' })]
    : [h('path', { d: 'M2.5 12C4.5 7.5 8 5 12 5s7.5 2.5 9.5 7c-2 4.5-5.5 7-9.5 7s-7.5-2.5-9.5-7z' }), h('circle', { cx: 12, cy: 12, r: 3 })]);
EyeIcon.props = ['open'];

const activeTab = ref('login');
const showPassword = ref(false);
function setTab(tab) {
  activeTab.value = tab;
  errorMessage.value = '';
  loginError.value = '';
}

// ── Connexion ──
const loginForm = ref({ pseudo: '', password: '' });
const loginError = ref('');
async function login() {
  loginError.value = '';
  if (!loginForm.value.pseudo.trim() || !loginForm.value.password) {
    loginError.value = 'Entre ton identifiant et ton mot de passe.';
    return;
  }
  try {
    await authStore.login(loginForm.value.pseudo.trim(), loginForm.value.password);
  } catch (error) {
    if (!error.response) loginError.value = 'Le serveur ne répond pas. Vérifie ta connexion et réessaie.';
    else if (errorCode(error) === 'discord_only') loginError.value = 'Ce compte se connecte avec Discord : utilise « Se connecter avec Discord ». Tu pourras définir un mot de passe depuis ton profil.';
    else if (error.response.status === 401) loginError.value = 'Identifiant ou mot de passe incorrect.';
    else loginError.value = 'La connexion a échoué. Réessaie dans un instant.';
  }
}

// ── Inscription ──
const form = ref({ pseudo: '', password: '', confirmPassword: '', characterId: null });
const characters = ref([]);
const charactersLoading = ref(true);
const showCharacterList = ref(true);
const selectedCharacter = computed(() => characters.value.find((c) => c.id === form.value.characterId));
const passwordsMatch = computed(() => form.value.password === form.value.confirmPassword);
const errorMessage = ref('');
const successMessage = ref('');
const registering = ref(false);

function selectCharacter(id) {
  form.value.characterId = id;
  showCharacterList.value = false;
}

async function fetchCharacters() {
  try {
    // Liste publique dédiée à l'inscription : membres actifs pas encore liés à un compte.
    const response = await axios.get(`${API_URL}/register/characters`);
    characters.value = response.data;
  } catch (error) {
    console.error('Error fetching characters:', error);
  } finally {
    charactersLoading.value = false;
  }
}

async function register() {
  errorMessage.value = '';
  successMessage.value = '';
  if (!form.value.characterId) { errorMessage.value = 'Choisis ton personnage principal.'; return; }
  if (!form.value.pseudo || form.value.pseudo.trim() === '') { errorMessage.value = 'Choisis un identifiant de connexion.'; return; }
  if (form.value.pseudo.length < 3) { errorMessage.value = 'L\'identifiant doit contenir au moins 3 caractères.'; return; }
  if (!form.value.password || form.value.password.length < 6) { errorMessage.value = 'Le mot de passe doit contenir au moins 6 caractères.'; return; }
  if (!passwordsMatch.value) { errorMessage.value = 'Les mots de passe ne correspondent pas.'; return; }

  registering.value = true;
  try {
    await authStore.register(form.value.pseudo, form.value.password, form.value.characterId);
    successMessage.value = 'Inscription réussie ! Redirection…';
  } catch (error) {
    const errorData = error.response?.data || {};
    const errorText = (errorData.error || '').toLowerCase();
    if (errorText.includes('already exists') || errorText.includes('username already')) {
      errorMessage.value = 'Cet identifiant est déjà utilisé. Choisis-en un autre.';
    } else if (errorText.includes('character not found')) {
      errorMessage.value = 'Le personnage choisi n\'existe pas.';
    } else if (errorText.includes('archived character')) {
      errorMessage.value = 'Impossible de relier le compte à un personnage archivé.';
    } else if (errorText.includes('already linked')) {
      errorMessage.value = 'Ce personnage est déjà relié à un autre compte.';
    } else if (errorText.includes('must be at least')) {
      errorMessage.value = errorData.error;
    } else if (errorText.includes('missing')) {
      errorMessage.value = 'Informations manquantes : remplis tous les champs.';
    } else {
      errorMessage.value = errorData.error || 'L\'inscription a échoué. Réessaie dans un instant.';
    }
  } finally {
    registering.value = false;
  }
}

onMounted(fetchCharacters);
</script>

<style scoped>
.rp { display: flex; align-items: flex-start; justify-content: center; padding: 48px 20px 64px; }
.rp-card { width: 100%; max-width: 640px; padding: 34px 38px; }
.rp-title { margin: 10px 0 18px; font-family: var(--er-font-display); font-size: clamp(32px, 4vw, 44px); font-weight: 600; line-height: 1.08; }
.rp-tabs { display: flex; margin-bottom: 20px; border-bottom: 1px solid var(--er-line); }
.rp-tabs button {
  min-height: 46px;
  padding: 0 18px;
  font: inherit;
  font-size: 16px;
  color: var(--er-text-soft);
  background: transparent;
  border: 0;
  border-bottom: 3px solid transparent;
  margin-bottom: -1px;
  cursor: pointer;
}
.rp-tabs button:hover { color: var(--er-text); }
.rp-tabs button:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.rp-tabs button[aria-selected='true'] { color: var(--er-gold-pale); border-bottom-color: var(--er-gold); }
.rp-discord { width: 100%; }
.rp-sep { display: flex; align-items: center; gap: 14px; margin: 20px 0; font-size: 15px; color: var(--er-text-soft); }
.rp-sep::before, .rp-sep::after { content: ''; flex: 1; height: 1px; background: var(--er-line); }
.rp-form { display: flex; flex-direction: column; gap: 16px; }
.rp-form .pf-label { display: block; margin-bottom: 6px; }
.rp-forgot { margin: -6px 0 0; font-size: 15px; text-align: right; }
.rp-pw { position: relative; }
.rp-pw .pf-input { padding-right: 52px; }
.rp-eye {
  position: absolute;
  top: 50%;
  right: 4px;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  color: var(--er-text-soft);
  background: transparent;
  border: 0;
  transform: translateY(-50%);
  cursor: pointer;
}
.rp-eye:hover, .rp-eye[aria-pressed='true'] { color: var(--er-gold-light); }
.rp-eye:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.rp-submit { width: 100%; }
.rp-foot { margin: 0; font-size: 15px; line-height: 1.5; color: var(--er-text-soft); }
.rp-privacy { margin: 18px 0 0; }
.rp-chosen { display: flex; align-items: center; gap: 12px; padding: 8px 10px; background: color-mix(in srgb, var(--er-gold) 12%, transparent); border: 1px solid var(--er-gold); }
.rp-chosen-name { flex: 1; font-size: 16px; color: var(--er-text); }
.rp-chosen-name small { display: block; font-size: 14px; color: var(--er-text-soft); }
.rp-ok { color: var(--er-gold-light); }
.rp-ko { color: var(--er-gold-pale); }
@media (max-width: 640px) {
  .rp { padding: 20px 12px 40px; }
  .rp-card { padding: 24px 16px; }
}
</style>
