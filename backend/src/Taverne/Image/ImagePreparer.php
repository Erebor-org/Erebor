<?php

namespace App\Taverne\Image;

use App\Dofus\DofusAssets;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les images que le serveur prépare à partir du pack (spec 10, § 11). Réencodées en PNG par GD :
 * le nom du fichier d'origine et ses métadonnées ne sortent jamais. Mises en cache sur le disque,
 * sous un nom haché.
 *
 * - silhouette : l'image toute en noir, transparence gardée (Dofusdle, Fragment, Avis).
 * - blur : floue, de plus en plus nette avec `step` sur `steps` (Sortdle) ; nette au bout.
 * - distort : déformée par des vagues, sans jamais se préciser (Sortdle Expert).
 * - crop : un cadre centré en (`x`, `y`), qui couvre la fraction `size` de l'image (Fragment) ;
 *   avec `seed`, le centre est tiré sur un pixel opaque (pas dans le vide autour d'un monstre).
 */
final class ImagePreparer
{
    public const EFFECTS = ['silhouette', 'blur', 'distort', 'crop'];
    private const CROP_WIDTH = 480;
    /** À changer quand un effet change : les images en cache sous l'ancienne clé ne servent plus. */
    private const RENDER = 3;

    public function __construct(
        private readonly DofusAssets $assets,
        #[Autowire('%kernel.cache_dir%/taverne')] private readonly string $cacheDir,
    ) {
    }

    /** La silhouette en PNG, ou null si l'image manque au pack. */
    public function silhouette(string $packPath): ?string
    {
        return $this->render($packPath, 'silhouette', []);
    }

    /**
     * Une image préparée en PNG, ou null si l'image manque au pack.
     *
     * @param array<string, int|float> $params
     */
    public function render(string $packPath, string $effect, array $params): ?string
    {
        if (!in_array($effect, self::EFFECTS, true)) {
            throw new \InvalidArgumentException('Effet inconnu : ' . $effect);
        }
        $file = $this->assets->file($packPath);
        if ($file === null) {
            return null;
        }
        ksort($params);
        $key = $effect === 'silhouette' ? 'silhouette|' . $packPath : sprintf('%s|%s|%s|r%d', $effect, $packPath, json_encode($params), self::RENDER);
        $cached = sprintf('%s/%s.png', $this->cacheDir, hash('sha256', $key . '|' . $this->assets->version()));
        if (is_file($cached)) {
            return (string) file_get_contents($cached);
        }

        $image = self::load($file);
        if ($image === null) {
            return null;
        }
        $image = match ($effect) {
            'silhouette' => self::blacken($image),
            'blur' => self::blur($image, (int) ($params['step'] ?? 0), max(1, (int) ($params['steps'] ?? 1))),
            'distort' => self::distort($image, (int) ($params['seed'] ?? 0)),
            'crop' => self::crop($image, ...(isset($params['seed']) ? self::opaquePoint($image, (int) $params['seed']) : [(float) ($params['x'] ?? 0.5), (float) ($params['y'] ?? 0.5)]), size: (float) ($params['size'] ?? 1.0)),
        };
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

    private static function load(string $file): ?\GdImage
    {
        $image = str_ends_with(strtolower($file), '.png') ? @imagecreatefrompng($file) : @imagecreatefromwebp($file);
        if ($image === false) {
            return null;
        }
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return $image;
    }

    private static function canvas(int $w, int $h): \GdImage
    {
        $image = imagecreatetruecolor(max(1, $w), max(1, $h));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));

        return $image;
    }

    private static function blacken(\GdImage $image): \GdImage
    {
        imagefilter($image, IMG_FILTER_BRIGHTNESS, -255);

        return $image;
    }

    /**
     * Réduite puis agrandie (on ne retrouve pas les détails perdus), puis adoucie. Au pas 0 il
     * reste 4 pixels de large, puis la largeur gardée croît d'autant à chaque pas (dès la première
     * classe ratée de Sortdle, l'icône change à l'œil) ; au dernier pas, l'image est nette.
     */
    private static function blur(\GdImage $image, int $step, int $steps): \GdImage
    {
        $step = max(0, min($step, $steps));
        if ($step === $steps) {
            return $image;
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $ratio = $step / $steps;
        $small = max(4, (int) round(4 + ($w * 0.5 - 4) * $ratio));
        $tiny = imagescale($image, $small, max(1, (int) round($h * $small / $w)), IMG_BILINEAR_FIXED);
        imagedestroy($image);
        imagealphablending($tiny, false);
        imagesavealpha($tiny, true);
        $out = imagescale($tiny, $w, $h, IMG_BILINEAR_FIXED);
        imagedestroy($tiny);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        for ($i = 0; $i < 3; $i++) {
            imagefilter($out, IMG_FILTER_GAUSSIAN_BLUR);
        }

        return $out;
    }

    /** Retournée et ondulée, avec des teintes décalées : on la reconnaît à l'œil, pas à la recherche d'image. */
    private static function distort(\GdImage $image, int $seed): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $out = self::canvas($w, $h);
        $amp = max(2.0, $w * 0.07);
        $phase = ($seed % 628) / 100;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $sx = (int) round($w - 1 - $x + $amp * sin(2 * M_PI * $y / max(1, $h * 0.6) + $phase));
                $sy = (int) round($y + $amp * sin(2 * M_PI * $x / max(1, $w * 0.45) + $phase * 1.7));
                if ($sx >= 0 && $sx < $w && $sy >= 0 && $sy < $h) {
                    imagesetpixel($out, $x, $y, imagecolorat($image, $sx, $sy));
                }
            }
        }
        imagedestroy($image);
        imagefilter($out, IMG_FILTER_COLORIZE, 40, -20, 60);

        return $out;
    }

    /**
     * Un point opaque de l'image, tiré avec la graine, loin des bords (15 % à 85 %) : le cadre de
     * départ de Fragment tombe sur le sujet. Sans pixel opaque trouvé, le centre.
     *
     * @return array{0: float, 1: float}
     */
    private static function opaquePoint(\GdImage $image, int $seed): array
    {
        $random = new \Random\Randomizer(new \Random\Engine\Mt19937($seed));
        $w = imagesx($image);
        $h = imagesy($image);
        for ($i = 0; $i < 400; $i++) {
            $x = 0.15 + 0.7 * $random->getFloat(0, 1);
            $y = 0.15 + 0.7 * $random->getFloat(0, 1);
            $alpha = (imagecolorat($image, min($w - 1, (int) ($x * $w)), min($h - 1, (int) ($y * $h))) >> 24) & 0x7F;
            if ($alpha < 30) {
                return [$x, $y];
            }
        }

        return [0.5, 0.5];
    }

    /**
     * Un cadre de la fraction `size` de l'image, centré en (x, y) et gardé dans l'image, agrandi
     * à 480 de large au plus, et jamais plus de 3 fois : au-delà, GD fait des pavés, alors que le
     * navigateur, qui l'affiche à la largeur du plateau, lisse l'agrandissement.
     */
    private static function crop(\GdImage $image, float $x, float $y, float $size): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $size = max(0.05, min(1.0, $size));
        $cw = max(1, (int) round($w * $size));
        $ch = max(1, (int) round($h * $size));
        $left = (int) round(min(max(0, $x * $w - $cw / 2), $w - $cw));
        $top = (int) round(min(max(0, $y * $h - $ch / 2), $h - $ch));
        $outW = min(self::CROP_WIDTH, $cw * 3);
        $outH = max(1, (int) round($outW * $ch / $cw));
        $out = self::canvas($outW, $outH);
        imagecopyresampled($out, $image, 0, 0, $left, $top, $outW, $outH, $cw, $ch);
        imagedestroy($image);

        return $out;
    }
}
