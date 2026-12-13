<template>
  <div class="pr">
    <FramePanel as="section" variant="pierre" still class="pr-card" aria-labelledby="pr-title">
      <Kicker size="sm">Mot de passe</Kicker>

      <!-- /mot-de-passe-oublie : les deux voies -->
      <template v-if="!token">
        <h1 id="pr-title" class="pr-title er-carved">Mot de passe oublié</h1>
        <p class="pr-lead">Le site ne connaît pas ton adresse e-mail : il y a deux façons de retrouver l'accès à ton compte.</p>

        <section class="pr-way" aria-labelledby="pr-way-discord">
          <h2 id="pr-way-discord" class="pr-h2">Ton compte est relié à Discord</h2>
          <p>Connecte-toi avec Discord : tu arriveras sur ton profil pour choisir un nouveau mot de passe, sans l'ancien. Tu as un quart d'heure pour le faire.</p>
          <a :href="discordUrl" class="pf-discord pr-discord" @click="discordLogin.setNext('/profil?motdepasse=nouveau')">
            <DiscordMark :size="22" />
            Se connecter avec Discord
          </a>
        </section>

        <section class="pr-way" aria-labelledby="pr-way-link">
          <h2 id="pr-way-link" class="pr-h2">Sinon</h2>
          <p>Demande à un membre de la table ronde un <strong>lien de réinitialisation</strong>. Il te l'envoie en message privé sur Discord. Le lien sert une seule fois et vaut 24 heures.</p>
        </section>

        <p class="pr-foot"><RouterLink class="pf-link" to="/inscription">Retour à la connexion</RouterLink></p>
      </template>

      <!-- /mot-de-passe/{jeton} : choisir le nouveau mot de passe -->
      <template v-else>
        <h1 id="pr-title" class="pr-title er-carved">Nouveau mot de passe</h1>

        <p v-if="state === 'loading'" class="pf-note" role="status">Vérification du lien…</p>

        <div v-else-if="state === 'invalid'" class="pr-stack">
          <p class="pf-callout pf-callout--error" role="alert">{{ invalidMessage }}</p>
          <p class="pr-foot">
            <RouterLink class="pf-link" to="/mot-de-passe-oublie">Mot de passe oublié : les autres solutions</RouterLink>
          </p>
        </div>

        <div v-else-if="state === 'done'" class="pr-stack">
          <p class="pf-callout" role="status">
            Mot de passe changé. Connecte-toi avec ton identifiant <strong>{{ account.username }}</strong> et ce nouveau mot de passe.
          </p>
          <ButtonRoyal to="/inscription">Se connecter</ButtonRoyal>
        </div>

        <form v-else class="pr-form" novalidate @submit.prevent="submit">
          <p class="pr-lead">
            Pour le compte <strong>{{ account.username }}</strong><template v-if="account.pseudo && account.pseudo !== account.username"> ({{ account.pseudo }})</template>.
            Le lien vaut jusqu'au {{ expiresText }}.
          </p>
          <div>
            <label class="pf-label" for="pr-new">Nouveau mot de passe</label>
            <div class="pr-pw">
              <input id="pr-new" v-model="form.next" class="pf-input" :type="show ? 'text' : 'password'" autocomplete="new-password" aria-describedby="pr-rule" required />
              <button type="button" class="pr-eye" :aria-pressed="show ? 'true' : 'false'" aria-label="Afficher le mot de passe" @click="show = !show">
                <EyeIcon :open="show" />
              </button>
            </div>
            <p id="pr-rule" class="pf-note">Au moins 6 caractères.</p>
          </div>
          <div>
            <label class="pf-label" for="pr-confirm">Confirme le mot de passe</label>
            <input id="pr-confirm" v-model="form.confirm" class="pf-input" :type="show ? 'text' : 'password'" autocomplete="new-password" required />
          </div>
          <p v-if="error" class="pf-callout pf-callout--error" role="alert">{{ error }}</p>
          <ButtonRoyal type="submit" :disabled="busy">{{ busy ? 'Enregistrement…' : 'Enregistrer le mot de passe' }}</ButtonRoyal>
          <p class="pf-note">Une fois enregistré, les sessions déjà ouvertes sur ce compte sont fermées.</p>
        </form>
      </template>
    </FramePanel>
  </div>
</template>

