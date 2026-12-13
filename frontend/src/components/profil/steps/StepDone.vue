<template>
  <div class="sd">
    <div class="sd-figures">
      <div v-if="profile.characters.length" class="pf-well sd-fig">
        <span class="pf-label">Personnages</span>
        <strong>{{ profile.characters.length }}</strong>
        <span>{{ mules ? `1 principal et ${mules} mule${mules > 1 ? 's' : ''}` : 'ton personnage principal' }}</span>
      </div>
      <div v-if="profile.characters.length" class="pf-well sd-fig">
        <span class="pf-label">Métiers</span>
        <strong>{{ jobCount }}</strong>
        <span>sur l'ensemble de tes personnages</span>
      </div>
      <div class="pf-well sd-fig">
        <span class="pf-label">Donjons</span>
        <strong>{{ dungeonCount }}</strong>
        <span>{{ carry }} que tu peux faire passer, {{ targets }} succès visé{{ targets > 1 ? 's' : '' }}</span>
      </div>
      <div class="pf-well sd-fig">
        <span class="pf-label">Créneaux</span>
        <strong>{{ profile.availability.length }}</strong>
        <span>dans la semaine</span>
      </div>
    </div>
    <p v-if="missing.length" class="pf-callout">
      Pour terminer le parcours, il reste : {{ missing.map((s) => s.label.toLowerCase()).join(', ') }}.
    </p>
    <div class="sd-links">
      <template v-if="memberMode">
        <ButtonRoyal :to="`/membres?fiche=${profile.characterId}`">Voir sa fiche</ButtonRoyal>
        <RouterLink class="pf-btn" :to="{ path: '/profil', query: { membre: profile.characterId } }">Retour à son profil</RouterLink>
      </template>
      <template v-else>
        <ButtonRoyal v-if="profile.characterId" :to="`/membres?fiche=${profile.characterId}`">Voir ma fiche publique</ButtonRoyal>
        <RouterLink class="pf-btn" to="/profil">Aller à mon profil</RouterLink>
        <RouterLink class="pf-btn" to="/accueil">Retour à l'accueil</RouterLink>
      </template>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue';
import ButtonRoyal from '@/components/royaume/ButtonRoyal.vue';
import { missingRequired } from '@/utils/helpVocabulary';
import { useProfileEditor } from '@/composables/useProfileEditor';
import { profileTarget } from '@/services/profileApi';

// Étape 6 : la table ronde termine le parcours d'un autre membre (le profil vient du serveur).
const memberMode = profileTarget() !== null;

// Écran « Terminé » : quatre compteurs, ce qui manque encore, et les liens utiles.
const { profile } = useProfileEditor();

const mules = computed(() => profile.value.characters.filter((c) => c.type === 'mule').length);
const jobCount = computed(() => profile.value.characters.reduce((n, c) => n + c.jobs.length, 0));
const dungeonCount = computed(() => Object.values(profile.value.dungeons).reduce((n, list) => n + list.length, 0));
const carry = computed(() => profile.value.dungeons.CARRY?.length ?? 0);
const targets = computed(() => profile.value.achievementTargets.reduce((n, g) => n + g.achievements.length, 0));
const missing = computed(() => missingRequired(profile.value.onboarding));
</script>

<style scoped>
.sd { display: flex; flex-direction: column; gap: 18px; }
.sd-figures { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; }
.sd-fig { display: flex; flex-direction: column; gap: 4px; }
.sd-fig strong { font-family: var(--er-font-display); font-size: 40px; line-height: 1; font-weight: 600; color: var(--er-gold-light); }
.sd-fig span:last-child { font-size: 14px; color: var(--er-muted); }
.sd-links { display: flex; flex-wrap: wrap; gap: 10px; }
.sd-links .pf-btn { min-height: 46px; }
</style>
