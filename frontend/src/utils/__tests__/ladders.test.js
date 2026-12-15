import { readdirSync, readFileSync, statSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';
import { average, bothRanksText, ordinal, otherRankText, percent, success } from '../ladders';

describe('les libellés des classements (spec 10.1, § 8)', () => {
  it('écrit la place dans l’autre classement en clair', () => {
    expect(ordinal(1)).toBe('1ᵉʳ');
    expect(ordinal(8)).toBe('8ᵉ');
    expect(otherRankText({ otherRank: 8 }, 'precision')).toBe('8ᵉ en Ascension');
    expect(otherRankText({ otherRank: 1 }, 'ascension')).toBe('1ᵉʳ en Précision');
    expect(otherRankText({ otherRank: null }, 'ascension')).toBe('non classé en Précision');
    expect(bothRanksText({ pseudo: 'Azkar', rank: 1, otherRank: 8 }, 'precision')).toBe('Azkar : 1ᵉʳ en Précision, 8ᵉ en Ascension');
  });

  it('calcule réussite, moyenne et pourcentage', () => {
    const row = { played: 46, found: 44, renown: 2300 };
    expect(percent(success(row))).toBe('95,7 %');
    expect(average(row)).toBe(50);
    expect(percent(null)).toBe('–');
  });
});

// « Brut » et « pondéré » ne doivent apparaître nulle part à l'écran : on cherche dans les vues et
// composants de la Taverne, des classements et de l'accueil (le « prix brut » de GW2 est hors sujet).
const SRC = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
function files(dir) {
  return readdirSync(dir).flatMap((name) => {
    const path = join(dir, name);
    if (statSync(path).isDirectory()) return name === '__tests__' ? [] : files(path);
    return /\.(vue|js)$/.test(name) && !/ 2\.(vue|js)$/.test(name) ? [path] : [];
  });
}

describe('le vocabulaire des classements', () => {
  it('ne dit jamais « brut » ni « pondéré »', () => {
    const scope = [
      ...files(join(SRC, 'views', 'taverne')),
      ...files(join(SRC, 'components', 'taverne')),
      ...files(join(SRC, 'components', 'home')),
      join(SRC, 'views', 'HomeView.vue'),
      join(SRC, 'utils', 'ladders.js'),
      join(SRC, 'utils', 'taverne.js'),
    ];
    const offenders = scope.filter((f) => /\bbrut(e|s|es)?\b|pond[ée]r/i.test(readFileSync(f, 'utf8')));
    expect(offenders).toEqual([]);
  });
});
