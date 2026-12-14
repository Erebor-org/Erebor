<?php

namespace App\Taverne;

use App\Notification\TaverneNotifier;
use App\Taverne\Draw\PuzzleDrawer;
use App\Taverne\Play\FreeRunService;
use App\Taverne\Play\PlayService;
use App\Taverne\Reward\RewardAnnouncer;
use App\Taverne\Reward\RewardService;
use App\Taverne\Season\SeasonService;

/**
 * `app:taverne:minuit` (spec 10, § 11 ; plan de l'étape 0, § 3.8), lancée toutes les 5 minutes.
 * À chaque passage, pour le jour de Paris en cours, elle fait les étapes pas encore notées dans
 * `taverne_run` :
 * - CLOSE : les parties du jour d'avant restées en cours finissent en PERDUE ;
 * - DRAW : les énigmes du jour et du lendemain (prêtes à 00 h 00 pile, puisque tirées la veille) ;
 * - SEASON (le 1er du mois) : la saison précédente est close ;
 * - RECAP : le récap de la veille sur #taverne (rien si personne n'a joué) ;
 * - PODIUM (le 1er du mois) : le podium de la saison close sur #taverne ;
 * - OPEN : l'ouverture des jeux du jour sur #taverne, avec la mention du rôle @Joueurs ; passé
 *   1 h du matin (CronJob en retard, premier déploiement), elle est notée sans être envoyée,
 *   pour ne pas sonner les joueurs en pleine journée.
 * Chaque message part une fois : l'étape est notée avant l'envoi.
 * Et à chaque passage : les courses libres dont le temps est passé sans fin envoyée sont closes,
 * puis les récompenses rares données sont annoncées (cloche et #taverne).
 */
final class TaverneMidnight
{
    public const CLOSE = 'CLOSE';
    public const DRAW = 'DRAW';
    public const SEASON = 'SEASON';
    public const RECAP = 'RECAP';
    public const PODIUM = 'PODIUM';
    public const OPEN = 'OPEN';
    /** L'ouverture n'est plus envoyée après cette heure de Paris. */
    public const OPEN_UNTIL_HOUR = 1;

    public function __construct(
        private readonly ParisDay $paris,
        private readonly TaverneRunLog $log,
        private readonly PlayService $plays,
        private readonly PuzzleDrawer $drawer,
        private readonly SeasonService $seasons,
        private readonly RewardService $rewards,
        private readonly FreeRunService $freeRuns,
        private readonly TaverneDigest $digest,
        private readonly TaverneNotifier $notifier,
        private readonly RewardAnnouncer $announcer,
    ) {
    }

    /** @return array<string, mixed> ce qui a été fait */
    public function run(): array
    {
        $today = $this->paris->today();
        $report = ['day' => ParisDay::format($today), 'closed' => 0, 'drawn' => 0, 'season' => null, 'rewards' => 0, 'messages' => []];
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

        if (!$this->log->isDone(self::RECAP, $today) && $this->log->markDone(self::RECAP, $today)) {
            $recap = $this->digest->recap($today->modify('-1 day'));
            if ($recap['players'] > 0) {
                $this->notifier->recap($recap);
                $report['messages'][] = self::RECAP;
            }
        }

        if ($today->format('j') === '1' && !$this->log->isDone(self::PODIUM, $today) && $this->log->markDone(self::PODIUM, $today)) {
            $podium = $this->digest->podium(ParisDay::previousSeason(ParisDay::season($today)));
            if ($podium['games'] !== [] || $podium['help'] !== []) {
                $this->notifier->podium($podium);
                $report['messages'][] = self::PODIUM;
            }
        }

        if (!$this->log->isDone(self::OPEN, $today) && $this->log->markDone(self::OPEN, $today)) {
            $opening = $this->digest->opening($today);
            if ($opening['games'] !== [] && (int) $this->paris->now()->setTimezone(ParisDay::zone())->format('G') < self::OPEN_UNTIL_HOUR) {
                $this->notifier->opening($opening);
                $report['messages'][] = self::OPEN;
            }
        }

        $report['announced'] = $this->announcer->flush();

        return $report;
    }
}
