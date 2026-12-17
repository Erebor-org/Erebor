// Les équipes (lot 12.1, spec 12.1) : libellés, états et formulaires, sans état. Tout ce qui
// compte (droits du capitaine, places, tirage, points) vient du serveur : ici, on ne fait
// qu'afficher et remplir les champs.

/** Vrai pour un événement par équipes. */
export const isTeam = (event) => event?.participation === 'TEAM';
export const isFreeTeams = (event) => isTeam(event) && event.teamFormation === 'FREE';
export const isDrawTeams = (event) => isTeam(event) && event.teamFormation === 'DRAW';

/** « de 2 à 4 », « de 3 ». */
export function teamSizeText(event) {
  if (!isTeam(event)) return '';
  const { teamMin: min, teamMax: max } = event;
  return min === max ? `de ${max}` : `de ${min} à ${max}`;
}

/** La pastille : « Par équipes · de 2 à 4 » (null pour un événement individuel). */
export const teamLabel = (event) => (isTeam(event) ? `Par équipes · ${teamSizeText(event)}` : null);

/** Les deux façons de former les équipes (bloc Participation, R1). */
export const FORMATIONS = [
  { key: 'FREE', label: 'Équipes libres', help: 'Un membre crée son équipe à l’inscription et invite les siens. Les places comptent les équipes.' },
  { key: 'DRAW', label: 'Tirage au sort', help: 'Chacun s’inscrit seul. Tu tires les équipes parmi les présents, le jour J. Les places comptent les joueurs.' },
];

/** Comment chaque type se joue par équipes (une phrase sous le bloc Participation). */
export const TEAM_TYPE_HELP = {
  QUIZ: 'Quiz par équipes : l’équipe répond ensemble, en jeu ou en vocal. Tu classes les équipes.',
  SKIN: 'Skin par équipes : chacun dépose son skin ; le score d’une équipe est la somme des votes de ses skins. Pas de vote pour un coéquipier.',
  TOURNOI: 'Tournoi par équipes : tu saisis le classement final des équipes.',
  LOTO: 'Loto par équipes : chacun déclare sa prospection ; si le numéro tombe sur l’un d’eux, toute son équipe gagne.',
  ORIENTATION: 'Course d’orientation par équipes : l’équipe cherche ensemble les donneurs, tu classes les équipes.',
  AUTRE: 'Tu classes les équipes à la fin, ou pas de classement.',
};
export const TEAM_SHARE_HELP = 'Chaque membre reçoit les points de la place de son équipe, plus la participation ; les gains de l’équipe sont partagés à parts égales.';

/** Les bornes d'une équipe (le serveur revérifie). */
export const TEAM_SIZE_MIN = 1;
export const TEAM_SIZE_MAX = 8;

/**
 * L'état d'une équipe, pour sa pastille : `complete` (au maximum), `open` (on la rejoint),
 * `invite` (sur invitation) ; `missing` : il manque des membres pour le minimum.
 * Renvoie { label, tone } (tone : green, gold, blue, red).
 */
export function teamState(team) {
  if (team.toSettle) return { label: 'À régler', tone: 'red' };
  if (team.missing > 0) return { label: `Il manque ${team.missing} membre${team.missing > 1 ? 's' : ''}`, tone: 'red' };
  if (team.state === 'complete') return { label: 'Complète', tone: 'green' };
  if (team.state === 'open') return { label: 'Ouverte à tous', tone: 'gold' };
  return { label: 'Sur invitation', tone: 'gold' };
}

/** « 3 / 4 · capitaine Kaelith ». */
export function teamLine(team, event) {
  const captain = team.members.find((m) => m.userId === team.captainUserId);
  return `${team.size} / ${event.teamMax}${captain ? ` · capitaine ${captain.pseudo}` : ''}`;
}

/** Les équipes qu'un membre sans équipe peut rejoindre directement : ouvertes et pas pleines. */
export const joinableTeams = (event) => (event?.teams ?? []).filter((t) => t.open && t.state !== 'complete');

/**
 * Ce que montre la carte « Je participe » d'un événement par équipes (R2) :
 * - `closed` : ni inscription ni équipe (pas un événement par équipes) ;
 * - `draw` : tirage au sort (inscription seule, puis « Ton équipe » une fois annoncées) ;
 * - `captain`, `member` : dans une équipe libre ;
 * - `none` : pas encore d'équipe (invitations, créer, rejoindre).
 */
export function teamCardState(event) {
  if (!isTeam(event)) return 'closed';
  if (isDrawTeams(event)) return 'draw';
  if (event.myTeam) return event.myTeam.isCaptain ? 'captain' : 'member';
  return 'none';
}

/** « 5 équipes sur 6 places · 4 prêtes ». */
export function teamsSummary(event) {
  const teams = event?.teams ?? [];
  const ready = teams.filter((t) => t.missing === 0).length;
  const places = event.capacity ? ` sur ${event.capacity} place${event.capacity > 1 ? 's' : ''}` : '';
  return `${teams.length} équipe${teams.length > 1 ? 's' : ''}${places} · ${ready} prête${ready > 1 ? 's' : ''}`;
}

