import { reactive } from 'vue';
import { me } from '@/services/profileApi';

// Listes de métiers en cours de saisie, une par personnage joué (lot 08).
// Chaque personnage enregistre sa liste complète (PUT …/jobs) ; un métier ajouté sans niveau
// reste à l'écran et ne part pas. Une liste identique à la dernière envoyée n'est pas renvoyée.
export const jobKey = (c) => `${c.type}:${c.id}`;

export function useJobLists(characters, saver) {
  const lists = reactive(Object.fromEntries(characters.map((c) => [jobKey(c), c.jobs.map((j) => ({ jobId: j.jobId, level: j.level }))])));
  const sent = Object.fromEntries(Object.entries(lists).map(([k, l]) => [k, JSON.stringify(l)]));

  const savedCount = (c) => (lists[jobKey(c)] || []).filter((r) => r.level !== null).length;

  function update(c, list) {
    const key = jobKey(c);
    lists[key] = list;
    const ready = list.filter((r) => r.level !== null).map((r) => ({ jobId: r.jobId, level: r.level }));
    const signature = JSON.stringify(ready);
    if (signature === sent[key]) return;
    sent[key] = signature;
    saver.queue(`jobs:${key}`, async () => {
      try {
        const result = await me.replaceJobs(c.type, c.id, ready);
        c.jobs = result.jobs;
      } catch (e) {
        delete sent[key]; // la prochaine modification renverra la liste
        throw e;
      }
    }, 500);
  }

  function toggle(c, job) {
    const list = lists[jobKey(c)];
    update(c, list.some((r) => r.jobId === job.id) ? list.filter((r) => r.jobId !== job.id) : [...list, { jobId: job.id, level: null }]);
  }

  return { lists, savedCount, update, toggle };
}
