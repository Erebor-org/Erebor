// Les règles des liens du profil (lot 08.1, spec 08.1 § 2) et la reconnaissance du site, copie
// de backend/src/Member/LinkSites.php pour l'affichage immédiat. Le serveur fait foi et refuse
// tout lien non valable ; les deux copies sont testées sur le même tableau de cas.
// On n'utilise pas new URL() : il convertit les noms en punycode et accepte ce que le serveur
// refuse. Le site n'ouvre jamais ces liens lui-même.

export const URL_MAX = 255;
export const STUFFS_MAX = 5;
export const LINKS_MAX = 6;
export const LABEL_MAX = 60;
export const DEFAULT_STUFF_LABEL = 'Mon stuff';

export const DOFUSBOOK_HOSTS = ['dofusbook.net', 'www.dofusbook.net', 'd-bk.net', 'www.d-bk.net'];

const DOMAINS = [
  ['dofusbook.net', 'DOFUSBOOK'],
  ['d-bk.net', 'DOFUSBOOK'],
  ['dofuscollection.com', 'DOFUSCOLLECTION'],
  ['barbofus.com', 'BARBOFUS'],
  ['dofusdb.fr', 'DOFUSDB'],
];

// Nom, lettres de l'icône locale, couleur (tokens) et nom donné par défaut à un lien de bibliothèque
// (modifiable ensuite ; décision du 21 décembre 2026).
export const SITES = {
  DOFUSBOOK: { name: 'Dofusbook', mark: 'D', tone: 'gold', defaultLabel: 'Tous mes stuffs' },
  DOFUSCOLLECTION: { name: 'DofusCollection', mark: 'C', tone: 'green', defaultLabel: 'Ma collection' },
  BARBOFUS: { name: 'Barbofus', mark: 'B', tone: 'red', defaultLabel: 'Mes skins' },
  DOFUSDB: { name: 'DofusDB', mark: 'DB', tone: 'blue', defaultLabel: 'Ma page DofusDB' },
  AUTRE: { name: 'Autre site', mark: '↗', tone: 'grey', defaultLabel: 'Mon lien' },
};

const URL_PATTERN = /^https:\/\/([^/?#]*)([/?#].*)?$/i;
const HOST_PATTERN = /^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)+$/;
const IPV4_PATTERN = /^\d{1,3}(?:\.\d{1,3}){3}$/;

function parse(value) {
  const url = typeof value === 'string' ? value.trim() : '';
  if (url === '') return { ok: false, error: 'Le lien est vide.' };
  if (url.length > URL_MAX) return { ok: false, error: 'Lien trop long : 255 caractères au plus.' };
  const m = URL_PATTERN.exec(url);
  if (!m) return { ok: false, error: 'Lien invalide : il doit commencer par https://' };
  if (/\s/u.test(url)) return { ok: false, error: 'Lien invalide : il contient une espace.' };
  const host = m[1].toLowerCase();
  if (IPV4_PATTERN.test(host) || host.startsWith('[')) return { ok: false, error: 'Lien invalide : une adresse IP n’est pas un site.' };
  if (!HOST_PATTERN.test(host)) return { ok: false, error: 'Lien invalide : le nom du site est incorrect.' };
  return { ok: true, url, host };
}

/**
 * Un lien de bibliothèque : { ok, url, host, site, domain, name } ou { ok: false, error }.
 * `name` est le nom du site, ou le domaine pour un autre site.
 */
export function recognizeLink(value) {
  const parsed = parse(value);
  if (!parsed.ok) return parsed;
  const { host } = parsed;
  const domain = host.startsWith('www.') ? host.slice(4) : host;
  const known = DOMAINS.find(([d]) => host === d || host.endsWith(`.${d}`));
  const site = known ? known[1] : 'AUTRE';
  return { ...parsed, site, domain, name: site === 'AUTRE' ? domain : SITES[site].name };
}

/** Un lien de stuff : dofusbook.net ou d-bk.net, avec ou sans www. */
export function recognizeStuff(value) {
  const parsed = parse(value);
  if (!parsed.ok) return parsed;
  if (!DOFUSBOOK_HOSTS.includes(parsed.host)) return { ok: false, error: 'Un stuff est un lien Dofusbook : dofusbook.net ou d-bk.net.' };
  return { ...parsed, site: 'DOFUSBOOK' };
}

export function isStuffUrl(value) {
  return recognizeStuff(value).ok;
}

/** Ce qu'on affiche sous un champ de lien : « Barbofus reconnu », « Autre site : monsite.fr », ou l'erreur. */
export function recognitionText(result) {
  if (!result.ok) return result.error;
  return result.site === 'AUTRE' ? `Autre site : ${result.domain}` : `${SITES[result.site].name} reconnu`;
}

/** Les attributs de tout lien sortant du profil (spec 08.1 § 2). */
export const EXTERNAL_LINK = Object.freeze({ target: '_blank', rel: 'noopener noreferrer nofollow' });
