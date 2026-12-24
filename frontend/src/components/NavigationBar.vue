<script setup>
  import { useAuthStore } from '@/stores/authStore';
  import { computed, nextTick, ref, watch, onMounted, onBeforeUnmount } from 'vue';
  import { useRouter, useRoute } from 'vue-router';
  import ThemeToggle from './ThemeToggle.vue';
  import NotificationBell from './entraide/NotificationBell.vue';
  import StatusIcon from './royaume/StatusIcon.vue';
  import { statusOf } from '@/utils/memberStatus';
  import { useThemeStore } from '@/stores/themeStore';
  import { navFor, isSectionActive, isStaff, matchesPath } from '@/utils/navigation';
  import { fetchToolCounts } from '@/services/registreApi';
  import profile_icon from '@/assets/profile_icon.png';
  // Logo d'Erebor affiché en 46 px, net sur écran haute densité (1x, 2x, 3x)
  import logo46 from '@/assets/logo/logo-erebor-46.png';
  import logo92 from '@/assets/logo/logo-erebor-92.png';
  import logo138 from '@/assets/logo/logo-erebor-138.png';
  const logoSrcset = `${logo46} 1x, ${logo92} 2x, ${logo138} 3x`;

  import { getClassIcon } from '@/config/classIcons';

  const authStore = useAuthStore();
  const themeStore = useThemeStore();
  const router = useRouter();
  const route = useRoute();
  const isMobileMenuOpen = ref(false);
  const showScrollToTop = ref(false);

  const user = computed(() => authStore.user);
  // Un compte sans membre actif (correctif des accès) voit la barre d'un visiteur : ni rubriques, ni
  // cloche, ni profil. Sa seule page a le bouton « Se déconnecter ». Lot 16 : un ami ou un voyageur à
  // qui le site est ouvert a son menu court et son profil, sans la cloche (elle est de la guilde).
  const isLoggedIn = computed(() => authStore.token !== null && (authStore.isMember || authStore.isGuest));
  const status = computed(() => (authStore.isMember ? 'MEMBRE' : user.value?.status?.key ?? 'VOYAGEUR'));
  const roles = computed(() => user.value?.roles || []);

  // Private Guild Wars 2 section, not part of the role hierarchy
  const isDams = computed(() => roles.value.includes('ROLE_DAMS'));

  // Rubriques de la barre (spec 06) : une seule source, utils/navigation.js, pour le bureau et le
  // mobile. Le serveur reste seul juge des droits : on ne fait que masquer.
  // Pendant une partie d'Erebordle, Membres est grisé (le serveur scelle le registre : lot 10).
  const sections = computed(() => (isLoggedIn.value ? navFor(roles.value, { sealed: Boolean(user.value?.sealed), status: status.value }) : []));
  const LOCKED_HINT = 'Scellé le temps de ta partie d’Erebordle';
  const isActive = (section) => isSectionActive(section, route.path);
  const isItemActive = (item) => matchesPath(item.to, route.path);
  const sectionTitle = (section) => (section.key === 'gw2' ? 'Guild Wars 2' : section.label);

  // Un seul menu ouvert à la fois : la clé de la rubrique, 'bell' ou 'profile'.
  const openMenu = ref(null);

  function toggleMenu(key) {
    openMenu.value = openMenu.value === key ? null : key;
    if (openMenu.value === 'tools') loadCounts();
  }

  function closeMenus() {
    openMenu.value = null;
  }

  // Compteurs des outils du registre (GET /registre/outils/resume, filtré par rôle côté serveur),
  // relus à chaque ouverture du menu. Facultatifs : sans eux, le menu reste utilisable.
  const counts = ref({});
  async function loadCounts() {
    if (!isStaff(roles.value)) return;
    try {
      counts.value = (await fetchToolCounts()) || {};
    } catch {
      counts.value = {};
    }
  }
  const countOf = (item) => (item.countKey && Number.isFinite(counts.value[item.countKey]) ? counts.value[item.countKey] : null);

  // Fermer au clic à côté, et avec Échap (le focus revient au bouton du menu).
  function handleClickOutside(event) {
    if (openMenu.value && !event.target.closest(`[data-nav-menu="${openMenu.value}"]`)) closeMenus();
  }
  function handleKeydown(event) {
    if (event.key !== 'Escape') return;
    if (openMenu.value) {
      const button = document.getElementById(`nav-btn-${openMenu.value}`);
      closeMenus();
      button?.focus();
    } else if (isMobileMenuOpen.value) {
      isMobileMenuOpen.value = false;
      document.getElementById('nav-mobile-toggle')?.focus();
    }
  }
  onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleKeydown);
  });
  onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
    document.removeEventListener('keydown', handleKeydown);
  });

  // Changer de page referme les menus.
  watch(() => route.fullPath, () => {
    closeMenus();
    isMobileMenuOpen.value = false;
  });

  const logout = () => {
    authStore.logout();
    router.push('/');
  };

  // Thème, dans le menu du profil pour un compte connecté (dans la barre pour un visiteur)
  const themeIndex = computed(() => Math.max(0, themeStore.themes.findIndex((t) => t.id === themeStore.currentTheme)));
  const currentTheme = computed(() => themeStore.themes[themeIndex.value]);
  const nextTheme = computed(() => themeStore.themes[(themeIndex.value + 1) % themeStore.themes.length]);

  // Get character icon if user has a character
  // Rang affiché sous le pseudo (rang enregistré : rang de fonction ou d'ancienneté)
  const rankName = computed(() => user.value?.character?.rank?.name || '');

  const characterIcon = computed(() => {
    if (user.value?.character?.class) {
      return getClassIcon(user.value.character.class, user.value.character);
    }
    return profile_icon;
  });

  const toggleMobileMenu = () => {
    isMobileMenuOpen.value = !isMobileMenuOpen.value;
    if (isMobileMenuOpen.value) loadCounts();
  };

  // La barre s'ajuste à la place qu'elle a (les rubriques varient selon les rôles) : d'abord
  // resserrée (espaces, lettrage, nom du profil masqué), puis sans le nom « Erebor », enfin le menu
  // repliable, comme sur mobile. Mesuré avant l'affichage : aucun saut visible.
  const navRow = ref(null);
  const fit = ref(0);
  let fitFrame = 0;
  async function adjustFit() {
    const row = navRow.value;
    if (!row || window.innerWidth < 1024) {
      fit.value = 0;
      return;
    }
    // Trop plein : il reste moins de 32 px entre les trois blocs (marque, rubriques, profil).
    const cramped = () => row.clientWidth - [...row.children].reduce((sum, el) => sum + el.getBoundingClientRect().width, 0) < 32;
    fit.value = 0;
    await nextTick();
    while (fit.value < 3 && cramped()) {
      fit.value += 1;
      await nextTick();
    }
  }
  const scheduleFit = () => {
    cancelAnimationFrame(fitFrame);
    fitFrame = requestAnimationFrame(adjustFit);
  };
  let fitObserver = null;
  onMounted(() => {
    if (typeof ResizeObserver !== 'undefined' && navRow.value) {
      fitObserver = new ResizeObserver(scheduleFit);
      fitObserver.observe(navRow.value);
    }
    document.fonts?.ready?.then(scheduleFit);
    scheduleFit();
  });
  onBeforeUnmount(() => {
    fitObserver?.disconnect();
    cancelAnimationFrame(fitFrame);
  });
  watch(() => [sections.value.length, user.value?.character?.pseudo, rankName.value], scheduleFit);
  watch(fit, (level) => { if (level < 3 && window.innerWidth >= 1024) isMobileMenuOpen.value = false; });

  const handleScroll = () => {
    showScrollToTop.value = window.scrollY > 100;
  };
  onMounted(() => {
    window.addEventListener('scroll', handleScroll);
  });
  onBeforeUnmount(() => {
    window.removeEventListener('scroll', handleScroll);
  });
  const scrollToTop = () => {
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };
</script>

