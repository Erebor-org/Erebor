import { describe, expect, it, vi } from 'vitest';
import { LEAVE_MS, useMemberWheel } from '../useMemberWheel';
import { matchesSearch, memberLook, outLabel, sanitizeSave } from '@/utils/wheelMembers';

// La roue des membres (spec 11, § 4.2 à 4.4 et § 9) : le bouton sous 2 parts, rien ne bouge
// pendant un tirage, annuler une élimination, remettre en lice garde la sélection.

const member = (id, pseudo, rankId = 1, extra = {}) => ({
  characterId: id, pseudo, class: 'iop', breedId: 8, sex: 0, rank: { id: rankId, name: rankId === 1 ? 'Néophyte' : 'Gardien' },
  appearance: null, rankLook: null, crown: null, ...extra,
});
const DATA = {
  members: [member(1, 'Kaelith'), member(2, 'Bardrum'), member(3, 'Ysolde', 2), member(4, 'Zarko', 2)],
  ranks: [{ id: 2, name: 'Gardien' }, { id: 1, name: 'Néophyte' }],
};

/** Un générateur figé : rend toujours `value` (l'index tiré est donc prévisible). */
const fixed = (value) => () => value;

function setup({ saved = null, rng = fixed(0) } = {}) {
  vi.useFakeTimers();
  const persist = vi.fn();
  const w = useMemberWheel({ rng, persist });
  w.load(DATA, saved);
  return { w, persist };
}

/** Un tirage complet : lancer, arriver, et (en élimination) laisser la part quitter la roue. */
function draw(w) {
  const k = w.spin();
  w.onDone(k);
  vi.advanceTimersByTime(LEAVE_MS);
  return k;
}

