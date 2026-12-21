// Le direct de la course d'orientation (spec 12.2 § 4) : une requête toutes les 5 s tant que
// `active` est vrai et que l'onglet est visible, avec l'ETag reçu (304 : rien n'a changé). Chaque
// réponse complète met à jour le décalage avec l'horloge du serveur : les décomptes partent de
// l'heure du serveur, jamais de celle du navigateur.
import { onBeforeUnmount, onMounted, ref, unref, watch } from 'vue';
import { live } from '@/services/eventsApi';
import { LIVE_MS, serverOffset } from '@/utils/eventsCourse';

/**
 * @param {import('vue').Ref<string|null>|(() => string|null)} path le chemin de l'API (null : rien à lire)
 * @param {import('vue').Ref<boolean>|(() => boolean)} active s'interroger en boucle
 */
export function useLivePoll(path, active, { fetcher = live, everyMs = LIVE_MS, onError = null } = {}) {
  const data = ref(null);
  const error = ref(null);
  const loading = ref(false);
  const offset = ref(0);
  let etag = null;
  let timer = null;
  let stopped = false;
  let current = null;

  const read = (src) => (typeof src === 'function' ? src() : unref(src));

  /** Lire maintenant ; `fresh` : sans ETag (après une action, la réponse est neuve). */
  async function refresh(fresh = false) {
    const p = read(path);
    if (!p) return;
    if (p !== current) {
      current = p;
      etag = null;
    }
    loading.value = data.value === null;
    try {
      const r = await fetcher(p, fresh ? null : etag);
      if (p !== current) return; // la page a changé de chemin entre-temps
      error.value = null;
      if (r.status !== 304 && r.data) {
        data.value = r.data;
        offset.value = serverOffset(r.data.serverNow);
      }
      etag = r.etag ?? (r.status === 304 ? etag : null);
    } catch (e) {
      error.value = e;
      onError?.(e);
    } finally {
      loading.value = false;
    }
  }

  function schedule() {
    clearTimeout(timer);
    timer = null;
    if (stopped || !read(active) || (typeof document !== 'undefined' && document.hidden)) return;
    timer = setTimeout(async () => {
      await refresh();
      schedule();
    }, everyMs);
  }

  /** Remplacer les données (la réponse d'une action) ; l'ETag suivant sera redemandé. */
  function set(value) {
    if (!value) return;
    data.value = value;
    offset.value = serverOffset(value.serverNow);
    etag = null;
    schedule();
  }

  const onVisibility = () => {
    if (!document.hidden && read(active)) refresh().then(schedule);
    else schedule();
  };

  watch(() => read(path), (p, old) => {
    if (p !== old) {
      data.value = null;
      refresh(true).then(schedule);
    }
  });
  watch(() => read(active), schedule);
  onMounted(() => {
    document.addEventListener('visibilitychange', onVisibility);
    refresh(true).then(schedule);
  });
  onBeforeUnmount(() => {
    stopped = true;
    clearTimeout(timer);
    document.removeEventListener('visibilitychange', onVisibility);
  });

  return { data, error, loading, offset, refresh, set };
}
