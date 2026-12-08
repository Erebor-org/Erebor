import { reactive } from 'vue';

// Toasts du registre (décision du 8 décembre 2026 : nouveau système au style parchemin).
// Un seul état partagé : toute action de la page annonce sa réussite ou son échec ici.
// Un échec reste affiché plus longtemps et se lit en priorité (role="alert").
const state = reactive({ items: [] });
let seq = 0;

export function useToasts() {
  function dismiss(id) {
    const i = state.items.findIndex((t) => t.id === id);
    if (i >= 0) state.items.splice(i, 1);
  }
  function push(text, tone = 'ok') {
    const id = ++seq;
    state.items.push({ id, text, tone });
    if (state.items.length > 3) state.items.shift();
    setTimeout(() => dismiss(id), tone === 'error' ? 7000 : 3800);
    return id;
  }
  return {
    toasts: state.items,
    toast: (text) => push(text, 'ok'),
    toastError: (text) => push(text, 'error'),
    dismiss,
  };
}