<script setup>
import { computed, h, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import Kicker from '@/components/royaume/Kicker.vue';
import FramePanel from '@/components/royaume/FramePanel.vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import DiscordMark from '@/components/profil/DiscordMark.vue';
import '@/components/profil/profil.css';
import { discordAuth, discordLogin, errorCode, errorMessage, passwordReset } from '@/services/profileApi';

// Mot de passe oublié (lot 08, étape 6d). Deux adresses, publiques :
// - /mot-de-passe-oublie : les deux voies (Discord, ou un lien demandé à la table ronde) ;
// - /mot-de-passe/{jeton} : le lien généré par un Owner ; le serveur le vérifie et l'applique.

const route = useRoute();
const discordUrl = discordAuth.loginUrl();

const token = computed(() => (typeof route.params.token === 'string' ? route.params.token : ''));
const state = ref('loading'); // loading | ready | invalid | done
const invalidMessage = ref('');
const account = reactive({ username: '', pseudo: '', expiresAt: null });
const form = reactive({ next: '', confirm: '' });
const show = ref(false);
const busy = ref(false);
const error = ref('');

const expiresText = computed(() => (account.expiresAt
  ? new Intl.DateTimeFormat('fr-FR', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' }).format(new Date(account.expiresAt))
  : ''));

// L'œil du champ mot de passe, comme sur la page de connexion.
const EyeIcon = (props) => h('svg', { viewBox: '0 0 24 24', width: 20, height: 20, fill: 'none', stroke: 'currentColor', 'stroke-width': 1.8, 'aria-hidden': 'true' }, props.open
  ? [h('path', { d: 'M2.5 12C4.5 7.5 8 5 12 5s7.5 2.5 9.5 7c-2 4.5-5.5 7-9.5 7s-7.5-2.5-9.5-7z' }), h('circle', { cx: 12, cy: 12, r: 3 })]
  : [h('path', { d: 'M3 3l18 18M10.6 6.1A9.6 9.6 0 0 1 12 6c4 0 7.5 2.5 9.5 6a12 12 0 0 1-3 3.6M6.6 7.6A12 12 0 0 0 2.5 12c2 3.5 5.5 6 9.5 6 1.5 0 3-.4 4.3-1' })]);
EyeIcon.props = ['open'];

async function load() {
  try {
    const data = await passwordReset.show(token.value);
    Object.assign(account, { username: data.username, pseudo: data.pseudo ?? '', expiresAt: data.expiresAt });
    state.value = 'ready';
  } catch (e) {
    invalidMessage.value = errorMessage(e, 'Ce lien n\'est plus valable.');
    state.value = 'invalid';
  }
}

async function submit() {
  error.value = '';
  if (form.next.length < 6) { error.value = 'Le mot de passe doit faire au moins 6 caractères.'; return; }
  if (form.next !== form.confirm) { error.value = 'Les deux mots de passe ne sont pas identiques.'; return; }
  busy.value = true;
  try {
    await passwordReset.apply(token.value, form.next);
    state.value = 'done';
  } catch (e) {
    if (errorCode(e) === 'reset_invalid') {
      invalidMessage.value = errorMessage(e);
      state.value = 'invalid';
    } else {
      error.value = errorMessage(e, 'Le mot de passe n\'a pas pu être enregistré.');
    }
  } finally {
    busy.value = false;
  }
}

onMounted(() => {
  if (token.value) load();
});
</script>

<style scoped>
.pr { display: flex; align-items: flex-start; justify-content: center; padding: 48px 20px 64px; }
.pr-card { width: 100%; max-width: 640px; padding: 34px 38px; }
.pr-title { margin: 10px 0 14px; font-family: var(--er-font-display); font-size: clamp(32px, 4vw, 44px); font-weight: 600; line-height: 1.08; }
.pr-lead { margin: 0 0 18px; font-size: 17px; line-height: 1.55; color: var(--er-text-soft); }
.pr-h2 { margin: 0 0 8px; font-family: var(--er-font-display); font-size: 22px; font-weight: 600; color: var(--er-gold-pale); }
.pr-way { margin: 0 0 18px; padding: 16px 18px; border: 1px solid var(--er-line); }
.pr-way p { margin: 0 0 12px; font-size: 16px; line-height: 1.5; color: var(--er-text); }
.pr-way p:last-child { margin-bottom: 0; }
.pr-discord { width: 100%; }
.pr-stack, .pr-form { display: flex; flex-direction: column; gap: 16px; }
.pr-form .pf-label { display: block; margin-bottom: 6px; }
.pr-pw { position: relative; }
.pr-pw .pf-input { padding-right: 52px; }
.pr-eye {
  position: absolute; top: 0; right: 0; bottom: 0;
  display: inline-flex; align-items: center; justify-content: center;
  width: 46px; min-height: 44px; border: 0; background: transparent; color: var(--er-text-soft); cursor: pointer;
}
.pr-eye:hover { color: var(--er-text); }
.pr-eye:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.pr-foot { margin: 6px 0 0; font-size: 15px; }
@media (max-width: 640px) {
  .pr { padding: 24px 12px 48px; }
  .pr-card { padding: 24px 18px; }
}
</style>
