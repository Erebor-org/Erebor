<?php

namespace App\Notification;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Liens vers le site public dans les messages Discord.
 *
 * Pas FRONTEND_URL : c'est une expression régulière destinée au CORS (« ^http://… »), que
 * Discord refuse comme lien — et une seule URL d'embed invalide fait rejeter tout le message.
 */
final class SiteLinks
{
    public function __construct(
        #[Autowire('%env(SITE_URL)%')] private readonly ?string $siteUrl = null,
    ) {
    }

    /** Adresse complète de la page, ou null si SITE_URL n'est pas une URL http(s) valide. */
    public function to(string $path): ?string
    {
        $base = rtrim(trim((string) $this->siteUrl), '/');
        if ($base === '' || !filter_var($base, FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $base)) {
            return null;
        }

        return $base . '/' . ltrim($path, '/');
    }
}
