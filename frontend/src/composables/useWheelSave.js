// La sauvegarde des Roues sur l'appareil (spec 11, § 4.2 et § 5) : un objet JSON dans
// localStorage, sous une clé versionnée. Tout est toléré : localStorage absent ou plein
// (navigation privée), JSON abîmé, mauvaise version. Dans ces cas, on repart de zéro sans bruit.
//
//   const save = useWheelSave('erebor.roues.membres.v1', { version: 1, sanitize });
//   const state = save.load();   // null si rien d'utilisable
//   save.save({ selected, eliminated, mode });
//
// `sanitize(raw)` reçoit l'objet lu (version déjà vérifiée) et rend l'état propre, ou null.

function storage() {
  try {
    return globalThis.localStorage ?? null;
  } catch {
    // Certains navigateurs lèvent une erreur à la simple lecture de localStorage.
    return null;
  }
}

export function useWheelSave(key, { version = 1, sanitize = (raw) => raw } = {}) {
  function load() {
    const ls = storage();
    if (!ls) return null;
    let raw;
    try {
      const text = ls.getItem(key);
      if (!text) return null;
      raw = JSON.parse(text);
    } catch {
      return null;
    }
    if (!raw || typeof raw !== 'object' || Array.isArray(raw) || raw.v !== version) return null;
    try {
      return sanitize(raw) ?? null;
    } catch {
      return null;
    }
  }

  function save(state) {
    const ls = storage();
    if (!ls) return false;
    try {
      ls.setItem(key, JSON.stringify({ ...state, v: version }));
      return true;
    } catch {
      return false;
    }
  }

  function clear() {
    try {
      storage()?.removeItem(key);
    } catch {
      // rien
    }
  }

  return { load, save, clear };
}

/** Garde les éléments de `list` qui sont dans `known` (un Set), sans doublon, dans l'ordre. */
export function keepKnown(list, known) {
  if (!Array.isArray(list)) return [];
  const seen = new Set();
  const out = [];
  for (const x of list) {
    if (known.has(x) && !seen.has(x)) {
      seen.add(x);
      out.push(x);
    }
  }
  return out;
}
