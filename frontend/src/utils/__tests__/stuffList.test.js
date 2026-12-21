import { describe, it, expect } from 'vitest';
import {
  addLink, addStuff, canAddLink, canAddStuff, cleanLabel, featureStuff, isLabelValid, linksPayload, removeLink, removeStuff, renameStuff, stuffsPayload,
} from '../stuffList';

const s = (label, featured = false) => ({ id: label.length, label, url: `https://d-bk.net/fr/d/${encodeURIComponent(label)}`, featured });

describe('stuffList : les stuffs d’un personnage', () => {
  it('le premier stuff ajouté est mis en avant, pas les suivants ; 5 au plus', () => {
    let list = addStuff([], { label: ' PvM  Air 200 ', url: ' https://d-bk.net/fr/d/1 ' });
    expect(list).toEqual([{ id: null, label: 'PvM Air 200', url: 'https://d-bk.net/fr/d/1', featured: true }]);
    for (let i = 2; i <= 6; i++) list = addStuff(list, { label: `S${i}`, url: `https://d-bk.net/fr/d/${i}` });
    expect(list).toHaveLength(5);
    expect(list.filter((x) => x.featured)).toHaveLength(1);
    expect(canAddStuff(list)).toBe(false);
    expect(canAddStuff(list.slice(1))).toBe(true);
  });

  it('« Mettre en avant » : un seul à la fois', () => {
    const list = featureStuff([s('A', true), s('B'), s('C')], 2);
    expect(list.map((x) => x.featured)).toEqual([false, false, true]);
  });

  it('retirer le stuff mis en avant : le premier qui reste prend sa place', () => {
    expect(removeStuff([s('A', true), s('B'), s('C')], 0).map((x) => [x.label, x.featured])).toEqual([['B', true], ['C', false]]);
    expect(removeStuff([s('A'), s('B', true), s('C')], 1).map((x) => [x.label, x.featured])).toEqual([['A', true], ['C', false]]);
    expect(removeStuff([s('A', true), s('B')], 1).map((x) => x.featured)).toEqual([true], 'retirer un autre ne change rien');
    expect(removeStuff([s('A', true)], 0)).toEqual([]);
  });

  it('une ligne sans nom ou trop longue ne part pas', () => {
    const list = [s('A', true), s('B')];
    expect(stuffsPayload(list)).toEqual([{ label: 'A', url: list[0].url, featured: true }, { label: 'B', url: list[1].url, featured: false }]);
    expect(stuffsPayload(renameStuff(list, 1, '   '))).toBeNull();
    expect(stuffsPayload(renameStuff(list, 1, 'x'.repeat(61)))).toBeNull();
    expect(stuffsPayload([{ ...s('A'), url: 'https://barbofus.com/x' }])).toBeNull();
    expect(isLabelValid('é'.repeat(60))).toBe(true);
    expect(cleanLabel('  XP   sagesse ')).toBe('XP sagesse');
  });
});

describe('stuffList : la bibliothèque', () => {
  it('un lien ajouté est reconnu et nommé selon son site ; 6 au plus ; un lien invalide n’entre pas', () => {
    let links = addLink([], 'https://www.dofuscollection.com/profil/x');
    expect(links[0]).toMatchObject({ site: 'DOFUSCOLLECTION', siteName: 'DofusCollection', label: 'Ma collection', domain: 'dofuscollection.com' });
    links = addLink(links, 'https://www.monsite.fr/stuffs');
    expect(links[1]).toMatchObject({ site: 'AUTRE', domain: 'monsite.fr', label: 'Mon lien' });
    expect(addLink(links, 'http://barbofus.com')).toBe(links);
    for (let i = 0; i < 6; i++) links = addLink(links, `https://site${i}.fr`);
    expect(links).toHaveLength(6);
    expect(canAddLink(links)).toBe(false);
    expect(linksPayload(removeLink(links, 0))).toHaveLength(5);
  });
});
