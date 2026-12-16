<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une image envoyée sur le site (spec 12, § 11) : illustration d'événement ou skin. Elle est
 * vérifiée par son contenu, réencodée en WebP (1 600 px au plus, sans métadonnées) avec une
 * vignette de 480 px, et nommée par l'empreinte sha256 du WebP produit. L'original n'est jamais
 * gardé.
 *
 * Décision du 16 décembre 2026 : les octets vivent dans la base (bytea). Environ 60 images par an,
 * sauvegardées par le pg_dump de chaque nuit ; ni volume, ni S3. Servies par GET /media/{hash}.webp.
 */
#[ORM\Entity]
#[ORM\Table(name: 'media')]
#[ORM\UniqueConstraint(name: 'uniq_media_hash', columns: ['hash'])]
class Media
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'string', length: 64)]
    private string $hash;

    #[ORM\Column(type: 'string', length: 20)]
    private string $mime = 'image/webp';

    #[ORM\Column(type: 'smallint')]
    private int $width;

    #[ORM\Column(type: 'smallint')]
    private int $height;

    #[ORM\Column(type: 'integer')]
    private int $bytes;

    /** @var resource|string */
    #[ORM\Column(type: 'blob')]
    private $data;

    #[ORM\Column(type: 'smallint')]
    private int $thumbWidth;

    #[ORM\Column(type: 'smallint')]
    private int $thumbHeight;

    /** @var resource|string */
    #[ORM\Column(type: 'blob')]
    private $thumb;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'uploaded_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $uploadedBy;

    #[ORM\Column(type: 'datetimetz_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $hash, string $data, int $width, int $height, string $thumb, int $thumbWidth, int $thumbHeight, ?User $by, \DateTimeImmutable $now)
    {
        $this->hash = $hash;
        $this->data = $data;
        $this->bytes = strlen($data);
        $this->width = $width;
        $this->height = $height;
        $this->thumb = $thumb;
        $this->thumbWidth = $thumbWidth;
        $this->thumbHeight = $thumbHeight;
        $this->uploadedBy = $by;
        $this->createdAt = $now;
    }

    public function getId(): ?int { return $this->id; }
    public function getHash(): string { return $this->hash; }
    public function getMime(): string { return $this->mime; }
    public function getWidth(): int { return $this->width; }
    public function getHeight(): int { return $this->height; }
    public function getBytes(): int { return $this->bytes; }
    public function getThumbWidth(): int { return $this->thumbWidth; }
    public function getThumbHeight(): int { return $this->thumbHeight; }
    public function getUploadedBy(): ?User { return $this->uploadedBy; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getData(): string { return self::read($this->data); }
    public function getThumb(): string { return self::read($this->thumb); }

    /** @param resource|string $value */
    private static function read($value): string
    {
        if (is_resource($value)) {
            rewind($value);

            return (string) stream_get_contents($value);
        }

        return (string) $value;
    }
}
