// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { isLaunchKey } from '../useWheelHotkey';

// Espace ou Entrée lance la roue, sauf dans un champ ou sur un bouton (spec 11, § 8).
const key = (k, target = document.body, extra = {}) => ({ key: k, target, defaultPrevented: false, repeat: false, ...extra });

describe('isLaunchKey', () => {
  it('Espace et Entrée lancent depuis la page', () => {
    expect(isLaunchKey(key(' '))).toBe(true);
    expect(isLaunchKey(key('Enter'))).toBe(true);
    expect(isLaunchKey(key('a'))).toBe(false);
  });

  it('rien dans un champ, sur un bouton, un lien ou une révélation', () => {
    document.body.innerHTML = '<input id="i"><button id="b"></button><a id="a" href="#">x</a><div role="dialog"><span id="d"></span></div>';
    for (const id of ['i', 'b', 'a', 'd']) expect(isLaunchKey(key(' ', document.getElementById(id)))).toBe(false);
  });

  it('rien avec une touche de modification ou une répétition', () => {
    expect(isLaunchKey(key(' ', document.body, { ctrlKey: true }))).toBe(false);
    expect(isLaunchKey(key(' ', document.body, { repeat: true }))).toBe(false);
  });
});