describe('useMemberWheel', () => {
  it('le bouton est inactif sous 2 parts, avec la phrase qui le dit', () => {
    const { w } = setup();
    expect(w.canSpin.value).toBe(false);
    expect(w.status.value).toBe('Coche au moins 2 membres pour lancer la roue.');
    expect(w.spin()).toBe(-1);
    w.toggle(1);
    expect(w.canSpin.value).toBe(false);
    w.toggle(2);
    expect(w.canSpin.value).toBe(true);
    expect(w.status.value).toBe('2 en lice');
  });

  it('les rangs sont triés par id ; une puce coche puis décoche les membres en lice de son rang', () => {
    const { w } = setup();
    expect(w.ranks.value.map((r) => r.id)).toEqual([1, 2]);
    expect(w.rankCount(2)).toBe(2);
    w.toggleRank(2);
    expect([...w.selected]).toEqual([3, 4]);
    expect(w.rankOn(2)).toBe(true);
    w.toggleRank(2);
    expect(w.selected.size).toBe(0);
  });

  it('rien ne bouge pendant un tirage', () => {
    const { w } = setup({ rng: fixed(0) });
    w.checkAll();
    w.spin();
    expect(w.status.value).toBe('La roue tourne…');
    w.toggle(1);
    w.uncheckAll();
    w.toggleRank(2);
    w.setMode('direct');
    w.undo();
    w.resetAll();
    expect(w.selected.size).toBe(4);
    expect(w.mode.value).toBe('elimination');
    expect(w.spin()).toBe(-1, 'pas de second tirage');
  });

  it('en élimination, la part tirée passe en or, quitte la roue, puis le dernier debout gagne', () => {
    const { w, persist } = setup({ rng: fixed(0) });
    w.setSelected([1, 2, 3], true);
    const k = w.spin();
    expect(w.highlight.value).toBe(-1, 'rien en or tant que la roue tourne');
    w.onDone(k);
    expect(w.highlight.value).toBe(k);
    expect(w.status.value).toBe('Kaelith quitte la roue…');
    expect(w.spinning.value).toBe(true);
    vi.advanceTimersByTime(LEAVE_MS);
    expect(w.eliminated.value).toEqual([1]);
    expect(w.status.value).toBe('2 en lice · 1 éliminé');
    expect(w.segments.value.map((s) => s.key)).toEqual([2, 3]);
    draw(w);
    expect(w.eliminated.value).toEqual([1, 2]);
    expect(w.winner.value).toEqual({ id: 3, kind: 'last' });
    expect(w.status.value).toBe('Dernier debout : Ysolde');
    expect(persist).toHaveBeenLastCalledWith({ selected: [1, 2, 3], eliminated: [1, 2], mode: 'elimination' });
  });

  it('décocher jusqu’à un seul membre ne désigne personne', () => {
    const { w } = setup();
    w.setSelected([1, 2], true);
    w.toggle(2);
    expect(w.winner.value).toBeNull();
  });

  it('en tirage direct, le tiré gagne et personne ne sort', () => {
    const { w } = setup({ rng: fixed(1) });
    w.checkAll();
    w.setMode('direct');
    draw(w);
    expect(w.eliminated.value).toEqual([]);
    expect(w.winner.value).toEqual({ id: 2, kind: 'direct' });
    expect(w.status.value).toBe('Tiré au sort : Bardrum');
    w.toggle(4);
    expect(w.winner.value).toBeNull();
  });

  it('annuler la dernière élimination la remet en lice et efface le gagnant', () => {
    const { w } = setup({ rng: fixed(0) });
    w.setSelected([1, 2], true);
    draw(w);
    expect(w.winner.value).toEqual({ id: 2, kind: 'last' });
    w.undo();
    expect(w.eliminated.value).toEqual([]);
    expect(w.winner.value).toBeNull();
    expect(w.canSpin.value).toBe(true);
  });

  it('remettre tout le monde en lice garde la sélection', () => {
    const { w } = setup({ rng: fixed(0) });
    w.setSelected([1, 2, 3], true);
    draw(w);
    draw(w);
    w.resetAll();
    expect(w.eliminated.value).toEqual([]);
    expect(w.winner.value).toBeNull();
    expect([...w.selected]).toEqual([1, 2, 3]);
  });

  it('un éliminé ne se coche ni ne se décoche', () => {
    const { w } = setup({ rng: fixed(0) });
    w.setSelected([1, 2, 3], true);
    draw(w);
    w.toggle(1);
    w.uncheckAll();
    w.checkAll();
    expect(w.selected.has(1)).toBe(true);
    expect(w.eliminated.value).toEqual([1]);
  });

  it('reprend la sauvegarde nettoyée', () => {
    const saved = sanitizeSave({ selected: [1, 2, 99, 2], eliminated: [2, 4, 99], mode: 'bizarre' }, new Set([1, 2, 3, 4]));
    expect(saved).toEqual({ selected: [1, 2], eliminated: [2], mode: 'elimination' });
    const { w } = setup({ saved });
    expect(w.status.value).toBe('Coche au moins 2 membres pour lancer la roue.');
    expect(w.eliminatedMembers.value.map((m) => m.pseudo)).toEqual(['Bardrum']);
  });
});

describe('wheelMembers', () => {
  it('cherche dans le pseudo ou la classe, sans casse ni accents', () => {
    const m = { pseudo: 'Élyne', class: 'cra' };
    expect(matchesSearch(m, 'ely')).toBe(true);
    expect(matchesSearch(m, 'CRÂ')).toBe(true);
    expect(matchesSearch(m, 'iop')).toBe(false);
    expect(matchesSearch(m, '  ')).toBe(true);
  });

  it('montre l’allure équipée, sinon celle du rang, et complète ce qui manque', () => {
    const rankLook = { title: 'Gardienne', ornament: 23 };
    expect(memberLook({ appearance: null, rankLook })).toEqual({ skin: null, title: 'Gardienne', ornament: 23, byDefault: true });
    expect(memberLook({ appearance: { skin: '81_2', title: null, ornament: null }, rankLook })).toMatchObject({ skin: '81_2', byDefault: true });
    expect(memberLook({ appearance: { skin: null, title: 'Score glorieux', ornament: null }, rankLook }))
      .toEqual({ skin: null, title: 'Score glorieux', ornament: 23, byDefault: false });
    expect(memberLook({ appearance: { skin: null, title: null, ornament: 58 }, rankLook: null }))
      .toEqual({ skin: null, title: null, ornament: 58, byDefault: false });
    expect(memberLook({ appearance: null, rankLook: null }).byDefault).toBe(false);
  });

  it('dit l’ordre de sortie', () => {
    expect(outLabel(1)).toBe('sorti 1ᵉʳ');
    expect(outLabel(3)).toBe('sorti 3ᵉ');
  });
});
