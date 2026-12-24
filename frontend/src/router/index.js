import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/authStore';
import { setProfileTarget } from '@/services/profileApi';
import AccueilView from '../views/AccueilView.vue';
import Register from '../views/RegisterPage.vue';
// Les pages se chargent à la demande (audit des lenteurs) : le premier chargement ne télécharge plus
// le registre, les statistiques, les roues, les pages de gestion et GW2. L'accueil et la page
// d'inscription, les deux portes d'entrée, restent dans le paquet principal.
const RegistreView = () => import('../views/RegistreView.vue');
const Blacklist = () => import('../views/CreateBlacklist.vue');
const ManageWarnings = () => import('../views/ManageWarnings.vue');
const Statistiques = () => import('../views/Statistiques.vue');
const ThemeDemo = () => import('../views/ThemeDemo.vue');
const WheelView = () => import('../views/WheelView.vue');
const WheelClassesView = () => import('../views/WheelClassesView.vue');
const NumberWheelView = () => import('../views/NumberWheelView.vue');
const ManageUsers = () => import('../views/ManageUsers.vue');
const ManageSpecialRanks = () => import('../views/ManageSpecialRanks.vue');
const ProfileView = () => import('../views/MonProfilView.vue');
const GhostMembers = () => import('../views/GhostMembers.vue');
const ArchiveFromLog = () => import('../views/ArchiveFromLog.vue');
const RecruitmentDashboard = () => import('../views/RecruitmentDashboard.vue');
const Gw2Characters = () => import('../views/gw2/Gw2Characters.vue');
const Gw2Inventory = () => import('../views/gw2/Gw2Inventory.vue');
const Gw2Legendaries = () => import('../views/gw2/Gw2Legendaries.vue');
const Gw2LegendaryDetail = () => import('../views/gw2/Gw2LegendaryDetail.vue');

// Pages de gestion : le serveur refuse déjà ces appels aux simples membres, on évite d'afficher une page vide.
const ADMIN_ROLES = ['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS'];

