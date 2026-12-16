// La Taverne (lot 10) : vocabulaire, colonnes des jeux et mises en forme, sans état.
// Tout ce qui compte (retours, score, Renommée) vient du serveur : ici, on ne fait qu'afficher.
import { dofusFile, monsterImg } from './dofusAssets';

/** Les jeux du jour, dans l'ordre de la page (maquette N1). `ready` : jouable dans ce lot. */
export const GAMES = {
  DOFUSDLE: {
    slug: 'dofusdle', label: 'Dofusdle', to: '/taverne/dofusdle', ready: true, sub: 'Normal · Expert ×1,5',
    blurb: 'Devine le boss de donjon du jour. Deux énigmes : Normal (essais parmi les boss) et Expert (essais dans tout le bestiaire, points ×1,5).',
  },
  EREBORDLE: {
    slug: 'erebordle', label: 'Erebordle', to: '/taverne/erebordle', ready: true, sub: 'Personnage principal',
    blurb: 'Devine un membre d’Erebor d’après sa classe, son rang, son arrivée, son recruteur.',
  },
  SORTDLE: {
    slug: 'sortdle', label: 'Sortdle', to: '/taverne/sortdle', ready: true, sub: 'Classe puis sort',
    blurb: 'Une icône de sort, floue au départ. Trouve la classe, puis nomme le sort pour le bonus.',
  },
  FRAGMENT: {
    slug: 'fragment', label: 'Fragment', to: '/taverne/fragment', ready: true, sub: 'Boss ou classe',
    blurb: 'Un morceau d’image : un boss de donjon ou l’illustration d’une classe. À chaque essai raté, le cadre s’élargit.',
  },
  PANOPLIE: {
    slug: 'panoplie', label: 'Panoplie', to: '/taverne/panoplie', ready: true, sub: 'Niveau 100 à 200',
    blurb: 'Le nom d’une panoplie et ses emplacements vides : retrouve toutes les pièces.',
  },
  ARTISAN: {
    slug: 'artisan', label: 'Chaîne d’artisan', to: '/taverne/artisan', ready: true, sub: 'Facile',
    blurb: 'Quatre objets, trois maillons : nomme une ressource commune aux recettes de deux objets voisins.',
  },
  AVIS: {
    slug: 'avis', label: 'Avis de recherche', to: '/taverne/avis', ready: true, sub: 'Monstres recherchés',
    blurb: 'Une affiche « Recherché » : la zone et le niveau d’abord, puis la famille, le butin et la silhouette. Qui est la cible ?',
  },
};

/** L'illustration d'un jeu : un visuel du pack (Dofusdle : le Bouftou Royal), sinon rien. */
export function gameArt(game) {
  if (game === 'DOFUSDLE') return monsterImg(74);
  return null;
}

/** Icône de duel (Kolizéum, pack). */
export const duelArt = () => dofusFile('images/kolizeum/1vs1.webp');

export const LEVELS = {
  NORMAL: { label: 'Normal', pool: 'Un boss de donjon, essais parmi les boss', placeholder: 'Un boss de donjon : Kimbo, Mekamouth…' },
  EXPERT: { label: 'Expert', pool: 'Un boss de donjon, essais dans tout le bestiaire, points ×1,5', placeholder: 'N’importe quel monstre du bestiaire' },
};

/** Les noms des difficultés (niveaux du jour de Dofusdle, difficultés du mode libre). */
export const LEVEL_LABELS = { NORMAL: 'Normal', EXPERT: 'Expert', FACILE: 'Facile', DIFFICILE: 'Difficile' };

/**
 * Le mode libre de chaque jeu (10b, étape 6) : ce qu'on enchaîne, et le vivier de chaque
 * difficulté, dans l'ordre (les mêmes que FreeRunService::DIFFICULTIES côté serveur).
 */