<template>
  <nav class="nav-glass" :class="fit ? `nav-fit-${fit}` : ''" aria-label="Navigation principale">
    <!-- Main Navigation Container -->
    <div class="nav-inner">
      <div ref="navRow" class="flex items-center justify-between h-16">
        <!-- Left Section - Logo & Brand -->
        <RouterLink
          v-if="isLoggedIn"
          to="/accueil"
          class="brand"
          aria-label="Erebor, accueil"
        >
          <img class="brand-emblem" :src="logo46" :srcset="logoSrcset" width="46" height="46" alt="" />
          <span class="brand-name">Erebor</span>
        </RouterLink>
        <div
          v-else
          class="brand"
        >
          <img class="brand-emblem" :src="logo46" :srcset="logoSrcset" width="46" height="46" alt="" />
          <span class="brand-name">Erebor</span>
        </div>

        <!-- Center Section - Navigation Links (Desktop), depuis utils/navigation.js -->
        <!-- The GW2 menu (ROLE_DAMS only) adds an entry: tighter spacing so the bar still fits at 1024px -->
        <div class="nav-links hidden lg:flex items-center" :class="isDams ? 'gap-3 xl:gap-6' : 'gap-4 xl:gap-7'">
          <template v-for="section in sections" :key="section.key">
            <span
              v-if="section.locked"
              class="nav-link nav-link-locked"
              role="link"
              aria-disabled="true"
              :title="LOCKED_HINT"
              :aria-label="`${section.label} : ${LOCKED_HINT}`"
            >
              <svg class="nav-lock" viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1" fill="none" stroke="currentColor" stroke-width="1.5" /><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
              {{ section.label }}
            </span>
            <RouterLink
              v-else-if="!section.groups"
              :to="section.to"
              class="nav-link"
              :class="{ 'nav-link-active': isActive(section) }"
              :aria-current="isActive(section) ? 'page' : undefined"
            >
              {{ section.label }}
            </RouterLink>

            <div v-else class="relative" :data-nav-menu="section.key">
              <button
                :id="`nav-btn-${section.key}`"
                class="nav-link flex items-center gap-1 whitespace-nowrap"
                :class="{ 'nav-link-active': isActive(section) }"
                :title="section.key === 'gw2' ? 'Guild Wars 2' : undefined"
                :aria-expanded="openMenu === section.key"
                :aria-controls="`nav-menu-${section.key}`"
                aria-haspopup="true"
                type="button"
                @click="toggleMenu(section.key)"
              >
                {{ section.label }}
                <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
              </button>
              <div
                v-if="openMenu === section.key"
                :id="`nav-menu-${section.key}`"
                class="dropdown-glass absolute left-0 mt-3 z-50"
                :class="section.key === 'tools' ? 'w-72' : 'w-56'"
              >
                <template v-for="(group, gi) in section.groups" :key="gi">
                  <div v-if="gi > 0" class="dropdown-divider"></div>
                  <p v-if="group.title" class="dropdown-title">{{ group.title }}</p>
                  <RouterLink
                    v-for="item in group.items"
                    :key="item.key"
                    :to="item.to"
                    class="dropdown-link dropdown-item"
                    :class="{ 'dropdown-link-active': isItemActive(item) }"
                    :aria-current="isItemActive(item) ? 'page' : undefined"
                    @click="closeMenus"
                  >
                    <span class="dropdown-item-label">{{ item.label }}</span>
                    <span v-if="item.beta" class="beta-tag">Bêta</span>
                    <span v-if="countOf(item) !== null" class="dropdown-count">{{ countOf(item) }}</span>
                  </RouterLink>
                </template>
              </div>
            </div>
          </template>
        </div>

        <!-- Right Section - User Menu & Auth -->
        <div class="flex items-center gap-3">

          <!-- Not Logged In : le thème reste dans la barre -->
          <div v-if="!isLoggedIn" class="flex items-center gap-3">
            <ThemeToggle />
            <RouterLink
              v-if="!authStore.token"
              to="/inscription"
              class="nav-cta"
            >
              S'inscrire
            </RouterLink>
          </div>

          <!-- Cloche de l'entraide (lot 09), aussi dans la barre mobile -->
          <div v-if="isLoggedIn && authStore.isMember" data-nav-menu="bell">
            <NotificationBell :open="openMenu === 'bell'" @toggle="toggleMenu('bell')" @close="closeMenus" />
          </div>

          <!-- Logged In User -->
          <div v-if="isLoggedIn" class="relative" data-nav-menu="profile">
            <button
              id="nav-btn-profile"
              class="profile-pill"
              aria-label="Menu du profil"
              aria-controls="nav-menu-profile"
              :aria-expanded="openMenu === 'profile'"
              aria-haspopup="true"
              type="button"
              @click="toggleMenu('profile')"
            >
              <span class="profile-avatar" :class="`profile-avatar--${statusOf(status).tone}`">
                <img :src="characterIcon" alt="" />
              </span>
              <span class="profile-text hidden md:flex" :class="{ 'lg:hidden xl:flex': isDams }">
                <span class="profile-name">{{ user?.character?.pseudo || user?.username }}</span>
                <span v-if="!authStore.isMember" class="profile-rank profile-status" :class="`profile-status--${statusOf(status).tone}`"><StatusIcon :status="status" :size="14" />{{ statusOf(status).short }}</span>
                <span v-else-if="rankName" class="profile-rank">{{ rankName }}</span>
              </span>
              <svg class="hidden md:block w-4 h-4 profile-caret" :class="{ 'lg:hidden xl:block': isDams }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div
              v-if="openMenu === 'profile'"
              id="nav-menu-profile"
              class="dropdown-glass absolute right-0 mt-3 w-60 z-50"
            >
              <RouterLink
                to="/profil"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/profil' }"
                :aria-current="route.path === '/profil' ? 'page' : undefined"
                @click="closeMenus"
              >
                Mon profil
              </RouterLink>
              <!-- Le menu reste ouvert : on voit le thème changer -->
              <button
                type="button"
                class="dropdown-link dropdown-item w-full text-left"
                :aria-label="`Thème : ${currentTheme.label}. Passer au thème ${nextTheme.label}`"
                @click="themeStore.toggleTheme"
              >
                <span class="dropdown-item-label">Thème</span>
                <span class="dropdown-meta">{{ currentTheme.label }}</span>
              </button>
              <div class="dropdown-divider"></div>
              <button
                @click="closeMenus(); logout();"
                class="dropdown-link dropdown-link-danger w-full text-left"
                type="button"
              >
                Déconnexion
              </button>
            </div>
          </div>

          <!-- Mobile Menu Button -->
          <button
            v-if="isLoggedIn"
            id="nav-mobile-toggle"
            @click="toggleMobileMenu"
            class="mobile-toggle lg:hidden"
            type="button"
            aria-controls="nav-mobile-menu"
            :aria-expanded="isMobileMenuOpen"
            :aria-label="isMobileMenuOpen ? 'Fermer le menu' : 'Ouvrir le menu'"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
              <path v-if="!isMobileMenuOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
              <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </div>
    </div>

    <!-- Mobile Menu : les mêmes rubriques, une section par menu -->
    <div
      v-if="isMobileMenuOpen && isLoggedIn"
      id="nav-mobile-menu"
      class="mobile-menu lg:hidden"
    >
      <div class="px-4 py-5">
        <template v-for="section in sections" :key="section.key">
          <span v-if="section.locked" class="mobile-nav-link nav-link-locked" role="link" aria-disabled="true">
            <svg class="nav-lock" viewBox="0 0 16 16" aria-hidden="true"><rect x="3" y="7" width="10" height="7" rx="1" fill="none" stroke="currentColor" stroke-width="1.5" /><path d="M5.5 7V5a2.5 2.5 0 0 1 5 0v2" fill="none" stroke="currentColor" stroke-width="1.5" /></svg>
            {{ section.label }} <span class="nav-locked-hint">· {{ LOCKED_HINT }}</span>
          </span>
          <RouterLink
            v-else-if="!section.groups"
            :to="section.to"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': isActive(section) }"
            :aria-current="isActive(section) ? 'page' : undefined"
          >
            {{ section.label }}
          </RouterLink>
          <div v-else class="mobile-group">
            <div class="mobile-group-title">{{ sectionTitle(section) }}</div>
            <template v-for="(group, gi) in section.groups" :key="gi">
              <div v-if="group.title" class="mobile-subgroup-title">{{ group.title }}</div>
              <RouterLink
                v-for="item in group.items"
                :key="item.key"
                :to="item.to"
                class="mobile-nav-link dropdown-item"
                :class="{ 'mobile-nav-link-active': isItemActive(item) }"
                :aria-current="isItemActive(item) ? 'page' : undefined"
              >
                <span class="dropdown-item-label">{{ item.label }}</span>
                <span v-if="item.beta" class="beta-tag">Bêta</span>
                <span v-if="countOf(item) !== null" class="dropdown-count">{{ countOf(item) }}</span>
              </RouterLink>
            </template>
          </div>
        </template>

        <div class="mobile-group">
          <div class="mobile-group-title">Mon compte</div>
          <RouterLink
            to="/profil"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': route.path === '/profil' }"
          >
            Mon profil
          </RouterLink>
          <button
            type="button"
            class="mobile-nav-link dropdown-item w-full text-left"
            :aria-label="`Thème : ${currentTheme.label}. Passer au thème ${nextTheme.label}`"
            @click="themeStore.toggleTheme"
          >
            <span class="dropdown-item-label">Thème</span>
            <span class="dropdown-meta">{{ currentTheme.label }}</span>
          </button>
          <button
            @click="isMobileMenuOpen = false; logout();"
            class="mobile-nav-link nav-link-danger w-full text-left"
            type="button"
          >
            Déconnexion
          </button>
        </div>
      </div>
    </div>
    <button
      v-if="showScrollToTop"
      @click="scrollToTop"
      class="scroll-top"
      title="Remonter en haut de la page"
      aria-label="Remonter en haut de la page"
    >
      <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18" />
      </svg>
    </button>
  </nav>