/**
 * Ce que donnerait le tirage (§ 5) : `ceil(présents / max)` équipes, tailles aussi égales que
 * possible. « 16 présents → 4 équipes (4 de 4) », « 14 présents → 5 équipes (4 de 3, 1 de 2) ».
 */
export function drawPreview(presents, max) {
  if (!presents || !max) return { count: 0, sizes: [], text: 'Personne n’est présent : rien à tirer.' };
  const count = Math.ceil(presents / max);
  const base = Math.floor(presents / count);
  const extra = presents % count;
  const sizes = Array.from({ length: count }, (_, i) => base + (i < extra ? 1 : 0));
  const groups = [];
  if (extra) groups.push(`${extra} de ${base + 1}`);
  if (count - extra) groups.push(`${count - extra} de ${base}`);
  return {
    count,
    sizes,
    text: `${presents} présent${presents > 1 ? 's' : ''} → ${count} équipe${count > 1 ? 's' : ''} (${groups.join(', ')})`,
  };
}

/** Les participants groupés par équipe (Inscrits, loto) : [{ team, people }] puis les sans-équipe. */
export function groupByTeam(people = [], teams = []) {
  const byId = new Map(teams.map((t) => [t.id, { team: t, people: [] }]));
  const loose = [];
  people.forEach((p) => {
    const group = p.teamId != null ? byId.get(p.teamId) : null;
    if (group) group.people.push(p);
    else loose.push(p);
  });
  const out = [...byId.values()];
  if (loose.length) out.push({ team: null, people: loose });
  return out;
}

// ── Les résultats par équipe (R4) ──────────────────────────────────────────────────────────────

/** Les lignes éditables de l'onglet Résultats par équipe, depuis `resultsDraft`. */
export function teamResultRows(draft = []) {
  return draft.filter((r) => r.teamId !== null).map((r) => ({
    teamId: r.teamId,
    // La clé que prennent moveRow, prizeShares et sortRows (eventsManage.js) : ici, l'équipe.
    userId: r.teamId,
    name: r.name,
    people: r.people ?? [],
    classable: r.classable,
    place: r.place ?? null,
    kamasWon: r.kamasWon ?? r.proposedKamas ?? null,
    proposedKamas: r.proposedKamas ?? null,
    itemsWon: r.itemsWon ?? '',
    note: r.note ?? '',
    saved: r.kamasWon !== null && r.kamasWon !== undefined,
    auto: r.kamasWon === null || r.kamasWon === undefined || r.kamasWon === r.proposedKamas,
  }));
}

/** Les présents sans équipe (ni place ni gain, seulement la participation). */
export const unplacedResults = (draft = []) => draft.filter((r) => r.teamId === null).flatMap((r) => r.people ?? []);

/** La part de chaque membre : le gain de l'équipe divisé, arrondi au millier inférieur (EventScoring::memberShare). */
export function memberShare(teamKamas, n) {
  if (!teamKamas || !n) return null;
  return Math.floor(teamKamas / n / 1000) * 1000;
}

/** Le corps de PUT /results par équipe : les équipes classables, classées ou non. */
export function teamResultsPayload(rows) {
  return rows.filter((r) => r.classable).map((r) => ({
    teamId: r.teamId,
    place: r.place === '' || r.place === null ? null : Number(r.place),
    kamasWon: r.kamasWon === '' || r.kamasWon === null ? null : Math.trunc(Number(r.kamasWon)),
    itemsWon: r.itemsWon?.trim() || null,
    note: r.note?.trim() || null,
  }));
}

/** Les résultats publiés, groupés par équipe (page de l'événement) : [{ team, place, points, kamasWon, people }]. */
export function teamResults(results = []) {
  const groups = new Map();
  const loose = [];
  results.forEach((r) => {
    if (!r.team) {
      loose.push(r);
      return;
    }
    if (!groups.has(r.team.id)) {
      groups.set(r.team.id, { team: r.team, place: r.place, points: r.points, kamasWon: r.team.kamasWon, note: r.note, people: [] });
    }
    groups.get(r.team.id).people.push(r);
  });
  const rows = [...groups.values()].sort((a, b) => (a.place === null) - (b.place === null) || (a.place ?? 0) - (b.place ?? 0));
  return { rows, loose };
}

/** L'historique du profil : « Les Bouftous, avec Kaelith et Mirelune » (null hors équipe). */
export function withText(team) {
  if (!team) return null;
  const mates = team.teammates ?? [];
  if (!mates.length) return team.name;
  const list = mates.length > 1 ? `${mates.slice(0, -1).join(', ')} et ${mates.at(-1)}` : mates[0];
  return `${team.name}, avec ${list}`;
}

/** Le skin d'une équipe dans la galerie : les skins groupés par équipe, la mienne d'abord. */
export function skinsByTeam(items = []) {
  const groups = new Map();
  const loose = [];
  items.forEach((s) => {
    if (!s.team) {
      loose.push(s);
      return;
    }
    if (!groups.has(s.team.id)) groups.set(s.team.id, { team: s.team, items: [], mine: false });
    const g = groups.get(s.team.id);
    g.items.push(s);
    if (s.mine || s.teammate) g.mine = true;
  });
  const out = [...groups.values()].sort((a, b) => b.mine - a.mine);
  if (loose.length) out.push({ team: null, items: loose, mine: false });
  return out;
}
