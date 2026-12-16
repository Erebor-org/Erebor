import { describe, expect, it } from 'vitest';
import { profileSentence, teamProfile } from '@/utils/teamProfile';

// Spec 11, § 5.6 : le profil de l'équipe.
const slots = (classes) => classes.map((cls) => ({ cls }));

describe('teamProfile', () => {
  it('met une équipe tout en dégâts en haut', () => {
    const p = teamProfile(slots(['cra', 'iop', 'sram']));
    expect(p.team.y).toBeGreaterThan(0.2);
    expect(p.sentence).toContain('les dégâts');
    expect(p.points).toHaveLength(3);
    expect(p.points[0].label).toBe('Crâ');
  });

  it('met une équipe de soutien en bas (bornée à -1)', () => {
    const p = teamProfile(slots(['eniripsa', 'osamodas']));
    expect(p.team.y).toBe(-1);
    expect(p.sentence).toContain('le soutien');
  });

  it('met une équipe de tanks à droite', () => {
    const p = teamProfile(slots(['feca', 'zobal', 'sacrieur']));
    expect(p.team.x).toBe(1);
    expect(p.sentence).toContain('l’encaisse');
  });

  it('dit qu’une équipe vide est équilibrée', () => {
    expect(teamProfile([])).toEqual({ points: [], team: { x: 0, y: 0 }, sentence: 'Ton équipe est équilibrée.' });
  });

  it('écrit la phrase selon les deux axes', () => {
    expect(profileSentence({ x: -0.5, y: 0.5 })).toBe('Ton équipe penche vers les dégâts et le contrôle.');
    expect(profileSentence({ x: 0.1, y: -0.1 })).toBe('Ton équipe est équilibrée.');
  });
});
