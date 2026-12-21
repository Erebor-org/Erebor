// La course d'orientation sur la page de l'événement (spec 12.2 § 5.1) : la vue publique et, pour
// un coureur, « Ma course », suivies en direct (5 s, ETag). Le jour J, avant le top départ, la page
// s'interroge aussi pour basculer d'elle-même au départ ; une fois la course terminée, elle s'arrête.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useLivePoll } from './useLivePoll';
import { course as courseApi } from '@/services/eventsApi';

const DAY_MOMENTS = ['REGISTRATION_CLOSED', 'LIVE', 'RESULTS_PENDING'];

/**
 * @param {() => object|null} getEvent le détail de l'événement (GET /events/{slug})
 */
export function useCourse(getEvent, { poll = useLivePoll } = {}) {
  const enabled = computed(() => {
    const e = getEvent();
    return Boolean(e) && e.type === 'ORIENTATION' && !['DRAFT', 'CANCELLED', 'POLL'].includes(e.moment);
  });
  const slug = computed(() => getEvent()?.slug ?? null);
  const live = ref(false);

  const pub = poll(() => (enabled.value ? `/events/${slug.value}/course` : null), live);
  const isRunner = computed(() => Boolean(pub.data.value?.me?.runnerId));
  const mine = poll(() => (enabled.value && isRunner.value ? `/events/${slug.value}/course/mine` : null), live);

  watch([() => pub.data.value?.state, () => getEvent()?.moment], ([state, moment]) => {
    live.value = state === 'RUNNING' || (state === 'PREP' && DAY_MOMENTS.includes(moment));
  }, { immediate: true });

  // Une fin vue dans le direct public : « Ma course » se relit une dernière fois.
  watch(() => pub.data.value?.state, (state, old) => {
    if (old === 'RUNNING' && state === 'FINISHED' && isRunner.value) mine.refresh(true);
  });

  const offset = computed(() => (mine.data.value ? mine.offset.value : pub.offset.value));

  // Les décomptes à la seconde, pendant la course seulement : l'heure du serveur, d'après le décalage.
  const clientNow = ref(Date.now());
  let ticker = null;
  watch(() => pub.data.value?.state === 'RUNNING', (running) => {
    clearInterval(ticker);
    ticker = running ? setInterval(() => { clientNow.value = Date.now(); }, 1000) : null;
  }, { immediate: true });
  onBeforeUnmount(() => clearInterval(ticker));
  const nowMs = computed(() => clientNow.value + offset.value);

  /** Une action du coureur : la réponse remplace « Ma course », le public se relit. */
  async function act(call) {
    const next = await call(slug.value);
    mine.set(next);
    pub.refresh(true);
    return next;
  }

  async function help(offer) {
    pub.set(await (offer ? courseApi.offerHelp(slug.value) : courseApi.withdrawHelp(slug.value)));
  }

  return {
    enabled,
    public: pub.data,
    mine: mine.data,
    offset,
    nowMs,
    loading: computed(() => pub.loading.value),
    error: computed(() => pub.error.value),
    code: (code) => act((s) => courseApi.code(s, code)),
    backup: () => act(courseApi.backup),
    zone: () => act(courseApi.zone),
    abandon: () => act(courseApi.abandon),
    help,
    refresh: () => Promise.all([pub.refresh(true), isRunner.value ? mine.refresh(true) : null]),
  };
}
