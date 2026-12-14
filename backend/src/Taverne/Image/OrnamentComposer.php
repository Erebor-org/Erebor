<?php

namespace App\Taverne\Image;

use App\Dofus\DofusAssets;
use App\Taverne\Reward\RewardCatalog;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * L'ornement d'une récompense en PNG, pour les messages Discord de #taverne (plan de l'étape 0,
 * § 3.10) : les pièces du pack montées comme en jeu autour d'une plaque vide, d'après
 * ornaments/ornaments.json (portage de tools/dofus-assets/orn_compose.py ; règles de montage dans
 * tools/dofus-assets/README.md). De l'art du jeu seulement : ni pseudo, ni titre, ni donnée de
 * membre. Comme le composant DofusOrnament du site, les pièces teintées sont ignorées.
 *
 * Seuls les ornements du catalogue des récompenses sont composés ; le PNG est gardé en cache sur
 * le disque, par version du pack.
 */
final class OrnamentComposer
{
    /** La plaque vide (avant padding), comme dans orn_compose.py. */
    private const PLATE_W = 300;
    private const PLATE_H = 70;

    public function __construct(
        private readonly DofusAssets $assets,
        #[Autowire('%kernel.cache_dir%/taverne/ornaments')] private readonly string $cacheDir,
    ) {
    }

    /** Vrai si l'ornement est celui d'une récompense du catalogue. */
    public static function isRewardOrnament(int $assetId): bool
    {
        foreach (RewardCatalog::all() as $r) {
            if ($r['asset'] === $assetId) {
                return true;
            }
        }

        return false;
    }

    /** Le chemin du PNG sur le disque (composé au premier appel), ou null sans pack ou sans ornement. */
    public function png(int $assetId): ?string
    {
        $version = $this->assets->version();
        if ($version === null || !self::isRewardOrnament($assetId)) {
            return null;
        }
        $file = sprintf('%s/%s-%d.png', $this->cacheDir, preg_replace('/[^\w.-]/', '_', $version), $assetId);
        if (is_file($file)) {
            return $file;
        }
        $entry = $this->manifest()[(string) $assetId] ?? null;
        if (!is_array($entry) || !isset($entry['parts']) || !is_array($entry['parts'])) {
            return null;
        }
        $image = $this->compose($entry);
        if ($image === null) {
            return null;
        }
        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0775, true);
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        imagepng($image, $tmp);
        imagedestroy($image);
        rename($tmp, $file);

        return $file;
    }

    private function manifest(): array
    {
        $path = $this->assets->file('ornaments/ornaments.json');

        return $path ? (json_decode((string) file_get_contents($path), true) ?: []) : [];
    }

    /** Le montage, centré sur la plaque (coordonnées relatives au centre, comme orn_compose.py). */
    private function compose(array $entry): ?\GdImage
    {
        $parts = $entry['parts'];
        $pad = array_map('floatval', $entry['padding'] ?? [0, 0, 0, 0]);
        $pw = self::PLATE_W + $pad[0] + $pad[2];
        $ph = self::PLATE_H + $pad[1] + $pad[3];

        $boxes = [];
        foreach (['top', 'bottom', 'left', 'right'] as $name) {
            $p = $parts[$name] ?? null;
            if (!is_array($p)) {
                continue;
            }
            $w = (float) $p['w'];
            $h = (float) $p['h'];
            $dx = (float) ($p['dx'] ?? 0);
            $dy = (float) ($p['dy'] ?? 0);
            $anchor = (int) ($p['anchor'] ?? 1);
            [$x, $y] = match ($name) {
                'top' => [-$w / 2 + $dx, -$ph / 2 - $h + $dy],
                'bottom' => [-$w / 2 + $dx, $ph / 2 + $dy],
                default => [
                    $name === 'left' ? -$pw / 2 - $w + $dx : $pw / 2 + $dx,
                    ($anchor === 0 ? -$ph / 2 : ($anchor === 2 ? $ph / 2 - $h : -$h / 2)) + $dy,
                ],
            };
            $boxes[$name] = [$x, $y, $w, $h, $p];
        }

        $minX = -$pw / 2;
        $minY = -$ph / 2;
        $maxX = $pw / 2;
        $maxY = $ph / 2;
        foreach ($boxes as [$x, $y, $w, $h]) {
            $minX = min($minX, $x);
            $minY = min($minY, $y);
            $maxX = max($maxX, $x + $w);
            $maxY = max($maxY, $y + $h);
        }

        $width = (int) ceil($maxX - $minX) + 2;
        $height = (int) ceil($maxY - $minY) + 2;
        $canvas = imagecreatetruecolor($width, $height);
        if ($canvas === false) {
            return null;
        }
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));
        imagealphablending($canvas, true);

        // La plaque d'abord (neuf parties étirées), puis les pièces par-dessus.
        if (isset($parts['bg']) && is_array($parts['bg'])) {
            $bg = $this->load($parts['bg']);
            if ($bg !== null) {
                $this->nine($canvas, $bg, array_map('intval', $parts['bg']['border'] ?? [0, 0, 0, 0]), (int) round(-$pw / 2 - $minX), (int) round(-$ph / 2 - $minY), (int) $pw, (int) $ph);
                imagedestroy($bg);
            }
        }
        foreach ($boxes as [$x, $y, $w, $h, $p]) {
            $piece = $this->load($p);
            if ($piece !== null) {
                imagecopy($canvas, $piece, (int) round($x - $minX), (int) round($y - $minY), 0, 0, (int) $w, (int) $h);
                imagedestroy($piece);
            }
        }

        return $canvas;
    }

    /** Une pièce du pack (la première image d'une bande animée). */
    private function load(array $part): ?\GdImage
    {
        $file = isset($part['file']) && is_string($part['file']) && preg_match('#^ornaments/\d+/[\w.~-]+\.webp$#', $part['file'])
            ? $this->assets->file($part['file'])
            : null;
        $image = $file ? @imagecreatefromwebp($file) : false;
        if ($image === false) {
            return null;
        }
        if ((int) ($part['frames'] ?? 1) > 1) {
            $frame = imagecrop($image, ['x' => 0, 'y' => 0, 'width' => (int) $part['w'], 'height' => (int) $part['h']]);
            imagedestroy($image);
            $image = $frame ?: null;
        }
        if ($image !== null) {
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }

        return $image;
    }

    /**
     * La plaque en neuf parties : coins à leur taille, bords et centre étirés.
     *
     * @param int[] $border [gauche, bas, droite, haut] (ordre de ornaments.json)
     */
    private function nine(\GdImage $canvas, \GdImage $src, array $border, int $ox, int $oy, int $w, int $h): void
    {
        [$l, $b, $r, $t] = $border + [0, 0, 0, 0];
        $sw = imagesx($src);
        $sh = imagesy($src);
        $xs = [[0, $l, 0, $l], [$l, $sw - $r, $l, $w - $r], [$sw - $r, $sw, $w - $r, $w]];
        $ys = [[0, $t, 0, $t], [$t, $sh - $b, $t, $h - $b], [$sh - $b, $sh, $h - $b, $h]];
        foreach ($xs as [$sx0, $sx1, $dx0, $dx1]) {
            foreach ($ys as [$sy0, $sy1, $dy0, $dy1]) {
                if ($sx1 > $sx0 && $sy1 > $sy0 && $dx1 > $dx0 && $dy1 > $dy0) {
                    imagecopyresampled($canvas, $src, $ox + $dx0, $oy + $dy0, $sx0, $sy0, $dx1 - $dx0, $dy1 - $dy0, $sx1 - $sx0, $sy1 - $sy0);
                }
            }
        }
    }
}
