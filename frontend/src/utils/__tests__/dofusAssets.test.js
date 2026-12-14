import { existsSync } from 'node:fs';
import { resolve } from 'node:path';
import { afterEach, describe, expect, it } from 'vitest';
import sample from '@/data/dofus-assets.sample.json';
import meta from '@/data/dofus-assets.json';
import {
  achievementIcon, bossImg, classHead, classSymbol, DOFUS_ASSETS_VERSION, dofusFile, idle, itemIcon,
  jobIcon, jobImg, kolizeumIcon, monsterImg, ornamentIcon, ornamentPart, ornamentsManifest,
  probeDofusAssets, setDofusAssetsAvailable, spellIcon,
} from '../dofusAssets';

// Le pack déplié en local (make dofus-assets) ; absent en CI : on vérifie alors l'échantillon.
// eslint-disable-next-line no-undef -- vitest fournit __dirname (import.meta.url casse sa transformation ici)
const PACK_DIR = resolve(__dirname, '../../../public/dofus');
const HAS_PACK = existsSync(resolve(PACK_DIR, 'VERSION'));
const SAMPLE = new Set(sample.paths);

/** « /dofus/images/x.webp?v=… » → « images/x.webp ». */
const rel = (url) => url.replace(/^\/dofus\//, '').replace(/\?v=.*$/, '');

function expectInPack(url) {
  expect(url).toMatch(new RegExp(`^/dofus/.+\\?v=${DOFUS_ASSETS_VERSION}$`));
  const path = rel(url);
  expect(SAMPLE.has(path), `${path} dans l'échantillon du pack`).toBe(true);
  if (HAS_PACK) expect(existsSync(resolve(PACK_DIR, path)), `${path} dans le pack déplié`).toBe(true);
}

afterEach(() => setDofusAssetsAvailable(true));

describe('dofusAssets', () => {
  it('ajoute la version du pack et ignore un chemin vide', () => {
    expect(DOFUS_ASSETS_VERSION).toBe(meta.version);
    expect(dofusFile('images/jobs/1.webp')).toBe(`/dofus/images/jobs/1.webp?v=${meta.version}`);
    expect(dofusFile('')).toBeNull();
  });

  it('trouve les 40 portraits de classe (homme et femme, deux tailles) et les symboles', () => {
    sample.breeds.forEach((breed) => {
      [0, 1].forEach((sex) => {
        expectInPack(classHead(breed, sex));
        expectInPack(classHead(breed, sex, 'small'));
      });
      expectInPack(classSymbol(breed));
      expectInPack(classSymbol(breed, 'large'));
      expectInPack(classSymbol(breed, 'transparent'));
    });
    expect(classHead(21, 1)).toContain('Head_211.webp');
    expect(classHead(8, 'x')).toContain('Head_80.webp');
  });

  it('trouve les boss, les métiers, les succès, les poses et les ornements de l’échantillon', () => {
    sample.bossGfxIds.forEach((g) => { expectInPack(monsterImg(g)); expectInPack(bossImg(g)); });
    sample.jobIconIds.forEach((i) => expectInPack(jobIcon(i)));
    sample.achievementIconIds.forEach((i) => expectInPack(achievementIcon(i)));
    sample.idles.forEach(([b, s, n]) => expectInPack(idle(b, s, n)));
    sample.ornamentIconIds.forEach((i) => expectInPack(ornamentIcon(i)));
    sample.kolizeum.forEach((k) => expectInPack(kolizeumIcon(k)));
    sample.paths.filter((p) => p.startsWith('ornaments/')).forEach((p) => expectInPack(ornamentPart(p)));
  });

  it('nomme les sorts et les objets comme le pack', () => {
    expect(spellIcon(12)).toContain('/images/spells/sort_12.webp');
    expect(itemIcon(100001)).toContain('/images/items/100001.webp');
    expect(ornamentsManifest()).toContain('/ornaments/ornaments.json');
  });

  it('refuse les identifiants invalides et les chemins inattendus', () => {
    expect(classHead(null)).toBeNull();
    expect(classHead(0)).toBeNull();
    expect(monsterImg('abc')).toBeNull();
    expect(jobIcon(-1)).toBeNull();
    expect(ornamentPart('../secret.webp')).toBeNull();
    expect(ornamentPart('ornaments/1/../../x.webp')).toBeNull();
    expect(kolizeumIcon('../x')).toBeNull();
  });

  it('sans pack, renvoie null, et les images du dépôt servent de secours', () => {
    setDofusAssetsAvailable(false);
    expect(classHead(8, 0)).toBeNull();
    expect(monsterImg(489)).toBeNull();
    expect(bossImg(2694)).toBe('/img/donjons/2694.png');
    expect(jobImg({ id: 2, iconId: 1 })).toBe('/img/metiers/2.png');
    setDofusAssetsAvailable(true);
    expect(jobImg({ id: 2, iconId: 1 })).toContain('/images/jobs/1.webp');
  });

  it('vérifie le pack une fois, sans jamais lever', async () => {
    const ok = async () => ({ ok: true, text: async () => `${meta.version}\n` });
    expect(await probeDofusAssets({ fetchImpl: ok })).toBe(true);

    const other = async () => ({ ok: true, text: async () => '<!doctype html>' });
    expect(await probeDofusAssets({ fetchImpl: other })).toBe(false);

    const failing = async () => { throw new Error('réseau'); };
    expect(await probeDofusAssets({ fetchImpl: failing })).toBe(false);
    expect(classHead(8)).toBeNull();
  });
});
