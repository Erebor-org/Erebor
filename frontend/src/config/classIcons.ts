// Portraits de classe : une seule source, utils/classes.js (portrait officiel, sinon provisoire,
// sinon portrait générique grisé). Gardé pour les pages qui importent encore ce module.
import { CLASS_KEYS, classIcon } from '@/utils/classes';

export const classIcons: Record<string, string> = Object.fromEntries(CLASS_KEYS.map((k) => [k, classIcon(k)]));
export const getClassIcon = (cls: string): string => classIcon(cls);
