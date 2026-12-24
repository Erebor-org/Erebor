// La navigation du site (spec 06) : une seule source pour la barre de bureau, le menu mobile
// et les tuiles de l'accueil. Les outils du registre viennent de registreTools.js (même liste
// que la colonne des outils).
//
// Les rôles reprennent ceux du routeur. Le serveur reste seul juge (access_control, IsGranted) :
// on ne fait ici que masquer ce que le compte ne peut pas ouvrir.

import { toolsFor } from './registreTools';

const ADMIN = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];
const TABLE_RONDE = ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];
const DAMS = ['ROLE_DAMS'];

const has = (roles, allowed) => allowed.some((r) => roles.includes(r));

/**
 * Qui gère les événements (spec 12, § 7) : ROLE_ANIMATEUR ou la table ronde (ROLE_SUPER_ADMIN,
 * et par la hiérarchie les Meneurs). Le serveur vérifie EVENT_MANAGE : on ne fait que masquer.
 */
export const canManageEvents = (roles = []) => has(roles, ['ROLE_ANIMATEUR', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS']);

/** Les rôles d'un compte : un enrôleur ou plus (accès aux outils du registre). */
export const isStaff = (roles = []) => has(roles, ADMIN);

const WHEELS = [
  { key: 'wheel-members', label: 'Roue des membres', to: '/roue/membres' },
  { key: 'wheel-classes', label: 'Construis ton équipe', to: '/roue/classes' },
  { key: 'wheel-numbers', label: 'Roue des nombres', to: '/roue/nombres' },
];

const GW2 = [
  { key: 'gw2-characters', label: 'Personnages', to: '/gw2/personnages' },
  { key: 'gw2-inventory', label: 'Inventaire & banque', to: '/gw2/inventaire' },
  { key: 'gw2-legendaries', label: 'Légendaires', to: '/gw2/legendaires' },
];

/**
 * Les rubriques de la barre pour un compte connecté, dans l'ordre.
 * Une rubrique est soit un lien ({ key, label, to }), soit un menu ({ key, label, groups }),
 * où groups = [{ title, items: [{ key, label, to, countKey?, beta? }] }] (title vide : sans titre).
 */
export function navFor(roles = [], { sealed = false, status = 'MEMBRE' } = {}) {
  const staff = isStaff(roles);
  const sections = [{ key: 'home', label: 'Accueil', to: '/accueil' }];
  // Lot 16 : un ami ou un voyageur n'a que les deux outils sans données de la guilde.
  if (status !== 'MEMBRE') {
    return [...sections, { key: 'wheels', label: 'Roues', groups: [{ title: '', items: WHEELS.filter((w) => w.key !== 'wheel-members') }] }];
  }

  // « Membres » (le registre) est un lien seul pour tout le monde. Les enrôleurs et plus ont en
  // plus l'onglet « Outils » : les outils du registre que leur rôle permet (décisions du 9 déc. 2026).
  // Pendant une partie d'Erebordle (lot 10), l'entrée est grisée : le serveur scelle le registre.
  sections.push({ key: 'members', label: 'Membres', to: '/membres', locked: sealed });
  // Lot 09 : l'entraide, pour tous les membres (ses sous-pages surlignent la rubrique).
  sections.push({ key: 'entraide', label: 'Entraide', to: '/entraide' });
  // Lot 10 : la Taverne (jeux du jour, classements, Apparence), pour tous les membres.
  sections.push({ key: 'taverne', label: 'La Taverne', to: '/taverne' });
  // Lot 12 : les événements de guilde, pour tous les membres, juste après la Taverne (jamais
  // scellés par Erebordle). La gestion (/evenements/gestion) s'ouvre depuis la page.
  sections.push({ key: 'events', label: 'Événements', to: '/evenements' });
  // Lot 10.1 : les classements (Ascension, Précision, entraide, records), juste après la Taverne ;
  // grisés pendant une partie d'Erebordle, comme le registre (le serveur les scelle).
  sections.push({ key: 'ladders', label: 'Classements', to: '/classements', locked: sealed });
  if (staff) {
    sections.push({
      key: 'tools',
      label: 'Outils',
      groups: [{
        title: '',
        items: toolsFor(roles).map((t) => ({
          key: t.key, label: t.label, to: t.to, countKey: t.key, beta: t.key === 'ghosts',
        })),
      }],
    });
  }

  sections.push(staff
    ? {
      key: 'stats',
      label: 'Statistiques',
      groups: [{
        title: '',
        items: [
          { key: 'stats-overview', label: 'Vue d’ensemble', to: '/statistiques' },
          { key: 'stats-recruitment', label: 'Recrutement', to: '/recrutement' },
        ],
      }],
    }
    : { key: 'stats', label: 'Statistiques', to: '/statistiques' });

  sections.push({ key: 'wheels', label: 'Roues', groups: [{ title: '', items: WHEELS }] });

  if (has(roles, DAMS)) {
    sections.push({ key: 'gw2', label: 'GW2', groups: [{ title: '', items: GW2 }] });
  }
  return sections;
}

/** Les entrées d'une rubrique, à plat (lien seul ou entrées de tous ses groupes). */
export function sectionItems(section) {
  return section.groups ? section.groups.flatMap((g) => g.items) : [section];
}

/** Vrai si l'adresse est celle de l'entrée ou l'une de ses sous-pages (/avertissements/12/x). */
export function matchesPath(to, path) {
  return path === to || path.startsWith(`${to}/`);
}

/** Vrai si la page en cours appartient à la rubrique (pour la surligner dans la barre). */
export function isSectionActive(section, path) {
  return sectionItems(section).some((item) => matchesPath(item.to, path));
}

/**
 * Les tuiles « Outils » de l'accueil, dans l'ordre. icon : clé du jeu d'icônes de l'accueil.
 * Un simple membre a maintenant la tuile Membres, comme dans la barre.
 */
export function homeTilesFor(roles = []) {
  const staff = isStaff(roles);
  const tiles = [
    { key: 'wheel-members', to: '/roue/membres', label: 'Roue des membres', desc: 'Sélection aléatoire parmi les membres de la guilde. Tirage au sort équitable', icon: 'wheel', tone: 'gold' },
    { key: 'wheel-classes', to: '/roue/classes', label: 'Construis ton équipe', desc: 'Du solo au B8 : la roue tire chaque personnage, et le bilan dit ce qui manque à ton équipe', icon: 'classes', tone: 'gold' },
    { key: 'members', to: '/membres', label: 'Membres', desc: 'Le registre de la guilde', icon: 'members', tone: 'gold' },
  ];
  if (staff) {
    tiles.push({ key: 'blacklist', to: '/blacklist', label: 'Blacklist', desc: 'Joueurs refusés', icon: 'blacklist', tone: 'error' });
  }
  if (has(roles, TABLE_RONDE)) {
    tiles.push({ key: 'warnings', to: '/avertissements', label: 'Avertissements', desc: 'Suivi des avertissements', icon: 'warnings', tone: 'warning' });
  }
  tiles.push({ key: 'stats', to: '/statistiques', label: 'Statistiques', desc: 'Vue d’ensemble de la guilde', icon: 'stats', tone: 'success' });
  return tiles;
}
