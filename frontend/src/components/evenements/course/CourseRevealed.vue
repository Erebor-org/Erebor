<template>
  <EventPanel id="parcours" title="Le parcours dévoilé" badge="pour les curieux">
    <ol class="co-reveal">
      <li v-for="s in route" :key="s.position" class="co-reveal-step">
        <span class="co-reveal-num" aria-hidden="true">{{ s.position }}</span>
        <div class="co-reveal-body">
          <h3 class="co-reveal-name"><span class="pf-sr-only">Étape {{ s.position }} : </span>{{ s.characterName }}</h3>
          <p v-if="s.clue" class="co-reveal-clue">« {{ s.clue }} »</p>
          <p v-if="s.answer || s.mapX !== null" class="co-box-text">
            {{ s.answer }}
            <span v-if="s.mapX !== null" class="co-coords">{{ coords(s.mapX, s.mapY) }}</span>
          </p>
          <p class="co-reveal-meta">{{ [s.place, s.holder ? `tenu par ${s.holder.pseudo}` : ''].filter(Boolean).join(' · ') }}</p>
        </div>
      </li>
    </ol>
  </EventPanel>
</template>

<script setup>
// Le parcours dévoilé (spec 12.2 § 5.1, maquette Q7 « terminé ») : après la publication des
// résultats, si l'animateur le dévoile. Personnage, indice, réponse, coordonnées, lieu, donneur ;
// jamais le mot de passe (le serveur ne l'envoie pas).
import EventPanel from '@/components/evenements/EventPanel.vue';
import { coords } from '@/utils/eventsCourse';
import './course.css';

defineProps({
  route: { type: Array, required: true },
});
</script>

<style scoped>
.co-reveal { display: flex; flex-direction: column; margin: 0; padding: 0; list-style: none; }
.co-reveal-step { display: grid; grid-template-columns: 48px minmax(0, 1fr); gap: 14px; padding: 16px 0; border-top: 1px solid var(--er-line-soft); }
.co-reveal-step:first-child { border-top: 0; padding-top: 4px; }
.co-reveal-num { display: grid; place-items: center; width: 42px; height: 42px; border-radius: 50%; background: linear-gradient(180deg, var(--er-gold-light), var(--er-gold)); color: var(--er-on-gold); font-family: var(--er-font-display); font-size: 18px; font-weight: 700; }
.co-reveal-body { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.co-reveal-name { margin: 0; font-family: var(--er-font-display); font-size: 19px; font-weight: 600; color: var(--er-gold-pale); }
.co-reveal-clue { margin: 0; font-family: Georgia, serif; font-size: 17px; font-style: italic; color: var(--er-text); overflow-wrap: anywhere; }
.co-reveal-meta { margin: 0; font-size: 13px; color: var(--er-faint); }
</style>
