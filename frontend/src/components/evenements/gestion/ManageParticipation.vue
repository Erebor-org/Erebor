<template>
  <fieldset class="mpa" :disabled="disabled">
    <div class="mpa-head">
      <legend class="mpa-title">Participation</legend>
      <p class="mpa-lock">{{ lockText }}</p>
    </div>

    <div class="eg-choices" role="group" aria-label="Participation">
      <button type="button" class="eg-choice" :aria-pressed="!team ? 'true' : 'false'" :disabled="kindLocked && team" @click="set('participation', 'INDIVIDUAL')">Individuelle</button>
      <button type="button" class="eg-choice" :aria-pressed="team ? 'true' : 'false'" :disabled="kindLocked && !team" @click="set('participation', 'TEAM')">Par équipes</button>
    </div>

    <template v-if="team">
      <span id="mpa-formation" class="pf-label">Comment se forment les équipes</span>
      <div class="mpa-cards" role="radiogroup" aria-labelledby="mpa-formation">
        <button
          v-for="f in FORMATIONS"
          :key="f.key"
          type="button"
          role="radio"
          class="mpa-card"
          :aria-checked="form.teamFormation === f.key ? 'true' : 'false'"
          :disabled="kindLocked && form.teamFormation !== f.key"
          @click="set('teamFormation', f.key)"
        >
          <span class="mpa-card-title">{{ f.label }}</span>
          <span class="mpa-card-help">{{ f.help }}</span>
        </button>
      </div>

      <div class="mpa-sizes">
        <div v-for="field in SIZE_FIELDS" :key="field.key" class="eg-field">
          <span :id="`mpa-${field.key}`" class="pf-label">{{ field.label }}</span>
          <div class="mpa-stepper" role="group" :aria-labelledby="`mpa-${field.key}`">
            <button type="button" class="mpa-step" :disabled="sizeLocked || form[field.key] <= field.min()" :aria-label="`${field.label} : un de moins`" @click="step(field.key, -1)">−</button>
            <output class="mpa-value" aria-live="polite">{{ form[field.key] }}</output>
            <button type="button" class="mpa-step" :disabled="sizeLocked || form[field.key] >= field.max()" :aria-label="`${field.label} : un de plus`" @click="step(field.key, 1)">+</button>
          </div>
        </div>
        <p class="mpa-sum">{{ sizeText }} membres par équipe. Les places comptent {{ form.teamFormation === 'FREE' ? 'les équipes' : 'les joueurs' }}.</p>
      </div>

      <p class="eg-intro">{{ TEAM_TYPE_HELP[type] }} {{ TEAM_SHARE_HELP }}</p>
    </template>
  </fieldset>
</template>

<script setup>
// Le bloc Participation de l'onglet Infos (lot 12.1, R1) : individuelle ou par équipes ; la
// formation (libres ou tirage au sort), « au moins » et « au plus ». Le serveur refuse tout
// changement une fois des membres inscrits (sauf la taille en tirage, jusqu'aux résultats) : ici,
// on ne fait que griser.
import { computed } from 'vue';
import { FORMATIONS, TEAM_SHARE_HELP, TEAM_SIZE_MAX, TEAM_SIZE_MIN, TEAM_TYPE_HELP } from '@/utils/eventsTeams';
import './gestion.css';

const props = defineProps({
  /** Le formulaire Infos : participation, teamFormation, teamMin, teamMax (changés par l'événement `set`). */
  form: { type: Object, required: true },
  type: { type: String, required: true },
  /** Des membres sont inscrits. */
  hasRegistrations: { type: Boolean, default: false },
  /** Des résultats sont saisis ou publiés. */
  hasResults: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
});
const emit = defineEmits(['set']);
const set = (key, value) => emit('set', key, value);

const team = computed(() => props.form.participation === 'TEAM');
const kindLocked = computed(() => props.hasRegistrations);
const sizeLocked = computed(() => props.hasRegistrations && (props.form.teamFormation !== 'DRAW' || props.hasResults));
const lockText = computed(() => {
  if (!props.hasRegistrations) return 'Modifiable tant que personne n’est inscrit.';
  if (team.value && props.form.teamFormation === 'DRAW' && !props.hasResults) return 'Des membres sont inscrits : seule la taille des équipes change encore.';
  return 'Des membres sont inscrits : la participation ne change plus.';
});
const sizeText = computed(() => (props.form.teamMin === props.form.teamMax ? `${props.form.teamMax}` : `De ${props.form.teamMin} à ${props.form.teamMax}`));

const SIZE_FIELDS = [
  { key: 'teamMin', label: 'Au moins', min: () => TEAM_SIZE_MIN, max: () => props.form.teamMax },
  { key: 'teamMax', label: 'Au plus', min: () => props.form.teamMin, max: () => TEAM_SIZE_MAX },
];
function step(key, delta) {
  set(key, Number(props.form[key]) + delta);
}
</script>

<style scoped>
.mpa { display: flex; flex-direction: column; gap: 12px; margin: 0; padding: 16px; min-width: 0; border: 1px solid color-mix(in srgb, var(--er-state-partant) 45%, transparent); background: color-mix(in srgb, var(--er-bg) 40%, transparent); }
.mpa:disabled { opacity: .7; }
.mpa-head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 14px; }
.mpa-title { float: left; padding: 0; font-family: var(--er-font-display); font-size: 13px; font-weight: 600; letter-spacing: .2em; text-transform: uppercase; color: var(--er-state-partant); }
.mpa-lock { margin: 0; font-size: 13px; color: var(--er-faint); }
.mpa-cards { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
.mpa-card {
  display: flex; flex-direction: column; gap: 6px; padding: 12px 14px; text-align: left;
  font: inherit; color: var(--er-text); background: color-mix(in srgb, var(--er-bg) 55%, transparent);
  border: 1px solid var(--er-line); cursor: pointer;
}
.mpa-card:hover { border-color: var(--er-gold); }
.mpa-card:focus-visible { outline: 2px solid var(--ring); outline-offset: 2px; }
.mpa-card[aria-checked='true'] { border: 2px solid var(--er-gold); background: color-mix(in srgb, var(--er-gold) 12%, transparent); }
.mpa-card:disabled { opacity: .45; cursor: not-allowed; }
.mpa-card-title { font-family: var(--er-font-display); font-size: 16px; font-weight: 600; color: var(--er-gold-pale); }
.mpa-card-help { font-size: 14px; line-height: 1.45; color: var(--er-text-soft); }
.mpa-sizes { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 22px; }
.mpa-stepper { display: inline-flex; align-items: stretch; border: 1px solid var(--er-line); }
.mpa-step { width: 40px; min-height: 44px; font: inherit; font-size: 18px; color: var(--er-gold-light); background: none; border: 0; cursor: pointer; }
.mpa-step:disabled { opacity: .35; cursor: not-allowed; }
.mpa-step:focus-visible { outline: 2px solid var(--ring); outline-offset: -2px; }
.mpa-value { display: grid; place-items: center; min-width: 46px; font-family: var(--er-font-display); font-size: 22px; font-weight: 700; color: var(--er-gold-pale); border-inline: 1px solid var(--er-line-soft); }
.mpa-sum { margin: 0 0 10px; font-size: 14px; color: var(--er-text-soft); }
@media (max-width: 640px) {
  .mpa-cards { grid-template-columns: minmax(0, 1fr); }
}
</style>
