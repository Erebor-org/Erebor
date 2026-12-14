<?php

namespace App\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entraide\EntraideVocabulary as V;
use App\Member\HelpVocabulary as H;

/**
 * « Me correspond » (spec 09, § 7) : la première raison trouvée, dans cet ordre, ou null.
 * 1. DONJON : je le fais passer, j'y suis partant, je le cherche, je vise un de ses succès ;
 * 2. METIER : j'ai ce métier au niveau demandé sur un de mes personnages ;
 * 3. QUETE ou AUTRE datée : j'ai un créneau de dispo au moment prévu.
 * Il faut aussi avoir le niveau minimum de la demande.
 *
 * Les succès de la demande sont passés à part ($achievementIds) : ils sont chargés en lot par la
 * vue, pour ne pas ouvrir la collection de chaque demande.
 */
final class MemberMatcher
{
    public const REASON_CARRY = 'Tu fais passer ce donjon';
    public const REASON_PARTANT = 'Tu es partant pour ce donjon';
    public const REASON_CHERCHE = 'Tu cherches ce donjon';
    public const REASON_TARGET = 'Tu vises ce succès';
    public const REASON_JOB = 'Tu as ce métier';
    public const REASON_TIME = 'Tu joues à ce moment';

    /** Poids des relations pour trier (notifications MATCH, membres qui correspondent). */
    private const STRENGTH = [H::CARRY => 4, H::PARTANT => 3, H::CHERCHE => 2];

    /** @param int[] $achievementIds */
    public function reason(HelpRequest $request, array $achievementIds, MemberSnapshot $me): ?string
    {
        if (!$me->hasLevel($request->getMinLevel())) {
            return null;
        }

        return match ($request->getType()) {
            V::DONJON => $this->dungeonReason($request, $achievementIds, $me),
            V::METIER => $this->hasJob($request, $me) ? self::REASON_JOB : null,
            default => $request->getStartsAt() !== null && $me->isAvailableAt($request->getStartsAt()) ? self::REASON_TIME : null,
        };
    }

    /**
     * La relation d'un membre à l'objectif d'une demande, pour la vue de l'auteur (M3) :
     * état du donjon, succès visés parmi ceux de la demande, niveau du métier.
     *
     * @param int[] $achievementIds
     * @return array{dungeon: ?string, targets: int[], jobLevel: ?int, strength: int}
     */
    public function relation(HelpRequest $request, array $achievementIds, MemberSnapshot $member): array
    {
        $dungeon = $request->getDungeon() !== null ? ($member->dungeons[$request->getDungeon()->getId()] ?? null) : null;
        $targets = array_values(array_filter($achievementIds, fn (int $id) => isset($member->targets[$id])));
        $jobLevel = $request->getJob() !== null ? ($member->jobs[$request->getJob()->getId()] ?? null) : null;

        return [
            'dungeon' => $request->getType() === V::DONJON ? $dungeon : null,
            'targets' => $request->getType() === V::DONJON ? $targets : [],
            'jobLevel' => $request->getType() === V::METIER ? $jobLevel : null,
            'strength' => (self::STRENGTH[$dungeon] ?? 0) + count($targets),
        ];
    }

    /**
     * « Membres qui correspondent » (M3, auteur) : DONJON, ceux qui font passer, sont partants,
     * cherchent ou visent un des succès ; METIER, ceux qui ont le métier au niveau ; QUETE et
     * AUTRE, ceux qui ont le niveau minimum et sont dispo au créneau.
     *
     * @param int[] $achievementIds
     */
    public function isCandidate(HelpRequest $request, array $achievementIds, MemberSnapshot $member, \DateTimeInterface $now): bool
    {
        return match ($request->getType()) {
            V::DONJON => $this->dungeonReason($request, $achievementIds, $member) !== null,
            V::METIER => $this->hasJob($request, $member),
            default => $member->hasLevel($request->getMinLevel()) && $member->isAvailableAt($request->getStartsAt() ?? $now),
        };
    }

    /** @param int[] $achievementIds */
    private function dungeonReason(HelpRequest $request, array $achievementIds, MemberSnapshot $me): ?string
    {
        $status = $request->getDungeon() !== null ? ($me->dungeons[$request->getDungeon()->getId()] ?? null) : null;
        if ($status !== null) {
            return match ($status) {
                H::CARRY => self::REASON_CARRY,
                H::PARTANT => self::REASON_PARTANT,
                default => self::REASON_CHERCHE,
            };
        }
        foreach ($achievementIds as $id) {
            if (isset($me->targets[$id])) {
                return self::REASON_TARGET;
            }
        }

        return null;
    }

    private function hasJob(HelpRequest $request, MemberSnapshot $me): bool
    {
        $level = $request->getJob() !== null ? ($me->jobs[$request->getJob()->getId()] ?? null) : null;

        return $level !== null && $level >= ($request->getJobMinLevel() ?? 0);
    }
}
