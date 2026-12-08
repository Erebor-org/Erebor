// Détermine l'insigne visuel d'un rang de guilde : une icône propre à chaque
// rang (pas une simple couleur), reconnue par nom exact. La couleur de fond
// reste liée au palier (ancienneté croissante ou direction) pour donner un
// second repère visuel, mais c'est l'icône qui porte l'identité du rang.
//
// Si un rang inconnu apparaît (renommage côté backend), on retombe sur une
// icône générique cohérente avec ses attributs réels (lead / recruiter /
// requiredDays) plutôt que de planter.

//
// Les 8 rangs d'ancienneté et les 5 rangs de fonction ont un logo (`img`, SVG de
// `assets/rangs/`). Les glyphes (`icon`) restent le repli d'un rang inconnu.
// Toujours passer par ce fichier pour afficher un rang (CLAUDE.md).

const LOGOS = import.meta.glob('@/assets/rangs/rang-*.svg', { eager: true, import: 'default' });
const logo = (slug) => LOGOS[`/src/assets/rangs/rang-${slug}.svg`] || null;

const NAMED_ICONS = {
  néophyte: { icon: 'sprout', color: 'bronze', img: logo('neophyte') },
  explorateur: { icon: 'binoculars', color: 'bronze', img: logo('explorateur') },
  sentinelle: { icon: 'halberd', color: 'silver', img: logo('sentinelle') },
  gardien: { icon: 'shield', color: 'silver', img: logo('gardien') },
  vétéran: { icon: 'sword', color: 'gold', img: logo('veteran') },
  seigneur: { icon: 'scepter', color: 'gold', img: logo('seigneur') },
  héro: { icon: 'crossed-swords', color: 'legend', img: logo('hero') },
  légende: { icon: 'star', color: 'legend', img: logo('legende') },
  enroleur: { icon: 'flag', color: 'special', img: logo('enroleur') },
  troubadour: { icon: 'megaphone', color: 'special', img: logo('troubadour') },
  conseiller: { icon: 'scroll', color: 'lead', img: logo('conseiller') },
  'main du roi': { icon: 'gauntlet', color: 'lead', img: logo('main-du-roi') },
  'vieux roi': { icon: 'crown', color: 'lead', img: logo('vieux-roi') },
};

// Variantes d'écriture rencontrées en base (accents, « Héros »).
const ALIASES = {
  neophyte: 'néophyte',
  veteran: 'vétéran',
  hero: 'héro',
  héros: 'héro',
  heros: 'héro',
  legende: 'légende',
  enrôleur: 'enroleur',
  enrôleuse: 'enroleur',
  enroleuse: 'enroleur',
  conseillère: 'conseiller',
  conseillere: 'conseiller',
};

export function getRankVisual(rank) {
  if (!rank) {
    return { icon: 'none', color: 'none', img: null, label: 'Aucun rang' };
  }

  const raw = (rank.name || '').trim().toLowerCase();
  const key = ALIASES[raw] || raw;
  if (NAMED_ICONS[key]) {
    return { ...NAMED_ICONS[key], label: rank.name };
  }

  if (rank.lead) {
    return { icon: 'crown', color: 'lead', img: null, label: rank.name };
  }

  if (rank.requiredDays === null || rank.requiredDays === undefined) {
    return { icon: 'spark', color: 'special', img: null, label: rank.name };
  }

  const color =
    rank.requiredDays <= 30 ? 'bronze' :
    rank.requiredDays <= 200 ? 'silver' :
    rank.requiredDays <= 650 ? 'gold' : 'legend';
  return { icon: 'shield', color, img: null, label: rank.name };
}

// Logos des 8 paliers d'ancienneté, dans l'ordre Néophyte → Légende (légendes, jalons, escalier).
export const SENIORITY_LOGOS = ['neophyte', 'explorateur', 'sentinelle', 'gardien', 'veteran', 'seigneur', 'hero', 'legende'].map(logo);

// Logo d'un rang pour un affichage par index de palier (repli : visuel par nom).
export function rankLogo(rank, tierIndex = -1) {
  const byName = getRankVisual(rank).img;
  if (byName) return byName;
  return tierIndex >= 0 && tierIndex < SENIORITY_LOGOS.length ? SENIORITY_LOGOS[tierIndex] : null;
}
