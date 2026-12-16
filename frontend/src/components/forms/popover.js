// Les listes et calendriers des champs (ErSelect, ErDateField) s'ouvrent dans une couche fixe :
// un panneau à défilement ne les coupe pas. Dans une fenêtre modale (aria-modal), ils restent dans
// la fenêtre, sinon les lecteurs d'écran ne les verraient pas ; ailleurs, dans <body>.

let next = 0;
export const uid = (prefix) => `${prefix}-${(next += 1)}`;

/** Où téléporter la couche : la fenêtre modale qui contient le champ, sinon <body>. */
export const layerTarget = (el) => el?.closest?.('[aria-modal="true"]') ?? 'body';

/**
 * Place la couche sous le champ (ou au-dessus s'il manque la place), sans sortir de l'écran.
 * Corrige le décalage quand un ancêtre transformé devient le repère d'un élément fixe.
 * @returns {'up'|'down'}
 */
export function placePopover(anchor, pop, { minWidth = 0, width = null, maxHeight = Infinity } = {}) {
  if (!anchor || !pop) return 'down';
  const r = anchor.getBoundingClientRect();
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const w = Math.min(vw - 16, width ?? Math.max(r.width, minWidth));
  const left = Math.min(Math.max(8, r.left), vw - w - 8);
  Object.assign(pop.style, { width: `${w}px`, maxHeight: '', left: `${left}px`, top: '0px' });

  const below = vh - r.bottom - 12;
  const above = r.top - 12;
  const natural = Math.min(pop.scrollHeight, maxHeight);
  const up = natural > below && above > below;
  pop.style.maxHeight = `${Math.min(natural, Math.max(160, up ? above : below))}px`;

  const base = pop.getBoundingClientRect();
  const top = up ? r.top - 4 - base.height : r.bottom + 4;
  pop.style.left = `${left - (base.left - left)}px`;
  pop.style.top = `${top - base.top}px`;
  return up ? 'up' : 'down';
}