// Lot 16, meta.guests : les pages ouvertes aux amis et aux voyageurs quand un Meneur leur ouvre le site.
const routes = [
  { path: '/', redirect: () => {
      const authStore = useAuthStore();
      return authStore.token ? '/accueil' : '/inscription'; // ✅ Redirect based on login state
    } 
  },
  { path: '/accueil', name: 'Home', component: AccueilView, meta: { requiresAuth: true, guests: true } },
  { path: '/inscription', name: 'Register', component: Register },
  { path: '/membres', name: 'Registre', component: RegistreView, meta: { sealed: true, requiresAuth: true } },
  // ancienne page de gestion des membres, remplacée par le registre (étape 3) : les liens restent valides
  { path: '/membres/gestion', redirect: '/membres' },
  { path: '/veille', name: 'GhostMembers', component: GhostMembers, meta: { sealed: true, requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  // ancienne adresse de la Veille (« Membres fantômes ») : les liens et favoris restent valables
  { path: '/fantomes', redirect: '/veille' },
  { path: '/blacklist', name: 'Blacklist', component: Blacklist, meta: { requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  // Lot 16 : « Les portes de la Montagne » (demandes, voyageurs, amis).
  { path: '/portes', name: 'Doors', component: () => import('../views/DoorsView.vue'), meta: { sealed: true, requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/fiches-a-completer', name: 'ErebordleIncomplete', component: () => import('../views/ErebordleIncomplete.vue'), meta: { sealed: true, requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/archivage', name: 'ArchiveFromLog', component: ArchiveFromLog, meta: { sealed: true, requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/avertissements/:id/:pseudo', name: 'ViewWarnings', component: ManageWarnings, meta: { sealed: true, requiresAuth: true, requiresRoles: ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'] } },
  { path: '/avertissements', name: 'ManageWarnings', component: ManageWarnings, meta: { sealed: true, requiresAuth: true, requiresRoles: ['ROLE_SUPER_ADMIN', 'ROLE_OWNERS'] } },
  { path: '/statistiques', name: 'Statistiques', component: Statistiques, meta: { sealed: true, requiresAuth: true } },
  // Accès réel décidé par le serveur (périmètre selon le rôle et le réglage) ; ici on filtre l'affichage.
  { path: '/recrutement', name: 'RecruitmentDashboard', component: RecruitmentDashboard, meta: { sealed: true, requiresAuth: true, requiresRoles: ADMIN_ROLES } },
  { path: '/theme-demo', name: 'ThemeDemo', component: ThemeDemo },
  // Personnalisation des couleurs retirée (refonte Royaume) : les anciens liens retombent sur l'accueil.
  { path: '/theme-customizer', redirect: '/accueil' },
  // Guide de style du thème Royaume : Meneurs seulement. En développement (npm run dev),
  // ouvert sans compte pour pouvoir le relire sans base de données.
  {
    path: '/styleguide',
    name: 'Styleguide',
    component: () => import('../views/StyleguideView.vue'),
    meta: import.meta.env.DEV ? {} : { requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] },
  },
  { path: '/roue', redirect: '/roue/membres' },
  { path: '/roue/membres', name: 'Wheel', component: WheelView, meta: { sealed: true, requiresAuth: true } },
  { path: '/roue/classes', name: 'WheelClasses', component: WheelClassesView, meta: { requiresAuth: true, guests: true } },
  { path: '/roue/nombres', name: 'NumberWheel', component: NumberWheelView, meta: { requiresAuth: true, guests: true } },
  { path: '/utilisateurs', name: 'ManageUsers', component: ManageUsers, meta: { sealed: true, requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] } },
  { path: '/rangs-fonction', name: 'ManageSpecialRanks', component: ManageSpecialRanks, meta: { sealed: true, requiresAuth: true, requiresRoles: ['ROLE_OWNERS'] } },
  // Lot 09 : l'entraide. Le serveur vérifie chaque droit (ROLE_USER, auteur, table ronde).
  { path: '/entraide', name: 'EntraideBoard', component: () => import('../views/entraide/EntraideBoardView.vue'), meta: { sealed: true, requiresAuth: true } },
  { path: '/entraide/poster', name: 'EntraidePost', component: () => import('../views/entraide/EntraidePostView.vue'), meta: { sealed: true, requiresAuth: true } },
  { path: '/entraide/demandes/:id(\\d+)', name: 'EntraideRequest', component: () => import('../views/entraide/EntraideRequestView.vue'), meta: { sealed: true, requiresAuth: true } },
  { path: '/entraide/annuaire', name: 'EntraideDirectory', component: () => import('../views/entraide/EntraideDirectoryView.vue'), meta: { sealed: true, requiresAuth: true } },
  { path: '/entraide/je-peux-aider', name: 'EntraideCanHelp', component: () => import('../views/entraide/EntraideCanHelpView.vue'), meta: { sealed: true, requiresAuth: true } },
  { path: '/entraide/mes-demandes', name: 'EntraideMine', component: () => import('../views/entraide/EntraideMineView.vue'), meta: { sealed: true, requiresAuth: true } },
  // Lot 10 : la Taverne. Le serveur vérifie chaque droit et chaque essai (ROLE_USER, membre actif).
  // meta.sealed : pendant une partie d'Erebordle, App.vue montre l'avis « registres scellés » à la
  // place de ces pages (le serveur répond 423 à leurs appels).
  { path: '/taverne', name: 'Taverne', component: () => import('../views/taverne/TaverneView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/dofusdle', name: 'Dofusdle', component: () => import('../views/taverne/DofusdleView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/erebordle', name: 'Erebordle', component: () => import('../views/taverne/ErebordleView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/sortdle', name: 'Sortdle', component: () => import('../views/taverne/SortdleView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/artisan', name: 'ChaineArtisan', component: () => import('../views/taverne/ArtisanView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/panoplie', name: 'Panoplie', component: () => import('../views/taverne/PanoplieView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/fragment', name: 'Fragment', component: () => import('../views/taverne/FragmentView.vue'), meta: { requiresAuth: true } },
  { path: '/taverne/avis', name: 'AvisDeRecherche', component: () => import('../views/taverne/AvisView.vue'), meta: { requiresAuth: true } },
  // Lot 10.1 : les classements ont leur page, dans la barre de navigation ; l'ancienne adresse redirige.
  { path: '/classements', name: 'Ladders', component: () => import('../views/taverne/LaddersView.vue'), meta: { requiresAuth: true, sealed: true } },
  { path: '/taverne/classements', redirect: (to) => ({ path: '/classements', query: to.query }) },
  { path: '/taverne/apparence', name: 'TaverneAppearance', component: () => import('../views/taverne/AppearanceView.vue'), meta: { requiresAuth: true } },
  // Lot 12 : les événements de guilde, pour tous les membres (ROLE_USER, vérifié par le serveur),
  // jamais scellés par Erebordle. « classement » est déclaré avant :slug.
  { path: '/evenements', name: 'Events', component: () => import('../views/evenements/EventsView.vue'), meta: { requiresAuth: true } },
  // La gestion : animateurs et table ronde (EVENT_MANAGE vérifié par le serveur à chaque appel).
  { path: '/evenements/gestion', name: 'EventsManage', component: () => import('../views/evenements/EventsManageView.vue'), meta: { requiresAuth: true, requiresRoles: ['ROLE_ANIMATEUR', 'ROLE_SUPER_ADMIN', 'ROLE_OWNERS', 'ROLE_DAMS'] } },
  { path: '/evenements/classement', name: 'EventsRanking', component: () => import('../views/evenements/EventsRankingView.vue'), meta: { requiresAuth: true } },
  // Lot 12.2 : « Ma station », la page du donneur d'une étape (le serveur répond 404 aux autres).
  { path: '/evenements/:slug([a-z0-9-]+)/station', name: 'EventStation', component: () => import('../views/evenements/EventStationView.vue'), meta: { requiresAuth: true } },
  { path: '/evenements/:slug([a-z0-9-]+)', name: 'Event', component: () => import('../views/evenements/EventView.vue'), meta: { requiresAuth: true } },
  { path: '/profil', name: 'Profile', component: ProfileView, meta: { requiresAuth: true, guests: true } },
  // Lot 08 : le parcours guidé du profil d'entraide (?etape=metiers…).
  { path: '/profil/parcours', name: 'ProfileJourney', component: () => import('../views/ProfileJourneyView.vue'), meta: { requiresAuth: true } },
  // Retour de Discord (?code=, ?ticket= ou ?erreur=) : public, la page échange ou propose la suite.
  { path: '/connexion/discord', name: 'DiscordLogin', component: () => import('../views/DiscordLoginView.vue') },
  // Correctif des accès : la page d'un compte connecté sans membre actif.
  { path: '/sans-membre', name: 'NoMember', component: () => import('../views/NoMemberView.vue') },
  // Mot de passe oublié (lot 08, étape 6d) : pages publiques ; le serveur vérifie le lien.
  { path: '/mot-de-passe-oublie', name: 'PasswordForgot', component: () => import('../views/PasswordResetView.vue') },
  { path: '/mot-de-passe/:token', name: 'PasswordReset', component: () => import('../views/PasswordResetView.vue') },
  // Private Guild Wars 2 section: ROLE_DAMS only (no other role inherits it, not even OWNERS)
  { path: '/gw2', redirect: '/gw2/personnages' },
  { path: '/gw2/personnages', name: 'Gw2Characters', component: Gw2Characters, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/inventaire', name: 'Gw2Inventory', component: Gw2Inventory, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/legendaires', name: 'Gw2Legendaries', component: Gw2Legendaries, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },
  { path: '/gw2/legendaires/:id(\\d+)', name: 'Gw2LegendaryDetail', component: Gw2LegendaryDetail, meta: { requiresAuth: true, requiresRoles: ['ROLE_DAMS'] } },

  // Anciennes adresses (avant le lot 06, adresses en français) : les liens, favoris et messages
  // Discord déjà postés restent valables. Ce sont des adresses de pages : celles de l'API
  // (/admin/users, /warnings/…) ne passent pas par ce routeur.
  { path: '/home', redirect: '/accueil' },
  { path: '/wheel', redirect: '/roue/membres' },
  { path: '/wheel-classes', redirect: '/roue/classes' },
  { path: '/wheel-numbers', redirect: '/roue/nombres' },
  { path: '/warnings-management', redirect: '/avertissements' },
  { path: '/warnings/:id/:pseudo', redirect: (to) => ({ name: 'ViewWarnings', params: to.params }) },
  { path: '/admin/users', redirect: '/utilisateurs' },
  { path: '/archivage-log', redirect: '/archivage' },
];

const router = createRouter({
  history: createWebHistory(),
  routes
});

const waiting = (auth) => auth.user?.request?.state === 'EN_ATTENTE';
const canVisit = (auth) => auth.isGuest && (Boolean(auth.user?.characterId) || waiting(auth));

// ✅ Redirect users who are not logged in
router.beforeEach(async (to, from, next) => {
  const authStore = useAuthStore();

  
  // If the route requires auth and there's no token, redirect to register
  if (to.meta.requiresAuth && !authStore.token) {
    next('/inscription');
  }
  // Correctif des accès, puis lot 16 : sans membre actif, on n'ouvre que les pages des amis et des
  // voyageurs, si un Meneur les a ouvertes et si l'on a un personnage (ou une demande en attente).
  else if (to.meta.requiresAuth && !authStore.isMember) {
    if (!canVisit(authStore)) next({ name: 'NoMember' });
    else if (to.meta.guests) next();
    else next('/accueil');
  }
  else if (to.name === 'NoMember' && !authStore.token) {
    next('/inscription');
  }
  // Un voyageur y revient pour rejoindre la guilde (?rejoindre=1) ou relire sa demande.
  else if (to.name === 'NoMember' && (authStore.isMember || (canVisit(authStore) && !to.query.rejoindre && !waiting(authStore)))) {
    next('/accueil');
  }
  // Role-restricted routes: check the roles from the backend, not the localStorage copy.
  // If the backend can't be reached, deny access.
  else if (to.meta.requiresRoles) {
    const synced = await authStore.syncRoles();
    const allowed = synced && to.meta.requiresRoles.some(role => authStore.roles.includes(role));
    allowed ? next() : next('/accueil');
  }
  // If user is trying to access register page and is already logged in, redirect to home
  else if (to.path === '/inscription' && authStore.token) {
    next('/accueil');
  }
  // Otherwise, allow navigation
  else {
    next();
  }
});

// Étape 6 : /profil?membre={id} et /profil/parcours?membre={id} ouvrent le profil d'un membre
// pour la table ronde ; partout ailleurs, l'API du profil revient au compte connecté. Réglé une
// fois la navigation acceptée, avant l'affichage de la page.
router.beforeResolve((to) => {
  const membre = Number(to.query.membre);
  const onProfile = to.name === 'Profile' || to.name === 'ProfileJourney';
  setProfileTarget(onProfile && membre > 0 && membre !== useAuthStore().user?.characterId ? membre : null);
});

// Après un déploiement, un onglet resté ouvert demande des morceaux de page qui n'existent plus
// (leurs noms changent à chaque version) : la page ne s'ouvrait pas et le clic « ne faisait
// rien ». On recharge alors l'adresse visée, une fois (audit des lenteurs).
const CHUNK_RELOAD_KEY = 'erebor.chunkReload';
function isChunkError(error) {
  return /Failed to fetch dynamically imported module|Importing a module script failed|error loading dynamically imported module|Loading chunk .* failed/i
    .test(String(error?.message || error));
}
export function reloadOnce(path) {
  if (sessionStorage.getItem(CHUNK_RELOAD_KEY) === path) return false;
  sessionStorage.setItem(CHUNK_RELOAD_KEY, path);
  window.location.assign(path);
  return true;
}
router.onError((error, to) => {
  if (isChunkError(error)) reloadOnce(to?.fullPath || window.location.pathname);
});
router.afterEach(() => sessionStorage.removeItem(CHUNK_RELOAD_KEY));

export default router;
