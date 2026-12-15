<template>
  <button
    v-if="characterId"
    type="button"
    class="mpo"
    :class="{ 'mpo--round': round }"
    :aria-label="`Voir la fiche de ${pseudo}`"
    @click.stop.prevent="open"
  >
    <slot />
  </button>
  <span v-else class="mpo mpo--static" :class="{ 'mpo--round': round }"><slot /></span>
</template>

<script setup>
// Le portrait d'un membre, cliquable partout (spec 10.1, § 10) : un vrai bouton (pas une div), qui
// ouvre sa fiche par l'ouvreur commun. L'image reste celle de chaque écran (slot). Sans
// characterId (pseudo masqué, membre inconnu), une simple image. Jamais pour un portrait de
// classe, ni pour soi dans l'en-tête.
import { useMemberSheetStore } from '@/stores/memberSheetStore';

const props = defineProps({
  characterId: { type: Number, default: null },
  pseudo: { type: String, default: '' },
  /** Les ids de la liste d'où l'on vient, pour précédent / suivant (facultatif). */
  list: { type: [Array, Function], default: null },
  round: { type: Boolean, default: true },
});

const sheet = useMemberSheetStore();
const open = () => sheet.open(props.characterId, { list: props.list });
</script>

<style scoped>
.mpo { position: relative; display: inline-flex; flex: none; padding: 0; border: 0; background: none; color: inherit; line-height: 0; }
button.mpo { cursor: pointer; transition: box-shadow .15s ease; }
.mpo--round { border-radius: 50%; }
button.mpo:hover, button.mpo:focus-visible { box-shadow: 0 0 0 2px var(--er-gold), 0 0 12px color-mix(in srgb, var(--er-gold) 40%, transparent); outline: none; }
@media (prefers-reduced-motion: reduce) {
  button.mpo { transition: none; }
}
</style>
