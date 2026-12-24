// Les outils du registre (spec 05) : une seule liste pour le menu du registre (`RegistreTools`)
// et la colonne des pages outils (`RegistreToolsLayout`). Les rôles reprennent ceux du routeur ;
// le serveur reste seul juge (access_control, IsGranted). Les rôles du compte sont les rôles
// effectifs (hiérarchie comprise) : ROLE_DAMS passe partout où passe ROLE_OWNERS.

const ADMIN = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];
const TABLE_RONDE = ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];
const OWNERS = ['ROLE_OWNERS'];

// Icônes au trait (viewBox 24), dessinées pour la maquette des outils.
export const REGISTRE_TOOLS = [
  {
    key: 'portes', to: '/portes', label: 'Les portes', hint: 'Demandes, voyageurs et amis', roles: ADMIN,
    icon: 'M4 21 V10 A8 8 0 0 1 20 10 V21 Z M12 3 V21 M9.5 13 V15 M14.5 13 V15',
  },
  {
    key: 'blacklist', to: '/blacklist', label: 'Blacklist', hint: 'Pseudos et comptes refusés', roles: ADMIN,
    icon: 'M12 3 L20 6 V12 C20 17 16.5 20 12 21.5 C7.5 20 4 17 4 12 V6 Z M8.5 8.5 L15.5 15.5 M15.5 8.5 L8.5 15.5',
  },
  {
    key: 'ghosts', to: '/veille', label: 'La Veille', hint: 'Manche du mois et signalements', roles: ADMIN,
    icon: 'M6 20 V10 A6 6 0 0 1 18 10 V20 L16 18.5 L14 20 L12 18.5 L10 20 L8 18.5 Z M9.5 10.5 H10.5 M13.5 10.5 H14.5',
  },
  {
    key: 'archive', to: '/archivage', label: 'Archivage depuis le log', hint: 'Archiver les départs du jeu', roles: ADMIN,
    icon: 'M5 4 H15 L19 8 V20 H5 Z M15 4 V8 H19 M8.5 13 L12 16.5 L15.5 13 M12 9 V16',
  },
  {
    key: 'erebordle', to: '/fiches-a-completer', label: 'Fiches à compléter', hint: 'Pour entrer dans Erebordle', roles: ADMIN,
    icon: 'M6 3 H15 L19 7 V21 H6 Z M15 3 V7 H19 M9 12 H16 M9 16 H13 M15.5 15.5 L17 17 L20 14',
  },
  {
    key: 'warnings', to: '/avertissements', label: 'Avertissements', hint: 'Tous les avertissements', roles: TABLE_RONDE,
    icon: 'M12 3.5 L21 19.5 H3 Z M12 9.5 V14 M12 16.8 V17',
  },
  {
    key: 'ranks', to: '/rangs-fonction', label: 'Rangs de fonction', hint: 'Table ronde, enrôleurs, troubadours', roles: OWNERS,
    icon: 'M4 8 L8 12 L12 5 L16 12 L20 8 L18.5 17 H5.5 Z M5.5 20 H18.5',
  },
  {
    key: 'users', to: '/utilisateurs', label: 'Utilisateurs', hint: 'Comptes, rôles et personnages liés', roles: OWNERS,
    icon: 'M12 11.5 A3.8 3.8 0 1 0 12 3.9 A3.8 3.8 0 1 0 12 11.5 Z M4.5 20.5 C5.5 15.8 8.3 14 12 14 C15.7 14 18.5 15.8 19.5 20.5',
  },
];

/** Les outils permis aux rôles donnés, dans l'ordre de la colonne. */
export function toolsFor(roles = []) {
  return REGISTRE_TOOLS.filter((t) => t.roles.some((r) => roles.includes(r)));
}

// Motifs fréquents d'un avertissement : un clic remplit la description (fiche du registre
// et outil Avertissements).
export const WARNING_REASONS = ['Absence prolongée sans prévenir', 'Propos déplacés sur le Discord', 'Non-respect des règles du coffre', 'Pas présent à une sortie inscrite'];
