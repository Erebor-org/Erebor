// Portraits de classe : une seule source, utils/classes.js (portrait du jeu, sinon portrait du
// dépôt, sinon portrait générique grisé). Gardé pour les pages qui importent encore ce module.
import { CLASS_KEYS, classIcon } from '@/utils/classes';

type Who = { id?: number | string; sex?: number | null } | null | undefined;

export const classIcons: Record<string, string> = Object.fromEntries(CLASS_KEYS.map((k) => [k, classIcon(k)]));
export const getClassIcon = (cls: string, who: Who = null): string => classIcon(cls, who);
