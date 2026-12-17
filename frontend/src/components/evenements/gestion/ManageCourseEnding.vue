<template>
  <section v-if="ending" class="ce" aria-labelledby="ce-title">
    <div class="ce-text">
      <label id="ce-title" class="pf-label" for="ce-message">Le message de fin{{ detail.raw?.announceDiscord ? ' (#évènements)' : '' }}</label>
      <textarea id="ce-message" v-model="text" class="pf-textarea ce-area" maxlength="1500" @change="quiet" />
      <p class="eg-help">
        Prérempli avec les remerciements (donneurs, donateurs) ; modifie-le à ton goût. Le classement, les chronos et les gains
        s’ajoutent dessous à la publication{{ revealed ? ', puis le parcours dévoilé' : '' }}.
        <button v-if="text !== ending.defaultEndMessage" type="button" class="pf-link" @click="text = ending.defaultEndMessage; quiet()">Revenir au message préparé</button>
      </p>
    </div>
    <div class="ce-side">
      <button type="button" class="eg-switch" :aria-pressed="revealed ? 'true' : 'false'" :disabled="busy" @click="revealed = !revealed; quiet()">
        <span class="eg-switch-track" aria-hidden="true" />Dévoiler le parcours (indices, réponses, lieux) sur la page et sur Discord
      </button>
      <p class="eg-help">Le parcours ne se montre qu’une fois les résultats publiés. Les mots de passe ne sont jamais dévoilés.</p>
      <p class="eg-msg" role="status">{{ done }}</p>
      <p class="eg-msg eg-msg--error" role="alert">{{ error }}</p>
    </div>
  </section>
</template>

<script setup>
// Le message de fin et « Dévoiler le parcours » (spec 12.2 § 5.2, maquette Q8 « Résultats ») :
// sous le classement de la course. Ils s'enregistrent à la sortie du champ, au clic, et avant la
// publication des résultats (`save` est appelé par l'onglet Résultats).
import { onMounted, ref } from 'vue';
import { useManageAction } from '@/composables/useManageAction';
import { adminCourse } from '@/services/eventsApi';
import './gestion.css';
import '@/components/profil/profil.css';

const props = defineProps({ detail: { type: Object, required: true } });

const { busy, error, done, run } = useManageAction();
const ending = ref(null);
const text = ref('');
const revealed = ref(true);
let savedKey = '';

function apply(view) {
  ending.value = view.ending;
  text.value = view.ending.endMessage ?? view.ending.defaultEndMessage;
  revealed.value = view.ending.revealed;
  savedKey = key();
}
// Le message préparé reste « vivant » (il suit les donneurs et les donateurs) tant qu'on n'y touche pas.
const payload = () => ({ endMessage: text.value.trim() === ending.value.defaultEndMessage.trim() ? null : text.value.trim(), revealed: revealed.value });
const key = () => JSON.stringify(payload());

onMounted(async () => {
  const view = await run(() => adminCourse.view(props.detail.id));
  if (view) apply(view);
});

/** Enregistre si quelque chose a changé ; lève une erreur si l'envoi échoue (la publication s'arrête). */
async function save() {
  if (!ending.value || key() === savedKey) return;
  const next = await run(() => adminCourse.ending(props.detail.id, payload()), 'Message de fin enregistré.');
  if (!next) throw new Error(error.value || 'Le message de fin n’a pas pu être enregistré.');
  apply(next);
}

/** Depuis les champs : l'erreur s'affiche déjà sous le bloc. */
const quiet = () => save().catch(() => {});

defineExpose({ save });
</script>

<style scoped>
.ce { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 20px; align-items: start; padding-top: 14px; border-top: 1px solid var(--er-line); }
.ce-text, .ce-side { display: flex; flex-direction: column; gap: 8px; min-width: 0; }
.ce-area { min-height: 140px; }
.ce-side .eg-switch { text-align: left; }
@media (max-width: 900px) {
  .ce { grid-template-columns: minmax(0, 1fr); }
}
</style>
