<?php

namespace App\Media;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les adresses des images envoyées (spec 12, § 11) : servies par l'API sous /media/{hash}.webp
 * (et la vignette en -480). Le front les préfixe lui-même ; ces adresses complètes servent à la
 * cloche et à Discord.
 */
final class MediaUrls
{
    public const PREFIX = 'media:';

    public function __construct(#[Autowire('%env(API_URL)%')] private readonly string $apiUrl = '')
    {
    }

    public function full(string $hash): string
    {
        return sprintf('%s/media/%s.webp', rtrim($this->apiUrl, '/'), $hash);
    }

    public function thumb(string $hash): string
    {
        return sprintf('%s/media/%s-480.webp', rtrim($this->apiUrl, '/'), $hash);
    }

    /** L'empreinte d'une illustration « media:<sha256> », ou null pour un chemin du pack. */
    public static function hashOf(?string $illustration): ?string
    {
        return $illustration !== null && str_starts_with($illustration, self::PREFIX) ? substr($illustration, strlen(self::PREFIX)) : null;
    }
}
