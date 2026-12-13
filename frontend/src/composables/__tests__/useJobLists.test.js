import { describe, expect, it, vi, beforeEach } from 'vitest';

vi.mock('@/services/profileApi', () => ({
  me: { replaceJobs: vi.fn() },
}));

import { me } from '@/services/profileApi';
import { useJobLists } from '../useJobLists';

// Un enregistreur minimal : garde la dernière tâche par clé, comme useSaver.
function fakeSaver() {
  const tasks = new Map();
  return {
    tasks,
    queue: (key, task) => tasks.set(key, task),
    run: async () => {
      const all = [...tasks.values()];
      tasks.clear();
      for (const t of all) await t();
    },
  };
}

const character = () => ({ type: 'character', id: 10, jobs: [{ jobId: 11, level: 180 }] });

describe('useJobLists', () => {
  beforeEach(() => me.replaceJobs.mockReset());

  it('n\'envoie pas un métier ajouté sans niveau', () => {
    const c = character();
    const saver = fakeSaver();
    const { toggle, lists } = useJobLists([c], saver);
    toggle(c, { id: 65 });
    expect(lists['character:10']).toHaveLength(2);
    expect(saver.tasks.size).toBe(0);
  });

  it('envoie la liste complète dès qu\'un niveau est saisi', async () => {
    const c = character();
    const saver = fakeSaver();
    me.replaceJobs.mockResolvedValue({ jobs: [{ jobId: 65, level: 200 }, { jobId: 11, level: 180 }] });
    const { update } = useJobLists([c], saver);
    update(c, [{ jobId: 11, level: 180 }, { jobId: 65, level: 200 }]);
    await saver.run();
    expect(me.replaceJobs).toHaveBeenCalledWith('character', 10, [{ jobId: 11, level: 180 }, { jobId: 65, level: 200 }]);
    expect(c.jobs).toHaveLength(2);
  });

  it('renvoie la liste après un échec, même identique', async () => {
    const c = character();
    const saver = fakeSaver();
    me.replaceJobs.mockRejectedValueOnce(new Error('panne'));
    const { update } = useJobLists([c], saver);
    const list = [{ jobId: 11, level: 190 }];
    update(c, list);
    await expect(saver.run()).rejects.toThrow('panne');
    update(c, list);
    expect(saver.tasks.size).toBe(1);
  });
});