</template>

<style scoped>
/* En-tête du thème « Royaume » (docs/design/composants.md, AppHeader).
   Fond plein (pas de backdrop-filter : il ferait des enfants position:fixed
   des enfants de la barre, cf. le bouton « remonter »). */
.nav-glass {
  position: relative;
  z-index: 30; /* menus au-dessus du contenu des pages */
  background-color: rgba(var(--bg-rgb), 0.94);
  border-bottom: 1px solid var(--er-line-soft);
  font-family: var(--er-font-display);
}

.nav-inner {
  max-width: 1340px;
  margin: 0 auto;
  padding: 0 1rem;
}
@media (min-width: 768px) {
  .nav-inner { padding: 0 2.5rem; }
}
.nav-inner > div {
  height: 4rem;
}

/* Marque : emblème montagne + couronne, nom en Cinzel */
.brand {
  display: inline-flex;
  align-items: center;
  gap: 0.75rem;
  color: var(--er-gold);
  text-decoration: none;
}
.brand-emblem {
  width: 46px;
  height: 46px;
  flex-shrink: 0;
  object-fit: contain;
}
.brand-name {
  display: none;
  font-family: var(--er-font-display);
  font-weight: 600;
  font-size: 22px;
  letter-spacing: 0.18em;
  text-transform: uppercase;
  color: var(--er-text);
}
@media (min-width: 768px) {
  .brand-name { display: inline; }
}
a.brand:hover .brand-name { color: var(--er-gold-pale); }
a.brand:focus-visible { outline: 2px solid var(--ring); outline-offset: 4px; }

