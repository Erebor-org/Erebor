import { defineStore } from 'pinia';
import axios, { startDisconnectPolling } from '@/config/axios';
import router from '@/router'; // ✅ Import router globally
const API_URL = import.meta.env.VITE_API_URL;
// syncRoles : lecture en cours, et heure de la dernière lecture réussie.
const SYNC_FRESH_MS = 30_000;
let syncInFlight = null;
let lastSyncAt = 0;
export const useAuthStore = defineStore('auth', {
  state: () => {
    // Clean up invalid data first
    const storedUser = localStorage.getItem('user');
    if (storedUser === 'undefined' || storedUser === '"undefined"' || storedUser === 'null' || storedUser === '"null"') {
      console.warn('Found invalid user data, cleaning up...');
      localStorage.removeItem('user');
      localStorage.removeItem('token');
    }
    
    // Safely parse user from localStorage
    let user = null;
    try {
      const userStr = localStorage.getItem('user');
      // Check if storedUser is valid and not the string "undefined" or "null"
      if (userStr && userStr !== 'null' && userStr !== 'undefined' && userStr !== '"undefined"' && userStr !== '"null"') {
        user = JSON.parse(userStr);
        // Validate that user has required fields
        if (!user || !user.username) {
          console.warn('User object missing username, cleaning up...');
          localStorage.removeItem('user');
          localStorage.removeItem('token');
          user = null;
        }
      }
    } catch (error) {
      console.error('Error parsing user from localStorage:', error);
      // Clean up invalid data
      try {
        localStorage.removeItem('user');
        localStorage.removeItem('token');
      } catch (e) {
        console.error('Error cleaning localStorage:', e);
      }
    }
    
    // ✅ Get token from localStorage
    const token = localStorage.getItem('token');
    
    // ✅ Consistency check: ensure token and user are both present or both absent
    // If we have token but no user (or vice versa), clear both to prevent inconsistent state
    if ((token && !user) || (!token && user)) {
      console.warn('Inconsistent auth state detected (token without user or user without token), clearing both');
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      return {
        token: null,
        user: null,
        isLoading: false,
      };
    }
    
    return {
      token: token || null,
      user,
      isLoading: false,
    };
  },
  
  getters: {
    username: (state) => state.user?.username || null,
    roles: (state) => state.user?.roles || [],
    // Faux si le serveur dit qu'aucun membre actif n'est relié au compte (correctif des accès). Une
    // copie d'avant le correctif n'a pas ce champ : on laisse passer, le serveur refuse de lui-même.
    isMember: (state) => state.user?.member !== false,
    // Lot 16 : un ami ou un voyageur à qui un Meneur a ouvert le site.
    isGuest: (state) => Boolean(state.token) && state.user?.member === false && state.user?.status?.open === true,
    isAdmin: (state) => state.user?.roles?.includes('ROLE_ADMIN') || false,
    isOwner: (state) => state.user?.roles?.includes('ROLE_OWNERS') || false,
  },

  actions: {
    // Ouvre la session reçue du serveur (connexion, inscription ou Discord) : même JWT dans
    // les trois cas. `to` : la page où aller ensuite (aucune si null).
    openSession(token, user, to = '/accueil') {
      if (!token || !user?.username) {
        throw new Error('Invalid response from server');
      }
      this.token = token;
      this.user = user;
      lastSyncAt = Date.now();
      localStorage.setItem('token', token);
      localStorage.setItem('user', JSON.stringify(user));
      startDisconnectPolling();
      if (to && router.currentRoute.value.path !== to) {
        router.push(to);
      }
    },

    // Met à jour une partie du compte gardé en mémoire (état du parcours, Discord…) après
    // une réponse du serveur, sans relire tout le profil.
    patchUser(fields) {
      if (!this.user) return;
      this.user = { ...this.user, ...fields };
      localStorage.setItem('user', JSON.stringify(this.user));
    },

    // Inscription par identifiant et mot de passe (lot 16) : « Je suis dans la guilde » seulement.
    // `pseudo` est celui du registre ; un enrôleur vérifie, donc on arrive sur la page d'attente.
    async register(username, password, pseudo, to = '/sans-membre') {
      try {
        const response = await axios.post(`${API_URL}/register`, { username, password, pseudo });
        this.openSession(response.data.token, response.data.user, to);
      } catch (error) {
        console.error("Erreur d'inscription:", error.response?.data || error.message);
        // Re-throw error so calling component can handle it
        throw error;
      }
    },

    // Connexion par identifiant. L'erreur remonte à la page, qui l'affiche
    // (identifiants faux, ou compte créé par Discord sans mot de passe).
    async login(username, password, to = '/accueil') {
      this.isLoading = true;
      try {
        const response = await axios.post(`${API_URL}/login`, { username, password });
        this.openSession(response.data.token, response.data.user, to);
      } finally {
        this.isLoading = false;
      }
    },

    logout() {
      lastSyncAt = 0;
      this.token = null;
      this.user = null;
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      router.push('/'); // ✅ Redirect to home after logout
    },

    // Refresh the user's roles from the backend. The copy in localStorage can be stale
    // (roles changed since login) or edited by hand, so it must not be trusted for access
    // decisions. Returns true only if the backend answered.
    //
    // Une seule lecture à la fois, et une lecture de moins de SYNC_FRESH_MS suffit : au
    // démarrage, l'application, le routeur et la page la demandaient chacun, et chaque
    // ouverture d'une page de gestion attendait une nouvelle lecture avant de s'afficher
    // (audit des lenteurs). Le serveur vérifie de toute façon les droits à chaque appel.
    // `force` : relire même si la copie est récente (le verrou d'Erebordle peut tomber à tout moment).
    syncRoles({ force = false } = {}) {
      if (!this.token) return Promise.resolve(false);
      if (syncInFlight) return syncInFlight;
      if (!force && Date.now() - lastSyncAt < SYNC_FRESH_MS) return Promise.resolve(true);
      syncInFlight = (async () => {
        try {
          const response = await axios.get(`${API_URL}/user/profile`);
          if (!response.data?.username) return false;
          this.user = response.data;
          localStorage.setItem('user', JSON.stringify(this.user));
          lastSyncAt = Date.now();
          return true;
        } catch (error) {
          // Expired or invalid token: log out instead of keeping the stale roles from localStorage
          // (the axios interceptor deliberately lets /user/profile 401s through without redirecting)
          if (error.response?.status === 401) this.logout();
          return false;
        } finally {
          syncInFlight = null;
        }
      })();
      return syncInFlight;
    },

    async fetchUserProfile() {
      try {
        const response = await axios.get(`${API_URL}/user/profile`);
        
        // Check for forced disconnect
        try {
          const disconnectCheck = await axios.get(`${API_URL}/user/check-disconnect`);
          if (disconnectCheck.data?.shouldDisconnect) {
            // User has been force disconnected
            this.logout();
            throw new Error('Vous avez été déconnecté de force');
          }
        } catch {
          // Ignore disconnect check failures - user might have expired token but should stay logged in
        }
        
        if (response.data) {
          this.user = response.data;
          localStorage.setItem('user', JSON.stringify(this.user));
        }
        
        return response.data;
      } catch {
        // Don't throw the error - let the caller handle it
        // This prevents the App.vue from catching and logging out on every refresh
        return null;
      }
    },
  },
});
