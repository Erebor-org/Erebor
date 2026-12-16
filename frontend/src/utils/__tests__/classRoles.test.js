import { describe, expect, it } from 'vitest';
import {
  ELEMENT_KEYS, ROLE_KEYS, TEAM_CLASSES, WAY_KEYS, classInfo, classesWithRole, recommendedElements, wayAdvice,
} from '@/utils/classRoles';

// Spec 11, § 5.1, § 5.7 et § 5.8 : la table des classes.
describe('classRoles', () => {
  it('a 20 classes, dans l’ordre du jeu, chacune avec 3 rôles connus et 1 à 5 étoiles', () => {
    expect(TEAM_CLASSES).toHaveLength(20);
    expect(TEAM_CLASSES[0]).toBe('feca');
    expect(TEAM_CLASSES[19]).toBe('bellaphone');
    expect(ROLE_KEYS).toHaveLength(8);
    for (const key of TEAM_CLASSES) {
      const c = classInfo(key);
      expect(c.roles, key).toHaveLength(3);
      expect(new Set(c.roles).size, key).toBe(3);
      c.roles.forEach((r) => expect(ROLE_KEYS, `${key} ${r}`).toContain(r));
      expect(c.stars, key).toBeGreaterThanOrEqual(1);
      expect(c.stars, key).toBeLessThanOrEqual(5);
      expect(c.title, key).toBeTruthy();
    }
  });

  it('reprend les rôles, les étoiles et les titres de la spec', () => {
    expect(classInfo('zobal')).toMatchObject({ roles: ['tank', 'protection', 'degats'], stars: 3, title: 'Guerrier lunatique' });
    expect(classInfo('bellaphone')).toMatchObject({ roles: ['degats', 'placement', 'amelioration'], stars: 2, title: 'Héraut draconique' });
    expect(classInfo('xelor').stars).toBe(5);
    expect(classInfo('eniripsa').stars).toBe(1);
    expect(classInfo('sacrieur').title).toBe('Berserker');
    expect(classesWithRole('soin')).toEqual(['osamodas', 'ecaflip', 'eniripsa', 'sadida', 'steamer', 'eliotrope']);
  });

  it('donne des éléments conseillés connus pour chaque palier (Bellaphone : à venir à 200)', () => {
    for (const key of TEAM_CLASSES) {
      for (const tier of ['leveling', 'lvl200']) {
        recommendedElements(key, tier).forEach((e) => expect(ELEMENT_KEYS, `${key} ${tier}`).toContain(e));
      }
    }
    expect(recommendedElements('sacrieur', 'leveling')).toEqual(['eau', 'terre']);
    expect(recommendedElements('cra', 'lvl200')).toEqual(['multi']);
    expect(recommendedElements('bellaphone', 'leveling')).toEqual(['eau', 'feu']);
    expect(recommendedElements('bellaphone', 'lvl200')).toEqual([]);
  });

  it('décrit 4 voies par classe, « Leveling » et « À 200 » cohérents avec le tableau', () => {
    for (const key of TEAM_CLASSES) {
      const c = classInfo(key);
      expect(Object.keys(c.ways), key).toEqual(WAY_KEYS);
      if (key !== 'bellaphone') WAY_KEYS.forEach((w) => expect(c.ways[w], `${key} ${w}`).toBeTruthy());
    }
    expect(Object.values(classInfo('bellaphone').ways)).toEqual([null, null, null, null]);
    // Sacrieur (maquette) : Terre et Eau, en leveling comme à 200.
    expect(wayAdvice('sacrieur', 'terre')).toEqual({ leveling: true, lvl200: true });
    expect(wayAdvice('sacrieur', 'feu')).toEqual({ leveling: false, lvl200: false });
    expect(wayAdvice('osamodas', 'terre')).toEqual({ leveling: false, lvl200: true });
    expect(wayAdvice('bellaphone', 'eau')).toEqual({ leveling: true, lvl200: null });
  });
});
