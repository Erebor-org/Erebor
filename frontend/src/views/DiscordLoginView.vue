<template>
  <div class="dl">
    <!-- Discord inconnu du site : « Qui frappe à la porte ? » (lot 16) -->
    <EntryFlow v-if="screen === 'unlinked'" :ticket="ticket" :discord="who" :friend="who.isFriend === true" @expired="fail('ticket')" @discord-taken="screen = 'conflict'">
      <template #more>
        <p class="dl-have">Tu as déjà un compte sur le site ? <button type="button" class="pf-link" @click="go('link')">Relier ce Discord à mon compte</button></p>
      </template>
    </EntryFlow>
    <FramePanel v-else as="section" variant="pierre" still class="dl-card" aria-labelledby="dl-title" aria-live="polite">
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
        <div v-if="!loggedIn" class="dl-actions">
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
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DiscordMark from '@/components/profil/DiscordMark.vue';
import EntryFlow from '@/components/entree/EntryFlow.vue';
import '@/components/profil/profil.css';
import { useAuthStore } from '@/stores/authStore';
import { discordAuth, discordLogin, errorCode, errorMessage } from '@/services/profileApi';

// Retour de Discord (lot 08, maquette L5). Trois entrées, lues puis retirées de l'adresse :
//   ?code=…    Discord connu : on échange le code contre une session ;
//   ?ticket=…  Discord inconnu : les trois chemins de l'entrée (EntryFlow), ou relier un compte existant ;
//   ?erreur=…  refus, panne ou demande expirée.
// Le ticket vit 30 minutes côté serveur ; il reste en mémoire de la page, jamais dans l'adresse.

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
const ticket = ref(null);

const FAILURES = {
  indisponible: { title: 'Discord n\'est pas disponible', text: 'La connexion avec Discord n\'est pas encore ouverte sur le site. Connecte-toi avec ton identifiant.', retry: false },
  etat: { title: 'La demande a expiré', text: 'Le retour de Discord ne correspond pas à une demande en cours de ce navigateur. Recommence depuis le bouton Discord.', retry: true },
  annule: { title: 'Connexion annulée', text: 'Tu n\'as rien autorisé sur Discord : rien n\'a changé.', retry: true },
  discord: { title: 'Discord n\'a pas répondu', text: 'Discord est peut-être en panne. Réessaie dans un instant.', retry: true },
  code: { title: 'Le lien a expiré', text: 'Ce retour de Discord a déjà servi ou a expiré. Recommence depuis le bouton Discord.', retry: true },
  ticket: { title: 'Le choix a expiré', text: 'Les 30 minutes pour relier ou créer ton compte sont passées. Reconnecte-toi avec Discord.', retry: true },
};
function fail(key) {
  failure.value = FAILURES[key] ?? { title: 'La connexion a échoué', text: 'Réessaie dans un instant.', retry: true };
  screen.value = 'error';
}

function go(next) {
  formError.value = '';
  screen.value = next;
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
    const account = await discordAuth.linkTicket(ticket.value);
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
      ticket.value = String(t);
      // Déjà connecté : il ne reste qu'à relier ce Discord au compte ouvert.
      screen.value = loggedIn.value ? 'link' : 'unlinked';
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
.dl-have { margin: 0; font-size: 16px; color: var(--er-text-soft); }
.dl-form { display: flex; flex-direction: column; gap: 16px; margin-bottom: 14px; }
.dl-form .pf-label { display: block; margin-bottom: 6px; }
.dl-submit { width: 100%; }
.dl-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 8px; }
.dl-actions .pf-btn { text-decoration: none; }
@media (max-width: 640px) {
  .dl { padding: 20px 12px 40px; }
  .dl-card { padding: 24px 16px; }
  .dl-actions > * { flex: 1; justify-content: center; }
}
</style>
