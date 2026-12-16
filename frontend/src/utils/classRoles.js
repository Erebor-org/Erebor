// Les classes vues par « Construis ton équipe » (spec 11, §§ 5.1, 5.7 et 5.8) : les rôles
// officiels d'Ankama (trois par classe), la complexité en étoiles, le titre de la classe, les
// éléments conseillés en leveling et au niveau 200, et ce que fait chaque voie élémentaire.
//
// Sources :
// - rôles et étoiles : relevé de Damien (écran de création de personnage), vérifiés le
//   15 décembre 2026 sur duffus.fr et le 16 décembre 2026 sur dofusdb (`/breeds` : `complexity`
//   et les trois plus forts `breedRoles` correspondent pour les 20 classes ; seul l'ordre change
//   pour l'Osamodas, le Sram et le Roublard). Les titres ne sont pas dans dofusdb ;
// - éléments : guide « Les éléments des classes » de Huzounet (leveling, équipe au niveau 200,
//   note multi-élément sur 4). Bellaphone : leveling Eau ou Feu (Damien, 16 décembre 2026), le
//   reste à venir ;
// - voies : résumé avec nos mots d'après Huzounet (on ne recopie pas ses phrases).
import { BREED_IDS, CLASS_KEYS, classLabel } from '@/utils/classes';

/** Les 8 rôles d'Ankama, dans l'ordre d'affichage. La couleur est un token (`tokens.md`). */
export const ROLES = {
  degats: { key: 'degats', label: 'Dégâts', color: 'var(--er-role-degats)' },
  tank: { key: 'tank', label: 'Tank', color: 'var(--er-role-tank)' },
  protection: { key: 'protection', label: 'Protection', color: 'var(--er-role-protection)' },
  soin: { key: 'soin', label: 'Soin', color: 'var(--er-role-soin)' },
  placement: { key: 'placement', label: 'Placement', color: 'var(--er-role-placement)' },
  entrave: { key: 'entrave', label: 'Entrave', color: 'var(--er-role-entrave)' },
  amelioration: { key: 'amelioration', label: 'Amélioration', color: 'var(--er-role-amelioration)' },
  invocation: { key: 'invocation', label: 'Invocation', color: 'var(--er-role-invocation)' },
};
export const ROLE_KEYS = Object.keys(ROLES);

/** Les éléments, dans l'ordre du clic (Terre, Feu, Eau, Air, Multi). */
export const ELEMENTS = {
  terre: { key: 'terre', label: 'Terre', color: 'var(--er-el-terre)' },
  feu: { key: 'feu', label: 'Feu', color: 'var(--er-el-feu)' },
  eau: { key: 'eau', label: 'Eau', color: 'var(--er-el-eau)' },
  air: { key: 'air', label: 'Air', color: 'var(--er-el-air)' },
  multi: { key: 'multi', label: 'Multi', color: 'var(--er-el-multi)' },
};
export const ELEMENT_KEYS = Object.keys(ELEMENTS);
/** Les quatre voies d'une classe (sans Multi). */
export const WAY_KEYS = ['terre', 'feu', 'eau', 'air'];

/** Les paliers de niveau (§ 5.7). */
export const TIERS = {
  leveling: { key: 'leveling', label: 'Leveling', hint: '1 à 199', note: 'conseillé en leveling' },
  lvl200: { key: 'lvl200', label: 'Niveau 200', hint: 'équipe', note: 'conseillé à 200' },
};

