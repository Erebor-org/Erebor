// Vérifie un pseudo/Ankama ID contre la blacklist, y compris les personnages
// associés (mules/alts) rattachés à chaque entrée.

// Casse et espaces autour ignorés, des deux côtés (entrées anciennes comprises).
const norm = (value) => (typeof value === 'string' ? value.trim().toLowerCase() : '');

export function matchesBlacklistedPseudo(pseudo, blacklist) {
  const normalized = norm(pseudo);
  if (!normalized) return false;
  return blacklist.some(entry =>
    norm(entry.pseudo) === normalized ||
    entry.associatedCharacters?.some(ac => norm(ac.pseudo) === normalized)
  );
}

export function matchesBlacklistedAnkamaPseudo(ankamaPseudo, blacklist) {
  const normalized = norm(ankamaPseudo);
  if (!normalized) return false;
  return blacklist.some(entry =>
    norm(entry.ankamaPseudo) === normalized ||
    entry.associatedCharacters?.some(ac => norm(ac.ankamaPseudo) === normalized)
  );
}
