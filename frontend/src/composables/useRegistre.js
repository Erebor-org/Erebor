import { computed, ref, shallowRef } from 'vue';
import { useAuthStore } from '@/stores/authStore';
import { classicRanks } from '@/utils/seniority';
import { buildMember } from '@/utils/registre';
import { fetchCharacters, fetchGhostTotals, fetchRanks, fetchWarningCounts } from '@/services/registreApi';

// Données du registre : personnages (avec mules), rangs, et selon le rôle les compteurs
// d'avertissements (SUPER_ADMIN) et de signalements fantôme (ADMIN). Les rôles sont relus
// sur le serveur au chargement (la copie du localStorage peut être périmée).
const has = (roles, list) => list.some((r) => roles.includes(r));

export function useRegistre() {
  const auth = useAuthStore();
  const roles = computed(() => auth.user?.roles || []);
  const canManage = computed(() => has(roles.value, ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS']));
  const canViewWarnings = computed(() => has(roles.value, ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS']));
  const canSeeGhosts = canManage;

  const raw = shallowRef([]);
  const ranks = shallowRef([]);
  const warnings = shallowRef(null);
  const ghosts = shallowRef(null);
  const loading = ref(true);
  const error = ref('');

  const tiers = computed(() => classicRanks(ranks.value));
  const members = computed(() => {
    const counts = { warnings: warnings.value, ghosts: ghosts.value };
    const today = new Date();
    return raw.value.map((c) => buildMember(c, tiers.value, counts, today));
  });
  const active = computed(() => members.value.filter((m) => !m.isArchived));
  const archived = computed(() => members.value.filter((m) => m.isArchived));
  const rankOrder = computed(() => ranks.value.map((r) => r.name));

  async function load() {
    loading.value = true;
    error.value = '';
    try { await auth.syncRoles?.(); } catch { /* rôles du localStorage en repli */ }
    const optional = (ok, call, target) => (ok ? call().then((v) => { target.value = v; }).catch(() => { target.value = null; }) : Promise.resolve());
    try {
      const [chars, rk] = await Promise.all([fetchCharacters(), fetchRanks(),
        optional(canViewWarnings.value, fetchWarningCounts, warnings),
        optional(canSeeGhosts.value, fetchGhostTotals, ghosts)]);
      raw.value = chars || [];
      ranks.value = rk || [];
    } catch {
      error.value = 'Impossible de charger le registre.';
    } finally {
      loading.value = false;
    }
  }

  return { members, active, archived, ranks, tiers, rankOrder, loading, error, load, canManage, canViewWarnings, canSeeGhosts };
}
