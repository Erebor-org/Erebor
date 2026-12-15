// Espace ou Entrée lance la roue (spec 11, § 8), quand le focus n'est ni dans un champ ni sur un
// bouton ou un lien (qui ont déjà leur propre Espace et Entrée). L'écoute vit dans la page, pas
// dans l'application : elle se pose au montage et se retire au démontage.
import { onBeforeUnmount, onMounted, unref } from 'vue';

const INTERACTIVE = 'input, textarea, select, button, a[href], summary, [contenteditable=""], [contenteditable="true"], [role="button"], [role="dialog"] *';

/** Vrai si la touche doit lancer la roue (exporté pour les tests). */
export function isLaunchKey(event) {
  if (event.defaultPrevented || event.repeat || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return false;
  if (event.key !== ' ' && event.key !== 'Enter') return false;
  const t = event.target;
  return !(t && typeof t.closest === 'function' && t.closest(INTERACTIVE));
}

/**
 * @param {() => void} launch
 * @param {import('vue').Ref<boolean>|boolean} enabled
 */
export function useWheelHotkey(launch, enabled = true) {
  function onKey(event) {
    if (!unref(enabled) || !isLaunchKey(event)) return;
    event.preventDefault();
    launch();
  }
  onMounted(() => window.addEventListener('keydown', onKey));
  onBeforeUnmount(() => window.removeEventListener('keydown', onKey));
  return { onKey };
}
