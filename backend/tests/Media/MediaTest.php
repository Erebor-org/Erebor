<?php

namespace App\Tests\Media;

use App\Media\MediaError;
use App\Media\MediaStore;
use App\Tests\DatabaseTestCase;

/**
 * Lot 12, étape 1e : les images envoyées (spec 12, § 11) : reconnues par leur contenu, réencodées
 * en WebP sans métadonnées, avec vignette, gardées en base et servies publiquement sous leur
 * empreinte.
 */
class MediaTest extends DatabaseTestCase
{
    private function store(): MediaStore
    {
        return static::getContainer()->get(MediaStore::class);
    }

    private static function png(int $w, int $h, bool $alpha = false): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 200, 30, 30, $alpha ? 127 : 0));
        imagefilledrectangle($img, 0, 0, (int) ($w / 2), (int) ($h / 2), imagecolorallocatealpha($img, 20, 120, 200, 0));
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private static function jpeg(int $w, int $h): string
    {
        $img = imagecreatetruecolor($w, $h);
        imagefilledrectangle($img, 0, 0, (int) ($w / 2), $h, imagecolorallocate($img, 250, 250, 250));
        ob_start();
        imagejpeg($img, null, 90);

        return (string) ob_get_clean();
    }

    /** Un JPEG avec un bloc EXIF qui ne porte que l'orientation (6 = tourner de 90° à droite). */
    private static function rotatedJpeg(int $w, int $h, int $orientation): string
    {
        $tiff = 'MM' . pack('n', 42) . pack('N', 8) . pack('n', 1) . pack('nnN', 0x0112, 3, 1) . pack('n', $orientation) . "\0\0" . pack('N', 0);
        $app1 = "Exif\0\0" . $tiff;
        $jpeg = self::jpeg($w, $h);

        return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
    }

    public function testReencodesToWebpWithAThumbnail(): void
    {
        $media = $this->store()->ingest(self::png(2400, 1200, true), null);

        $data = $media->getData();
        $this->assertSame('RIFF', substr($data, 0, 4));
        $this->assertSame('WEBP', substr($data, 8, 4));
        $this->assertSame(hash('sha256', $data), $media->getHash(), 'nommée par l\'empreinte du WebP produit');
        $this->assertSame([1600, 800], [$media->getWidth(), $media->getHeight()]);
        $this->assertSame([480, 240], [$media->getThumbWidth(), $media->getThumbHeight()]);
        $this->assertSame('WEBP', substr($media->getThumb(), 8, 4));
        $this->assertSame([480, 240], array_slice(getimagesizefromstring($media->getThumb()), 0, 2));

        $small = $this->store()->ingest(self::png(300, 200), null);
        $this->assertSame([300, 200, 300, 200], [$small->getWidth(), $small->getHeight(), $small->getThumbWidth(), $small->getThumbHeight()], 'jamais agrandie');
    }

    public function testSameImageIsKeptOnce(): void
    {
        $bytes = self::png(640, 480);
        $first = $this->store()->ingest($bytes, null);
        $second = $this->store()->ingest($bytes, null);
        $this->assertSame($first->getId(), $second->getId());
        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT count(*) FROM media WHERE hash = :h', ['h' => $first->getHash()]));
    }

    public function testHiddenContentAndMetadataDoNotSurvive(): void
    {
        // Un JPEG « polyglotte » : du PHP collé à la fin, et un commentaire dans les métadonnées.
        $jpeg = self::jpeg(400, 300);
        $jpeg = substr($jpeg, 0, 2) . "\xFF\xFE" . pack('n', 2 + 15) . 'secret-comment!' . substr($jpeg, 2) . '<?php system($_GET["c"]); ?>';
        $media = $this->store()->ingest($jpeg, null);
        $this->assertStringNotContainsString('<?php', $media->getData());
        $this->assertStringNotContainsString('secret-comment', $media->getData());
        $this->assertStringNotContainsString('<?php', $media->getThumb());
    }

    public function testPhoneOrientationIsApplied(): void
    {
        $media = $this->store()->ingest(self::rotatedJpeg(400, 300, 6), null);
        $this->assertSame([300, 400], [$media->getWidth(), $media->getHeight()], 'une photo couchée est redressée');
    }

    /** @return iterable<string, array{string, string}> */
    public static function refused(): iterable
    {
        yield 'vide' => ['', 'empty'];
        yield 'texte nommé .png' => ['Bonjour, je ne suis pas une image.', 'type'];
        yield 'SVG' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"><rect width="10" height="10"/></svg>', 'type'];
        yield 'HTML' => ['<!DOCTYPE html><html><script>alert(1)</script></html>', 'type'];
        yield 'GIF' => [base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 'type'];
        yield 'PNG tronqué' => [substr(self::png(200, 200), 0, 60), 'type'];
        // Une « bombe » : un en-tête PNG qui annonce 10 000 × 10 000 pixels, refusé avant d'être décodé.
        yield 'bombe de pixels' => ["\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . pack('NN', 10000, 10000) . "\x08\x06\0\0\0" . pack('N', 0), 'too_many_pixels'];
        yield 'plus de 8 Mo' => ["\x89PNG\r\n\x1a\n" . str_repeat("\0", MediaStore::MAX_BYTES), 'too_large'];
        yield 'WebP animé' => ['RIFF' . pack('V', 30) . 'WEBPVP8X' . pack('V', 10) . "\x02" . str_repeat("\0", 9) . 'ANIM' . pack('V', 6) . str_repeat("\0", 6), 'animated'];
    }

    /** @dataProvider refused */
    public function testRefusesWhatIsNotARealImage(string $bytes, string $reason): void
    {
        try {
            $this->store()->ingest($bytes, null);
            $this->fail('Refus attendu : ' . $reason);
        } catch (MediaError $e) {
            $this->assertSame($reason, $e->reason(), $e->getMessage());
        }
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT count(*) FROM media'));
    }

    public function testServedPubliclyWithLongCacheAndEtag(): void
    {
        $media = $this->store()->ingest(self::png(1000, 500), null);
        $hash = $media->getHash();

        $this->client->request('GET', "/media/$hash.webp");
        $response = $this->client->getResponse();
        $this->assertSame(200, $response->getStatusCode(), 'sans connexion');
        $this->assertSame('image/webp', $response->headers->get('Content-Type'));
        $this->assertSame($media->getData(), $response->getContent());
        $this->assertStringContainsString('max-age=31536000', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('immutable', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $response->headers->get('Cache-Control'));
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));

        $this->client->request('GET', "/media/$hash.webp", [], [], ['HTTP_IF_NONE_MATCH' => $response->headers->get('ETag')]);
        $this->assertSame(304, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', "/media/$hash-480.webp");
        $this->assertSame($media->getThumb(), $this->client->getResponse()->getContent());

        $this->client->request('GET', '/media/' . str_repeat('a', 64) . '.webp');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
        $this->client->request('GET', '/media/../../etc/passwd');
        $this->assertSame(404, $this->client->getResponse()->getStatusCode());
    }
}
