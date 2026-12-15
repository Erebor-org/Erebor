// @vitest-environment jsdom
import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import ChampionCrown from '../ChampionCrown.vue';

// Spec 10.1, § 11 : la couronne dit, au survol et au focus, de quel mois et de quelle place.
describe('ChampionCrown', () => {
  it('dit le mois et la place, au survol (title) et aux lecteurs d’écran', () => {
    const w = mount(ChampionCrown, { props: { rank: 1, season: '2026-11' } });
    const crown = w.find('.cc');
    expect(crown.attributes('aria-label')).toBe('Couronne de novembre : 1ʳᵉ place de l’Ascension');
    expect(crown.attributes('title')).toBe(crown.attributes('aria-label'));
    expect(crown.attributes('tabindex')).toBe('0');
    expect(crown.classes()).toContain('cc--1');
    expect(mount(ChampionCrown, { props: { rank: 3, season: '2026-09' } }).find('.cc').attributes('aria-label')).toBe('Couronne de septembre : 3ᵉ place de l’Ascension');
  });

  it('rien sans rang', () => {
    expect(mount(ChampionCrown, { props: { rank: null } }).find('.cc').exists()).toBe(false);
  });
});
