// Les deux classements des jeux (spec 10.1, § 8) : un seul fichier de libellés, partagé par la page
// Classements et le podium de l'accueil. À l'écran : « Ascension » et « Précision » seulement.

export const ASCENSION = 'ascension';
export const PRECISION = 'precision';

export const LADDERS = {
  [ASCENSION]: {
    key: ASCENSION,
    name: 'Ascension',
    icon: 'mountain',
    kicker: 'L’Ascension · Les champions',
    title: 'Qui grimpe le plus haut',
    text: 'Toute la Renommée gagnée ce mois-ci. Chaque énigme jouée te fait monter : c’est ici que se jouent les champions du mois.',
    // Le bandeau du podium de l'accueil (§ 9).
    homeLine: 'Qui grimpe le plus haut : la Renommée du mois',
    bubbleLabel: 'C’est quoi, l’Ascension ?',
    bubble: 'L’Ascension : la Renommée gagnée ce mois-ci, ×2 compris. Plus tu joues, plus tu grimpes. Le 1er du mois, les 3 premiers deviennent les champions : l’ornement Gargandyas, la couronne à côté du pseudo pendant un mois et une ligne dans leur palmarès.',
    columns: ['Renommée', 'Énigmes jouées', 'Réussite', 'Moyenne par énigme'],
  },
  [PRECISION]: {
    key: PRECISION,
    name: 'Précision',
    icon: 'target',
    kicker: 'La Précision · Pour l’honneur',
    title: 'Qui vise le plus juste',
    text: 'Tes points sur les points possibles des énigmes jouées. Pas besoin de jouer tous les jours : 10 énigmes suffisent pour être classé.',
    homeLine: 'Qui vise le plus juste, même en jouant peu',
    bubbleLabel: 'C’est quoi, la Précision ?',
    bubble: 'La Précision : tes points ÷ les points possibles des énigmes jouées. Elle met en avant ceux qui jouent peu mais juste. Pour que la chance ne suffise pas, chacun part avec 10 énigmes à la moyenne de la guilde, et il faut 10 énigmes pour être classé. Pas de récompense : c’est pour l’honneur.',
    columns: ['Précision', 'Réussite', 'Énigmes jouées', 'Renommée'],
  },
};

/** « Deux classements » : les définitions de la colonne de droite. */
export const DEFINITIONS = [
  { term: 'Ascension', text: 'la Renommée du mois, ×2 compris. Elle désigne les champions.' },
  { term: 'Précision', text: 'tes points ÷ les points possibles des énigmes jouées (Dofusdle Expert sur 75, sans le ×2).' },
  { term: 'Équitable', text: 'chacun part avec 10 énigmes à la moyenne de la guilde : 5 énigmes parfaites ne battent pas 150 très bonnes.' },
  { term: 'Réussite', text: 'énigmes trouvées ÷ énigmes jouées.' },
];

/** 1 → « 1ᵉʳ », 8 → « 8ᵉ ». */
export function ordinal(n) {
  return n === 1 ? '1ᵉʳ' : `${n}ᵉ`;
}

/** 0,893 → « 89,3 % ». */
export function percent(x, digits = 1) {
  if (x == null) return '–';
  return `${(x * 100).toFixed(digits).replace('.', ',')} %`;
}

/** La réussite d'une ligne : trouvées ÷ jouées. */
export const success = (row) => (row.played ? row.found / row.played : null);

/** La moyenne de Renommée par énigme. */
export const average = (row) => (row.played ? Math.round(row.renown / row.played) : null);

/**
 * La place dans l'autre classement, en clair, sous le rang : « 8ᵉ en Ascension »,
 * « 1ᵉʳ en Précision », « non classé en Précision ».
 */
export function otherRankText(row, mode) {
  const other = LADDERS[mode === ASCENSION ? PRECISION : ASCENSION].name;
  if (row.otherRank) return `${ordinal(row.otherRank)} en ${other}`;
  return mode === ASCENSION ? `non classé en ${other}` : `hors de l’${other}`;
}

/** La phrase entière de l'infobulle : « Azkar : 1ᵉʳ en Précision, 8ᵉ en Ascension ». */
export function bothRanksText(row, mode) {
  const mine = row.rank ? `${ordinal(row.rank)} en ${LADDERS[mode].name}` : `non classé en ${LADDERS[mode].name}`;
  return `${row.pseudo} : ${mine}, ${otherRankText(row, mode)}`;
}
