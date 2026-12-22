// Les listes de stuffs et de liens de Mon profil (lot 08.1, spec 08.1 § 4), en fonctions pures :
// chaque opération rend une nouvelle liste, que le composant affiche puis envoie en entier.
// Mêmes règles que le serveur (MemberStuffService) : un seul stuff mis en avant ; s'il part, le
// premier qui reste prend sa place ; 5 stuffs et 6 liens au plus.
import { LABEL_MAX, LINKS_MAX, SITES, STUFFS_MAX, isStuffUrl, recognizeLink } from './linkSites';

/** Un nom saisi, nettoyé comme le serveur le fera (espaces resserrés). */
export const cleanLabel = (label) => String(label ?? '').replace(/\s+/gu, ' ').trim();
export const isLabelValid = (label) => {
  const l = cleanLabel(label);
  return l.length > 0 && [...l].length <= LABEL_MAX;
};

// ── stuffs d'un personnage ──

export const canAddStuff = (stuffs) => stuffs.length < STUFFS_MAX;

/** Ajoute un stuff à la fin ; le premier d'une liste vide est mis en avant. */
export function addStuff(stuffs, { label, url }) {
  if (!canAddStuff(stuffs)) return stuffs;
  return [...stuffs, { id: null, label: cleanLabel(label), url: url.trim(), featured: stuffs.length === 0 }];
}

/** Met en avant le stuff `index`, et lui seul. */
export function featureStuff(stuffs, index) {
  return stuffs.map((s, i) => ({ ...s, featured: i === index }));
}

/** Retire le stuff `index` ; s'il était mis en avant, le premier qui reste prend sa place. */
export function removeStuff(stuffs, index) {
  const removed = stuffs[index];
  const rest = stuffs.filter((_, i) => i !== index);
  if (removed?.featured && rest.length && !rest.some((s) => s.featured)) {
    return featureStuff(rest, 0);
  }
  return rest;
}

export function renameStuff(stuffs, index, label) {
  return stuffs.map((s, i) => (i === index ? { ...s, label } : s));
}

/** La liste prête à partir, ou null si une ligne n'est pas valable (rien ne part alors). */
export function stuffsPayload(stuffs) {
  if (!stuffs.every((s) => isLabelValid(s.label) && isStuffUrl(s.url))) return null;
  return stuffs.map((s) => ({ label: cleanLabel(s.label), url: s.url.trim(), featured: Boolean(s.featured) }));
}

// ── bibliothèque du compte ──

export const canAddLink = (links) => links.length < LINKS_MAX;

/** Ajoute un lien reconnu, nommé par défaut selon son site (modifiable ensuite). */
export function addLink(links, url) {
  const r = recognizeLink(url);
  if (!r.ok || !canAddLink(links)) return links;
  return [...links, { id: null, site: r.site, siteName: SITES[r.site].name, domain: r.domain, label: SITES[r.site].defaultLabel, url: r.url }];
}

export function removeLink(links, index) {
  return links.filter((_, i) => i !== index);
}

export function renameLink(links, index, label) {
  return links.map((l, i) => (i === index ? { ...l, label } : l));
}

export function linksPayload(links) {
  if (!links.every((l) => isLabelValid(l.label) && recognizeLink(l.url).ok)) return null;
  return links.map((l) => ({ label: cleanLabel(l.label), url: l.url.trim() }));
}
