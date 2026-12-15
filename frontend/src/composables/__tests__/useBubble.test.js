import { describe, expect, it } from 'vitest';
import { useBubble } from '../useBubble';

// Spec 10.1, § 7 et § 8 : la bulle s'ouvre au survol, au focus clavier et au toucher ; un
// deuxième toucher ou Échap la ferme.
const mouse = { pointerType: 'mouse' };
const touch = { pointerType: 'touch' };

function bubble() {
  let t = 1000;
  const b = useBubble(() => t);
  return { ...b, later: (ms) => { t += ms; } };
}

describe('useBubble', () => {
  it('survol de la souris : ouvre, puis ferme en sortant', () => {
    const { open, handlers } = bubble();
    handlers.onPointerenter(mouse);
    expect(open.value).toBe(true);
    handlers.onPointerleave(mouse);
    expect(open.value).toBe(false);
  });

  it('focus clavier : ouvre, la perte du focus ferme', () => {
    const { open, handlers } = bubble();
    handlers.onFocusin();
    expect(open.value).toBe(true);
    handlers.onFocusout();
    expect(open.value).toBe(false);
  });

  it('Échap ferme, sans remonter plus haut (une fiche ouverte derrière reste ouverte)', () => {
    const { open, handlers } = bubble();
    handlers.onFocusin();
    let stopped = false;
    handlers.onKeydown({ key: 'Escape', stopPropagation: () => { stopped = true; } });
    expect([open.value, stopped]).toEqual([false, true]);
    handlers.onKeydown({ key: 'Escape', stopPropagation: () => { stopped = 'encore'; } });
    expect(stopped).toBe(true);
  });

  it('toucher : un toucher ouvre, un deuxième ferme, sans que le focus émulé la rouvre', () => {
    const { open, handlers, later } = bubble();
    handlers.onPointerdown(touch);
    handlers.onFocusin();
    handlers.onPointerenter(touch);
    expect(open.value).toBe(true);
    handlers.onFocusout();
    expect(open.value).toBe(true);

    later(2000);
    handlers.onPointerdown(touch);
    handlers.onFocusin();
    expect(open.value).toBe(false);
  });

  it('une bulle ouverte au toucher se ferme à Échap', () => {
    const { open, handlers } = bubble();
    handlers.onPointerdown(touch);
    handlers.onKeydown({ key: 'Escape' });
    expect(open.value).toBe(false);
  });
});
