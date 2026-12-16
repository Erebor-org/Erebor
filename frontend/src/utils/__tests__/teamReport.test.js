import { describe, expect, it } from 'vitest';
import { createTeam, setDupes, setPoolMode, togglePoolKey } from '@/utils/teamState';
import { essentialsFor, joinFr, teamDifficulty, teamReport } from '@/utils/teamReport';

// Spec 11, § 5.3 : le bilan, calculé à la main pour chaque taille.
function team(classes, { chosen = [], dupes = false, size = classes.length } = {}) {
  return {
    ...createTeam(),
    dupes,
    size,
    slots: classes.map((cls, i) => ({ cls, sex: 0, ei: 0, pick: null, chosen: chosen.includes(i) })),
  };
}
const verdictOf = (classes, opts) => {
  const r = teamReport(team(classes, opts));
  return [r.verdict, r.title];
};

describe('teamReport', () => {
  it('a les essentiels de chaque taille', () => {
    expect(essentialsFor(1).map((e) => e.key)).toEqual(['degats', 'survie']);
    expect(essentialsFor(2).map((e) => e.key)).toEqual(['degats', 'soinProt', 'controle']);
    expect(essentialsFor(3).map((e) => e.key)).toEqual(['degats', 'soinProt', 'placement', 'entrave']);
    expect(essentialsFor(4).map((e) => e.key)).toEqual(['degats', 'soin', 'tankProt', 'placement', 'entrave']);
    expect(essentialsFor(8).map((e) => e.key)).toEqual(['degats', 'soin', 'tankProt', 'placement', 'entrave', 'amelioration']);
  });

  it('solo', () => {
    expect(verdictOf(['sacrieur'])).toEqual(['ok', 'Rien ne manque']);
    expect(verdictOf(['iop'])).toEqual(['almost', 'Il manque de la survie']);
    expect(verdictOf(['eniripsa'])).toEqual(['almost', 'Il manque des dégâts']);
  });

  it('duo', () => {
    expect(verdictOf(['iop', 'eniripsa'])).toEqual(['ok', 'Rien ne manque']);
    expect(verdictOf(['iop', 'cra'])).toEqual(['almost', 'Il manque du soin ou de la protection']);
    expect(verdictOf(['osamodas', 'osamodas'], { dupes: true })).toEqual(['bad', 'Il manque des dégâts et du contrôle']);
  });

  it('trio', () => {
    expect(verdictOf(['pandawa', 'eniripsa', 'cra'])).toEqual(['ok', 'Rien ne manque']);
    expect(verdictOf(['iop', 'sacrieur', 'ouginak'])).toEqual(['almost', 'Il manque du soin ou de la protection']);
  });

  it('B4', () => {
    expect(verdictOf(['pandawa', 'eniripsa', 'cra', 'iop'])).toEqual(['ok', 'Rien ne manque']);
    expect(verdictOf(['iop', 'cra', 'sram', 'ouginak'])).toEqual(['almost', 'Il manque du soin']);
    expect(verdictOf(['iop', 'sacrieur', 'pandawa', 'forgelance'])).toEqual(['bad', 'Il manque du soin et de l’entrave']);
  });

  it('B5 à B8', () => {
    expect(verdictOf(['pandawa', 'eniripsa', 'cra', 'iop', 'sacrieur'])).toEqual(['ok', 'Rien ne manque']);
    expect(verdictOf(['pandawa', 'sacrieur', 'sram', 'sadida', 'zobal'])).toEqual(['almost', 'Il manque de l’amélioration']);
    expect(verdictOf(['iop', 'iop', 'iop', 'iop', 'iop', 'iop'], { dupes: true })).toEqual(['bad', 'Il manque du soin, un tank ou de la protection et de l’entrave']);
    expect(verdictOf(['iop', 'cra', 'sram', 'roublard', 'huppermage', 'ecaflip', 'eniripsa'])).toEqual(['almost', 'Il manque un tank ou de la protection']);
    expect(verdictOf(['pandawa', 'eniripsa', 'cra', 'iop', 'sacrieur', 'xelor', 'feca', 'sadida'])).toEqual(['ok', 'Rien ne manque']);
  });

  it('dit ce qui manque, avec une phrase, et les points forts', () => {
    const r = teamReport(team(['iop', 'cra', 'sram', 'ouginak']));
    expect(r.missing).toEqual([{ key: 'soin', label: 'du soin', text: 'Du soin : personne ne soigne, les longs combats et les boss coûteront cher en potions.' }]);
    expect(r.strengths.map((s) => s.text)).toContain('Dégâts ×4 : de quoi finir les combats vite.');
    expect(teamReport(team(['feca'])).strengths).toEqual([]);
  });

  it('propose de relancer les doublons tirés (3 au plus), jamais une classe choisie', () => {
    const r = teamReport(team(['iop', 'cra', 'sacrieur', 'pandawa']));
    expect(r.rerollable.map((x) => x.cls)).toEqual(['iop', 'sacrieur', 'pandawa']);
    const chosen = teamReport(team(['iop', 'cra', 'sacrieur', 'pandawa'], { chosen: [0] }));
    expect(chosen.rerollable.map((x) => x.cls)).toEqual(['sacrieur', 'pandawa']);
  });

  it('oriente la relance vers le rôle qui manque', () => {
    const r = teamReport(team(['iop', 'cra', 'sacrieur', 'pandawa']));
    expect(r.oriented).toMatchObject({ index: 0, cls: 'iop', role: 'soin', roleLabel: 'Soin', count: 6 });
    // Toutes les classes choisies : rien à relancer.
    expect(teamReport(team(['iop', 'cra', 'sacrieur', 'pandawa'], { chosen: [0, 1, 2, 3] })).oriented).toBeNull();
    // Rien ne manque : pas de relance orientée.
    expect(teamReport(team(['pandawa', 'eniripsa', 'cra', 'iop'])).oriented).toBeNull();
  });

  it('propose les classes encore sur la roue qui combleraient le manque', () => {
    let s = team(['iop', 'cra', 'sram', 'ouginak']);
    expect(teamReport(s).fillers[0].classes).toEqual(['osamodas', 'ecaflip', 'eniripsa', 'sadida', 'steamer', 'eliotrope']);
    s = togglePoolKey(togglePoolKey(setPoolMode(s, 'only'), 'xelor'), 'eniripsa');
    expect(teamReport(s).fillers[0].classes).toEqual(['eniripsa']);
    expect(teamReport(setDupes(s, true)).fillers[0].classes).toEqual(['eniripsa']);
  });

  it('mesure la difficulté et lève les alertes', () => {
    expect(teamDifficulty([{ cls: 'xelor' }], 1).alerts).toEqual(['Xélor est très complexe : compte du temps pour le maîtriser.']);
    expect(teamDifficulty([{ cls: 'osamodas' }], 1).alerts).toEqual(['Osamodas est exigeant : compte du temps pour le maîtriser.']);
    expect(teamDifficulty([{ cls: 'iop' }], 1).alerts).toEqual([]);
    const two = teamDifficulty(['xelor', 'huppermage', 'iop', 'cra'].map((cls) => ({ cls })), 4);
    expect(two.alerts).toEqual(['2 classes exigeantes à jouer ensemble : Xélor (5★), Huppermage (4★).']);
    expect(two.avgText).toBe('2,8');
    expect(two.word).toBe('intermédiaire');
    const one = teamDifficulty(['roublard', 'iop', 'cra', 'eniripsa'].map((cls) => ({ cls })), 4);
    expect(one.alerts).toEqual(['Roublard (5★) demandera le plus d’attention.']);
    expect(one.word).toBe('accessible');
    expect(teamDifficulty(['xelor', 'roublard'].map((cls) => ({ cls })), 2).word).toBe('exigeante');
  });

  it('compte les éléments', () => {
    expect(teamReport(team(['iop', 'cra', 'feca', 'roublard'])).elements.map((e) => `${e.label} ×${e.n}`)).toEqual(['Eau ×2', 'Terre ×1', 'Feu ×1']);
  });

  it('écrit les listes en bon français', () => {
    expect(joinFr(['a'])).toBe('a');
    expect(joinFr(['a', 'b'])).toBe('a et b');
    expect(joinFr(['a', 'b', 'c'])).toBe('a, b et c');
  });
});
