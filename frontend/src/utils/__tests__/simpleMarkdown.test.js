import { describe, expect, it } from 'vitest';
import { parseInline, parseMarkdown } from '../simpleMarkdown';

describe('le Markdown simple des descriptions', () => {
  it('découpe gras, italique et liens', () => {
    expect(parseInline('Rendez-vous **à Astrub**, *sans retard* : [le salon](https://discord.gg/x).')).toEqual([
      { t: 'text', v: 'Rendez-vous ' },
      { t: 'b', c: [{ t: 'text', v: 'à Astrub' }] },
      { t: 'text', v: ', ' },
      { t: 'i', c: [{ t: 'text', v: 'sans retard' }] },
      { t: 'text', v: ' : ' },
      { t: 'a', href: 'https://discord.gg/x', c: [{ t: 'text', v: 'le salon' }] },
      { t: 'text', v: '.' },
    ]);
  });

  it('garde le HTML comme du texte et refuse les liens qui ne sont pas http(s)', () => {
    expect(parseInline('<img src=x onerror=alert(1)>')).toEqual([{ t: 'text', v: '<img src=x onerror=alert(1)>' }]);
    expect(parseInline('[clic](javascript:alert(1))')).toEqual([{ t: 'text', v: '[clic](javascript:alert(1))' }]);
  });

  it('fait des paragraphes et des listes', () => {
    const blocks = parseMarkdown('On fait le donjon.\nPuis la roue.\n\n- Kaliptus équipé\n- Être présent');
    expect(blocks.map((b) => b.t)).toEqual(['p', 'ul']);
    expect(blocks[0].lines).toHaveLength(2);
    expect(blocks[1].items).toHaveLength(2);
    expect(parseMarkdown('')).toEqual([]);
  });

  it('ne prend pas les tirets bas d’un pseudo pour de l’italique', () => {
    expect(parseInline('Mon_pseudo_long')).toEqual([{ t: 'text', v: 'Mon_pseudo_long' }]);
  });
});
