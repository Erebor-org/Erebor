<template>
  <div class="meb pf-callout" role="status">
    <p class="meb-text">
      <span class="meb-kicker">Table ronde</span>
      Tu modifies le profil d'entraide de <strong>{{ pseudo || 'ce membre' }}</strong>.
      Chaque changement est enregistré à son nom et noté dans la chronique de la table ronde.
    </p>
    <p class="meb-links">
      <RouterLink class="pf-link" :to="{ path: '/membres', query: { fiche: characterId } }">Voir sa fiche</RouterLink>
      <RouterLink class="pf-link" to="/profil">Revenir à mon profil</RouterLink>
    </p>
  </div>
</template>

<script setup>
// Étape 6 : rappelle, en haut du profil et du parcours, que l'on modifie le profil d'un autre
// membre (table ronde). Le droit est vérifié par le serveur.
defineProps({
  pseudo: { type: String, default: '' },
  characterId: { type: Number, required: true },
});
</script>

<style scoped>
.meb { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 20px; margin: 0 0 22px; border-left-color: var(--er-gold); }
.meb-text { margin: 0; flex: 1 1 420px; }
.meb-kicker { margin-right: 8px; font-size: 13px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: var(--er-gold-light); }
.meb-links { display: flex; flex-wrap: wrap; gap: 6px 18px; margin: 0; }
</style>
