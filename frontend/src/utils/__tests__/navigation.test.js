import { describe, expect, it } from 'vitest';
import { homeTilesFor, isSectionActive, isStaff, matchesPath, navFor, sectionItems } from '../navigation';

const MEMBER = ['ROLE_USER'];
const ENROLEUR = ['ROLE_USER', 'ROLE_ADMIN'];
const TABLE_RONDE = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];
const MENEUR = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];
const DAMS = [...MENEUR, 'ROLE_DAMS'];

const keys = (roles) => navFor(roles).map((s) => s.key);
const section = (roles, key) => navFor(roles).find((s) => s.key === key);
const itemKeys = (s) => sectionItems(s).map((i) => i.key);

describe('navFor', () => {
  it('donne à un simple membre le lien Membres, sans menu Registre', () => {
    expect(keys(MEMBER)).toEqual(['home', 'members', 'stats', 'wheels']);
    expect(section(MEMBER, 'members')).toEqual({ key: 'members', label: 'Membres', to: '/membres' });
    expect(section(MEMBER, 'stats').to).toBe('/statistiques');
    expect(section(MEMBER, 'stats').groups).toBeUndefined();
  });

  it('donne aux enrôleurs le menu Registre : les membres, puis leurs outils', () => {
    expect(keys(ENROLEUR)).toEqual(['home', 'registre', 'stats', 'wheels']);
    const registre = section(ENROLEUR, 'registre');
    expect(registre.groups.map((g) => g.title)).toEqual(['', 'Outils']);
    expect(itemKeys(registre)).toEqual(['members', 'blacklist', 'ghosts', 'archive']);
  });

  it('ajoute les avertissements pour la table ronde, rangs et utilisateurs pour les Meneurs', () => {
    expect(itemKeys(section(TABLE_RONDE, 'registre'))).toEqual(['members', 'blacklist', 'ghosts', 'archive', 'warnings']);
    expect(itemKeys(section(MENEUR, 'registre'))).toEqual(['members', 'blacklist', 'ghosts', 'archive', 'warnings', 'ranks', 'users']);
  });

  it('garde « Blacklist », marque la Veille en bêta et relie chaque outil à son compteur', () => {
    const items = sectionItems(section(MENEUR, 'registre'));
    const byKey = Object.fromEntries(items.map((i) => [i.key, i]));
    expect(byKey.blacklist.label).toBe('Blacklist');
    expect(items.some((i) => /liste noire/i.test(i.label))).toBe(false);
    expect(byKey.ghosts).toMatchObject({ label: 'La Veille', to: '/veille', beta: true, countKey: 'ghosts' });
    expect(byKey.users.countKey).toBe('users');
    expect(byKey.members.countKey).toBeUndefined();
  });

  it('ouvre Statistiques en menu (vue d’ensemble, recrutement) pour les enrôleurs', () => {
    expect(itemKeys(section(ENROLEUR, 'stats'))).toEqual(['stats-overview', 'stats-recruitment']);
    expect(sectionItems(section(ENROLEUR, 'stats')).map((i) => i.to)).toEqual(['/statistiques', '/recrutement']);
  });

  it('propose les trois roues à tous, aux adresses en français', () => {
    [MEMBER, MENEUR].forEach((roles) => {
      expect(sectionItems(section(roles, 'wheels')).map((i) => i.to)).toEqual(['/roue/membres', '/roue/classes', '/roue/nombres']);
    });
  });

  it('réserve GW2 à Dams', () => {
    expect(keys(MENEUR)).not.toContain('gw2');
    expect(keys(DAMS)).toEqual(['home', 'registre', 'stats', 'wheels', 'gw2']);
    expect(sectionItems(section(DAMS, 'gw2')).map((i) => i.to)).toEqual(['/gw2/personnages', '/gw2/inventaire', '/gw2/legendaires']);
  });

  it('commence toujours par l’accueil, à sa nouvelle adresse', () => {
    expect(navFor([])[0]).toEqual({ key: 'home', label: 'Accueil', to: '/accueil' });
  });
});

describe('rubrique active', () => {
  it('reconnaît une page et ses sous-pages, pas un simple préfixe', () => {
    expect(matchesPath('/membres', '/membres')).toBe(true);
    expect(matchesPath('/gw2/legendaires', '/gw2/legendaires/42')).toBe(true);
    expect(matchesPath('/roue', '/rouelle')).toBe(false);
  });

  it('surligne la rubrique qui contient la page en cours', () => {
    const nav = navFor(MENEUR);
    const active = (path) => nav.filter((s) => isSectionActive(s, path)).map((s) => s.key);
    expect(active('/veille')).toEqual(['registre']);
    expect(active('/avertissements/12/Bob')).toEqual(['registre']);
    expect(active('/utilisateurs')).toEqual(['registre']);
    expect(active('/archivage')).toEqual(['registre']);
    expect(active('/membres')).toEqual(['registre']);
    expect(active('/recrutement')).toEqual(['stats']);
    expect(active('/roue/classes')).toEqual(['wheels']);
    expect(active('/accueil')).toEqual(['home']);
    expect(active('/profil')).toEqual([]);
  });
});

describe('homeTilesFor', () => {
  const tiles = (roles) => homeTilesFor(roles).map((t) => t.key);

  it('donne à un membre les roues, Membres et Statistiques', () => {
    expect(tiles(MEMBER)).toEqual(['wheel-members', 'wheel-classes', 'members', 'stats']);
  });

  it('ajoute Blacklist aux enrôleurs et Avertissements à la table ronde', () => {
    expect(tiles(ENROLEUR)).toEqual(['wheel-members', 'wheel-classes', 'members', 'blacklist', 'stats']);
    expect(tiles(MENEUR)).toEqual(['wheel-members', 'wheel-classes', 'members', 'blacklist', 'warnings', 'stats']);
  });

  it('a un libellé, une adresse et une icône par tuile', () => {
    homeTilesFor(MENEUR).forEach((t) => {
      expect(t.label).toBeTruthy();
      expect(t.to).toMatch(/^\//);
      expect(['wheel', 'classes', 'members', 'blacklist', 'warnings', 'stats']).toContain(t.icon);
    });
  });
});

describe('isStaff', () => {
  it('vaut vrai à partir d’enrôleur', () => {
    expect(isStaff(MEMBER)).toBe(false);
    expect(isStaff(ENROLEUR)).toBe(true);
    expect(isStaff()).toBe(false);
  });
});
