<?php

namespace App\Taverne\Draw;

use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier de Dofusdle : Normal = boss de donjon et recherchés ; Expert = tout le bestiaire
 * tirable (spec 10, § 5). Seulement des monstres actifs et tirables (montrés au bestiaire, avec
 * une image du pack), et un seul par nom : deux homonymes rendraient la réponse ambiguë.
 */
final class DofusdlePool implements TargetPool
{
    public function __construct(
        private readonly Connection $db,
        #[Autowire('%app.taverne.no_repeat_days%')] private readonly int $noRepeatDays = 120,
    ) {
    }

    public function game(): string
    {
        return V::DOFUSDLE;
    }

    public function candidates(string $level): array
    {
        $types = V::DOFUSDLE_POOLS[$level] ?? [];
        if ($types === []) {
            return [];
        }

        return array_map('intval', $this->db->fetchFirstColumn(<<<'SQL'
            SELECT min(id) FROM dofus_monster
            WHERE is_active AND is_visible AND type IN (:types)
            GROUP BY lower(name)
            ORDER BY 1
            SQL, ['types' => $types], ['types' => ArrayParameterType::STRING]));
    }

    public function noRepeatDays(): int
    {
        return $this->noRepeatDays;
    }

    public function preferNeverDrawn(): bool
    {
        return false;
    }
}
