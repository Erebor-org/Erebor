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
  it('donne à un simple membre le lien Membres, sans onglet Outils', () => {
    expect(keys(MEMBER)).toEqual(['home', 'members', 'entraide', 'taverne', 'events', 'ladders', 'stats', 'wheels']);
    expect(section(MEMBER, 'members')).toEqual({ key: 'members', label: 'Membres', to: '/membres', locked: false });
    expect(section(MEMBER, 'entraide')).toEqual({ key: 'entraide', label: 'Entraide', to: '/entraide' });
    expect(section(MEMBER, 'stats').to).toBe('/statistiques');
    expect(section(MEMBER, 'stats').groups).toBeUndefined();
  });

  it('ajoute la Taverne après l’entraide, et grise Membres pendant une partie d’Erebordle', () => {
    expect(section(MEMBER, 'taverne')).toEqual({ key: 'taverne', label: 'La Taverne', to: '/taverne' });
    expect(navFor(MEMBER, { sealed: true }).find((s) => s.key === 'members').locked).toBe(true);
  });

  it('ajoute « Événements » après la Taverne, pour tous et jamais grisé (spec 12, § 9.1)', () => {
    expect(section(MEMBER, 'events')).toEqual({ key: 'events', label: 'Événements', to: '/evenements' });
    expect(navFor(MEMBER, { sealed: true }).find((s) => s.key === 'events').locked).toBeUndefined();
    expect(isSectionActive(section(MEMBER, 'events'), '/evenements/loto-skeunk-de-kwismas')).toBe(true);
    expect(isSectionActive(section(MEMBER, 'events'), '/evenements/classement')).toBe(true);
  });

  it('ajoute « Classements » juste après la Taverne, grisé pendant une partie d’Erebordle (spec 10.1, § 8)', () => {
    expect(section(MEMBER, 'ladders')).toEqual({ key: 'ladders', label: 'Classements', to: '/classements', locked: false });
    expect(navFor(MEMBER, { sealed: true }).find((s) => s.key === 'ladders').locked).toBe(true);
  });

  it('donne aux enrôleurs le lien Membres seul, puis l’onglet Outils', () => {
    expect(keys(ENROLEUR)).toEqual(['home', 'members', 'entraide', 'taverne', 'events', 'ladders', 'tools', 'stats', 'wheels']);
    expect(section(ENROLEUR, 'members')).toEqual({ key: 'members', label: 'Membres', to: '/membres', locked: false });
    expect(itemKeys(section(ENROLEUR, 'tools'))).toEqual(['portes', 'blacklist', 'ghosts', 'archive', 'erebordle']);
  });

  it('ajoute les avertissements pour la table ronde, rangs et utilisateurs pour les Meneurs', () => {
    expect(itemKeys(section(TABLE_RONDE, 'tools'))).toEqual(['portes', 'blacklist', 'ghosts', 'archive', 'erebordle', 'warnings']);
    expect(itemKeys(section(MENEUR, 'tools'))).toEqual(['portes', 'blacklist', 'ghosts', 'archive', 'erebordle', 'warnings', 'ranks', 'users']);
  });

  it('garde « Blacklist », marque la Veille en bêta et relie chaque outil à son compteur', () => {
    const items = sectionItems(section(MENEUR, 'tools'));
    const byKey = Object.fromEntries(items.map((i) => [i.key, i]));
    expect(byKey.blacklist.label).toBe('Blacklist');
    expect(items.some((i) => /liste noire/i.test(i.label))).toBe(false);
    expect(byKey.ghosts).toMatchObject({ label: 'La Veille', to: '/veille', beta: true, countKey: 'ghosts' });
    expect(byKey.users.countKey).toBe('users');
    expect(byKey.archive.beta).toBe(false);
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
    expect(keys(DAMS)).toEqual(['home', 'members', 'entraide', 'taverne', 'events', 'ladders', 'tools', 'stats', 'wheels', 'gw2']);
    expect(sectionItems(section(DAMS, 'gw2')).map((i) => i.to)).toEqual(['/gw2/personnages', '/gw2/inventaire', '/gw2/legendaires']);
  });

  it('un ami ou un voyageur n’a que l’accueil et les deux outils ouverts, quel que soit son rôle (lot 16)', () => {
    ['AMI', 'VOYAGEUR'].forEach((status) => [MEMBER, MENEUR].forEach((roles) => {
      expect(navFor(roles, { status }).flatMap(sectionItems).map((i) => i.to)).toEqual(['/accueil', '/roue/classes', '/roue/nombres']);
    }));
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
    expect(active('/veille')).toEqual(['tools']);
    expect(active('/avertissements/12/Bob')).toEqual(['tools']);
    expect(active('/utilisateurs')).toEqual(['tools']);
    expect(active('/archivage')).toEqual(['tools']);
    expect(active('/membres')).toEqual(['members']);
    expect(active('/entraide')).toEqual(['entraide']);
    expect(active('/entraide/demandes/12')).toEqual(['entraide']);
    expect(active('/taverne/dofusdle')).toEqual(['taverne']);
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
