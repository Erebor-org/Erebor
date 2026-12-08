import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import HomeView from '../views/HomeView.vue';
import PrintMembers from '../views/PrintMembers.vue';
import RegistreView from '../views/RegistreView.vue';
import Blacklist from '../views/CreateBlacklist.vue';
import Register from '../views/RegisterPage.vue';
import ViewWarnings from '../views/ViewWarnings.vue';
import ManageWarnings from '../views/ManageWarnings.vue';
import Statistiques from '../views/Statistiques.vue';
import ThemeDemo from '../views/ThemeDemo.vue';
import WheelView from '../views/WheelView.vue';
import WheelClassesView from '../views/WheelClassesView.vue';
import NumberWheelView from '../views/NumberWheelView.vue';
import ManageUsers from '../views/ManageUsers.vue';
import ManageSpecialRanks from '../views/ManageSpecialRanks.vue';
import ProfileView from '../views/ProfileView.vue';
import GhostMembers from '../views/GhostMembers.vue';
import ArchiveFromLog from '../views/ArchiveFromLog.vue';
import RecruitmentDashboard from '../views/RecruitmentDashboard.vue';
import Gw2Characters from '../views/gw2/Gw2Characters.vue';
import Gw2Inventory from '../views/gw2/Gw2Inventory.vue';
import Gw2Legendaries from '../views/gw2/Gw2Legendaries.vue';
import Gw2LegendaryDetail from '../views/gw2/Gw2LegendaryDetail.vue';

// Pages de gestion : le serveur refuse déjà ces appels aux simples membres, on évite d'afficher une page vide.
const ADMIN_ROLES = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];

const routes = [
  { path: '/', redirect: () => {
      const authStore = useAuthStore();
      return authStore.token ? '/home' : '/inscription'; // ✅ Redirect based on login state
    } 
  },
  { path: '/home', name: 'Home', component: HomeView, meta: { requiresAuth: true } },
  { path: '/inscription', name: 'Register', component: Register },
  { path: '/membres', name: 'Registre', component: RegistreView, meta: { requiresAuth: true } },
  // Ancienne page des membres : gardée tant que l'étape 3 n'a pas rapatrié les gestes de gestion
  // (enrôler, archiver, renommer, notes…) et le vote fantôme dans le registre.
  { path: '/membres/gestion', name: 'PrintMembers', component: PrintMembers, meta: { requiresAuth: true } },
  { path: '/fantomes', name: 'GhostMembers', component: GhostMembers, meta: { requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/blacklist', name: 'Blacklist', component: Blacklist, meta: { requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/archivage-log', name: 'ArchiveFromLog', component: ArchiveFromLog, meta: { requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/warnings/:id/:pseudo', name: 'ViewWarnings', component: ViewWarnings, meta: { requiresAuth: true, requiresRoles: ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'] } },
  { path: '/warnings-management', name: 'ManageWarnings', component: ManageWarnings, meta: { requiresAuth: true, requiresRoles: ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'] } },
  { path: '/statistiques', name: 'Statistiques', component: Statistiques, meta: { requiresAuth: true } },
  // Accès réel décidé par le serveur (périmètre selon le rôle et le réglage) ; ici on filtre l'affichage.
  { path: '/recrutement', name: 'RecruitmentDashboard', component: RecruitmentDashboard, meta: { requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/theme-demo', name: 'ThemeDemo', component: ThemeDemo },
  // Personnalisation des couleurs retirée (refonte Royaume) : les anciens liens retombent sur l'accueil.
  { path: '/theme-customizer', redirect: '/home' },
  // Guide de style du thème Royaume : Meneurs seulement. En développement (npm run dev),
  // ouvert sans compte pour pouvoir le relire sans base de données.
  {
    path: '/styleguide',
    name: 'Styleguide',
    component: () => import('../views/StyleguideView.vue'),
    meta: import.meta.env.DEV ? {} : { requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] },
  },
  { path: '/wheel', name: 'Wheel', component: WheelView, meta: { requiresAuth: true } },
  { path: '/wheel-classes', name: 'WheelClasses', component: WheelClassesView, meta: { requiresAuth: true } },
  { path: '/wheel-numbers', name: 'NumberWheel', component: NumberWheelView, meta: { requiresAuth: true } },
  { path: '/admin/users', name: 'ManageUsers', component: ManageUsers, meta: { requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] } },
  { path: '/rangs-fonction', name: 'ManageSpecialRanks', component: ManageSpecialRanks, meta: { requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] } },
  { path: '/profil', name: 'Profile', component: ProfileView, meta: { requiresAuth: true } },
  // Private Guild Wars 2 section: ROLE_DAMS only (no other role inherits it, not even OWNERS)
  { path: '/gw2', redirect: '/gw2/personnages' },
  { path: '/gw2/personnages', name: 'Gw2Characters', component: Gw2Characters, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/inventaire', name: 'Gw2Inventory', component: Gw2Inventory, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/legendaires', name: 'Gw2Legendaries', component: Gw2Legendaries, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/legendaires/:id(\\d+)', name: 'Gw2LegendaryDetail', component: Gw2LegendaryDetail, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
];

const router = createRouter({
  history: createWebHistory(),
  routes
});

// ✅ Redirect users who are not logged in
router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore();
  
  // If the route requires auth and there's no token, redirect to register
  if (to.meta.requiresAuth && !authStore.token) {
    next('/inscription');
  } 
  // Role-restricted routes: check the roles from the backend, not the localStorage copy.
  // If the backend can't be reached, deny access.
  else if (to.meta.requiresRoles) {
    const synced = await authStore.syncRoles();
    const allowed = synced && to.meta.requiresRoles.some(role => authStore.roles.includes(role));
    allowed ? next() : next('/home');
  }
  // If user is trying to access register page and is already logged in, redirect to home
  else if (to.path === '/inscription' && authStore.token) {
    next('/home');
  }
  // Otherwise, allow navigation
  else {
    next();
  }
});

export default router;
