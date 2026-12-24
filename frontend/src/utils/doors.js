import { parseLocalDate } from './dashboardFormat';
import { monthLabel } from './memberStatus';

// Lot 16 : les phrases de la page « Les portes ». Aucune n'accorde au genre de la personne.
const longDay = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', year: 'numeric' });

/** « 2026-12-23 » → « 23 décembre 2026 ». */
export function dayLabel(day) {
  const d = parseLocalDate(day);
  return d ? longDay.format(d) : '';
}

/** Ce que dit une fiche du registre : l'arrivée pour un membre, la période pour un ancien. */
export function sheetLine(sheet) {
  if (sheet.archivedAt) return `dans la guilde de ${monthLabel(sheet.recruitedAt)} à ${monthLabel(sheet.archivedAt)}`;
  return `en guilde depuis le ${dayLabel(sheet.recruitedAt)}${sheet.recruiter ? `, enrôleur : ${sheet.recruiter}` : ''}`;
}

/** Où en est le compte sur Discord. `kind` : le rôle qu'on attendrait (MEMBRE ou ANCIEN). */
export function discordLine(discord, kind = null) {
  if (!discord) return 'compte sans Discord';
  if (discord.inGuild === false) return 'pas sur le serveur de la guilde';
  if (discord.isMember) return 'rôle membre';
  if (discord.isFriend) return 'rôle ancien';
  if (kind === 'MEMBRE') return 'pas encore de rôle membre';
  return discord.inGuild ? 'sur le serveur, sans rôle' : 'présence sur le serveur inconnue';
}
