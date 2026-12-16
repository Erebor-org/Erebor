import { reactive } from 'vue';

// Les confirmations du site, dans une fenêtre Royaume plutôt que le window.confirm du système.
// Une seule fenêtre pour tout le site (ConfirmHost, monté dans App.vue) ; `confirmAction` rend une
// promesse : true si le membre confirme, false s'il annule (bouton, Échap, clic à côté).
export const confirmState = reactive({
  open: false,
  title: '',
  body: '',
  confirmLabel: 'Confirmer',
  cancelLabel: 'Annuler',
  danger: false,
});

let pending = null;

/**
 * @param {{ title: string, body?: string, confirmLabel?: string, cancelLabel?: string, danger?: boolean }} options
 * @returns {Promise<boolean>}
 */
export function confirmAction(options) {
  if (pending) pending(false); // une nouvelle question remplace la précédente
  Object.assign(confirmState, { body: '', confirmLabel: 'Confirmer', cancelLabel: 'Annuler', danger: false }, options, { open: true });
  return new Promise((resolve) => { pending = resolve; });
}

/** La réponse, donnée par la fenêtre. */
export function answerConfirm(ok) {
  confirmState.open = false;
  const resolve = pending;
  pending = null;
  resolve?.(ok);
}
