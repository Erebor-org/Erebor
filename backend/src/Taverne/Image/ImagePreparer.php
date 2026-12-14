<?php

namespace App\Taverne\Image;

use App\Dofus\DofusAssets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les images que le serveur prépare à partir du pack (spec 10, § 11) : en 10a, la silhouette de
 * Dofusdle (l'image du jeu, toute en noir, transparence gardée). Réencodée en PNG par GD : le nom
 * du fichier d'origine et ses métadonnées ne sortent jamais. Mise en cache sur le disque, sous un
 * nom haché.
 */
final class ImagePreparer
{
    public function __construct(
        private readonly DofusAssets $assets,
        #[Autowire('%kernel.cache_dir%/taverne')] private readonly string $cacheDir,
    ) {
    }

    /** La silhouette en PNG, ou null si l'image manque au pack. */
    public function silhouette(string $packPath): ?string
    {
        $file = $this->assets->file($packPath);
        if ($file === null) {
            return null;
        }
        $cached = sprintf('%s/%s.png', $this->cacheDir, hash('sha256', 'silhouette|' . $packPath . '|' . $this->assets->version()));
        if (is_file($cached)) {
            return (string) file_get_contents($cached);
        }

        $image = @imagecreatefromwebp($file);
        if ($image === false) {
            return null;
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefilter($image, IMG_FILTER_BRIGHTNESS, -255);
        ob_start();
        imagepng($image, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($image);

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        @file_put_contents($cached, $png);

        return $png;
    }
}
