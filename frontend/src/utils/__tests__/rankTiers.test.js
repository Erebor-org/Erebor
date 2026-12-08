import { describe, expect, it } from 'vitest';
import { getRankVisual, rankLogo, SENIORITY_LOGOS } from '../rankTiers';

describe('getRankVisual', () => {
  it('donne un logo à chacun des 8 paliers et des 5 rangs de fonction', () => {
    const names = ['Néophyte', 'Explorateur', 'Sentinelle', 'Gardien', 'Vétéran', 'Seigneur', 'Héro', 'Légende',
      'Enroleur', 'Troubadour', 'Conseiller', 'Main du roi', 'Vieux roi'];
    // Les petits SVG sont intégrés par Vite en data URI : on vérifie qu'ils existent et diffèrent.
    const imgs = names.map((name) => getRankVisual({ name }).img);
    imgs.forEach((img, i) => expect(img, names[i]).toBeTruthy());
    expect(new Set(imgs).size).toBe(names.length);
  });

  it('reconnaît les variantes d’écriture', () => {
    const img = (name) => getRankVisual({ name }).img;
    expect(img('Enrôleur')).toBe(img('Enroleur'));
    expect(img('Conseillère')).toBe(img('Conseiller'));
    expect(img(' vétéran ')).toBe(img('Vétéran'));
    expect(img('Héros')).toBe(img('Héro'));
  });

  it('garde un glyphe générique pour un rang inconnu', () => {
    expect(getRankVisual({ name: 'Secrétaire', requiredDays: null })).toMatchObject({ icon: 'spark', img: null });
    expect(getRankVisual({ name: 'Ancien chef', lead: true })).toMatchObject({ icon: 'crown', img: null });
    expect(getRankVisual(null)).toMatchObject({ icon: 'none', img: null });
  });
});

describe('rankLogo', () => {
  it('se replie sur le logo du palier quand le nom est inconnu', () => {
    expect(SENIORITY_LOGOS).toHaveLength(8);
    expect(rankLogo({ name: 'Palier renommé' }, 2)).toBe(SENIORITY_LOGOS[2]);
    expect(rankLogo({ name: 'Palier renommé' }, -1)).toBeNull();
  });
});
