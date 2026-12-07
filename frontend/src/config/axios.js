import axios from 'axios';

const API_URL = import.meta.env.VITE_API_URL;

// Vérification des déconnexions forcées (en millisecondes). Chaque appel coûte une requête
// au serveur et à la base : on ne vérifie que si l'onglet est visible, et tout de suite au
// retour sur l'onglet, pour que la déconnexion reste rapide là où l'utilisateur regarde.
const DISCONNECT_CHECK_INTERVAL = 60000; // toutes les 60 secondes

let disconnectCheckInterval = null;
let visibilityListenerAttached = false;

async function checkForcedDisconnect() {
  if (!localStorage.getItem('token')) {
    return;
  }
  try {
    const response = await axios.get(`${API_URL}/user/check-disconnect`);
    if (response.data?.shouldDisconnect) {
      // User has been force disconnected
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      stopDisconnectPolling();
      window.location.href = '/inscription';
    }
  } catch (error) {
    // Ignore errors (user might not be logged in or token expired)
    console.log('Disconnect check failed:', error);
  }
}

function startInterval() {
  if (disconnectCheckInterval) {
    clearInterval(disconnectCheckInterval);
  }
  disconnectCheckInterval = setInterval(checkForcedDisconnect, DISCONNECT_CHECK_INTERVAL);
}

function clearDisconnectInterval() {
  if (disconnectCheckInterval) {
    clearInterval(disconnectCheckInterval);
    disconnectCheckInterval = null;
  }
}

// Onglet masqué : plus d'appels. Retour sur l'onglet : vérification immédiate, puis reprise.
function onVisibilityChange() {
  if (document.hidden) {
    clearDisconnectInterval();
    return;
  }
  if (localStorage.getItem('token')) {
    checkForcedDisconnect();
    startInterval();
  }
}

export function startDisconnectPolling() {
  clearDisconnectInterval();

  // Only start polling if user is logged in
  if (!localStorage.getItem('token')) {
    return;
  }
  if (!visibilityListenerAttached) {
    document.addEventListener('visibilitychange', onVisibilityChange);
    visibilityListenerAttached = true;
  }
  if (!document.hidden) {
    startInterval();
  }
}

export function stopDisconnectPolling() {
  clearDisconnectInterval();
  if (visibilityListenerAttached) {
    document.removeEventListener('visibilitychange', onVisibilityChange);
    visibilityListenerAttached = false;
  }
}

// Configure axios to add JWT token to all requests
axios.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('token');
    if (token) {
      config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
  },
  (error) => {
    return Promise.reject(error);
  }
);

// Handle 401 unauthorized responses and forced disconnects
axios.interceptors.response.use(
  (response) => {
    // Check if this is a user profile response and check for forced disconnect
    if (response.data?.shouldDisconnect) {
      // Force disconnect detected
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      window.location.href = '/inscription';
    }
    return response;
  },
  (error) => {
    if (error.response?.status === 401) {
      // Don't redirect on 401 for characters endpoint if we're on the register page
      const isRegisterPage = window.location.pathname.includes('/inscription');
      const isCharactersEndpoint = error.config?.url?.includes('/characters/');
      
      // If it's the characters endpoint and we're on the register page, just reject the promise
      // The component will handle the error gracefully
      if (isRegisterPage && isCharactersEndpoint) {
        return Promise.reject(error);
      }
      
      // Don't redirect on 401 for profile endpoint on initial page load (refresh)
      // This allows the app to gracefully handle expired tokens without forcing logout
      const isProfileEndpoint = error.config?.url?.includes('/user/profile');
      if (isProfileEndpoint) {
        return Promise.reject(error);
      }
      
      // Don't redirect on 401 for check-disconnect endpoint
      const isCheckDisconnectEndpoint = error.config?.url?.includes('/user/check-disconnect');
      if (isCheckDisconnectEndpoint) {
        return Promise.reject(error);
      }
      
      // For other 401 errors, clear token and redirect to login
      localStorage.removeItem('token');
      localStorage.removeItem('user');
      window.location.href = '/inscription';
    }
    return Promise.reject(error);
  }
);

export default axios;

