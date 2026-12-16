import { describe, expect, it } from 'vitest';
import {
  addChosen, addRoleToPool, applyDraw, clearAll, clearDrawn, createTeam, cycleElement, drawPool, fromOldClassSave,
  removeAt, rerollPool, resize, sanitizeTeamSave, setDupes, setPoolMode, setTier, slotElement, togglePoolKey,
} from '@/utils/teamState';

// Spec 11, §§ 5.2, 5.4, 5.5 et 5.7 : l'équipe en fonctions pures.
const draw = (s, key) => applyDraw(s, s.slots.length, key);
const classes = (s) => s.slots.map((x) => x.cls);

describe('teamState', () => {
  it('commence en B4, toutes les classes sur la roue', () => {
    const s = createTeam();
    expect(s.size).toBe(4);
    expect(drawPool(s)).toHaveLength(20);
  });

  it('sans doublons, une classe tirée ou choisie n’est plus sur la roue', () => {
    let s = draw(createTeam(), 'iop');
    s = addChosen(s, 'cra');
    expect(drawPool(s)).not.toContain('iop');
    expect(drawPool(s)).not.toContain('cra');
    expect(drawPool(s)).toHaveLength(18);
    s = setDupes(s, true);
    expect(drawPool(s)).toContain('iop');
    expect(drawPool(s)).toContain('cra');
  });

  it('garde les classes choisies devant les classes tirées, et ne les relance jamais', () => {
    let s = draw(createTeam(), 'iop');
    s = addChosen(s, 'bellaphone');
    s = addChosen(s, 'zobal');
    expect(classes(s)).toEqual(['bellaphone', 'zobal', 'iop']);
    expect(s.slots.map((x) => x.chosen)).toEqual([true, true, false]);
    // Une place choisie ne reçoit pas de tirage.
    expect(applyDraw(s, 0, 'cra')).toBe(s);
  });

  it('relancer une place n’offre jamais sa classe actuelle, même avec les doublons', () => {
    let s = draw(draw(createTeam(), 'iop'), 'cra');
    expect(rerollPool(s, 0)).not.toContain('iop');
    expect(rerollPool(s, 0)).not.toContain('cra');
    s = setDupes(s, true);
    expect(rerollPool(s, 0)).not.toContain('iop');
    expect(rerollPool(s, 0)).toContain('cra');
    // Orientée : seulement les classes Soin.
    expect(rerollPool(s, 0, 'soin')).toEqual(['osamodas', 'ecaflip', 'eniripsa', 'sadida', 'steamer', 'eliotrope']);
  });

  it('compte les relances et remplace la classe de la place', () => {
    let s = draw(draw(createTeam(), 'iop'), 'cra');
    s = applyDraw(s, 0, 'sram', { sex: 1 });
    expect(classes(s)).toEqual(['sram', 'cra']);
    expect(s.slots[0].sex).toBe(1);
    expect(s.rerolls).toBe(1);
  });

  it('changer de taille coupe l’équipe par la fin, jamais sous les classes choisies', () => {
    let s = createTeam();
    ['iop', 'cra', 'sram', 'xelor'].forEach((k) => { s = draw(s, k); });
    s = resize(s, 2);
    expect(classes(s)).toEqual(['iop', 'cra']);
    s = addChosen(clearAll(resize(s, 4)), 'iop');
    s = addChosen(s, 'cra');
    s = addChosen(s, 'feca');
    expect(resize(s, 1).size).toBe(3);
    expect(resize(s, 9).size).toBe(8);
  });

  it('ne dépasse jamais la taille', () => {
    let s = resize(createTeam(), 1);
    s = draw(s, 'iop');
    expect(draw(s, 'cra')).toBe(s);
    expect(addChosen(s, 'cra')).toBe(s);
  });

  it('respecte le mode de l’étape 3 : toutes, toutes sauf, seulement', () => {
    let s = setPoolMode(createTeam(), 'except');
    s = togglePoolKey(s, 'iop');
    expect(drawPool(s)).toHaveLength(19);
    expect(drawPool(s)).not.toContain('iop');
    s = setPoolMode(s, 'only');
    expect(drawPool(s)).toEqual(['iop']);
    s = togglePoolKey(togglePoolKey(s, 'xelor'), 'ouginak');
    expect(drawPool(s)).toEqual(['xelor', 'iop', 'ouginak']);
    s = setPoolMode(s, 'all');
    expect(s.pool.keys).toEqual([]);
    expect(togglePoolKey(s, 'iop')).toBe(s);
  });

  it('ajoute toutes les classes d’un rôle en mode « Seulement… », sauf celles de l’équipe', () => {
    let s = addChosen(createTeam(), 'eniripsa');
    s = addRoleToPool(setPoolMode(s, 'only'), 'soin');
    expect(s.pool.keys).toEqual(['osamodas', 'ecaflip', 'sadida', 'steamer', 'eliotrope']);
  });

  it('retire une place, ce qui a été tiré, ou tout', () => {
    let s = addChosen(draw(draw(createTeam(), 'iop'), 'cra'), 'feca');
    expect(classes(removeAt(s, 1))).toEqual(['feca', 'cra']);
    expect(classes(clearDrawn(s))).toEqual(['feca']);
    expect(clearAll(s).slots).toEqual([]);
  });

  it('décocher les doublons retire les classes tirées en double', () => {
    let s = setDupes(createTeam(), true);
    s = draw(draw(draw(s, 'iop'), 'iop'), 'cra');
    expect(classes(setDupes(s, false))).toEqual(['iop', 'cra']);
  });

  it('montre l’élément conseillé du palier, un clic passe au suivant et marque « ton choix »', () => {
    let s = applyDraw(createTeam(), 0, 'sacrieur', { ei: 1 });
    expect(slotElement(s.slots[0], 'leveling')).toEqual({ key: 'terre', note: 'conseillé en leveling', picked: false });
    s = cycleElement(s, 0);
    expect(slotElement(s.slots[0], s.tier)).toEqual({ key: 'feu', note: 'ton choix', picked: true });
    s = cycleElement(cycleElement(cycleElement(s, 0), 0), 0);
    expect(s.slots[0].pick).toBe('multi'); // Feu → Eau → Air → Multi
    expect(cycleElement(s, 0).slots[0].pick).toBe('terre');
  });

  it('changer de palier change l’élément des cartes, sauf celles marquées « ton choix »', () => {
    let s = applyDraw(createTeam(), 0, 'osamodas', { ei: 0 });
    s = cycleElement(applyDraw(s, 1, 'iop'), 1);
    const picked = slotElement(s.slots[1], 'leveling').key;
    s = setTier(s, 'lvl200');
    expect(slotElement(s.slots[0], s.tier)).toMatchObject({ key: 'terre', note: 'conseillé à 200' });
    expect(slotElement(s.slots[1], s.tier)).toMatchObject({ key: picked, note: 'ton choix' });
    // Le rang dans la liste suit le palier (liste plus courte : on reboucle).
    expect(slotElement({ cls: 'cra', ei: 1, pick: null }, 'lvl200').key).toBe('multi');
    expect(slotElement({ cls: 'bellaphone', ei: 0, pick: null }, 'lvl200')).toMatchObject({ key: null, note: 'éléments à venir' });
  });

  it('relit une sauvegarde abîmée sans planter', () => {
    const s = sanitizeTeamSave({
      size: 42,
      dupes: 'oui',
      goal: 'farm',
      tier: 'niveau 300',
      pool: { mode: 'only', keys: ['iop', 'inconnue', 'iop', 'cra'] },
      slots: [
        { cls: 'iop', sex: 1, ei: 2, pick: 'feu', chosen: false },
        { cls: 'iop', sex: 0 },
        { cls: 'nope' },
        null,
        { cls: 'feca', sex: 'f', ei: -3, pick: 'lave', chosen: true },
      ],
      rerolls: -1,
    });
    expect(s.size).toBe(8);
    expect(s.dupes).toBe(false);
    expect(s.tier).toBe('leveling');
    expect(s.pool).toEqual({ mode: 'only', keys: ['iop', 'cra'] });
    expect(s.slots).toEqual([
      { cls: 'feca', sex: 0, ei: 0, pick: null, chosen: true },
      { cls: 'iop', sex: 1, ei: 2, pick: 'feu', chosen: false },
    ]);
    expect(s.rerolls).toBe(0);
    expect(sanitizeTeamSave(null)).toMatchObject({ size: 4, slots: [] });
  });

  it('reprend les classes retirées de l’ancienne roue des classes', () => {
    expect(fromOldClassSave({ off: ['iop', 'nope', 'cra'] }).pool).toEqual({ mode: 'except', keys: ['iop', 'cra'] });
    expect(fromOldClassSave({ off: [] })).toBeNull();
    expect(fromOldClassSave(null)).toBeNull();
  });
});
