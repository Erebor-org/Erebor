<template>
  <div class="sc">
    <article v-for="c in profile.characters" :key="`${c.type}:${c.id}`" class="sc-card pf-well">
      <header class="sc-head">
        <span class="pf-portrait"><img :src="classIcon(c.class, c)" :alt="`Classe ${classLabel(c.class)}`" /></span>
        <span class="sc-who">
          <strong>{{ c.pseudo }}</strong>
          <span>{{ classLabel(c.class) }} · {{ c.type === 'character' ? 'personnage principal' : 'mule' }}</span>
        </span>
      </header>
      <PlayedFields :character="c" />
    </article>
    <p class="pf-note">Les autres stuffs et la bibliothèque s'ajoutent ensuite depuis Mon profil.</p>
    <p class="pf-note">
      Tes personnages viennent du registre. Une mule manque ou n'est plus jouée ? Un enrôleur peut l'ajouter ou l'archiver depuis ta fiche.
    </p>
  </div>
</template>

<script setup>
import PlayedFields from '../PlayedFields.vue';
import { classIcon, classLabel } from '@/utils/classes';
import { useProfileEditor } from '@/composables/useProfileEditor';

// Étape « Personnages joués » : niveau, éléments et Dofusbook du principal et de chaque mule.
// Un seul lien par personnage (son stuff mis en avant, lot 08.1) ; le reste se fait dans Mon profil.
const { profile } = useProfileEditor();
</script>

<style scoped>
.sc { display: flex; flex-direction: column; gap: 10px; }
.sc-card { display: flex; flex-direction: column; gap: 14px; padding: 14px 16px; }
.sc-head { display: flex; align-items: center; gap: 14px; }
.sc-who { display: flex; flex-direction: column; line-height: 1.3; }
.sc-who strong { font-size: 19px; color: var(--er-text); }
.sc-who span { font-size: 14px; color: var(--er-muted); }
.sc .pf-note { margin-top: 6px; }
</style>