export const FREE_MODES = {
  DOFUSDLE: { noun: 'monstres', levels: { NORMAL: LEVELS.NORMAL.pool, EXPERT: LEVELS.EXPERT.pool } },
  SORTDLE: {
    noun: 'sorts',
    levels: {
      FACILE: 'Les 11 premiers sorts de chaque classe ; trouve la classe, c’est gagné',
      DIFFICILE: 'Tous les sorts de classe ; trouve la classe, c’est gagné',
      EXPERT: 'Tous les sorts, icône déformée qui ne se précise jamais',
    },
  },
  FRAGMENT: {
    noun: 'boss et classes',
    levels: { NORMAL: 'Un morceau d’image, qui s’élargit à chaque essai raté', EXPERT: 'La silhouette seule, qui ne change pas' },
  },
  PANOPLIE: { noun: 'pièces', levels: { NORMAL: 'Les panoplies du niveau 100 à 200 ; chaque pièce trouvée compte' } },
  ARTISAN: {
    noun: 'maillons',
    levels: {
      NORMAL: 'Des objets jusqu’au niveau 100 ; les ressources communes sont cachées, les autres visibles',
      DIFFICILE: 'Toutes les ressources des deux recettes sont cachées : seules les quantités restent',
    },
  },
  EREBORDLE: { noun: 'membres', levels: { NORMAL: 'Les membres actifs, par leur personnage principal' } },
  AVIS: { noun: 'cibles', levels: { NORMAL: 'Les monstres recherchés' } },
};
export const freeLevels = (game) => Object.keys(FREE_MODES[game]?.levels || { NORMAL: '' });

/** Les colonnes de la grille des essais, par jeu (clés du retour du serveur). */
export const COLUMNS = {
  DOFUSDLE: [
    { key: 'region', label: 'Région' },
    { key: 'zone', label: 'Zone' },
    { key: 'level', label: 'Niveau' },
    { key: 'family', label: 'Famille' },
    { key: 'type', label: 'Type' },
  ],
  EREBORDLE: [
    { key: 'class', label: 'Classe' },
    { key: 'rank', label: 'Rang' },
    { key: 'arrival', label: 'Arrivée' },
    { key: 'recruiter', label: 'Recruteur' },
    { key: 'jobs', label: 'Métiers' },
    { key: 'mules', label: 'Mules' },
  ],
};

/** Les indices de chaque jeu, dans l'ordre où le serveur les donne. */
export const HINT_LABELS = {
  DOFUSDLE: ['Première lettre', 'Zone exacte', 'Silhouette'],
  EREBORDLE: ['Classe', 'Recruteur', 'Première lettre'],
  SORTDLE: ['Élément', 'Coût en PA', 'Première lettre'],
  FRAGMENT: ['Famille', 'Première lettre', 'Silhouette'],
  PANOPLIE: ['Niveau', 'Les emplacements', 'Premières lettres'],
  ARTISAN: ['Les métiers', 'Le type de la ressource', 'La première lettre'],
  // Fragment Expert (mode libre) : la silhouette est le plateau, le dernier indice dit la longueur du nom.
  'FRAGMENT:EXPERT': ['Famille', 'Première lettre', 'Longueur du nom'],
  AVIS: ['Famille', 'Butin', 'Silhouette'],
};

/** Ce que disent les flèches, par colonne (« la réponse est plus haut »). */
const ARROW_WORDS = {
  level: { UP: 'plus haut', DOWN: 'plus bas' },
  rank: { UP: 'plus ancien', DOWN: 'moins ancien' },
  arrival: { UP: 'après', DOWN: 'avant' },
  mules: { UP: 'plus', DOWN: 'moins' },
};

export const STATE_LABELS = { GOOD: 'identique', PARTIAL: 'proche', BAD: 'différent' };
export const STATE_SYMBOLS = { GOOD: '✓', PARTIAL: '≈', BAD: '×' };

/** La flèche d'une case et ses mots (pour la case et pour les lecteurs d'écran). */
export function arrowOf(column, arrow) {
  if (!arrow) return null;
  return { symbol: arrow === 'UP' ? '↑' : '↓', words: ARROW_WORDS[column]?.[arrow] || (arrow === 'UP' ? 'plus haut' : 'plus bas') };
}

const capitalize = (s) => (s ? s.charAt(0).toUpperCase() + s.slice(1) : s);

