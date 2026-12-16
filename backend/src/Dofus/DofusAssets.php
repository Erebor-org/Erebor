<?php

namespace App\Dofus;

use App\Entity\Referential\DofusJob;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Les visuels du jeu (lot 10) : chemins du pack dofus-assets, servi par le front sous /dofus/
 * (voir tools/dofus-assets/README.md). Le back lit le même pack (DOFUS_ASSETS_DIR) pour savoir
 * si une image existe ; sans pack, ou si l'image en manque, les images commitées du dépôt
 * (/img/donjons, /img/metiers) servent de secours.
 *
 * Les chemins sont ceux du front (« /dofus/images/… ?v=version ») : le navigateur les sert
 * depuis le site, jamais depuis dofusdb. absolute() en fait des adresses pour Discord.
 */
final class DofusAssets
{
    private ?string $version = null;
    private bool $versionRead = false;

    public function __construct(
        #[Autowire('%env(default::DOFUS_ASSETS_DIR)%')] private readonly ?string $dir = null,
        #[Autowire('%env(SITE_URL)%')] private readonly string $siteUrl = '',
    ) {
    }

    /** Version du pack déplié (« 2026-12-14 »), ou null sans pack. */
    public function version(): ?string
    {
        if (!$this->versionRead) {
            $this->versionRead = true;
            $file = $this->dir ? rtrim($this->dir, '/') . '/VERSION' : null;
            $this->version = $file && is_file($file) ? (trim((string) file_get_contents($file)) ?: null) : null;
        }

        return $this->version;
    }

    /** Vrai si le pack contient ce fichier (chemin relatif : « images/monsters/489.webp »). */
    public function has(string $path): bool
    {
        if ($this->version() === null || !preg_match('#^[\w-]+(/[\w.~-]+)*$#', $path) || str_contains($path, '..')) {
            return false;
        }

        return is_file(rtrim((string) $this->dir, '/') . '/' . $path);
    }

    /**
     * Chemin absolu d'un fichier du pack sur le disque du serveur, ou null. Pour les images que
     * le serveur prépare lui-même (silhouettes de la Taverne) : ce chemin ne sort jamais.
     */
    public function file(string $path): ?string
    {
        return $this->has($path) ? rtrim((string) $this->dir, '/') . '/' . $path : null;
    }

    /** Chemin absolu d'un dossier du pack (« images/illustrations »), ou null. Jamais renvoyé au front. */
    public function directory(string $path): ?string
    {
        if ($this->version() === null || !preg_match('#^[\w-]+(/[\w.~-]+)*$#', $path) || str_contains($path, '..')) {
            return null;
        }
        $dir = rtrim((string) $this->dir, '/') . '/' . $path;

        return is_dir($dir) ? $dir : null;
    }

    /** Chemin servi par le front pour un fichier du pack, ou null s'il n'y est pas. */
    public function path(string $path): ?string
    {
        return $this->has($path) ? sprintf('/dofus/%s?v=%s', ltrim($path, '/'), $this->version()) : null;
    }

    /** Image d'un monstre (boss d'un donjon) par son gfxId. */
    public function monster(?int $gfxId): ?string
    {
        if ($gfxId === null || $gfxId < 0) {
            return null;
        }

        return $this->path(sprintf('images/monsters/%d.webp', $gfxId)) ?? sprintf('/img/donjons/%d.png', $gfxId);
    }

    /** Icône d'un métier : celle du jeu (par son iconId), sinon celle du dépôt (par son id). */
    public function job(DofusJob $job): string
    {
        return $this->jobById($job->getId(), $job->getIconId());
    }

    public function jobById(int $jobId, ?int $iconId): string
    {
        return ($iconId !== null ? $this->path(sprintf('images/jobs/%d.webp', $iconId)) : null) ?? sprintf('/img/metiers/%d.png', $jobId);
    }

    /** Icône d'un succès par son iconId, ou null (pas de secours : l'interface montre un cadre vide). */
    public function achievement(?int $iconId): ?string
    {
        return $iconId !== null ? $this->path(sprintf('images/achievements/%d.webp', $iconId)) : null;
    }

    /** Adresse complète d'un chemin du site, pour Discord (« https://erebor-dofus.fr/dofus/… »). */
    public function absolute(?string $path): ?string
    {
        if ($path === null || $path === '' || preg_match('#^https?://#', $path)) {
            return $path ?: null;
        }

        return rtrim($this->siteUrl, '/') . '/' . ltrim($path, '/');
    }
}