// rôles (ordre de la spec), étoiles, titre, éléments { leveling, lvl200, multi }, voies.
// `null` : à venir (Bellaphone).
const DATA = {
  feca: {
    roles: ['tank', 'protection', 'entrave'], stars: 2, title: 'Protecteur',
    leveling: ['eau', 'feu'], lvl200: ['feu', 'multi'], multi: 3,
    ways: { terre: 'grande zone à courte portée', feu: 'longue portée, retrait de PM en zone', eau: 'éloigne, retrait de portée', air: 'tacle en mêlée, retire des dégâts' },
  },
  osamodas: {
    roles: ['invocation', 'soin', 'amelioration'], stars: 4, title: 'Invocateur de créatures',
    leveling: ['feu', 'air'], lvl200: ['terre', 'feu', 'air'], multi: 0,
    ways: { terre: 'zone courte, placement, encaisse', feu: 'soin et dégâts à longue portée, désenvoûte', eau: 'zone courte renforcée, poison', air: 'longue portée, poussée' },
  },
  enutrof: {
    roles: ['entrave', 'invocation', 'amelioration'], stars: 2, title: 'Chasseur de trésors',
    leveling: ['eau', 'terre'], lvl200: ['eau', 'multi'], multi: 3,
    ways: { terre: 'retrait de portée, gros dégâts', feu: 'soin de masse, tue les invocations', eau: 'retrait de PM de masse, grande poussée', air: 'retrait de PA, poussée, pods' },
  },
  sram: {
    roles: ['degats', 'entrave', 'placement'], stars: 2, title: 'Assassin',
    leveling: ['terre', 'air'], lvl200: ['air', 'eau'], multi: 2,
    ways: { terre: 'cible unique, plus fort sous 50 % de vie', feu: 'zone, poussée', eau: 'soin de masse en mêlée, survie', air: 'poison, petites zones, tacle' },
  },
  xelor: {
    roles: ['placement', 'entrave', 'degats'], stars: 5, title: 'Maître du temps',
    leveling: ['feu', 'multi'], lvl200: ['feu', 'multi'], multi: 4,
    ways: { terre: 'cible unique par symétrie, désenvoûte', feu: 'zone à longue portée, gros vol de vie', eau: 'courte portée, retrait et récupération de PA', air: 'cible unique à longue portée, vol de vie de zone' },
  },
  ecaflip: {
    roles: ['degats', 'amelioration', 'soin'], stars: 4, title: 'Combattant imprévisible',
    leveling: ['air', 'eau'], lvl200: ['feu', 'eau'], multi: 3,
    ways: { terre: 'mi-distance, poussée, retrait de PA et de PM', feu: 'zone et soin à longue portée', eau: 'longue portée, zone en ligne', air: 'courte portée, éloigne' },
  },
  eniripsa: {
    roles: ['soin', 'amelioration', 'entrave'], stars: 1, title: 'Guérisseur',
    leveling: ['eau', 'feu', 'air'], lvl200: ['air', 'feu', 'multi'], multi: 0,
    ways: { terre: 'marquage, zone, poussée', feu: 'soin et zone à longue portée', eau: 'soin proche, attire, désenvoûte', air: 'soin à longue portée, retrait de PM' },
  },
  iop: {
    roles: ['degats', 'amelioration', 'placement'], stars: 1, title: 'Guerrier téméraire',
    leveling: ['terre', 'eau', 'air'], lvl200: ['terre', 'feu'], multi: 2,
    ways: { terre: 'mêlée à toutes les portées', feu: 'marquage multi-cible, zones qui attirent', eau: 'mêlée solide, boucliers', air: 'courte et longue portée, retrait de PM' },
  },
  cra: {
    roles: ['degats', 'entrave', 'amelioration'], stars: 1, title: 'Archer',
    leveling: ['eau', 'terre'], lvl200: ['multi'], multi: 4,
    ways: { terre: 'poussée de zone, vol de vie', feu: 'beaucoup de sorts de zone', eau: 'retrait de PA et de PM en zone', air: 'poussée, marquage' },
  },
  sadida: {
    roles: ['invocation', 'entrave', 'soin'], stars: 3, title: 'Sorcier sylvestre',
    leveling: ['eau', 'feu', 'air'], lvl200: ['air', 'multi'], multi: 3,
    ways: { terre: 'zone à longue portée, plus fort près des arbres', feu: 'poison à longue portée, gros retrait de PM', eau: 'vol de vie à courte portée', air: 'contagion, poison, zones' },
  },
  sacrieur: {
    roles: ['tank', 'degats', 'placement'], stars: 1, title: 'Berserker',
    leveling: ['eau', 'terre'], lvl200: ['eau', 'terre'], multi: 1,
    ways: { terre: 'zone en mêlée, vol de vie de masse', feu: 'zone courte, poussée, limite les soins', eau: 'courte portée, attire pour les zones', air: 'mêlée, un peu de placement' },
  },
  pandawa: {
    roles: ['placement', 'degats', 'tank'], stars: 3, title: 'Bagarreur assoiffé',
    leveling: ['eau', 'air'], lvl200: ['air', 'terre'], multi: 0,
    ways: { terre: 'mêlée, vol de vie', feu: 'zone à courte portée', eau: 'distance, poussée, poison', air: 'distance, poussée, retrait de PM' },
  },
  roublard: {
    roles: ['degats', 'entrave', 'placement'], stars: 5, title: 'Expert en explosifs',
    leveling: ['feu', 'terre'], lvl200: ['feu', 'terre'], multi: 0,
    ways: { terre: 'explosions renforcées, désenvoûte', feu: 'mur de bombes, vol de vie en zone', eau: 'zone courte, retrait de PA', air: 'longue portée, poussée, retrait de PM' },
  },
  zobal: {
    roles: ['tank', 'protection', 'degats'], stars: 3, title: 'Guerrier lunatique',
    leveling: ['terre', 'eau'], lvl200: ['eau', 'air', 'multi'], multi: 2,
    ways: { terre: 'zone en mêlée, vol de vie, retrait de PM', feu: 'cible unique, retrait de portée, désenvoûte', eau: 'poussée en ligne, retire des dégâts', air: 'zone à longue portée, retrait de PA' },
  },
  steamer: {
    roles: ['soin', 'placement', 'degats'], stars: 4, title: 'Technomage',
    leveling: ['feu', 'terre'], lvl200: ['feu', 'multi'], multi: 4,
    ways: { terre: 'placement des tourelles, dégâts autour', feu: 'tourelles faciles, zone renforcée', eau: 'longue portée, poussée', air: 'tacle, zone courte' },
  },
  eliotrope: {
    roles: ['placement', 'degats', 'soin'], stars: 5, title: 'Créateur de portails',
    leveling: ['feu', 'air'], lvl200: ['feu', 'multi'], multi: 2,
    ways: { terre: 'longue portée, attire, retrait de portée', feu: 'zone, soin', eau: 'sans ligne de vue, poison, poussée', air: 'retrait de PM, poussée' },
  },
  huppermage: {
    roles: ['degats', 'placement', 'amelioration'], stars: 4, title: 'Mage élémentaliste',
    leveling: ['terre'], lvl200: ['terre', 'multi'], multi: 4,
    ways: { terre: 'marquage, poussée à longue portée', feu: 'protection, vol de vie, désenvoûte', eau: 'vol de vie en mêlée, survie', air: 'zone, placement, grands déplacements' },
  },
  ouginak: {
    roles: ['degats', 'tank', 'entrave'], stars: 2, title: 'Barbare',
    leveling: ['eau'], lvl200: ['air', 'eau'], multi: 0,
    ways: { terre: 'mêlée, vol de vie, encaisse', feu: 'retrait de PM, poussée, zone courte', eau: 'longue portée, poison, pousse ou attire', air: 'mêlée, meilleur avec d’autres mêlées' },
  },
  forgelance: {
    roles: ['degats', 'placement', 'protection'], stars: 3, title: 'Champion immortel',
    leveling: ['feu', 'eau'], lvl200: ['eau', 'feu', 'multi'], multi: 2,
    ways: { terre: 'zone courte, attire', feu: 'gros dégâts proches, vulnérabilité', eau: 'zone à longue portée, attire', air: 'zone à mi-distance, poussée' },
  },
  bellaphone: {
    roles: ['degats', 'placement', 'amelioration'], stars: 2, title: 'Héraut draconique',
    leveling: ['eau', 'feu'], lvl200: null, multi: null,
    ways: { terre: null, feu: null, eau: null, air: null },
  },
};

