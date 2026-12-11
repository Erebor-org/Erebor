<?php

namespace App\Dofusdb;

/** Le résumé d'une synchronisation : créés, mis à jour, désactivés et inchangés par table. */
final class SyncReport
{
    public const CREATED = 'créés';
    public const UPDATED = 'mis à jour';
    public const DEACTIVATED = 'désactivés';
    public const UNCHANGED = 'inchangés';

    /** @var array<string, array<string, int>> */
    private array $counts = [];

    /** @var array<string, array<string, int>> */
    private array $images = [];

    /** @var string[] */
    private array $warnings = [];

    /** @var array<string, int|string> */
    private array $facts = [];

    public function count(string $table, string $what, int $n = 1): void
    {
        $this->counts[$table] ??= [self::CREATED => 0, self::UPDATED => 0, self::DEACTIVATED => 0, self::UNCHANGED => 0];
        $this->counts[$table][$what] += $n;
    }

    public function image(string $folder, string $what): void
    {
        $this->images[$folder] ??= ['téléchargées' => 0, 'déjà là' => 0, 'introuvables' => 0];
        $this->images[$folder][$what]++;
    }

    public function warn(string $message): void
    {
        $this->warnings[] = $message;
    }

    public function fact(string $label, int|string $value): void
    {
        $this->facts[$label] = $value;
    }

    /** @return array<string, array<string, int>> */
    public function counts(): array
    {
        return $this->counts;
    }

    public function get(string $table, string $what): int
    {
        return $this->counts[$table][$what] ?? 0;
    }

    /** @return array<string, array<string, int>> */
    public function images(): array
    {
        return $this->images;
    }

    /** @return string[] */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string, int|string> */
    public function facts(): array
    {
        return $this->facts;
    }

    /** Vrai si la base a changé (création, mise à jour ou désactivation). */
    public function hasChanges(): bool
    {
        foreach ($this->counts as $row) {
            if ($row[self::CREATED] + $row[self::UPDATED] + $row[self::DEACTIVATED] > 0) {
                return true;
            }
        }

        return false;
    }
}
