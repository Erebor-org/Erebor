import { describe, it, expect } from 'vitest';
import { recognizeLink, recognizeStuff, isStuffUrl, recognitionText, SITES, EXTERNAL_LINK } from '../linkSites';

// Même tableau de cas que backend/tests/Member/LinkSitesTest.php : les deux copies restent d'accord.
const RECOGNIZED = [
  ['https://www.dofusbook.net/fr/equipement/1-aragorn', 'DOFUSBOOK', 'dofusbook.net'],
  ['https://dofusbook.net/fr/membre/1', 'DOFUSBOOK', 'dofusbook.net'],
  ['https://d-bk.net/fr/d/1AsiT', 'DOFUSBOOK', 'd-bk.net'],
  ['https://www.d-bk.net/fr/d/1AsiT', 'DOFUSBOOK', 'd-bk.net'],
  ['https://www.dofuscollection.com/profil/siisko', 'DOFUSCOLLECTION', 'dofuscollection.com'],
  ['https://barbofus.com/skins/42', 'BARBOFUS', 'barbofus.com'],
  ['https://dofusdb.fr/fr/database/object/44', 'DOFUSDB', 'dofusdb.fr'],
  ['https://beta.dofusdb.fr/fr', 'DOFUSDB', 'beta.dofusdb.fr'],
  ['HTTPS://WWW.Barbofus.com/skins', 'BARBOFUS', 'barbofus.com'],
  ['https://www.monsite.fr/stuffs', 'AUTRE', 'monsite.fr'],
  ['https://dofusbook.net.example.com/x', 'AUTRE', 'dofusbook.net.example.com'],
  ['https://notdofusbook.net/x', 'AUTRE', 'notdofusbook.net'],
  ['https://dofusdb.fr', 'DOFUSDB', 'dofusdb.fr'],
  ['https://barbofus.com?skin=1#haut', 'BARBOFUS', 'barbofus.com'],
];

const REFUSED = [
  'http://www.dofusbook.net/fr/equipement/1',
  'javascript:alert(1)',
  'data:text/html;base64,PHNjcmlwdD4=',
  'www.dofusbook.net/fr/equipement/1',
  'https://192.168.1.10/stuff',
  'https://[::1]/stuff',
  'https://localhost/stuff',
  'https://dofusbook.net@evil.example.com/x',
  'https://dofusbook.net:8443/x',
  'https://dofusbook.net/mon stuff',
  'https://dofusbook.net./x',
  'https://-dofusbook.net/x',
  '   ',
  `https://dofusbook.net/${'a'.repeat(234)}`,
];

describe('linkSites', () => {
  it.each(RECOGNIZED)('reconnaît %s', (url, site, domain) => {
    const r = recognizeLink(url);
    expect(r.ok).toBe(true);
    expect(r.site).toBe(site);
    expect(r.domain).toBe(domain);
    expect(r.url).toBe(url);
  });

  it.each(REFUSED)('refuse %s', (url) => {
    const r = recognizeLink(url);
    expect(r.ok).toBe(false);
    expect(r.error).toMatch(/\S/);
  });

  it('accepte 255 caractères, nettoie les espaces autour', () => {
    const url = `https://dofusbook.net/${'a'.repeat(233)}`;
    expect(url).toHaveLength(255);
    expect(recognizeLink(url).ok).toBe(true);
    expect(recognizeLink('  https://dofusdb.fr/x \n').url).toBe('https://dofusdb.fr/x');
  });

  it('un stuff est un lien dofusbook.net ou d-bk.net', () => {
    expect(isStuffUrl('https://d-bk.net/fr/d/1AsiT')).toBe(true);
    expect(isStuffUrl('https://dofusbook.net/x')).toBe(true);
    for (const bad of ['https://barbofus.com/skins/1', 'https://beta.dofusbook.net/x', 'https://dofusbook.net.example.com/x', 'http://d-bk.net/fr/d/1', 'javascript:alert(1)']) {
      expect(isStuffUrl(bad)).toBe(false);
    }
    expect(recognizeStuff('https://barbofus.com/x').error).toBe('Un stuff est un lien Dofusbook : dofusbook.net ou d-bk.net.');
  });

  it('dit ce qu’il reconnaît, en direct', () => {
    expect(recognitionText(recognizeLink('https://barbofus.com/skins/1'))).toBe('Barbofus reconnu');
    expect(recognitionText(recognizeLink('https://www.monsite.fr/x'))).toBe('Autre site : monsite.fr');
    expect(recognitionText(recognizeLink('http://monsite.fr'))).toBe('Lien invalide : il doit commencer par https://');
    expect(recognitionText(recognizeStuff('https://d-bk.net/fr/d/1'))).toBe('Dofusbook reconnu');
  });

  it('chaque site a un nom, une icône et un nom par défaut ; les liens sortants sont nofollow', () => {
    expect(Object.keys(SITES)).toEqual(['DOFUSBOOK', 'DOFUSCOLLECTION', 'BARBOFUS', 'DOFUSDB', 'AUTRE']);
    for (const s of Object.values(SITES)) {
      expect(s.name && s.mark && s.defaultLabel).toBeTruthy();
      expect(s.defaultLabel.length).toBeLessThanOrEqual(60);
    }
    expect(EXTERNAL_LINK.rel).toBe('noopener noreferrer nofollow');
  });
});
