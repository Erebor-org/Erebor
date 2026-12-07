<script setup>
  import { useAuthStore } from '@/stores/authStore';
  import { computed, ref, onMounted, onBeforeUnmount } from 'vue';
  import { useRouter, useRoute } from 'vue-router';
  import ThemeToggle from './ThemeToggle.vue';
  import profile_icon from '@/assets/profile_icon.png';

  // Import class icons
  const images = import.meta.glob('@/assets/icon_classe/*.avif', { eager: true });
  const classes = {
    sram: images['/src/assets/icon_classe/sram.avif'].default,
    forgelance: images['/src/assets/icon_classe/forgelance.avif'].default,
    cra: images['/src/assets/icon_classe/cra.avif'].default,
    ecaflip: images['/src/assets/icon_classe/ecaflip.avif'].default,
    eniripsa: images['/src/assets/icon_classe/eniripsa.avif'].default,
    enutrof: images['/src/assets/icon_classe/enutrof.avif'].default,
    feca: images['/src/assets/icon_classe/feca.avif'].default,
    eliotrope: images['/src/assets/icon_classe/eliotrope.avif'].default,
    iop: images['/src/assets/icon_classe/iop.avif'].default,
    osamodas: images['/src/assets/icon_classe/osamodas.avif'].default,
    pandawa: images['/src/assets/icon_classe/pandawa.avif'].default,
    roublard: images['/src/assets/icon_classe/roublard.avif'].default,
    sacrieur: images['/src/assets/icon_classe/sacrieur.avif'].default,
    sadida: images['/src/assets/icon_classe/sadida.avif'].default,
    steamer: images['/src/assets/icon_classe/steamer.avif'].default,
    xelor: images['/src/assets/icon_classe/xelor.avif'].default,
    zobal: images['/src/assets/icon_classe/zobal.avif'].default,
    huppermage: images['/src/assets/icon_classe/huppermage.avif'].default,
    ouginak: images['/src/assets/icon_classe/ouginak.avif'].default,
  };

  const authStore = useAuthStore();
  const router = useRouter();
  const route = useRoute();
  const isMobileMenuOpen = ref(false);
  const showScrollToTop = ref(false);
  const showWheelDropdown = ref(false);
  const showProfileDropdown = ref(false);
  const showManageDropdown = ref(false);
  const showGw2Dropdown = ref(false);
  let wheelDropdownTimeout = null;

  function toggleWheelDropdown() {
    showWheelDropdown.value = !showWheelDropdown.value;
  }

  function closeWheelDropdown() {
    showWheelDropdown.value = false;
  }

  function toggleProfileDropdown() {
    showProfileDropdown.value = !showProfileDropdown.value;
  }

  function closeProfileDropdown() {
    showProfileDropdown.value = false;
  }

  function toggleManageDropdown() {
    showManageDropdown.value = !showManageDropdown.value;
  }

  function closeManageDropdown() {
    showManageDropdown.value = false;
  }

  function toggleGw2Dropdown() {
    showGw2Dropdown.value = !showGw2Dropdown.value;
  }

  function closeGw2Dropdown() {
    showGw2Dropdown.value = false;
  }

  // Pages of the private Guild Wars 2 section (ROLE_DAMS), shown in the "GW2" menu
  const gw2Pages = [
    { to: '/gw2/personnages', label: 'Personnages' },
    { to: '/gw2/inventaire', label: 'Inventaire & banque' },
    { to: '/gw2/legendaires', label: 'Légendaires' },
  ];

  // Fermer le menu si on clique ailleurs
  function handleClickOutside(event) {
    const wheelDropdown = document.getElementById('wheel-dropdown-menu');
    const wheelButton = document.getElementById('wheel-dropdown-btn');
    if (wheelDropdown && !wheelDropdown.contains(event.target) && wheelButton && !wheelButton.contains(event.target)) {
      closeWheelDropdown();
    }

    const profileDropdown = document.getElementById('profile-dropdown-menu');
    const profileButton = document.getElementById('profile-dropdown-btn');
    if (profileDropdown && !profileDropdown.contains(event.target) && profileButton && !profileButton.contains(event.target)) {
      closeProfileDropdown();
    }

    const manageDropdown = document.getElementById('manage-dropdown-menu');
    const manageButton = document.getElementById('manage-dropdown-btn');
    if (manageDropdown && !manageDropdown.contains(event.target) && manageButton && !manageButton.contains(event.target)) {
      closeManageDropdown();
    }

    const gw2Dropdown = document.getElementById('gw2-dropdown-menu');
    const gw2Button = document.getElementById('gw2-dropdown-btn');
    if (gw2Dropdown && !gw2Dropdown.contains(event.target) && gw2Button && !gw2Button.contains(event.target)) {
      closeGw2Dropdown();
    }
  }
  onMounted(() => {
    document.addEventListener('mousedown', handleClickOutside);
  });
  onBeforeUnmount(() => {
    document.removeEventListener('mousedown', handleClickOutside);
  });

  const logout = () => {
    authStore.logout();
    router.push('/');
  };

  const user = computed(() => authStore.user);
  const isLoggedIn = computed(() => authStore.token !== null);

  const isAdmin = computed(() => {
    const roles = user.value?.roles || [];
    return roles.includes('ROLE_ADMIN') ||
           roles.includes('ROLE_SUPER_ADMIN') ||
           roles.includes('ROLE_OWNERS');
  });

  const isOwner = computed(() => authStore.isOwner);

  // Private Guild Wars 2 section, not part of the role hierarchy
  const isDams = computed(() => (user.value?.roles || []).includes('ROLE_DAMS'));

  const canManageWarnings = computed(() => {
    const roles = user.value?.roles || [];
    return roles.includes('ROLE_OWNERS');
  });

  const canViewWarnings = computed(() => {
    const roles = user.value?.roles || [];
    return roles.includes('ROLE_SUPER_ADMIN') || roles.includes('ROLE_OWNERS');
  });

  // Get character icon if user has a character
  // Rang affiché sous le pseudo (rang enregistré : rang de fonction ou d'ancienneté)
  const rankName = computed(() => user.value?.character?.rank?.name || '');

  const characterIcon = computed(() => {
    if (user.value?.character?.class) {
      return classes[user.value.character.class] || profile_icon;
    }
    return profile_icon;
  });

  const toggleMobileMenu = () => {
    isMobileMenuOpen.value = !isMobileMenuOpen.value;
  };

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
  <nav class="nav-glass">
    <!-- Main Navigation Container -->
    <div class="nav-inner">
      <div class="flex items-center justify-between h-16">
        <!-- Left Section - Logo & Brand -->
        <RouterLink
          v-if="isLoggedIn"
          to="/home"
          class="brand"
          aria-label="Erebor, accueil"
        >
          <svg class="brand-emblem" viewBox="0 0 32 32" fill="none" aria-hidden="true">
            <path d="M3 27 L13 11 L17 17 L21 12 L29 27 Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
            <path d="M11 9 L12.5 5.5 L14.5 8 L16 4 L17.5 8 L19.5 5.5 L21 9 Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
          </svg>
          <span class="brand-name">Erebor</span>
        </RouterLink>
        <div
          v-else
          class="brand"
        >
          <svg class="brand-emblem" viewBox="0 0 32 32" fill="none" aria-hidden="true">
            <path d="M3 27 L13 11 L17 17 L21 12 L29 27 Z" stroke="currentColor" stroke-width="2" stroke-linejoin="round" />
            <path d="M11 9 L12.5 5.5 L14.5 8 L16 4 L17.5 8 L19.5 5.5 L21 9 Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" />
          </svg>
          <span class="brand-name">Erebor</span>
        </div>

        <!-- Center Section - Navigation Links (Desktop) -->
        <!-- The GW2 menu (ROLE_DAMS only) adds an entry: tighter spacing so the bar still fits at 1024px -->
        <div class="hidden lg:flex items-center" :class="isDams ? 'gap-3 xl:gap-6' : 'gap-4 xl:gap-7'">

          <RouterLink
            to="/home"
            v-if="isLoggedIn"
            class="nav-link"
            active-class="nav-link-active"
          >
            Accueil
          </RouterLink>

          <RouterLink
            to="/membres"
            v-if="isLoggedIn && isAdmin"
            class="nav-link"
            active-class="nav-link-active"
          >
            Membres
          </RouterLink>

          <RouterLink
            to="/fantomes"
            v-if="isLoggedIn && isAdmin"
            class="nav-link inline-flex items-center gap-1.5"
            active-class="nav-link-active"
          >
            Fantômes
            <span class="beta-tag">Bêta</span>
          </RouterLink>

          <RouterLink
            to="/statistiques"
            v-if="isLoggedIn"
            class="nav-link"
            active-class="nav-link-active"
          >
            Statistiques
          </RouterLink>

          <div v-if="isLoggedIn && isDams" class="relative">
            <button
              id="gw2-dropdown-btn"
              class="nav-link flex items-center gap-1 whitespace-nowrap"
              :class="{ 'nav-link-active': route.path.startsWith('/gw2') }"
              @click="toggleGw2Dropdown"
              :aria-expanded="showGw2Dropdown"
              aria-haspopup="true"
              title="Guild Wars 2"
              type="button"
            >
              GW2
              <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div
              v-if="showGw2Dropdown"
              id="gw2-dropdown-menu"
              class="dropdown-glass absolute left-0 mt-3 w-56 z-50"
            >
              <RouterLink
                v-for="page in gw2Pages"
                :key="page.to"
                :to="page.to"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === page.to }"
                @click="closeGw2Dropdown"
              >
                {{ page.label }}
              </RouterLink>
            </div>
          </div>

          <div v-if="isLoggedIn" class="relative">
            <button
              id="wheel-dropdown-btn"
              class="nav-link flex items-center gap-1"
              @click="toggleWheelDropdown"
              :aria-expanded="showWheelDropdown"
              aria-haspopup="true"
              type="button"
            >
              Roue
              <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div
              v-if="showWheelDropdown"
              id="wheel-dropdown-menu"
              class="dropdown-glass absolute left-0 mt-3 w-56 z-50"
            >
              <RouterLink
                to="/wheel"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/wheel' }"
                @click="closeWheelDropdown"
              >
                Roue des Membres
              </RouterLink>
              <RouterLink
                to="/wheel-classes"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/wheel-classes' }"
                @click="closeWheelDropdown"
              >
                Roue des Classes
              </RouterLink>
              <RouterLink
                to="/wheel-numbers"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/wheel-numbers' }"
                @click="closeWheelDropdown"
              >
                Roue des Nombres
              </RouterLink>
            </div>
          </div>

          <!-- Gestion (regroupe les outils réservés aux rôles admin/modération) -->
          <div v-if="isLoggedIn && isAdmin" class="relative">
            <button
              id="manage-dropdown-btn"
              class="nav-link flex items-center gap-1"
              @click="toggleManageDropdown"
              :aria-expanded="showManageDropdown"
              aria-haspopup="true"
              type="button"
            >
              Gestion
              <svg class="w-4 h-4 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div
              v-if="showManageDropdown"
              id="manage-dropdown-menu"
              class="dropdown-glass absolute left-0 mt-3 w-56 z-50"
            >
              <RouterLink
                to="/recrutement"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/recrutement' }"
                @click="closeManageDropdown"
              >
                Dashboard recrutement
              </RouterLink>
              <RouterLink
                to="/blacklist"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/blacklist' }"
                @click="closeManageDropdown"
              >
                Blacklist
              </RouterLink>
              <RouterLink
                to="/archivage-log"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/archivage-log' }"
                @click="closeManageDropdown"
              >
                Tri des inactifs
              </RouterLink>
              <RouterLink
                v-if="canViewWarnings"
                to="/warnings-management"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/warnings-management' }"
                @click="closeManageDropdown"
              >
                Avertissements
              </RouterLink>
              <RouterLink
                v-if="isOwner"
                to="/rangs-fonction"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/rangs-fonction' }"
                @click="closeManageDropdown"
              >
                Rangs de fonction
              </RouterLink>
              <RouterLink
                v-if="isOwner"
                to="/admin/users"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/admin/users' }"
                @click="closeManageDropdown"
              >
                Utilisateurs
              </RouterLink>
            </div>
          </div>
        </div>

        <!-- Right Section - User Menu & Auth -->
        <div class="flex items-center gap-3">

          <!-- Theme Toggle -->
          <ThemeToggle />

          <!-- Not Logged In -->
          <div v-if="!isLoggedIn" class="flex items-center space-x-3">
            <RouterLink
              to="/inscription"
              class="nav-cta"
            >
              S'inscrire
            </RouterLink>
          </div>

          <!-- Logged In User -->
          <div v-else class="relative">
            <button
              id="profile-dropdown-btn"
              class="profile-pill"
              aria-label="Menu du profil"
              @click="toggleProfileDropdown"
              :aria-expanded="showProfileDropdown"
              aria-haspopup="true"
              type="button"
            >
              <span class="profile-avatar">
                <img :src="characterIcon" alt="" />
              </span>
              <span class="profile-text hidden md:flex" :class="{ 'lg:hidden xl:flex': isDams }">
                <span class="profile-name">{{ user?.character?.pseudo || user?.username }}</span>
                <span v-if="rankName" class="profile-rank">{{ rankName }}</span>
              </span>
              <svg class="hidden md:block w-4 h-4 profile-caret" :class="{ 'lg:hidden xl:block': isDams }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
            </button>
            <div
              v-if="showProfileDropdown"
              id="profile-dropdown-menu"
              class="dropdown-glass absolute right-0 mt-3 w-52 z-50"
            >
              <RouterLink
                to="/profil"
                class="dropdown-link"
                :class="{ 'dropdown-link-active': route.path === '/profil' }"
                @click="closeProfileDropdown"
              >
                Profil
              </RouterLink>
              <div class="dropdown-divider"></div>
              <button
                @click="closeProfileDropdown(); logout();"
                class="dropdown-link dropdown-link-danger w-full text-left"
                type="button"
              >
                Déconnexion
              </button>
            </div>
          </div>

          <!-- Mobile Menu Button -->
          <button
            @click="toggleMobileMenu"
            class="mobile-toggle lg:hidden"
            type="button"
            :aria-expanded="isMobileMenuOpen"
            :aria-label="isMobileMenuOpen ? 'Fermer le menu' : 'Ouvrir le menu'"
          >
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path v-if="!isMobileMenuOpen" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
              <path v-else stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </div>
    </div>

    <!-- Mobile Menu -->
    <div
      v-if="isMobileMenuOpen"
      class="mobile-menu lg:hidden"
    >
      <div class="px-4 py-6 space-y-4">
        <RouterLink
          to="/home"
          v-if="isLoggedIn"
          class="mobile-nav-link"
          active-class="mobile-nav-link-active"
          @click="isMobileMenuOpen = false"
        >
          Accueil
        </RouterLink>

        <RouterLink
          to="/membres"
          v-if="isLoggedIn && isAdmin"
          class="mobile-nav-link"
          active-class="mobile-nav-link-active"
          @click="isMobileMenuOpen = false"
        >
          Membres
        </RouterLink>

        <RouterLink
          to="/fantomes"
          v-if="isLoggedIn && isAdmin"
          class="mobile-nav-link inline-flex items-center gap-1.5"
          active-class="mobile-nav-link-active"
          @click="isMobileMenuOpen = false"
        >
          Fantômes
          <span class="beta-tag">Bêta</span>
        </RouterLink>

        <RouterLink
          to="/statistiques"
          v-if="isLoggedIn"
          class="mobile-nav-link"
          active-class="mobile-nav-link-active"
          @click="isMobileMenuOpen = false"
        >
          Statistiques
        </RouterLink>

        <div v-if="isLoggedIn && isAdmin" class="">
          <div class="mobile-group-title">Gestion</div>
          <RouterLink
            to="/recrutement"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Dashboard recrutement
          </RouterLink>
          <RouterLink
            to="/blacklist"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Blacklist
          </RouterLink>
          <RouterLink
            to="/archivage-log"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Archivage depuis logs
          </RouterLink>
          <RouterLink
            to="/warnings-management"
            v-if="canViewWarnings"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Avertissements
          </RouterLink>
          <RouterLink
            to="/rangs-fonction"
            v-if="isOwner"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Rangs de fonction
          </RouterLink>
          <RouterLink
            to="/admin/users"
            v-if="isOwner"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            Utilisateurs
          </RouterLink>
        </div>

        <div v-if="isLoggedIn" class="">
          <div class="mobile-group-title">Roue</div>
          <RouterLink
            to="/wheel"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': route.path === '/wheel' }"
            @click="isMobileMenuOpen = false"
          >
            Roue Dofus (Membres)
          </RouterLink>
          <RouterLink
            to="/wheel-classes"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': route.path === '/wheel-classes' }"
            @click="isMobileMenuOpen = false"
          >
            Roue des Classes
          </RouterLink>
          <RouterLink
            to="/wheel-numbers"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': route.path === '/wheel-numbers' }"
            @click="isMobileMenuOpen = false"
          >
            Roue des Nombres
          </RouterLink>
        </div>

        <div v-if="isLoggedIn && isDams" class="">
          <div class="mobile-group-title">Guild Wars 2</div>
          <RouterLink
            v-for="page in gw2Pages"
            :key="page.to"
            :to="page.to"
            class="mobile-nav-link"
            active-class="mobile-nav-link-active"
            @click="isMobileMenuOpen = false"
          >
            {{ page.label }}
          </RouterLink>
        </div>

        <div v-if="isLoggedIn" class="">
          <div class="mobile-group-title">Mon Compte</div>
          <RouterLink
            to="/profil"
            class="mobile-nav-link"
            :class="{ 'mobile-nav-link-active': route.path === '/profil' }"
            @click="isMobileMenuOpen = false"
          >
            Profil
          </RouterLink>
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
  width: 2rem;
  height: 2rem;
  flex-shrink: 0;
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

@media (prefers-reduced-motion: reduce) {
  .nav-link::after { transition: none; }
}
</style>
