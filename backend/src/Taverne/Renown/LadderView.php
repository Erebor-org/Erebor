<?php

namespace App\Taverne\Renown;

use App\Taverne\Appearance\AppearanceService;
use App\Taverne\ParisDay;
use App\Taverne\Play\FreeRunService;
use App\Taverne\TaverneError;
use App\Taverne\TaverneVocabulary as V;

/**
 * Les classements tels que la page les montre (spec 10, § 8 ; écran N6) : podium (3), liste
 * (50), et la ligne du membre même hors de la liste. Pseudos masqués : « Un membre d'Erebor »,
 * sans classe ni apparence, sauf pour le membre lui-même.
 */
final class LadderView
{
    public const LIST = 50;

    public function __construct(
        private readonly LadderQueries $queries,
        private readonly AppearanceService $appearance,
        private readonly ParisDay $paris,
    ) {
    }

    /**
     * @param array{period?: ?string, season?: ?string, game?: ?string, difficulty?: ?string} $q
     */
    public function show(int $userId, string $ladder, array $q, int $limit = self::LIST): array
    {
        $period = $q['period'] ?? null;
        $season = $q['season'] ?? null;
        if ($season !== null && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $season)) {
            throw TaverneError::invalid('Saison : AAAA-MM.');
        }
        $current = ParisDay::season($this->paris->today());

        $out = ['ladder' => $ladder, 'period' => null, 'season' => null, 'day' => null, 'game' => null, 'difficulty' => null, 'comingSoon' => false];
        switch ($ladder) {
            case V::LADDER_GAMES:
            case V::LADDER_HELP:
                $period ??= V::PERIOD_SEASON;
                if (!in_array($period, [V::PERIOD_DAY, V::PERIOD_SEASON, V::PERIOD_ALL], true)) {
                    throw TaverneError::invalid('Période : JOUR, SAISON ou TOUJOURS.');
                }
                $out['period'] = $period;
                if ($period === V::PERIOD_DAY) {
                    $out['day'] = ParisDay::format($this->paris->today());
                    $rows = $this->queries->ranking($ladder, null, $this->paris->today());
                } elseif ($period === V::PERIOD_SEASON) {
                    $out['season'] = $season ?? $current;
                    $rows = $this->queries->ranking($ladder, $out['season']);
                } else {
                    $rows = $this->queries->ranking($ladder);
                }
                break;
            case V::LADDER_FREE:
                $game = $q['game'] ?? V::DOFUSDLE;
                $difficulty = $q['difficulty'] ?? V::LEVEL_NORMAL;
                if (!in_array($difficulty, FreeRunService::DIFFICULTIES[$game] ?? [], true)) {
                    throw TaverneError::invalid('Jeu ou difficulté inconnus.');
                }
                $period ??= V::PERIOD_SEASON;
                if (!in_array($period, [V::PERIOD_SEASON, V::PERIOD_ALL], true)) {
                    throw TaverneError::invalid('Période : SAISON ou TOUJOURS.');
                }
                $out['period'] = $period;
                $out['game'] = $game;
                $out['difficulty'] = $difficulty;
                if ($period === V::PERIOD_SEASON) {
                    $out['season'] = $season ?? $current;
                }
                $rows = $this->queries->freeRecords($game, $difficulty, $out['season'] ? ParisDay::seasonBounds($out['season']) : null);
                break;
            case V::LADDER_DUELS:
                // Les duels arrivent avec la PR 10c.
                return ['comingSoon' => true] + $out + ['podium' => [], 'items' => [], 'me' => null, 'total' => 0];
            default:
                throw TaverneError::notFound('Classement inconnu.');
        }

        $shown = array_slice($rows, 0, $limit);
        $mine = null;
        foreach ($rows as $row) {
            if ($row['userId'] === $userId) {
                $mine = $row;
                break;
            }
        }
        $cards = $this->appearance->cards(array_values(array_unique(array_merge(array_column($shown, 'userId'), [$userId]))));
        $line = fn (array $row) => ['rank' => $row['rank'], 'points' => $row['points'], 'tries' => $row['tries'] ?? null, 'durationMs' => $row['durationMs'] ?? null, 'me' => $row['userId'] === $userId]
            + AppearanceService::forLadder($cards[$row['userId']] ?? null, $row['userId'] === $userId);
        $items = array_map($line, $shown);

        return $out + [
            'podium' => array_slice($items, 0, 3),
            'items' => $items,
            'me' => $mine !== null ? $line($mine) : null,
            'total' => count($rows),
        ];
    }
}
