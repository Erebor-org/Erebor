// @vitest-environment jsdom
import { afterEach, describe, expect, it, vi } from 'vitest';
import { keepKnown, useWheelSave } from '../useWheelSave';

const KEY = 'erebor.roues.test.v1';
const known = new Set([1, 2, 3]);
const sanitize = (raw) => ({ selected: keepKnown(raw.selected, known), eliminated: keepKnown(raw.eliminated, known) });

afterEach(() => {
  localStorage.clear();
  vi.restoreAllMocks();
});

describe('useWheelSave (spec 11, § 4.2)', () => {
  it('relit ce qu’elle a écrit, avec la version', () => {
    const s = useWheelSave(KEY, { sanitize });
    expect(s.save({ selected: [1, 2], eliminated: [2] })).toBe(true);
    expect(JSON.parse(localStorage.getItem(KEY)).v).toBe(1);
    expect(s.load()).toEqual({ selected: [1, 2], eliminated: [2] });
  });

  it('ignore les ids qui n’existent plus, et les doublons', () => {
    localStorage.setItem(KEY, JSON.stringify({ v: 1, selected: [1, 99, 1, 3], eliminated: [42] }));
    expect(useWheelSave(KEY, { sanitize }).load()).toEqual({ selected: [1, 3], eliminated: [] });
  });

  it('repart de zéro sur un JSON abîmé, une autre version ou un objet inattendu', () => {
    const s = useWheelSave(KEY, { sanitize });
    localStorage.setItem(KEY, '{ pas du json');
    expect(s.load()).toBeNull();
    localStorage.setItem(KEY, JSON.stringify({ v: 2, selected: [1] }));
    expect(s.load()).toBeNull();
    localStorage.setItem(KEY, JSON.stringify([1, 2]));
    expect(s.load()).toBeNull();
    localStorage.setItem(KEY, 'null');
    expect(s.load()).toBeNull();
    localStorage.setItem(KEY, JSON.stringify({ v: 1, selected: 'abc' }));
    expect(s.load()).toEqual({ selected: [], eliminated: [] });
  });

  it('tient quand localStorage est indisponible (navigation privée, quota)', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('SecurityError'); });
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new Error('QuotaExceededError'); });
    const s = useWheelSave(KEY, { sanitize });
    expect(s.load()).toBeNull();
    expect(s.save({ selected: [1] })).toBe(false);
    expect(() => s.clear()).not.toThrow();
  });

  it('tient quand sanitize lève une erreur', () => {
    localStorage.setItem(KEY, JSON.stringify({ v: 1 }));
    expect(useWheelSave(KEY, { sanitize: () => { throw new Error('x'); } }).load()).toBeNull();
  });
});
