<?php

namespace App\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les notifications « Nouvelle demande qui te correspond » (MATCH, spec 09 § 6) : une seule fois,
 * à la création, aux membres actifs pour qui la demande a une raison (§ 7), jamais à l'auteur, au
 * plus 30 (décision du 13 décembre 2026). Au-delà, priorité aux membres dispo au créneau, puis à
 * la relation la plus forte (fait passer, partant, cherche, succès), puis au niveau.
 */
final class MatchNotifications
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EntraideMembers $members,
        private readonly MemberMatcher $matcher,
        private readonly SiteNotifications $notify,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return int[] les comptes prévenus */
    public function send(HelpRequest $request): array
    {
        $candidates = array_slice($this->candidates($request), 0, EntraideVocabulary::MATCH_NOTIFICATION_LIMIT);
        foreach ($candidates as $c) {
            $this->notify->match($request, $this->em->getReference(User::class, $c['id']), $c['reason']);
        }
        $this->em->flush();

        return array_column($candidates, 'id');
    }

    /**
     * L'aperçu de l'assistant : combien de membres la demande toucherait (sans plafond), et les
     * premiers par priorité.
     *
     * @return array{count: int, userIds: int[]}
     */
    public function preview(HelpRequest $request, int $first = 3): array
    {
        $candidates = $this->candidates($request);

        return ['count' => count($candidates), 'userIds' => array_column(array_slice($candidates, 0, $first), 'id')];
    }

    /** @return list<array{id: int, reason: string, sort: array}> triés par priorité */
    private function candidates(HelpRequest $request): array
    {
        $achievementIds = array_map(fn ($a) => $a->getId(), $request->getAchievements()->toArray());
        $at = $request->getStartsAt() ?? $this->clock->now();
        $candidates = [];
        foreach ($this->members->snapshots($this->members->activeUserIds()) as $id => $snapshot) {
            if ($id === $request->getAuthor()->getId()) {
                continue;
            }
            $reason = $this->matcher->reason($request, $achievementIds, $snapshot);
            if ($reason !== null) {
                $relation = $this->matcher->relation($request, $achievementIds, $snapshot);
                $candidates[] = [
                    'id' => $id,
                    'reason' => $reason,
                    'sort' => [$snapshot->isAvailableAt($at) ? 0 : 1, -$relation['strength'], -($relation['jobLevel'] ?? 0), -($snapshot->maxLevel ?? 0), $id],
                ];
            }
        }
        usort($candidates, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return $candidates;
    }
}
