<?php

namespace App\Events;

use App\Dofus\DofusAssets;
use App\Entity\Media;
use App\Media\MediaUrls;
use Doctrine\ORM\EntityManagerInterface;

/**
 * L'illustration d'un événement (spec 12, § 11) : une image du pack (`images/illustrations/…`)
 * ou une image envoyée (« media:<sha256> »). La bibliothèque liste les illustrations du pack.
 */
final class EventIllustrations
{
    public const PACK_DIR = 'images/illustrations/';

    public function __construct(
        private readonly DofusAssets $assets,
        private readonly EntityManagerInterface $em,
        private readonly MediaUrls $media,
    ) {
    }

    public function check(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $hash = MediaUrls::hashOf($value);
        if ($hash !== null) {
            if (!preg_match('/^[0-9a-f]{64}$/', $hash) || $this->em->getRepository(Media::class)->count(['hash' => $hash]) === 0) {
                throw EventError::invalid('Image introuvable : envoie-la d\'abord.');
            }

            return $value;
        }
        // Sans pack installé (tests, poste neuf), le chemin n'est contrôlé que par sa forme.
        if (!preg_match('#^images/illustrations/[\w.~-]+\.(webp|png|jpg)$#', $value) || ($this->assets->version() !== null && !$this->assets->has($value))) {
            throw EventError::invalid('Illustration introuvable dans le pack.');
        }

        return $value;
    }

    /** @return ?array{kind: string, value: string, url: ?string, thumbUrl: ?string} */
    public function view(?string $value): ?array
    {
        if ($value === null) {
            return null;
        }
        $hash = MediaUrls::hashOf($value);
        if ($hash !== null) {
            return ['kind' => 'media', 'value' => $value, 'url' => $this->media->full($hash), 'thumbUrl' => $this->media->thumb($hash)];
        }
        $path = $this->assets->path($value);

        return ['kind' => 'pack', 'value' => $value, 'url' => $path, 'thumbUrl' => $path];
    }

    /** @return list<array{value: string, url: ?string}> la bibliothèque du pack, triée */
    public function library(): array
    {
        $dir = $this->assets->directory(rtrim(self::PACK_DIR, '/'));
        if ($dir === null) {
            return [];
        }
        $files = array_values(array_filter(scandir($dir) ?: [], fn (string $f) => preg_match('/^[\w.~-]+\.(webp|png|jpg)$/', $f) === 1));
        sort($files);

        return array_map(fn (string $f) => ['value' => self::PACK_DIR . $f, 'url' => $this->assets->path(self::PACK_DIR . $f)], $files);
    }
}
