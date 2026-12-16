<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Events\EventVocabulary as V;

/**
 * Le moment d'un événement (spec 12, § 3), calculé à partir du statut et des dates (UTC), jamais
 * enregistré. Le front ne fait que l'afficher et tenir le compte à rebours.
 *
 * Le concours de skin : le dépôt va jusqu'à `registration_closes_at` (« Dépôt des skins »), le vote
 * de `skin_vote_starts_at` à `skin_vote_ends_at` (« En cours · vote »), puis les résultats à venir.
 */
final class EventMoment
{
    public static function of(CommunityEvent $e, \DateTimeImmutable $now): string
    {
        return match ($e->getStatus()) {
            V::DRAFT => V::M_DRAFT,
            V::POLL => V::M_POLL,
            V::CLOSED => V::M_DONE,
            V::CANCELLED => V::M_CANCELLED,
            default => self::published($e, $now),
        };
    }

    /** Le groupe de la page des événements, ou null pour un brouillon (visible des seuls gestionnaires). */
    public static function group(string $moment): ?string
    {
        return match ($moment) {
            V::M_POLL, V::M_OPEN, V::M_CLOSED_REG => V::G_UPCOMING,
            V::M_LIVE, V::M_RESULTS_PENDING => V::G_LIVE,
            V::M_DONE, V::M_CANCELLED => V::G_DONE,
            default => null,
        };
    }

    /** Les inscriptions (et le dépôt des skins) sont ouvertes. */
    public static function registrationOpen(CommunityEvent $e, \DateTimeImmutable $now): bool
    {
        return self::of($e, $now) === V::M_OPEN;
    }

    /** Le vote du concours de skin est ouvert. */
    public static function voteOpen(CommunityEvent $e, \DateTimeImmutable $now): bool
    {
        return $e->isSkin() && self::of($e, $now) === V::M_LIVE;
    }

    /** L'événement a commencé (tirage du loto, saisie des résultats), sans être clos ni annulé. */
    public static function started(CommunityEvent $e, \DateTimeImmutable $now): bool
    {
        return in_array(self::of($e, $now), [V::M_LIVE, V::M_RESULTS_PENDING], true);
    }

    private static function published(CommunityEvent $e, \DateTimeImmutable $now): string
    {
        $starts = $e->getStartsAt();
        $closes = $e->getRegistrationClosesAt() ?? $starts;
        if ($e->isSkin()) {
            $voteStarts = $e->getSkinVoteStartsAt() ?? $closes;
            $voteEnds = $e->getSkinVoteEndsAt() ?? $e->getEndsAt();
            return match (true) {
                $closes === null || $now < $closes => V::M_OPEN,
                $voteStarts === null || $now < $voteStarts => V::M_CLOSED_REG,
                $voteEnds === null || $now < $voteEnds => V::M_LIVE,
                default => V::M_RESULTS_PENDING,
            };
        }
        $ends = $e->getEndsAt() ?? $starts;

        return match (true) {
            $closes === null || $now < $closes => V::M_OPEN,
            $starts === null || $now < $starts => V::M_CLOSED_REG,
            $ends === null || $now < $ends => V::M_LIVE,
            default => V::M_RESULTS_PENDING,
        };
    }
}