/* Liens de navigation : Cinzel 14 px, actif en or clair souligné d'or */
.nav-link {
  position: relative;
  display: inline-flex;
  align-items: center;
  padding: 0.5rem 0.15rem;
  font-family: var(--er-font-display);
  font-size: 14px;
  font-weight: 500;
  letter-spacing: 0.08em;
  color: var(--er-text-soft);
  background: none;
  border: 0;
  cursor: pointer;
  white-space: nowrap;
}
.nav-link::after {
  content: '';
  position: absolute;
  left: 0;
  right: 0;
  bottom: 0;
  height: 2px;
  background-color: var(--er-gold);
  transform: scaleX(0);
  transition: transform 0.25s;
}
.nav-link:hover {
  color: var(--er-gold-light);
}
.nav-link-active {
  color: var(--er-gold-light);
}
.nav-link-active::after {
  transform: scaleX(1);
}
.nav-link:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 4px;
}

/* Menus déroulants : panneau taillé (rayon 0), coins dorés */
.dropdown-glass {
  background-color: var(--er-panel);
  border: 1px solid var(--er-line);
  box-shadow: var(--er-shadow-panel);
  padding: 0.35rem;
}
.dropdown-glass::before,
.dropdown-glass::after {
  content: '';
  position: absolute;
  width: 12px;
  height: 12px;
  border-color: var(--er-gold);
  border-style: solid;
  pointer-events: none;
}
.dropdown-glass::before {
  top: -1px;
  left: -1px;
  border-width: 2px 0 0 2px;
}
.dropdown-glass::after {
  bottom: -1px;
  right: -1px;
  border-width: 0 2px 2px 0;
}

