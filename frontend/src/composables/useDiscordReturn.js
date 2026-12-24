import { useRoute, useRouter } from 'vue-router';
import { useToasts } from './useToasts';

// Retour de Discord sur « Mon profil » (/profil?discord=… ou ?erreur=indisponible) : un message, puis
// l'adresse est nettoyée.
const RETURNS = {
  relie: ['ok', 'Discord est relié à ton compte. Tu peux maintenant te connecter avec Discord.'],
  pris: ['error', 'Ce Discord est déjà relié à un autre compte. Contacte la table ronde sur Discord : le Meneur peut délier l\'ancien compte.'],
  autre: ['error', 'Ton compte est déjà relié à un autre Discord. Délie-le d\'abord pour en relier un nouveau.'],
  expire: ['error', 'La demande a expiré. Clique de nouveau sur « Lier mon Discord ».'],
  annule: ['ok', 'Liaison annulée : rien n\'a changé.'],
  discord: ['error', 'Discord n\'a pas répondu. Réessaie dans un instant.'],
};

export function useDiscordReturn() {
  const route = useRoute();
  const router = useRouter();
  const { toast, toastError } = useToasts();

  return function readDiscordReturn() {
    const { discord, erreur, ...rest } = route.query;
    if (!discord && !erreur) return;
    const [tone, text] = erreur === 'indisponible'
      ? ['error', 'La connexion Discord n\'est pas disponible pour le moment.']
      : RETURNS[discord] ?? ['error', 'La liaison Discord n\'a pas abouti.'];
    (tone === 'ok' ? toast : toastError)(text);
    router.replace({ query: rest });
  };
}
