import { defineStore } from 'pinia';
import { markRaw, ref, shallowRef } from 'vue';

/**
 * L'ouvreur de fiche commun (spec 10.1, § 10) : un clic sur le portrait d'un membre, où qu'il
 * soit, ouvre sa fiche. Il n'y a qu'une fiche dans le code (MemberSheet), affichée par
 * MemberSheetHost, monté une fois dans App.vue.
 *
 * - `open(characterId, { list })` : `list` (facultatif) donne les ids de la liste d'où l'on vient
 *   (les lignes d'un classement, la liste filtrée du registre…), pour précédent / suivant ; un
 *   tableau, ou une fonction qui le renvoie (la liste du registre change avec ses filtres).
 *   Sans liste, pas de flèches.
 * - `register(context)` : le registre prête ses données et ses gestes à la fiche tant qu'il est à
 *   l'écran ; ailleurs, l'hôte charge les siens à la première ouverture.
 */
export const useMemberSheetStore = defineStore('memberSheet', () => {
  const id = ref(null);
  const list = shallowRef(null);
  const context = shallowRef(null);

  function open(characterId, options = {}) {
    const n = Number(characterId);
    if (!Number.isInteger(n) || n <= 0) return;
    if (options.list !== undefined) list.value = options.list ? markRaw(options.list) : null;
    id.value = n;
  }

  function close() {
    id.value = null;
    list.value = null;
  }

  /** Les ids de la liste en cours (sans liste : la fiche seule). */
  function ids() {
    const l = typeof list.value === 'function' ? list.value() : list.value;
    const arr = Array.isArray(l) ? l.map(Number).filter((n) => Number.isInteger(n) && n > 0) : [];
    return id.value !== null && arr.includes(id.value) ? arr : (id.value !== null ? [id.value] : []);
  }

  function step(delta) {
    const arr = ids();
    const next = arr[arr.indexOf(id.value) + delta];
    if (next) id.value = next;
  }

  function register(ctx) {
    context.value = markRaw(ctx);
  }

  function unregister(ctx) {
    if (context.value === ctx) context.value = null;
  }

  return { id, list, context, open, close, ids, step, register, unregister };
});
