<?php

namespace App\Taverne;

use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\Play\FreeRunService;
use App\Taverne\Play\PlayService;
use App\Taverne\Reward\RewardService;
use App\Taverne\Season\SeasonService;

/**
 * `app:taverne:minuit` (spec 10, § 11 ; plan de l'étape 0, § 3.8), lancée toutes les 5 minutes.
 * À chaque passage, pour le jour de Paris en cours, elle fait les étapes pas encore notées dans
 * `taverne_run` :
 * - CLOSE : les parties du jour d'avant restées en cours finissent en PERDUE ;
 * - DRAW : les énigmes du jour et du lendemain (prêtes à 00 h 00 pile, puisque tirées la veille) ;
 * - SEASON (le 1er du mois) : la saison précédente est close.
 * Et à chaque passage : les courses libres dont le temps est passé sans fin envoyée sont closes.
 * Les messages Discord (ouverture, récap, podium) s'y ajoutent à l'étape 5.
 */
final class TaverneMidnight
{
    public const CLOSE = 'CLOSE';
    public const DRAW = 'DRAW';
    public const SEASON = 'SEASON';

    public function __construct(
        private readonly ParisDay $paris,
        private readonly TaverneRunLog $log,
        private readonly PlayService $plays,
        private readonly PuzzleDrawer $drawer,
        private readonly SeasonService $seasons,
        private readonly RewardService $rewards,
        private readonly FreeRunService $freeRuns,
    ) {
    }

    /** @return array<string, mixed> ce qui a été fait */
    public function run(): array
    {
        $today = $this->paris->today();
        $report = ['day' => ParisDay::format($today), 'closed' => 0, 'drawn' => 0, 'season' => null, 'rewards' => 0];
        $report['freeRuns'] = $this->freeRuns->sweep();

        if (!$this->log->isDone(self::CLOSE, $today)) {
            $users = $this->plays->closeBefore($today);
            $report['closed'] = count($users);
            $report['rewards'] += count($this->rewards->evaluate($users));
            $this->log->markDone(self::CLOSE, $today);
        }

        if (!$this->log->isDone(self::DRAW, $today->modify('+1 day'))) {
            $report['drawn'] = count($this->drawer->drawDay($today)) + count($this->drawer->drawDay($today->modify('+1 day')));
            $this->log->markDone(self::DRAW, $today->modify('+1 day'));
        }

        if ($today->format('j') === '1' && !$this->log->isDone(self::SEASON, $today)) {
            $season = ParisDay::previousSeason(ParisDay::season($today));
            $closed = $this->seasons->close($season);
            $report['season'] = $season;
            $report['rewards'] += count($closed['granted']);
            $this->log->markDone(self::SEASON, $today);
        }

        return $report;
    }
}