.dropdown-link {
  display: block;
  padding: 0.7rem 0.9rem;
  font-family: var(--er-font-body);
  font-size: 15px;
  color: var(--er-text-soft);
  background: none;
  border: 0;
  cursor: pointer;
}
.dropdown-link:hover,
.dropdown-link:focus-visible {
  color: var(--er-gold-pale);
  background-color: var(--er-panel-2);
  outline: none;
}
.dropdown-link-active {
  color: var(--er-gold-light);
  box-shadow: inset 2px 0 0 var(--er-gold);
}
.dropdown-link.dropdown-link-danger {
  color: var(--error);
}

.dropdown-divider {
  height: 1px;
  margin: 0.35rem 0.5rem;
  background-color: var(--er-line-soft);
}

/* Bouton « S'inscrire » (style ButtonRoyal primary) */
.nav-cta {
  display: inline-flex;
  align-items: center;
  min-height: 2.75rem;
  padding: 0 1.25rem;
  font-family: var(--er-font-display);
  font-weight: 700;
  font-size: 14px;
  letter-spacing: 0.06em;
  color: var(--er-on-gold);
  background-color: var(--er-gold);
  border: 1px solid var(--er-gold);
}
.nav-cta:hover {
  background-color: var(--er-gold-light);
}
.nav-cta:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 3px;
}

