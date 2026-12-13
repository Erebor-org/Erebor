<template>
  <div class="dl">
    <FramePanel as="section" variant="pierre" still class="dl-card" aria-labelledby="dl-title" aria-live="polite">
      <!-- Échange du code Discord ou lecture du ticket -->
      <template v-if="screen === 'loading'">
        <Kicker size="sm">Connexion avec Discord</Kicker>
        <h1 id="dl-title" class="dl-title er-carved">Un instant…</h1>
        <p class="dl-lead">On vérifie ton compte Discord.</p>
      </template>

      <!-- Erreur de retour ou ticket expiré -->
      <template v-else-if="screen === 'error'">
        <Kicker size="sm">Connexion avec Discord</Kicker>
        <h1 id="dl-title" class="dl-title er-carved">{{ failure.title }}</h1>
        <p class="dl-lead">{{ failure.text }}</p>
        <div class="dl-actions">
          <a v-if="failure.retry" :href="discordUrl" class="pf-discord"><DiscordMark :size="20" /> Réessayer avec Discord</a>
          <RouterLink to="/inscription" class="pf-btn">Se connecter avec mon identifiant</RouterLink>
        </div>
      </template>

      <!-- Discord inconnu du site : deux chemins -->
      <template v-else-if="screen === 'unlinked'">
        <Kicker size="sm">Connexion avec Discord</Kicker>
        <DiscordIdentity :discord="who" :linked="false" class="dl-who" />
        <h1 id="dl-title" class="dl-title er-carved">Ce Discord n'est relié à aucun compte</h1>
        <div class="dl-choices">
          <button type="button" class="dl-choice" @click="go('link')">
            <strong>J'ai déjà un compte</strong>
            <span>{{ loggedIn ? `Je relie ce Discord à mon compte « ${authStore.user?.username} ».` : 'Je me connecte une fois avec mon identifiant : Discord sera relié.' }}</span>
          </button>
          <button type="button" class="dl-choice" @click="go('new')">
            <strong>Je suis nouveau</strong>
            <span>Je crée mon compte avec Discord, sans mot de passe.</span>
          </button>
        </div>
        <p class="pf-note">Ce choix reste ouvert 10 minutes.</p>
        <div class="dl-actions">
          <RouterLink to="/inscription" class="pf-link">Annuler</RouterLink>
        </div>
      </template>

      <!-- J'ai déjà un compte : connexion par identifiant, puis liaison -->
      <template v-else-if="screen === 'link'">
        <Kicker size="sm">Relier Discord</Kicker>
        <h1 id="dl-title" class="dl-title er-carved">{{ loggedIn ? 'Relier Discord à ton compte' : 'Connecte-toi une dernière fois' }}</h1>
        <p class="dl-lead">
          Ton Discord <strong>{{ who.username }}</strong> sera relié à {{ loggedIn ? `ton compte « ${authStore.user?.username} »` : 'ce compte' }}.
          Ensuite, un clic sur « Se connecter avec Discord » suffira.
        </p>
        <p v-if="formError" class="pf-callout pf-callout--error" role="alert">{{ formError }}</p>
        <form class="dl-form" novalidate @submit.prevent="linkExisting">
          <template v-if="!loggedIn">
            <div>
              <label class="pf-label" for="dl-user">Identifiant</label>
              <input id="dl-user" v-model="cred.username" class="pf-input" type="text" autocomplete="username" />
            </div>
            <div>
              <label class="pf-label" for="dl-pw">Mot de passe</label>
              <input id="dl-pw" v-model="cred.password" class="pf-input" type="password" autocomplete="current-password" />
            </div>
          </template>
          <ButtonRoyal type="submit" class="dl-submit" :disabled="busy">
            {{ busy ? 'Liaison…' : loggedIn ? 'Relier Discord' : 'Se connecter et relier Discord' }}
          </ButtonRoyal>
        </form>
        <div class="dl-actions">
          <button type="button" class="pf-link" @click="go('unlinked')">Retour</button>
        </div>
      </template>

      <!-- Je suis nouveau : choix du personnage, identifiant, pas de mot de passe -->
      <template v-else-if="screen === 'new'">
        <Kicker size="sm">Créer mon compte avec Discord</Kicker>
        <h1 id="dl-title" class="dl-title er-carved">Qui es-tu dans le registre ?</h1>
        <p class="dl-lead">Choisis ton personnage principal. Seuls les personnages pas encore reliés à un compte sont proposés.</p>
        <p v-if="formError" class="pf-callout pf-callout--error" role="alert">{{ formError }}</p>
        <form class="dl-form" novalidate @submit.prevent="createAccount">
          <CharacterChoice v-model="newAccount.characterId" :characters="characters" :loading="charactersLoading" />
          <div>
            <label class="pf-label" for="dl-new-user">Identifiant du site</label>
            <input id="dl-new-user" v-model="newAccount.username" class="pf-input" type="text" autocomplete="username" aria-describedby="dl-new-note" />
            <p id="dl-new-note" class="pf-note">Pas de mot de passe : tu te connecteras avec Discord. Tu pourras en définir un plus tard depuis ton profil.</p>
          </div>
          <ButtonRoyal type="submit" class="dl-submit" :disabled="busy">{{ busy ? 'Création…' : 'Créer mon compte' }}</ButtonRoyal>
        </form>
        <p class="pf-note">Ton personnage n'apparaît pas ? Un enrôleur doit d'abord t'inscrire au registre : demande-le dans le salon recrutement.</p>
        <div class="dl-actions">
          <button type="button" class="pf-link" @click="go('unlinked')">Retour</button>
        </div>
      </template>

      <!-- Discord déjà relié à un autre compte -->
      <template v-else-if="screen === 'conflict'">
        <Kicker size="sm">Relier Discord</Kicker>
        <h1 id="dl-title" class="dl-title er-carved">Ce Discord est déjà pris</h1>
        <p class="dl-lead">
          Le compte Discord <strong>{{ who?.username }}</strong> est déjà relié à un autre compte du site. Un Discord ne peut être relié qu'à un seul compte.
        </p>
        <p class="dl-lead">Si c'est une erreur, contacte la table ronde sur Discord : le Meneur peut délier l'ancien compte.</p>
        <div class="dl-actions">
          <RouterLink :to="loggedIn ? '/profil' : '/inscription'" class="pf-btn">{{ loggedIn ? 'Retour à mon profil' : 'Retour à la connexion' }}</RouterLink>
        </div>
      </template>
    </FramePanel>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import axios from '@/config/axios';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DiscordMark from '@/components/profil/DiscordMark.vue';