/** La valeur d'une case, en texte (listes jointes, classes en majuscule, vide : « — »). */
export function cellText(column, value) {
  if (value === null || value === undefined || value === '') return column === 'recruiter' ? 'Aucun' : '—';
  if (Array.isArray(value)) return value.length ? value.join(', ') : '—';
  if (column === 'class') return capitalize(String(value));
  return String(value);
}

/** Libellé d'un statut de partie. */
export const STATUS_LABELS = { EN_COURS: 'En cours', GAGNEE: 'Trouvé', PERDUE: 'Perdu', ABANDON: 'Abandonné' };
export const isFinished = (status) => ['GAGNEE', 'PERDUE', 'ABANDON'].includes(status);

/** L'état d'une énigme du jour pour le joueur : [mot, ton] (ton → classe `tv-status is-…`). */
const DAILY_STATES = { GAGNEE: ['Trouvé ✓', 'good'], PERDUE: ['Raté', 'bad'], ABANDON: ['Abandonné', 'bad'], EN_COURS: ['En cours', 'playing'] };
export const dailyState = (status) => DAILY_STATES[status] || ['À jouer', 'todo'];

/** L'adresse d'une énigme du jour (Dofusdle Expert : ?niveau=expert). */
export function dailyLink(slug, level) {
  return { path: `/taverne/${slug}`, query: level === 'EXPERT' ? { niveau: 'expert' } : {} };
}

/** Nombre à la française, avec l'espace fine insécable des milliers. */
export function fmt(n) {
  if (n === null || n === undefined || Number.isNaN(Number(n))) return '—';
  return Number(n).toLocaleString('fr-FR').replace(/\s/g, ' ');
}

/** Durée en « 1 min 05 » ou « 42 s ». */
export function fmtDuration(ms) {
  if (ms === null || ms === undefined) return '—';
  const total = Math.round(ms / 1000);
  const m = Math.floor(total / 60);
  const s = total % 60;
  return m > 0 ? `${m} min ${String(s).padStart(2, '0')}` : `${s} s`;
}

/** Compte à rebours « 04:12:38 » jusqu'à minuit, heure de Paris. */
export function untilParisMidnight(now = new Date()) {
  const parts = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
  }).formatToParts(now).map((p) => [p.type, Number(p.value)]));
  const left = 24 * 3600 - (parts.hour * 3600 + parts.minute * 60 + parts.second);
  const pad = (v) => String(v).padStart(2, '0');
  return `${pad(Math.floor(left / 3600))}:${pad(Math.floor((left % 3600) / 60))}:${pad(left % 60)}`;
}

const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
const WEEKDAYS = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];

/** « 2026-12-13 » → « dimanche 13 décembre ». */
export function dayLabel(day) {
  if (!day) return '';
  const [y, m, d] = day.split('-').map(Number);
  const date = new Date(Date.UTC(y, m - 1, d, 12));
  return `${WEEKDAYS[date.getUTCDay()]} ${d} ${MONTHS[m - 1]}`;
}

/** « 2026-12 » → « décembre » (ou « décembre 2026 » avec l'année). */
export function seasonLabel(season, withYear = false) {
  if (!season) return '';
  const [y, m] = season.split('-').map(Number);
  return withYear ? `${MONTHS[m - 1]} ${y}` : MONTHS[m - 1];
}

/** Les jours restants avant la fin de la saison (1er du mois suivant). */
export function daysLeftInSeason(day) {
  if (!day) return null;
  const [y, m, d] = day.split('-').map(Number);
  const last = new Date(Date.UTC(y, m, 0)).getUTCDate();
  return last - d + 1;
}

export const RARITY_ORDER = ['COMMUN', 'RARE', 'EPIQUE', 'LEGENDAIRE'];

/** L'image d'un skin (pose d'attente) : « 80_1 » → images/cosmetics/idles/80_1.webp. */
export function skinImg(code) {
  return code && /^\d+_\d+$/.test(code) ? dofusFile(`images/cosmetics/idles/${code}.webp`) : null;
}

/** Le chemin d'une image renvoyé par le serveur pour un monstre (/dofus/… ou /img/donjons/…). */
export function serverImg(path) {
  return typeof path === 'string' && /^\/(dofus|img)\//.test(path) ? path : null;
}
