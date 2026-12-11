import { describe, expect, it } from 'vitest';
import { journeyCardContent } from '../journeyCard';

const state = (done, { hasCharacter = true } = {}) => {
  const keys = hasCharacter ? ['characters', 'jobs', 'contact', 'dungeons', 'interests', 'help'] : ['contact', 'interests', 'help'];
  return {
    steps: Object.fromEntries(keys.map((k) => [k, done.includes(k) ? '2026-12-11T10:00:00+00:00' : null])),
    required: hasCharacter ? ['characters', 'jobs', 'contact'] : ['contact'],
  };
};

describe('journeyCardContent', () => {
  it('invite à commencer tant que rien n\'est fait', () => {
    const c = journeyCardContent(state([]));
    expect(c.badge).toBe('Nouveau');
    expect(c.text).toBe('Trois étapes, trois minutes : tes personnages, tes métiers, ton contact. La guilde saura qui peut aider qui.');
    expect(c.to).toBe('/profil/parcours');
  });

  it('compte les étapes obligatoires restantes et mène à la suivante', () => {
    expect(journeyCardContent(state(['characters']))).toMatchObject({
      title: 'Plus que deux étapes',
      text: 'Tes personnages sont enregistrés. Prochaine étape : tes métiers.',
      to: { path: '/profil/parcours', query: { etape: 'metiers' } },
    });
    expect(journeyCardContent(state(['characters', 'jobs'])).title).toBe('Plus qu\'une étape');
    // Une facultative faite avant les obligatoires : on reste sur les obligatoires.
    expect(journeyCardContent(state(['dungeons'])).text).toBe('Prochaine étape : tes personnages.');
  });

  it('propose la première étape facultative une fois les obligatoires faites', () => {
    expect(journeyCardContent(state(['characters', 'jobs', 'contact']))).toMatchObject({
      title: 'Ton profil est prêt ✓',
      action: 'Ajouter mes donjons',
      to: { query: { etape: 'donjons' } },
    });
    expect(journeyCardContent(state(['characters', 'jobs', 'contact', 'dungeons'])).action).toBe('Ajouter mes envies');
  });

  it('suit le parcours réduit d\'un compte sans personnage', () => {
    expect(journeyCardContent(state([], { hasCharacter: false })).text).toBe('Une étape, une minute : ton contact. La guilde saura qui peut aider qui.');
    expect(journeyCardContent(state(['contact'], { hasCharacter: false })).action).toBe('Ajouter mes envies');
  });
});
