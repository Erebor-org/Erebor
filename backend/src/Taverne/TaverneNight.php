<?php

namespace App\Taverne;

use App\Taverne\Progress\ProgressService;
use App\Taverne\Reward\RarityService;
use App\Taverne\Reward\RewardAnnouncer;
use App\Taverne\Reward\RewardService;

/**
 * `app:taverne:nuit` (spec 10, § 11), une fois par nuit : les récompenses de tous les membres
 * actifs (assiduité, série, ancienneté…), puis la rareté réelle, puis la progression de la veille.
 * Chaque étape une fois par jour de Paris (`taverne_run`), sauf avec --force.
 */
final class TaverneNight
{
    public const REWARDS = 'REWARDS';
    public const RARITY = 'RARITY';
    public const PROGRESS = 'PROGRESS';

    public function __construct(
        private readonly ParisDay $paris,
        private readonly TaverneRunLog $log,
        private readonly TaverneMembers $members,
        private readonly RewardService $rewards,
        private readonly RarityService $rarity,
        private readonly ProgressService $progress,
        private readonly RewardAnnouncer $announcer,
    ) {
    }

    /** @return array<string, mixed> */
    public function run(bool $force = false): array
    {
        $today = $this->paris->today();
        $yesterday = $today->modify('-1 day');
        $report = ['day' => ParisDay::format($today), 'rewards' => null, 'rarity' => null, 'progress' => null];

        if ($force || !$this->log->isDone(self::REWARDS, $today)) {
            $report['rewards'] = count($this->rewards->evaluate($this->members->activeUserIds()));
            $this->log->markDone(self::REWARDS, $today);
        }
        if ($force || !$this->log->isDone(self::RARITY, $today)) {
            $report['rarity'] = $this->rarity->recompute();
            $this->log->markDone(self::RARITY, $today);
        }
        if ($force || !$this->log->isDone(self::PROGRESS, $yesterday)) {
            $report['progress'] = $this->progress->snapshot($yesterday);
            $this->log->markDone(self::PROGRESS, $yesterday);
        }
        // Après la rareté : « Obtenu par x % » est à jour.
        $report['announced'] = $this->announcer->flush();

        return $report;
    }
}
