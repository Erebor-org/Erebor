// Verrou du défilement de la page (.app-scroll, voir App.vue) partagé par les dialogues :
// la fiche et une modale ouverte par-dessus ne se déverrouillent pas l'une l'autre.
let holders = 0;
const scroller = () => document.querySelector('.app-scroll');

export function lockScroll() {
  holders += 1;
  const el = scroller();
  if (el) el.style.overflow = 'hidden';
}

export function unlockScroll() {
  holders = Math.max(0, holders - 1);
  const el = scroller();
  if (el && holders === 0) el.style.overflow = '';
}
