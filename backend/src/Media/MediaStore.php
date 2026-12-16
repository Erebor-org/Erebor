<?php

namespace App\Media;

use App\Entity\Media;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les images envoyées (spec 12, § 11 ; décision du 16 décembre 2026 : les octets dans la base).
 *
 * Un fichier n'est jamais servi tel quel :
 * 1. il est reconnu par son contenu (finfo et l'en-tête de l'image), jamais par son nom ni par le
 *    type annoncé : PNG, JPEG ou WebP seulement (ni SVG, ni GIF) ;
 * 2. sa taille (8 Mo) et ses dimensions (24 mégapixels) sont vérifiées avant de le décoder, pour
 *    qu'une petite image « bombe » ne sature pas la mémoire ;
 * 3. il est décodé puis réencodé en WebP (1 600 px au plus sur le grand côté, qualité 82) : les
 *    métadonnées (EXIF, position GPS) et tout contenu caché disparaissent ; une photo de téléphone
 *    est d'abord redressée selon son orientation EXIF ;
 * 4. une vignette de 480 px est faite de la même façon ;
 * 5. l'image est nommée par l'empreinte sha256 du WebP produit : la même image envoyée deux fois
 *    n'est gardée qu'une fois.
 */
final class MediaStore
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    public const MAX_PIXELS = 24_000_000;
    public const MAX_SIDE = 1600;
    public const THUMB_SIDE = 480;
    public const QUALITY = 82;

    private const TYPES = [
        'image/png' => IMAGETYPE_PNG,
        'image/jpeg' => IMAGETYPE_JPEG,
        'image/webp' => IMAGETYPE_WEBP,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    public function ingest(string $bytes, ?User $by): Media
    {
        $image = $this->decode($bytes);
        try {
            [$full, $width, $height] = $this->encode($image, self::MAX_SIDE);
            [$thumb, $thumbWidth, $thumbHeight] = $this->encode($image, self::THUMB_SIDE);
        } finally {
            imagedestroy($image);
        }
        $hash = hash('sha256', $full);
        $existing = $this->em->getRepository(Media::class)->findOneBy(['hash' => $hash]);
        if ($existing !== null) {
            return $existing;
        }
        $media = new Media($hash, $full, $width, $height, $thumb, $thumbWidth, $thumbHeight, $by, $this->clock->now());
        $this->em->persist($media);
        $this->em->flush();

        return $media;
    }

    /** Vérifie le contenu et décode l'image, redressée. */
    private function decode(string $bytes): \GdImage
    {
        if ($bytes === '') {
            throw new MediaError('empty', 'Le fichier est vide.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new MediaError('too_large', 'L\'image fait 8 Mo au plus.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $info = @getimagesizefromstring($bytes);
        if (!isset(self::TYPES[$mime]) || $info === false || $info[2] !== self::TYPES[$mime]) {
            throw new MediaError('type', 'Envoie une image PNG, JPEG ou WebP.');
        }
        [$width, $height] = $info;
        if ($width < 1 || $height < 1) {
            throw new MediaError('type', 'Cette image est illisible.');
        }
        if ($width * $height > self::MAX_PIXELS) {
            throw new MediaError('too_many_pixels', 'L\'image est trop grande : 24 mégapixels au plus.');
        }
        if ($mime === 'image/webp' && self::isAnimatedWebp($bytes)) {
            throw new MediaError('animated', 'Les images animées ne sont pas acceptées.');
        }

        // Une image de 24 Mpx décodée occupe environ 100 Mo : la limite du processus est relevée
        // pour ce seul appel.
        $limit = ini_get('memory_limit');
        if ($limit !== '-1' && self::toBytes((string) $limit) < 384 * 1024 * 1024) {
            ini_set('memory_limit', '384M');
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new MediaError('type', 'Cette image est illisible ou abîmée.');
        }
        if ($mime === 'image/jpeg') {
            $image = self::orient($image, self::jpegOrientation($bytes));
        }

        return $image;
    }

    /** @return array{string, int, int} le WebP, sa largeur et sa hauteur */
    private function encode(\GdImage $source, int $maxSide): array
    {
        $w = imagesx($source);
        $h = imagesy($source);
        $scale = min(1, $maxSide / max($w, $h));
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));

        $target = imagecreatetruecolor($tw, $th);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 0, 0, 0, 127));
        imagecopyresampled($target, $source, 0, 0, 0, 0, $tw, $th, $w, $h);

        ob_start();
        $ok = imagewebp($target, null, self::QUALITY);
        $webp = (string) ob_get_clean();
        imagedestroy($target);
        if (!$ok || $webp === '') {
            throw new MediaError('encode', 'L\'image n\'a pas pu être préparée.');
        }

        return [$webp, $tw, $th];
    }

    /** Un WebP animé (chunk VP8X avec le drapeau d'animation) : GD ne sait pas le décoder. */
    private static function isAnimatedWebp(string $bytes): bool
    {
        return substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20] ?? "\0") & 0x02) !== 0;
    }

    /** L'orientation EXIF d'un JPEG (1 à 8), lue sans l'extension exif. */
    private static function jpegOrientation(string $bytes): int
    {
        $offset = 2;
        $length = strlen($bytes);
        while ($offset + 4 <= $length && $bytes[$offset] === "\xFF") {
            $marker = ord($bytes[$offset + 1]);
            $size = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($marker === 0xE1 && substr($bytes, $offset + 4, 6) === "Exif\0\0") {
                $tiff = substr($bytes, $offset + 10, $size - 8);
                $le = substr($tiff, 0, 2) === 'II';
                $u16 = fn (int $at) => unpack($le ? 'v' : 'n', substr($tiff, $at, 2))[1] ?? 0;
                $u32 = fn (int $at) => unpack($le ? 'V' : 'N', substr($tiff, $at, 4))[1] ?? 0;
                if (strlen($tiff) < 8) {
                    return 1;
                }
                $ifd = $u32(4);
                $entries = $u16($ifd);
                for ($i = 0; $i < $entries; $i++) {
                    $entry = $ifd + 2 + $i * 12;
                    if ($entry + 12 > strlen($tiff)) {
                        break;
                    }
                    if ($u16($entry) === 0x0112) {
                        $value = $u16($entry + 8);

                        return $value >= 1 && $value <= 8 ? $value : 1;
                    }
                }

                return 1;
            }
            if ($marker === 0xDA || $size < 2) {
                break; // début des données de l'image : plus de métadonnées
            }
            $offset += 2 + $size;
        }

        return 1;
    }

    private static function orient(\GdImage $image, int $orientation): \GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180,
            5, 6 => 270, // imagerotate tourne dans le sens inverse des aiguilles d'une montre
            7, 8 => 90,
            default => 0,
        };
        if ($angle === 0) {
            return $image;
        }
        $rotated = imagerotate($image, $angle, 0);
        if ($rotated === false) {
            return $image;
        }
        imagedestroy($image);

        return $rotated;
    }

    private static function toBytes(string $value): int
    {
        $unit = strtoupper(substr($value, -1));
        $n = (int) $value;

        return match ($unit) {
            'G' => $n * 1024 ** 3,
            'M' => $n * 1024 ** 2,
            'K' => $n * 1024,
            default => $n,
        };
    }
}
