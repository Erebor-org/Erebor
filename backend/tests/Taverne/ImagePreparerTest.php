<?php

namespace App\Tests\Taverne;

use App\Dofus\DofusAssets;
use App\Taverne\Image\ImagePreparer;
use PHPUnit\Framework\TestCase;

/** Les images préparées par le serveur (10b, étape 1c) : silhouette, flou, déformation, cadre. */
class ImagePreparerTest extends TestCase
{
    private string $pack;
    private string $cache;

    protected function setUp(): void
    {
        $this->pack = sys_get_temp_dir() . '/erebor-pack-' . bin2hex(random_bytes(4));
        $this->cache = $this->pack . '-cache';
        mkdir($this->pack . '/images/spells', 0775, true);
        file_put_contents($this->pack . '/VERSION', 'test');
        // Une image à motifs (des bandes de couleur), 64 × 48, opaque.
        $img = imagecreatetruecolor(64, 48);
        for ($x = 0; $x < 64; $x++) {
            imageline($img, $x, 0, $x, 47, imagecolorallocate($img, ($x * 37) % 256, ($x * 91) % 256, 200));
        }
        imagewebp($img, $this->pack . '/images/spells/sort_1.webp', 100);
        imagedestroy($img);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->pack) . ' ' . escapeshellarg($this->cache));
    }

    private function preparer(): ImagePreparer
    {
        return new ImagePreparer(new DofusAssets($this->pack), $this->cache);
    }

    private static function gd(?string $png): \GdImage
    {
        self::assertNotNull($png);
        self::assertStringStartsWith("\x89PNG", $png, 'toujours réencodée en PNG');

        return imagecreatefromstring($png);
    }

    public function testEffects(): void
    {
        $p = $this->preparer();
        $path = 'images/spells/sort_1.webp';

        $black = self::gd($p->silhouette($path));
        $this->assertSame(0, imagecolorat($black, 10, 10) & 0xFFFFFF, 'silhouette : noire');

        $sharp = $p->render($path, 'blur', ['step' => 15, 'steps' => 15]);
        $blurred = $p->render($path, 'blur', ['step' => 0, 'steps' => 15]);
        $half = $p->render($path, 'blur', ['step' => 8, 'steps' => 15]);
        $this->assertNotSame($sharp, $blurred);
        $this->assertNotSame($half, $blurred, 'chaque pas change l\'image');
        $this->assertSame([64, 48], [imagesx(self::gd($blurred)), imagesy(self::gd($blurred))], 'le flou garde la taille');
        $edges = fn (\GdImage $g) => abs((imagecolorat($g, 20, 20) >> 16) - (imagecolorat($g, 21, 20) >> 16));
        $this->assertLessThan($edges(self::gd($sharp)), $edges(self::gd($blurred)), 'les bandes voisines se fondent');

        $this->assertNotSame($sharp, $p->render($path, 'distort', ['seed' => 3]));
        $this->assertNotSame($p->render($path, 'distort', ['seed' => 3]), $p->render($path, 'distort', ['seed' => 200]), 'la graine change la déformation');

        $crop = self::gd($p->render($path, 'crop', ['x' => 0.9, 'y' => 0.1, 'size' => 0.25]));
        $this->assertSame(48, imagesx($crop), 'un cadre de 16 px agrandi 3 fois, pas plus');
        $this->assertSame(36, imagesy($crop), 'aux proportions de l\'image');
        $this->assertNotSame($p->render($path, 'crop', ['seed' => 1, 'size' => 0.25]), $p->render($path, 'crop', ['seed' => 2, 'size' => 0.25]), 'la graine choisit le point');

        $this->assertNull($p->render('images/spells/absent.webp', 'blur', ['step' => 0, 'steps' => 15]), 'image absente du pack');
    }

    public function testCacheAndUnknownEffect(): void
    {
        $p = $this->preparer();
        $first = $p->render('images/spells/sort_1.webp', 'crop', ['size' => 0.5, 'x' => 0.5, 'y' => 0.5]);
        $this->assertCount(1, glob($this->cache . '/*.png'));
        $this->assertSame($first, $p->render('images/spells/sort_1.webp', 'crop', ['y' => 0.5, 'x' => 0.5, 'size' => 0.5]), 'mêmes paramètres, même fichier en cache');
        $this->assertCount(1, glob($this->cache . '/*.png'));
        foreach (glob($this->cache . '/*.png') as $file) {
            $this->assertStringNotContainsString('sort_1', $file, 'nom haché');
        }

        $this->expectException(\InvalidArgumentException::class);
        $p->render('images/spells/sort_1.webp', 'zoom', []);
    }
}
