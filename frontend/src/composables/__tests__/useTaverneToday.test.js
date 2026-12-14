import { describe, expect, it, vi } from 'vitest';

const sample = () => ({
  sealed: false,
  games: [
    { game: 'DOFUSDLE', slug: 'dofusdle', label: 'Dofusdle', available: true, puzzles: [
      { level: 'NORMAL', ready: true, status: 'GAGNEE', score: 15, x2: true, renown: 30, maxRenown: 100 },
      { level: 'EXPERT', ready: true, status: null, score: null, x2: false, renown: null, maxRenown: 75 },
    ] },
    { game: 'EREBORDLE', slug: 'erebordle', label: 'Erebordle', available: true, puzzles: [
      { level: 'NORMAL', ready: true, status: null, score: null, x2: false, renown: null, maxRenown: 50 },
    ] },
    { game: 'SORTDLE', slug: 'sortdle', label: 'Sortdle', available: false, puzzles: [] },
  ],
});

vi.mock('@/services/taverneApi', () => ({ taverne: { today: vi.fn(async () => sample()) } }));

import { taverne } from '@/services/taverneApi';
import { useTaverneToday } from '../useTaverneToday';

describe('useTaverneToday', () => {
  it('charge une seule fois et additionne la Renommée gagnée et possible', async () => {
    const t = useTaverneToday();
    await Promise.all([t.load(), t.load()]);
    await t.load();
    expect(taverne.today).toHaveBeenCalledTimes(1);
    expect(t.puzzles.value.map((p) => `${p.game}:${p.level}`)).toEqual(['DOFUSDLE:NORMAL', 'DOFUSDLE:EXPERT', 'EREBORDLE:NORMAL']);
    expect([t.earned.value, t.possible.value]).toEqual([30, 225]);
  });

  it('reporte une partie qui avance, sans nouvel appel', () => {
    const t = useTaverneToday();
    t.patchDaily('DOFUSDLE', { level: 'EXPERT', status: 'EN_COURS', score: null, renown: null });
    expect(t.puzzles.value[1].status).toBe('EN_COURS');
    expect(t.earned.value).toBe(30);
    t.patchDaily('DOFUSDLE', { level: 'EXPERT', status: 'GAGNEE', score: 60, renown: 60 });
    expect(t.earned.value).toBe(90);
    expect(taverne.today).toHaveBeenCalledTimes(1);
  });

  it('scelle les classements pendant Erebordle, du jour ou libre', () => {
    const t = useTaverneToday();
    t.patchDaily('EREBORDLE', { level: 'NORMAL', status: 'EN_COURS' });
    expect(t.today.value.sealed).toBe(true);
    t.patchDaily('EREBORDLE', { level: 'NORMAL', status: 'PERDUE', score: 0, renown: 0 });
    expect(t.today.value.sealed).toBe(false);
    t.setFreeSeal(true);
    expect(t.today.value.sealed).toBeTruthy();
    t.setFreeSeal(false);
    expect(t.today.value.sealed).toBe(false);
  });
});