import DiscordIdentity from '@/components/profil/DiscordIdentity.vue';
import CharacterChoice from '@/components/profil/CharacterChoice.vue';
import '@/components/profil/profil.css';
import { useAuthStore } from '@/stores/authStore';
import { discordAuth, discordLogin, errorCode, errorMessage } from '@/services/profileApi';

// Retour de Discord (lot 08, maquette L5). Trois entrées, lues puis retirées de l'adresse :
//   ?code=…    Discord connu : on échange le code contre une session ;
//   ?ticket=…  Discord inconnu : « J'ai déjà un compte » (liaison) ou « Je suis nouveau » ;
//   ?erreur=…  refus, panne ou demande expirée.
// Le ticket vit 10 minutes côté serveur ; il reste en mémoire de la page, jamais dans l'adresse.

const API_URL = import.meta.env.VITE_API_URL;
const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const discordUrl = discordAuth.loginUrl();

const screen = ref('loading');
const failure = ref({ title: '', text: '', retry: true });
const who = ref(null);
const busy = ref(false);
const formError = ref('');
const loggedIn = computed(() => Boolean(authStore.token));
let ticket = null;

const FAILURES = {
  indisponible: { title: 'Discord n\'est pas disponible', text: 'La connexion avec Discord n\'est pas encore ouverte sur le site. Connecte-toi avec ton identifiant.', retry: false },
  etat: { title: 'La demande a expiré', text: 'Le retour de Discord ne correspond pas à une demande en cours de ce navigateur. Recommence depuis le bouton Discord.', retry: true },
  annule: { title: 'Connexion annulée', text: 'Tu n\'as rien autorisé sur Discord : rien n\'a changé.', retry: true },
  discord: { title: 'Discord n\'a pas répondu', text: 'Discord est peut-être en panne. Réessaie dans un instant.', retry: true },
  code: { title: 'Le lien a expiré', text: 'Ce retour de Discord a déjà servi ou a expiré. Recommence depuis le bouton Discord.', retry: true },
  ticket: { title: 'Le choix a expiré', text: 'Les 10 minutes pour relier ou créer ton compte sont passées. Reconnecte-toi avec Discord.', retry: true },
};
function fail(key) {
  failure.value = FAILURES[key] ?? { title: 'La connexion a échoué', text: 'Réessaie dans un instant.', retry: true };
  screen.value = 'error';
}

function go(next) {
  formError.value = '';
  screen.value = next;
  if (next === 'new' && !characters.value.length) fetchCharacters();
}

// ── J'ai déjà un compte ──
const cred = reactive({ username: '', password: '' });
async function linkExisting() {
  formError.value = '';
  if (!loggedIn.value && (!cred.username.trim() || !cred.password)) {
    formError.value = 'Entre ton identifiant et ton mot de passe.';
    return;
  }
  busy.value = true;
  try {
    if (!loggedIn.value) await authStore.login(cred.username.trim(), cred.password, null);
  } catch (e) {
    busy.value = false;
    if (errorCode(e) === 'discord_only') formError.value = 'Ce compte se connecte déjà avec Discord : il a son propre Discord relié.';
    else formError.value = e.response?.status === 401 ? 'Identifiant ou mot de passe incorrect.' : errorMessage(e, 'La connexion a échoué.');
    return;
  }
  try {
    const account = await discordAuth.linkTicket(ticket);
    authStore.patchUser({ discordLinked: true, hasPassword: account.hasPassword ?? true });
    router.replace({ path: '/profil', query: { discord: 'relie' } });
  } catch (e) {
    const code = errorCode(e);
    if (code === 'discord_taken') screen.value = 'conflict';
    else if (code === 'discord_ticket') fail('ticket');
    else formError.value = errorMessage(e, 'Discord n\'a pas pu être relié.');
  } finally {
    busy.value = false;
  }
}

