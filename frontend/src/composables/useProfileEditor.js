import { inject, provide } from 'vue';

// Le profil d'entraide en cours d'édition (GET /me/help-profile), partagé par la page
// (Mon profil ou le parcours) avec ses sections. Les sections le modifient sur place, puis
// enregistrent par le `saver` (useSaver) : celui de la page, ou celui de leur section.
const KEY = Symbol('profileEditor');

/** @param {import('vue').Ref<object|null>} profile  @param {object} saver */
export function provideProfileEditor(profile, saver) {
  provide(KEY, { profile, saver });
}

export function useProfileEditor() {
  const editor = inject(KEY, null);
  if (!editor) throw new Error('useProfileEditor : aucun profil fourni par la page.');
  return editor;
}
