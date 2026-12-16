import { describe, expect, it } from 'vitest';
import { createTeam } from '@/utils/teamState';
import { ADVICE_RULES, MAX_ADVICE, adviceFor, b4Model } from '@/utils/teamAdvice';

// Spec 11, §§ 5.6 et 5.7 : chaque règle se déclenche, et ne se déclenche pas.
function team(classes, { size = classes.length, goal = 'poly', tier = 'leveling', picks = [] } = {}) {
  return {
    ...createTeam(),
    size,
    goal,
    tier,
    dupes: true,
    slots: classes.map((cls, i) => ({ cls, sex: 0, ei: 0, pick: picks[i] ?? null, chosen: false })),
  };
}
const ids = (classes, opts) => adviceFor(team(classes, opts)).map((a) => a.id);
const textOf = (id, classes, opts) => adviceFor(team(classes, opts)).find((a) => a.id === id)?.text;

describe('teamAdvice', () => {
  it('chaque règle a un identifiant unique, un type et une source', () => {
    expect(new Set(ADVICE_RULES.map((r) => r.id)).size).toBe(ADVICE_RULES.length);
    for (const r of ADVICE_RULES) {
      expect(['synergie', 'vigilance', 'info'], r.id).toContain(r.type);
      expect(r.source?.label, r.id).toBeTruthy();
    }
  });

  it('Roublard avec ou sans placeur', () => {
    expect(textOf('roublard-placeur', ['roublard', 'pandawa'])).toBe('Roublard + Pandawa : de quoi pousser les monstres dans le mur de bombes.');
    expect(ids(['roublard'])).not.toContain('roublard-placeur');
    expect(ids(['roublard', 'iop'])).toContain('roublard-sans-placeur');
    expect(ids(['roublard', 'xelor'])).not.toContain('roublard-sans-placeur');
    expect(ids(['roublard'])).not.toContain('roublard-sans-placeur');
  });

  it('Crâ et ralentisseur', () => {
    expect(textOf('cra-ralentisseur', ['cra', 'enutrof'])).toBe('Crâ + Enutrof : les monstres avancent au ralenti pendant que le Crâ tire de loin.');
    expect(ids(['cra', 'iop'])).not.toContain('cra-ralentisseur');
  });

  it('mêlée tenue', () => {
    expect(textOf('melee-tenue', ['feca', 'sacrieur'])).toBe('Féca tient la mêlée pendant que Sacrieur frappe.');
    expect(ids(['feca', 'cra'])).not.toContain('melee-tenue');
  });

  it('protéger et frapper', () => {
    expect(textOf('proteger-frapper', ['eniripsa', 'iop'])).toBe('Eniripsa + Iop : l’un frappe, l’autre le garde en vie.');
    expect(ids(['eniripsa', 'osamodas'])).not.toContain('proteger-frapper');
  });

  it('trop de classes « solo »', () => {
    expect(textOf('trop-solitaires', ['ouginak', 'xelor', 'eniripsa'])).toBe('Ouginak et Xélor jouent surtout pour eux-mêmes : vérifie qui soutient les autres.');
    expect(ids(['ouginak', 'xelor'])).not.toContain('trop-solitaires');
  });

  it('classes de groupe, jouées en groupe ou seules', () => {
    expect(textOf('classes-de-groupe', ['pandawa', 'zobal'])).toBe('Pandawa et Zobal donnent leur pleine mesure en groupe.');
    expect(ids(['pandawa', 'iop'])).not.toContain('classes-de-groupe');
    expect(textOf('groupe-joue-seul', ['eniripsa'])).toBe('Eniripsa brille surtout avec des alliés : en solo, il te manquera de l’autonomie au début.');
    expect(ids(['iop'])).not.toContain('groupe-joue-seul');
  });

  it('classe autonome', () => {
    expect(textOf('classe-autonome', ['sram'])).toBe('Sram se débrouille très bien seul.');
    expect(ids(['sram', 'iop'])).not.toContain('classe-autonome');
  });

  it('équipe facile', () => {
    expect(ids(['iop', 'cra'])).toContain('equipe-facile');
    expect(ids(['iop', 'roublard'])).not.toContain('equipe-facile');
    expect(ids(['iop'])).not.toContain('equipe-facile');
  });

  it('modèle de B4', () => {
    expect(textOf('modele-b4', ['pandawa', 'eniripsa', 'cra', 'iop'])).toBe('Ta B4 suit le modèle classique : un placeur-tank (Pandawa), un soutien polyvalent (Eniripsa), un gros DPT (Crâ), plus un personnage hybride.');
    expect(textOf('modele-b4', ['iop', 'cra', 'sram', 'roublard'])).toBe('Ta B4 s’écarte du modèle classique : il lui manque un placeur-tank (par exemple Pandawa, Sacrieur et Zobal).');
    expect(ids(['pandawa', 'eniripsa', 'cra'])).not.toContain('modele-b4');
    // Un même personnage ne tient pas deux pièces : le Sadida est soutien OU gros DPT.
    expect(b4Model(['pandawa', 'sadida', 'feca', 'zobal']).filter((m) => m.cls).length).toBe(2);
  });

  it('un seul élément, ou des éléments variés', () => {
    // Féca et Eniripsa frappent en Eau en leveling (premier élément conseillé).
    expect(textOf('un-seul-element', ['feca', 'eniripsa'])).toBe('Tout le monde frappe en Eau : les monstres qui résistent à cet élément te bloqueront. Varie les éléments au début.');
    expect(ids(['feca', 'iop'])).not.toContain('un-seul-element');
    expect(ids(['feca'])).not.toContain('un-seul-element');
    expect(textOf('elements-varies', ['iop', 'cra', 'xelor'])).toBe('3 éléments couverts (Terre, Eau, Feu) : tu t’adaptes aux monstres très résistants.');
    expect(ids(['iop', 'cra'])).not.toContain('elements-varies');
    expect(ids(['iop', 'cra', 'feca'], { picks: [null, null, 'multi'] })).not.toContain('elements-varies');
  });

  it('soin par l’élément', () => {
    expect(textOf('soin-par-element', ['enutrof', 'iop'])).toBe('Pas de soigneur ? Ton Enutrof peut jouer Feu : ses sorts soignent en masse.');
    expect(textOf('soin-par-element', ['sram', 'iop'])).toContain('Ton Sram peut jouer Eau');
    expect(ids(['enutrof', 'eniripsa'])).not.toContain('soin-par-element');
  });

  it('repère d’archétype', () => {
    expect(textOf('archetype-b4', ['pandawa', 'cra', 'enutrof', 'eniripsa'])).toBe('Ta B4 ressemble à une « team Crâ », la solution la plus stable et polyvalente.');
    expect(textOf('archetype-b4', ['eliotrope', 'iop', 'eniripsa', 'feca'])).toContain('« team Eliotrope-Iop »');
    expect(ids(['eniripsa', 'osamodas', 'enutrof', 'cra'])).not.toContain('archetype-b4');
  });

  it('team de farm, technique ou simple', () => {
    const hard = ['xelor', 'iop', 'cra', 'sacrieur', 'eniripsa', 'feca'];
    expect(textOf('farm-technique', hard, { goal: 'farm' })).toBe('Pour une team de farm, mieux vaut des classes simples : Xélor demande de l’attention à chaque tour.');
    expect(ids(hard)).not.toContain('farm-technique');
    const easy = ['iop', 'cra', 'sacrieur', 'eniripsa', 'enutrof', 'feca'];
    expect(ids(easy, { goal: 'farm' })).toContain('farm-simple');
    expect(ids(easy, { goal: 'farm' })).not.toContain('farm-technique');
    expect(ids(['iop', 'cra', 'sacrieur', 'eniripsa'], { goal: 'farm' })).not.toContain('farm-simple');
  });

  it('montre 8 conseils au plus, la vigilance d’abord, chacun avec sa source', () => {
    const list = adviceFor(team(['roublard', 'ouginak', 'xelor', 'pandawa', 'zobal', 'cra', 'enutrof', 'feca'], { goal: 'farm' }));
    expect(list.length).toBeLessThanOrEqual(MAX_ADVICE);
    expect(list.length).toBeGreaterThan(4);
    expect(list[0].type).toBe('vigilance');
    list.forEach((a) => expect(a.source.label).toBeTruthy());
  });
});