/* Profil : avatar rond cerclé d'or, pseudo et rang en or */
.profile-pill {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  min-height: 2.75rem;
  padding: 0.15rem 0.25rem;
  background: none;
  border: 1px solid transparent;
  cursor: pointer;
}
.profile-pill:hover {
  border-color: var(--er-line);
}
.profile-pill:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.profile-avatar {
  width: 2.5rem;
  height: 2.5rem;
  flex-shrink: 0;
  border-radius: 9999px;
  border: 2px solid var(--er-gold);
  background-color: var(--er-red);
  overflow: hidden;
}
.profile-avatar.profile-avatar--silver { border-color: var(--er-medal-silver); }
.profile-avatar.profile-avatar--bronze { border-color: var(--er-medal-bronze); }
.profile-status { display: inline-flex; align-items: center; gap: 4px; }
.profile-status.profile-status--silver { color: var(--er-medal-silver); }
.profile-status.profile-status--bronze { color: var(--er-medal-bronze); }
.profile-avatar img {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.profile-text {
  flex-direction: column;
  align-items: flex-start;
  line-height: 1.15;
  font-family: var(--er-font-body);
  text-align: left;
}
.profile-name {
  font-weight: 700;
  font-size: 15px;
  color: var(--er-text);
}
.profile-rank {
  font-size: 13px;
  color: var(--er-gold-light);
}
.profile-caret {
  color: var(--er-muted);
}

/* Menu mobile */
.mobile-toggle {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 2.75rem;
  height: 2.75rem;
  color: var(--er-gold-light);
  background: transparent;
  border: 1px solid var(--er-line);
}
@media (min-width: 1024px) {
  .mobile-toggle { display: none; }
}
/* La barre trop pleine (voir adjustFit) : resserrée, puis sans le nom, puis repliée. */
.nav-glass.nav-fit-1 .nav-links,
.nav-glass.nav-fit-2 .nav-links { gap: 12px; }
.nav-glass.nav-fit-1 .nav-link,
.nav-glass.nav-fit-2 .nav-link { letter-spacing: 0.04em; }
.nav-glass.nav-fit-1 .profile-text,
.nav-glass.nav-fit-2 .profile-text,
.nav-glass.nav-fit-1 .profile-caret,
.nav-glass.nav-fit-2 .profile-caret { display: none; }
.nav-glass.nav-fit-2 .brand-name { display: none; }
.nav-glass.nav-fit-3 .nav-links { display: none; }
.nav-glass.nav-fit-3 .mobile-toggle { display: inline-flex; }
.nav-glass.nav-fit-3 .mobile-menu { display: block; }
.mobile-toggle:focus-visible {
  outline: 2px solid var(--ring);
  outline-offset: 2px;
}
.mobile-menu {
  background-color: var(--er-panel);
  border-top: 1px solid var(--er-line-soft);
  border-bottom: 1px solid var(--er-line);
  box-shadow: var(--er-shadow-panel);
}
.mobile-group-title {
  margin: 0.5rem 0 0.25rem;
  padding: 0 1rem;
  font-family: var(--er-font-display);
  font-size: 12px;
  font-weight: 500;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: var(--er-gold-light);
}
/* Membres scellé pendant une partie d'Erebordle (lot 10) : grisé, avec un cadenas */
.nav-link-locked { gap: 6px; color: var(--er-faint); cursor: not-allowed; }
.nav-link-locked::after { display: none; }
.nav-lock { width: 13px; height: 13px; flex: none; }
.mobile-nav-link.nav-link-locked { display: flex; align-items: center; }
.nav-locked-hint { font-family: var(--er-font-body); font-size: 13px; letter-spacing: 0; }
.mobile-nav-link {
  display: block;
  padding: 0.75rem 1rem;
  font-family: var(--er-font-display);
  font-size: 15px;
  letter-spacing: 0.06em;
  color: var(--er-text-soft);
}
.mobile-nav-link:hover {
  color: var(--er-gold-pale);
  background-color: var(--er-panel-2);
}
.mobile-nav-link-active {
  color: var(--er-gold-light);
  box-shadow: inset 2px 0 0 var(--er-gold);
  background-color: var(--er-panel-2);
}
.mobile-nav-link.nav-link-danger {
  color: var(--error);
}

/* Étiquette "Bêta" : discrète, ne doit pas rivaliser avec le libellé du lien */
.beta-tag {
  display: inline-flex;
  align-items: center;
  padding: 0.05rem 0.4rem;
  border: 1px solid var(--er-line);
  color: var(--er-gold-light);
  font-family: var(--er-font-body);
  font-size: 0.62rem;
  font-weight: 700;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  line-height: 1.4;
  white-space: nowrap;
}

/* Bouton « remonter » */
.scroll-top {
  position: fixed;
  right: 2rem;
  bottom: 2rem;
  z-index: 9999;
  width: 3.25rem;
  height: 3.25rem;
  display: flex;
  align-items: center;
  justify-content: center;
  color: var(--er-on-gold);
  background-color: var(--er-gold);
  border: 1px solid var(--er-gold-light);
  box-shadow: var(--er-shadow-panel);
}

/* Barre de défilement (navigateurs WebKit) */
::-webkit-scrollbar {
  width: 8px;
}
::-webkit-scrollbar-track {
  background-color: var(--bg-muted);
}
::-webkit-scrollbar-thumb {
  background-color: var(--border);
  border-radius: 9999px;
}
::-webkit-scrollbar-thumb:hover {
  background-color: var(--text-muted);
}

/* Entrée de menu avec badge ou compteur (spec 06) : libellé à gauche, compteur à droite */
.dropdown-item {
  display: flex;
  align-items: center;
  gap: 0.5rem;
}
.dropdown-item-label {
  flex: 1 1 auto;
  min-width: 0;
}
.dropdown-count {
  min-width: 1.6rem;
  padding: 0.05rem 0.4rem;
  font-family: var(--er-font-body);
  font-size: 12px;
  font-weight: 700;
  text-align: center;
  color: var(--er-gold-light);
  border: 1px solid var(--er-line);
  background-color: var(--er-panel-2);
  font-variant-numeric: tabular-nums;
}
.dropdown-meta {
  font-size: 13px;
  color: var(--er-gold-light);
}
.dropdown-title {
  margin: 0.4rem 0.9rem 0.15rem;
  font-family: var(--er-font-display);
  font-size: 11px;
  font-weight: 500;
  letter-spacing: 0.22em;
  text-transform: uppercase;
  color: var(--er-muted);
}
/* Une section du menu mobile se détache des liens qui la précèdent */
.mobile-group {
  margin-top: 1rem;
}
.mobile-subgroup-title {
  margin: 0.4rem 0 0.15rem;
  padding: 0 1rem;
  font-family: var(--er-font-display);
  font-size: 11px;
  letter-spacing: 0.2em;
  text-transform: uppercase;
  color: var(--er-muted);
}

@media (prefers-reduced-motion: reduce) {
  .nav-link::after { transition: none; }
}
</style>
