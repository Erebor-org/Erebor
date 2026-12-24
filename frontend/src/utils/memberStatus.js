// Lot 16 : le statut d'un compte, calculé par le serveur (App\Member\MemberStatus). Les libellés
// vivent ici et là-bas seulement. `tone` : la médaille de la plaque (or, argent, bronze).
export const MEMBER_STATUS = {
  MEMBRE: { label: 'Membre', short: 'Membre', tone: 'gold' },
  AMI: { label: 'Ami de la Montagne', short: 'Ami', tone: 'silver' },
  VOYAGEUR: { label: 'Voyageur', short: 'Voyageur', tone: 'bronze' },
};

export const statusOf = (key) => MEMBER_STATUS[key] ?? MEMBER_STATUS.VOYAGEUR;

/** Les serveurs proposés à la création d'un personnage. Erebor joue sur Tylezia. */
export const SERVERS = [{ code: 'TYLEZIA', label: 'Tylezia' }, { code: 'AUTRE', label: 'Un autre' }];
export const serverLabel = (code) => ({ TYLEZIA: 'Tylezia', AUTRE: 'Un autre serveur' })[code] ?? '';

/** « 2026-05 » → « mai 2026 ». */
export function monthLabel(month) {
  const [year, m] = String(month ?? '').split('-').map(Number);
  if (!year || !m) return '';
  return new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(Date.UTC(year, m - 1, 1)));
}
