<?php

namespace App\Taverne\Renown;

use App\Taverne\ParisDay;
use App\Taverne\TaverneVocabulary as V;
use Doctrine\DBAL\Connection;

/**
 * Le registre de la Renommée (spec 10, § 3 et § 4) : la seule source des classements. On n'y
 * fait qu'ajouter des lignes, et une même source (partie, sortie…) ne s'inscrit qu'une fois par
 * membre (unique `user_id, ladder, source, ref_id`) : rejouer un événement ne double rien.
 *
 * Les deux classements ne se mélangent jamais : JEUX (parties du jour, ×2) et ENTRAIDE (sorties
 * réalisées en aidant).
 */
final class RenownLedger
{
    /** Renommée d'entraide par aidant et par sortie, et plafond par semaine et par paire. */
    public const OUTING_POINTS = 30;
    public const OUTINGS_PER_PAIR_PER_WEEK = 3;

    public function __construct(private readonly Connection $db, private readonly ParisDay $paris)
    {
    }

    /** Inscrit des points ; faux si cette source était déjà inscrite (ou s'il n'y a rien à inscrire). */
    public function record(int $userId, string $ladder, string $source, int $refId, int $points, \DateTimeInterface $day): bool
    {
        if ($points <= 0) {
            return false;
        }

        return $this->db->executeStatement(<<<'SQL'
            INSERT INTO renown_entry (user_id, ladder, points, source, ref_id, day, season, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT (user_id, ladder, source, ref_id) DO NOTHING
            SQL, [$userId, $ladder, $points, $source, $refId, ParisDay::format($day), ParisDay::season($day), $this->paris->now()->format(DATE_ATOM)]) === 1;
    }

    /**
     * La Renommée d'une partie du jour finie : son score, et autant en plus (ligne X2) si son jeu
     * est le jeu doublé du jour.
     */
    public function recordDailyPlay(int $userId, int $playId, int $score, bool $x2, \DateTimeInterface $day): void
    {
        $this->record($userId, V::LADDER_GAMES, V::SOURCE_DAILY, $playId, $score, $day);
        if ($x2) {
            $this->record($userId, V::LADDER_GAMES, V::SOURCE_X2, $playId, $score, $day);
        }
    }

    /**
     * La Renommée d'une sortie d'entraide confirmée par son auteur (décision du 14 décembre) :
     * 30 points par aidant, au plus 3 sorties comptées par semaine (lundi à dimanche, à Paris) et
     * par paire auteur–aidant ; l'auteur ne gagne rien.
     *
     * @param int[] $helperUserIds les acceptés que l'auteur a confirmés
     * @return int[] les aidants qui ont reçu des points
     */
    public function recordOuting(int $requestId, int $authorUserId, array $helperUserIds, \DateTimeInterface $outingAt): array
    {
        $day = ParisDay::dayOf($outingAt);
        $weekStart = ParisDay::weekStart($day);
        $paid = [];
        foreach (array_unique(array_map('intval', $helperUserIds)) as $helper) {
            if ($helper === $authorUserId) {
                continue;
            }
            $already = (int) $this->db->fetchOne(<<<'SQL'
                SELECT count(*) FROM renown_entry e JOIN help_request h ON h.id = e.ref_id
                WHERE e.user_id = ? AND e.ladder = ? AND e.source = ? AND h.author_id = ? AND e.ref_id <> ?
                  AND e.day >= ? AND e.day < ?
                SQL, [$helper, V::LADDER_HELP, V::SOURCE_OUTING, $authorUserId, $requestId, ParisDay::format($weekStart), ParisDay::format($weekStart->modify('+7 days'))]);
            if ($already >= self::OUTINGS_PER_PAIR_PER_WEEK) {
                continue;
            }
            if ($this->record($helper, V::LADDER_HELP, V::SOURCE_OUTING, $requestId, self::OUTING_POINTS, $day)) {
                $paid[] = $helper;
            }
        }

        return $paid;
    }
}
