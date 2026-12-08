import { computed, reactive, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { DEFAULT_FILTERS, filterChips, filterMembers, sortMembers } from '@/utils/registre';

// État des filtres du registre et liste filtrée, partagée par les cartes, le tableau, la
// fiche (précédente / suivante) et la salle 3D. Le palier suit ?anciennete= dans l'URL,
// dans les deux sens (lien « Voir les Gardiens dans le registre » de la montagne).
export function useRegistreFilters({ active, tiers, rankOrder }) {
  const route = useRoute();
  const router = useRouter();
  const filters = reactive({ ...DEFAULT_FILTERS });

  const filtered = computed(() => sortMembers(filterMembers(active.value, filters), filters.sort, filters.reverse, rankOrder.value));
  const chips = computed(() => filterChips(filters));

  const clear = (keys) => keys.forEach((k) => { filters[k] = DEFAULT_FILTERS[k]; });
  const clearAll = () => Object.assign(filters, { ...DEFAULT_FILTERS, sort: filters.sort });
  /** Un clic sur un palier le filtre, un second clic retire le filtre. */
  const toggleTier = (name) => { filters.tier = filters.tier === name ? '' : name; };
  const toggleClass = (key) => { filters.cls = filters.cls === key ? '' : key; };

  // URL → filtre (casse libre : « gardien » devient « Gardien » une fois les rangs connus)
  const fromUrl = () => {
    const wanted = typeof route.query.anciennete === 'string' ? route.query.anciennete : '';
    const match = tiers.value.find((t) => t.name.toLowerCase() === wanted.toLowerCase());
    const value = match ? match.name : wanted;
    if (value !== filters.tier) filters.tier = value;
  };
  watch(() => route.query.anciennete, fromUrl, { immediate: true });
  watch(tiers, fromUrl);
  // Filtre → URL
  watch(() => filters.tier, (value) => {
    if ((route.query.anciennete || '') === value) return;
    const query = { ...route.query };
    if (value) query.anciennete = value;
    else delete query.anciennete;
    router.replace({ query });
  });

  return { filters, filtered, chips, clear, clearAll, toggleTier, toggleClass };
}
