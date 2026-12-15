import { ref } from 'vue';

/**
 * Une bulle d'explication (spec 10.1, § 7 et § 8) : elle s'ouvre au survol de la souris, au focus
 * clavier et au toucher ; un deuxième toucher ou Échap la ferme ; la perte du focus et la sortie
 * de la souris aussi (sauf si elle a été ouverte au toucher).
 *
 * Les gestionnaires se posent sur l'élément qui porte la bulle (pointerenter, pointerleave,
 * pointerdown, focusin, focusout, keydown). Un toucher déclenche aussi focus et souris émulée :
 * on les ignore juste après, pour que le deuxième toucher ferme bien la bulle.
 *
 * @param {() => number} now l'horloge (les tests la fixent)
 */
export function useBubble(now = () => Date.now()) {
  const open = ref(false);
  let touchAt = -Infinity;
  let pinned = false;
  const fromTouch = () => now() - touchAt < 700;

  function close() {
    open.value = false;
    pinned = false;
  }

  const handlers = {
    onPointerenter(e) {
      if (e.pointerType !== 'touch' && !fromTouch()) open.value = true;
    },
    onPointerleave(e) {
      if (e.pointerType !== 'touch' && !pinned) open.value = false;
    },
    onPointerdown(e) {
      if (e.pointerType !== 'touch') return;
      touchAt = now();
      pinned = !open.value;
      open.value = pinned;
    },
    onFocusin() {
      if (!fromTouch()) open.value = true;
    },
    onFocusout() {
      if (!pinned) open.value = false;
    },
    onKeydown(e) {
      if (e.key === 'Escape' && open.value) {
        close();
        e.stopPropagation?.();
      }
    },
  };

  return { open, close, handlers };
}