// ── Je suis nouveau ──
const characters = ref([]);
const charactersLoading = ref(false);
const newAccount = reactive({ characterId: null, username: '' });
async function fetchCharacters() {
  charactersLoading.value = true;
  try {
    const { data } = await axios.get(`${API_URL}/register/characters`);
    characters.value = data;
  } catch {
    formError.value = 'La liste des personnages n\'a pas pu être chargée. Recharge la page.';
  } finally {
    charactersLoading.value = false;
  }
}
async function createAccount() {
  formError.value = '';
  const username = newAccount.username.trim();
  if (!newAccount.characterId) { formError.value = 'Choisis ton personnage principal.'; return; }
  if (username.length < 3) { formError.value = 'L\'identifiant doit contenir au moins 3 caractères.'; return; }
  busy.value = true;
  try {
    // Nouveau compte : direction le parcours guidé du profil d'entraide.
    await authStore.register(username, null, newAccount.characterId, ticket, '/profil/parcours');
  } catch (e) {
    const code = errorCode(e);
    const text = (e.response?.data?.error || '').toLowerCase();
    if (code === 'discord_taken') screen.value = 'conflict';
    else if (code === 'discord_ticket') fail('ticket');
    else if (text.includes('already exists') || text.includes('username already')) formError.value = 'Cet identifiant est déjà utilisé. Choisis-en un autre.';
    else if (text.includes('already linked')) formError.value = 'Ce personnage est déjà relié à un autre compte.';
    else formError.value = errorMessage(e, 'Le compte n\'a pas pu être créé.');
  } finally {
    busy.value = false;
  }
}

onMounted(async () => {
  const { code, ticket: t, erreur } = route.query;
  // On retire tout de suite le code ou le ticket de l'adresse (historique, partage d'écran).
  if (code || t || erreur) router.replace({ query: {} });

  if (erreur) { fail(String(erreur)); return; }
  if (code) {
    try {
      const { token, user } = await discordAuth.exchange(String(code));
      discordLogin.mark();
      authStore.openSession(token, user, discordLogin.takeNext() ?? '/accueil');
    } catch (e) {
      fail(errorCode(e) === 'discord_code' ? 'code' : e.response ? 'code' : 'discord');
    }
    return;
  }
  if (t) {
    try {
      who.value = await discordAuth.ticket(String(t));
      ticket = String(t);
      newAccount.username = (who.value.globalName || who.value.username || '').replace(/\s+/g, '').slice(0, 30);
      screen.value = 'unlinked';
    } catch (e) {
      fail(e.response ? 'ticket' : 'discord');
    }
    return;
  }
  router.replace('/inscription');
});
</script>

<style scoped>
.dl { display: flex; align-items: flex-start; justify-content: center; padding: 48px 20px 64px; }
.dl-card { width: 100%; max-width: 640px; padding: 34px 38px; }
.dl-title { margin: 10px 0 14px; font-family: var(--er-font-display); font-size: clamp(30px, 3.8vw, 40px); font-weight: 600; line-height: 1.1; text-wrap: balance; }
.dl-lead { margin: 0 0 14px; font-size: 17px; line-height: 1.55; color: var(--er-text-soft); }
.dl-lead strong { color: var(--er-text); }
.dl-who { margin: 14px 0 4px; }
.dl-choices { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin: 6px 0 14px; }
.dl-choice {
  display: flex;
  flex-direction: column;
  gap: 6px;
  min-height: 110px;
  padding: 16px;
  font: inherit;
  color: var(--er-text);
  text-align: left;
  background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  border: 1px solid color-mix(in srgb, var(--er-gold) 45%, transparent);
  cursor: pointer;
}
.dl-choice:hover { border-color: var(--er-gold); background: color-mix(in srgb, var(--er-gold) 10%, transparent); }
.dl-choice:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.dl-choice strong { font-family: var(--er-font-display); font-size: 19px; color: var(--er-gold-pale); }
.dl-choice span { font-size: 15px; line-height: 1.45; color: var(--er-text-soft); }
.dl-form { display: flex; flex-direction: column; gap: 16px; margin-bottom: 14px; }
.dl-form .pf-label { display: block; margin-bottom: 6px; }
.dl-submit { width: 100%; }
.dl-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 8px; }
.dl-actions .pf-btn { text-decoration: none; }
@media (max-width: 640px) {
  .dl { padding: 20px 12px 40px; }
  .dl-card { padding: 24px 16px; }
  .dl-choices { grid-template-columns: 1fr; }
  .dl-actions > * { flex: 1; justify-content: center; }
}
</style>
