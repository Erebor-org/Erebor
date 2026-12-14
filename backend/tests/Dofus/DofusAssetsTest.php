<?php

namespace App\Tests\Dofus;

use App\Dofus\DofusAssets;
use App\Entity\Referential\DofusJob;
use PHPUnit\Framework\TestCase;

final class DofusAssetsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/dofus-assets-' . bin2hex(random_bytes(4));
        foreach (['images/monsters/489.webp', 'images/jobs/1.webp', 'images/achievements/7.webp'] as $file) {
            @mkdir(dirname($this->dir . '/' . $file), 0775, true);
            file_put_contents($this->dir . '/' . $file, 'x');
        }
        file_put_contents($this->dir . '/VERSION', "2026-12-14\n");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function testPackPathsWithVersion(): void
    {
        $assets = new DofusAssets($this->dir, 'https://erebor-dofus.fr/');
        self::assertSame('2026-12-14', $assets->version());
        self::assertSame('/dofus/images/monsters/489.webp?v=2026-12-14', $assets->monster(489));
        self::assertSame('/dofus/images/achievements/7.webp?v=2026-12-14', $assets->achievement(7));
        self::assertSame('/dofus/images/jobs/1.webp?v=2026-12-14', $assets->jobById(2, 1));
        self::assertSame('https://erebor-dofus.fr/dofus/images/monsters/489.webp?v=2026-12-14', $assets->absolute($assets->monster(489)));
    }

    public function testRepositoryFallbacks(): void
    {
        $assets = new DofusAssets($this->dir);
        self::assertSame('/img/donjons/999.png', $assets->monster(999), 'image absente du pack');
        self::assertSame('/img/metiers/36.png', $assets->jobById(36, 30));
        self::assertNull($assets->achievement(8));
        self::assertNull($assets->monster(null));

        $none = new DofusAssets(null);
        self::assertNull($none->version());
        self::assertSame('/img/donjons/489.png', $none->monster(489));
        self::assertSame('/img/metiers/2.png', $none->job((new DofusJob(2))->setIconId(1)));
        self::assertFalse($none->has('images/monsters/489.webp'));
    }

    public function testNeverLeavesThePack(): void
    {
        $assets = new DofusAssets($this->dir);
        self::assertFalse($assets->has('../VERSION'));
        self::assertNull($assets->path('../../etc/passwd'));
    }
}