/** Les classes dans l'ordre du jeu (Féca, Osamodas… Bellaphone). */
export const TEAM_CLASSES = [...CLASS_KEYS].sort((a, b) => BREED_IDS[a] - BREED_IDS[b]);
const KNOWN = new Set(TEAM_CLASSES);

/** La fiche d'une classe, ou null si elle est inconnue. */
export function classInfo(key) {
  const d = DATA[key];
  if (!d) return null;
  return {
    key,
    label: classLabel(key),
    breedId: BREED_IDS[key],
    title: d.title,
    roles: d.roles,
    stars: d.stars,
    elements: { leveling: d.leveling, lvl200: d.lvl200, multi: d.multi },
    ways: d.ways,
  };
}

export const isTeamClass = (key) => KNOWN.has(key);
export const hasRole = (key, role) => Boolean(DATA[key]?.roles.includes(role));
export const classesWithRole = (role) => TEAM_CLASSES.filter((k) => hasRole(k, role));
export const starsOf = (key) => DATA[key]?.stars ?? 0;
export const rolesOf = (key) => DATA[key]?.roles ?? [];

/** Les éléments conseillés d'une classe au palier donné ; [] s'ils sont à venir. */
export function recommendedElements(key, tier) {
  const d = DATA[key];
  if (!d) return [];
  return (tier === 'lvl200' ? d.lvl200 : d.leveling) ?? [];
}

/** « Leveling » et « À 200 » d'une voie : vrai, faux, ou null si à venir. */
export function wayAdvice(key, way) {
  const d = DATA[key];
  return {
    leveling: d?.leveling ? d.leveling.includes(way) : null,
    lvl200: d?.lvl200 ? d.lvl200.includes(way) : null,
  };
}

/** « ★★☆☆☆ » pour les lecteurs pressés ; le texte accessible dit « 2 étoiles sur 5 ». */
export function starsLabel(n) {
  return `${n} étoile${n > 1 ? 's' : ''} sur 5`;
}
