<?php

namespace App\Entraide;

use App\Dofus\DofusAssets;
use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\HelpRequestMember;
use App\Entity\Member\MemberProfile;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use App\Member\HelpVocabulary;
use App\Taverne\Season\ChampionService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les demandes en JSON (spec 09, § 5) : la carte du tableau et le détail de M3.
 *
 * Tout est chargé en lot pour une liste de demandes : étiquettes, succès, acceptés, fiches des
 * membres et personnages choisis, profil du lecteur (une requête par table, jamais par demande).
 *
 * Confidentialité : ni ID ni pseudo Discord ; les messages d'inscription ne sont rendus qu'à
 * l'auteur de la demande et à l'inscrit lui-même (spec § 4).
 */
final class HelpRequestView
{
    private const MATCHING_LIMIT = 20;
    private const SLOT_WORD = ['MATIN' => 'matin', 'APRES_MIDI' => 'après-midi', 'SOIR' => 'soir', 'NUIT' => 'nuit'];
    private const DAY_WORD = ['lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi', 'dimanche'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EntraideMembers $members,
        private readonly MemberMatcher $matcher,
        private readonly HelpRequestService $service,
        private readonly HelpRequestQueries $queries,
        private readonly ClockInterface $clock,
        private readonly DofusAssets $assets,
        private readonly ChampionService $champions,
    ) {
    }

    /**
     * Les cartes d'une liste de demandes, avec « me correspond » pour le lecteur.
     *
     * @param HelpRequest[] $requests
     * @return list<array>
     */
    /**
     * @param MemberSnapshot|null $me le profil du lecteur, s'il est déjà lu (sinon il l'est ici)
     */
    public function cards(array $requests, User $viewer, ?MemberSnapshot $me = null): array
    {
        // Rien à montrer : ni profils ni fiches à lire (audit des lenteurs).
        if ($requests === []) {
            return [];
        }
        $context = $this->context($requests, [$viewer->getId()], [], $me);
        $me = $context['snapshots'][$viewer->getId()] ?? new MemberSnapshot($viewer->getId());

        return array_map(fn (HelpRequest $r) => $this->card($r, $context, $me), $requests);
    }

    /**
     * Le nombre de demandes où le lecteur a sa place (`match` d'une carte), sans construire les
     * cartes : son profil et les succès des demandes suffisent. Sert au badge des onglets de
     * l'entraide (GET /me/help-summary), lu sur chaque page de l'entraide.
     *
     * @param HelpRequest[] $requests
     */
    public function matchCount(array $requests, User $viewer): int
    {
        $requests = array_values(array_filter($requests, fn (HelpRequest $r) => $r->getAuthor()->getId() !== $viewer->getId()));
        if ($requests === []) {
            return 0;
        }
        $achievements = [];
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT request_id, achievement_id FROM help_request_achievement WHERE request_id IN (:ids)',
            ['ids' => array_map(fn (HelpRequest $r) => $r->getId(), $requests)], ['ids' => ArrayParameterType::INTEGER],
        ) as $row) {
            $achievements[(int) $row['request_id']][] = (int) $row['achievement_id'];
        }
        $me = $this->members->snapshots([$viewer->getId()])[$viewer->getId()] ?? new MemberSnapshot($viewer->getId());

        return count(array_filter($requests, fn (HelpRequest $r) => $this->matcher->reason($r, $achievements[$r->getId()] ?? [], $me) !== null));
    }

    /** Le détail d'une demande pour le lecteur : membre, ou auteur (inscriptions, membres qui correspondent). */
    public function detail(HelpRequest $request, User $viewer): array
    {
        $isAuthor = $request->isAuthor($viewer);
        $participations = $this->em->getRepository(HelpRequestMember::class)->findBy(['request' => $request]);
        $userIds = [$viewer->getId(), ...array_map(fn (HelpRequestMember $p) => $p->getUser()->getId(), $participations)];
        $candidates = [];
        if ($isAuthor && $request->getStatus() === V::STATUS_OPEN) {
            $candidates = $this->members->activeUserIds();
            $userIds = [...$userIds, ...$candidates];
        }
        $context = $this->context([$request], $userIds, $participations);
        $me = $context['snapshots'][$viewer->getId()] ?? new MemberSnapshot($viewer->getId());
        $achievementIds = array_column($context['achievements'][$request->getId()] ?? [], 'id');

        $view = $this->card($request, $context, $me);
        $view['achievements'] = $this->achievementsDetail($request, $context, $viewer);
        $view['closedAt'] = $request->getClosedAt()?->format(DATE_ATOM);
        $view['closedByTableRonde'] = $request->getClosedBy() !== null && !$request->isAuthor($request->getClosedBy());
        $view['discordPosted'] = $request->getDiscordPostedAt() !== null;
        $view['group'] = $this->group($request, $context);
        $view['viewer'] = [
            'isAuthor' => $isAuthor,
            'canModerate' => !$isAuthor && $this->service->isTableRonde($viewer),
            'participation' => $this->myParticipation($request, $viewer, $participations, $context),
            'conflicts' => $this->conflicts($request, $viewer),
            'characters' => $this->eligible($request, $viewer, $context),
            'reminder' => $this->reminder($request, $viewer),
        ];

        if ($isAuthor) {
            $slotAt = $request->getStartsAt() ?? $this->now();
            $view['slotLabel'] = $request->getStartsAt() !== null ? $this->slotLabel($request->getStartsAt()) : 'maintenant';
            $view['applications'] = $this->applications($request, $participations, $context, $achievementIds, $slotAt);
            $view['matchingMembers'] = $request->getStatus() === V::STATUS_OPEN
                ? $this->matchingMembers($request, $candidates, $participations, $context, $achievementIds, $slotAt)
                : [];
        }

        return $view;
    }

    // ---------------------------------------------------------------- la carte

    private function card(HelpRequest $r, array $context, MemberSnapshot $me): array
    {
        $id = $r->getId();
        $accepted = $context['accepted'][$id] ?? [];
        $author = $context['cards'][$r->getAuthor()->getId()] ?? null;
        $achievements = $context['achievements'][$id] ?? [];

        return [
            'id' => $id,
            'type' => $r->getType(),
            'typeLabel' => V::TYPE_SHORT[$r->getType()],
            'title' => EntraideFormat::title($r),
            'subtitle' => $this->subtitle($r),
            'image' => EntraideFormat::image($r, $this->assets),
            'dungeonId' => $r->getDungeon()?->getId(),
            'jobId' => $r->getJob()?->getId(),
            'jobMinLevel' => $r->getJobMinLevel(),
            'activity' => $r->getActivity(),
            'objective' => $r->getObjective(),
            'status' => $r->getStatus(),
            'statusLabel' => V::STATUSES[$r->getStatus()],
            'when' => [
                'mode' => $r->getWhenMode(),
                'startsAt' => $r->getStartsAt()?->format(DATE_ATOM),
                'label' => EntraideFormat::when($r),
                // L'heure de Paris (« 21:00 ») et le filtre « Ce soir » (à partir de 18 h) : le
                // navigateur ne recalcule pas le fuseau (spec 10.1, § 9).
                'time' => $r->getStartsAt() !== null ? ParisTime::local($r->getStartsAt())->format('H:i') : null,
                'evening' => $r->getStartsAt() !== null && (int) ParisTime::local($r->getStartsAt())->format('G') >= 18,
            ],
            'expiresAt' => $r->getExpiresAt()->format(DATE_ATOM),
            'createdAt' => $r->getCreatedAt()->format(DATE_ATOM),
            'tags' => array_map(fn (string $c) => ['code' => $c, 'label' => V::tagLabel($r->getType(), $c)], $context['tags'][$id] ?? []),
            'achievements' => array_map(fn (array $a) => ['id' => $a['id'], 'name' => $a['name']], $achievements),
            'slots' => ['accepted' => count($accepted), 'total' => $r->getSlots()],
            'members' => array_values(array_filter(array_map(fn (array $p) => $this->mini($context['cards'][$p['userId']] ?? null), $accepted))),
            'author' => $author !== null ? $this->mini($author) + [
                'character' => $context['played'][$this->playedKey($r->getAuthorCharacter()?->getId(), $r->getAuthorMule()?->getId())] ?? null,
                'rank' => $author['rank'],
            ] : null,
            'minLevel' => $r->getMinLevel(),
            'acceptance' => $r->getAcceptance(),
            'voice' => $r->hasVoice(),
            'description' => $r->getDescription(),
            'match' => $r->getAuthor()->getId() === $me->userId ? null : $this->matcher->reason($r, array_column($achievements, 'id'), $me),
            // Ma demande, et ma place (les sorties du jour : « Ma demande », « Je viens », « Complète »).
            'mine' => $r->getAuthor()->getId() === $me->userId,
            'joined' => in_array($me->userId, array_column($accepted, 'userId'), true),
        ];
    }

    private function subtitle(HelpRequest $r): string
    {
        return match ($r->getType()) {
            V::DONJON => implode(' · ', array_filter([
                $r->getDungeon()?->getOptimalLevel() !== null ? 'Niveau ' . $r->getDungeon()->getOptimalLevel() : null,
                $r->getDungeon()?->getArea()?->getName(),
            ])),
            V::METIER => 'Un artisan pour un craft ou une forgemagie',
            V::QUETE => 'Quête',
            default => V::ACTIVITIES[$r->getActivity()] ?? 'Autre activité',
        };
    }

    /** Une fiche réduite : de quoi afficher un avatar et un nom. */
    private function mini(?array $card): ?array
    {
        if ($card === null) {
            return null;
        }

        return ['userId' => $card['userId'], 'characterId' => $card['characterId'], 'pseudo' => $card['pseudo'], 'class' => $card['class'], 'sex' => $card['sex'], 'level' => $card['level'], 'crown' => $this->champions->crownOf($card['characterId'])];
    }

    // ---------------------------------------------------------------- le détail

    private function achievementsDetail(HelpRequest $r, array $context, User $viewer): array
    {
        $list = $context['achievements'][$r->getId()] ?? [];
        if ($list === []) {
            return [];
        }
        $ids = array_column($list, 'id');
        $counts = $this->em->getConnection()->fetchAllKeyValue(<<<'SQL'
            SELECT t.achievement_id, COUNT(*) FROM member_achievement_target t
            JOIN "user" u ON u.id = t.user_id JOIN characters c ON c.id = u.character_id AND c.is_archived = false
            WHERE t.achievement_id IN (:ids) AND t.user_id <> :viewer GROUP BY t.achievement_id
        SQL, ['ids' => $ids, 'viewer' => $viewer->getId()], ['ids' => ArrayParameterType::INTEGER]);

        return array_map(fn (array $a) => $a + ['othersTargeting' => (int) ($counts[$a['id']] ?? 0)], $list);
    }

    private function group(HelpRequest $r, array $context): array
    {
        $author = $context['cards'][$r->getAuthor()->getId()] ?? null;
        $group = [];
        if ($author !== null) {
            $group[] = $this->mini($author) + [
                'role' => 'AUTEUR',
                'character' => $context['played'][$this->playedKey($r->getAuthorCharacter()?->getId(), $r->getAuthorMule()?->getId())] ?? null,
            ];
        }
        foreach ($context['accepted'][$r->getId()] ?? [] as $p) {
            $card = $context['cards'][$p['userId']] ?? null;
            if ($card !== null) {
                $group[] = $this->mini($card) + ['role' => 'MEMBRE', 'character' => $context['played'][$p['played']] ?? null];
            }
        }

        return $group;
    }

    /** @param HelpRequestMember[] $participations */
    private function myParticipation(HelpRequest $r, User $viewer, array $participations, array $context): ?array
    {
        foreach ($participations as $p) {
            if ($p->getUser()->getId() !== $viewer->getId()) {
                continue;
            }

            return [
                'status' => $p->getStatus(),
                'character' => $context['played'][$this->playedKey($p->getCharacter()?->getId(), $p->getMule()?->getId())] ?? null,
                'message' => $p->getMessage(),
                'withdrawnReason' => $p->getWithdrawnReason(),
                'conflictRequest' => $p->getConflictRequest() !== null
                    ? ['id' => $p->getConflictRequest()->getId(), 'title' => EntraideFormat::title($p->getConflictRequest())]
                    : null,
                'invitedBy' => $p->getInvitedBy() !== null ? $this->mini($context['cards'][$p->getInvitedBy()->getId()] ?? null) : null,
                'createdAt' => $p->getCreatedAt()->format(DATE_ATOM),
                'decidedAt' => $p->getDecidedAt()?->format(DATE_ATOM),
            ];
        }

        return null;
    }

    /** Les autres sorties du même créneau : mes participations actives, et mes propres demandes. */
    private function conflicts(HelpRequest $r, User $viewer): array
    {
        if ($r->getStartsAt() === null) {
            return [];
        }
        $conflicts = [];
        foreach ($this->service->sameSlot($viewer, $r, $r->getStartsAt()) as $p) {
            $conflicts[] = $this->conflict($p->getRequest(), $p->getStatus());
        }
        foreach ($this->queries->authoredSameSlot($viewer, $r, $r->getStartsAt(), $this->service->conflictWindow()) as $own) {
            $conflicts[] = $this->conflict($own, 'AUTEUR');
        }

        return $conflicts;
    }

    private function conflict(HelpRequest $other, string $myStatus): array
    {
        return [
            'id' => $other->getId(),
            'title' => EntraideFormat::title($other),
            'startsAt' => $other->getStartsAt()?->format(DATE_ATOM),
            'when' => EntraideFormat::when($other),
            'myStatus' => $myStatus,
        ];
    }

    private function eligible(HelpRequest $r, User $viewer, array $context): array
    {
        return array_map(fn (array $c) => $c + [
            'tooLow' => $r->getMinLevel() > 0 && $c['level'] !== null && $c['level'] < $r->getMinLevel(),
            'levelUnknown' => $r->getMinLevel() > 0 && $c['level'] === null,
        ], $context['playedByUser'][$viewer->getId()] ?? []);
    }

    /** Le rappel en message privé : l'heure prévue si le membre l'a activé et a relié Discord. */
    private function reminder(HelpRequest $r, User $viewer): array
    {
        $profile = $this->em->find(MemberProfile::class, $viewer->getId());
        $enabled = $profile?->hasDmReminders() ?? true;
        $minutes = $profile?->getDmReminderMinutes() ?? V::REMINDER_DEFAULT;
        $linked = $viewer->getDiscordId() !== null;

        return [
            'enabled' => $enabled,
            'minutes' => $minutes,
            'discordLinked' => $linked,
            'at' => $enabled && $linked && $r->getStartsAt() !== null ? $r->getStartsAt()->modify(sprintf('-%d minutes', $minutes))->format(DATE_ATOM) : null,
        ];
    }

    /**
     * Les inscriptions, par onglet, pour l'auteur.
     *
     * @param HelpRequestMember[] $participations
     * @param int[] $achievementIds
     */
    private function applications(HelpRequest $r, array $participations, array $context, array $achievementIds, \DateTimeInterface $slotAt): array
    {
        $tabs = ['pending' => [], 'accepted' => [], 'refused' => [], 'invited' => []];
        $tabOf = [V::MEMBER_PENDING => 'pending', V::MEMBER_ACCEPTED => 'accepted', V::MEMBER_REFUSED => 'refused', V::MEMBER_INVITED => 'invited'];
        foreach ($participations as $p) {
            $tab = $tabOf[$p->getStatus()] ?? null;
            $card = $context['cards'][$p->getUser()->getId()] ?? null;
            if ($tab === null || $card === null) {
                continue;
            }
            $snapshot = $context['snapshots'][$p->getUser()->getId()] ?? new MemberSnapshot($p->getUser()->getId());
            $character = $context['played'][$this->playedKey($p->getCharacter()?->getId(), $p->getMule()?->getId())] ?? null;
            $level = $character['level'] ?? null;
            $tabs[$tab][] = $this->mini($card) + [
                'rank' => $card['rank'],
                'character' => $character,
                'message' => $p->getMessage(),
                'relation' => $this->publicRelation($this->matcher->relation($r, $achievementIds, $snapshot), $context['achievements'][$r->getId()] ?? []),
                'available' => $snapshot->isAvailableAt($slotAt),
                'belowMinLevel' => $character !== null && $r->getMinLevel() > 0 && $level !== null && $level < $r->getMinLevel(),
                'levelUnknown' => $character !== null && $r->getMinLevel() > 0 && $level === null,
                'createdAt' => $p->getCreatedAt()->format(DATE_ATOM),
                'decidedAt' => $p->getDecidedAt()?->format(DATE_ATOM),
            ];
        }

        return $tabs;
    }

    /**
     * « Membres qui correspondent » : tri par dispo au créneau, puis nombre de relations, puis
     * niveau. Sans l'auteur ni les inscrits et acceptés ; les invités restent, marqués, et l'on peut
     * réinviter un membre refusé ou retiré.
     *
     * @param int[] $candidates
     * @param HelpRequestMember[] $participations
     * @param int[] $achievementIds
     */
    private function matchingMembers(HelpRequest $r, array $candidates, array $participations, array $context, array $achievementIds, \DateTimeInterface $slotAt): array
    {
        $statusOf = [];
        foreach ($participations as $p) {
            $statusOf[$p->getUser()->getId()] = $p->getStatus();
        }
        $list = [];
        foreach ($candidates as $id) {
            $status = $statusOf[$id] ?? null;
            $snapshot = $context['snapshots'][$id] ?? null;
            $card = $context['cards'][$id] ?? null;
            if ($id === $r->getAuthor()->getId() || in_array($status, [V::MEMBER_PENDING, V::MEMBER_ACCEPTED], true) || $snapshot === null || $card === null) {
                continue;
            }
            if (!$this->matcher->isCandidate($r, $achievementIds, $snapshot, $slotAt)) {
                continue;
            }
            $relation = $this->matcher->relation($r, $achievementIds, $snapshot);
            $available = $snapshot->isAvailableAt($slotAt);
            $list[] = [
                'sort' => [$available ? 0 : 1, -$relation['strength'], -($relation['jobLevel'] ?? 0), -($snapshot->maxLevel ?? 0), $card['pseudo']],
                'item' => $this->mini($card) + [
                    'rank' => $card['rank'],
                    'relation' => $this->publicRelation($relation, $context['achievements'][$r->getId()] ?? []),
                    'available' => $available,
                    'invited' => $status === V::MEMBER_INVITED,
                ],
            ];
        }
        usort($list, fn ($a, $b) => $a['sort'] <=> $b['sort']);

        return array_column(array_slice($list, 0, self::MATCHING_LIMIT), 'item');
    }

    /** La relation lisible : l'état du donjon, les noms des succès visés, le niveau du métier. */
    private function publicRelation(array $relation, array $achievements): array
    {
        $names = array_column($achievements, 'name', 'id');

        return [
            'dungeon' => $relation['dungeon'],
            'dungeonLabel' => $relation['dungeon'] !== null ? HelpVocabulary::DUNGEON_STATUSES[$relation['dungeon']] ?? null : null,
            'targets' => array_values(array_map(fn (int $id) => $names[$id] ?? '?', $relation['targets'])),
            'jobLevel' => $relation['jobLevel'],
        ];
    }

    /** « vendredi soir » */
    private function slotLabel(\DateTimeInterface $at): string
    {
        return sprintf('%s %s', self::DAY_WORD[ParisTime::day($at)], self::SLOT_WORD[ParisTime::slot($at)]);
    }

    // ---------------------------------------------------------------- chargement en lot

    /**
     * @param HelpRequest[] $requests
     * @param int[] $extraUserIds        membres dont il faut aussi la fiche et le profil
     * @param HelpRequestMember[] $participations participations déjà lues (détail), pour leurs personnages
     */
    private function context(array $requests, array $extraUserIds, array $participations = [], ?MemberSnapshot $viewer = null): array
    {
        $ids = array_values(array_filter(array_map(fn (HelpRequest $r) => $r->getId(), $requests)));
        $db = $this->em->getConnection();
        $context = ['tags' => [], 'achievements' => [], 'accepted' => []];

        if ($ids !== []) {
            foreach ($db->fetchAllAssociative('SELECT request_id, code FROM help_request_tag WHERE request_id IN (:ids) ORDER BY code', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $row) {
                $context['tags'][(int) $row['request_id']][] = $row['code'];
            }
            foreach ($db->fetchAllAssociative(<<<'SQL'
                SELECT h.request_id, a.id, a.short_name, a.description, a.points FROM help_request_achievement h
                JOIN dofus_achievement a ON a.id = h.achievement_id WHERE h.request_id IN (:ids) ORDER BY a.position, a.id
            SQL, ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]) as $row) {
                $context['achievements'][(int) $row['request_id']][] = ['id' => (int) $row['id'], 'name' => $row['short_name'], 'description' => $row['description'], 'points' => (int) $row['points']];
            }
            foreach ($db->fetchAllAssociative(
                "SELECT request_id, user_id, character_id, mule_id FROM help_request_member WHERE request_id IN (:ids) AND status = 'ACCEPTE' ORDER BY decided_at, user_id",
                ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER],
            ) as $row) {
                $context['accepted'][(int) $row['request_id']][] = [
                    'userId' => (int) $row['user_id'],
                    'played' => $this->playedKey($row['character_id'] !== null ? (int) $row['character_id'] : null, $row['mule_id'] !== null ? (int) $row['mule_id'] : null),
                ];
            }
        }

        $userIds = $extraUserIds;
        $characterIds = [];
        $muleIds = [];
        foreach ($requests as $r) {
            $userIds[] = $r->getAuthor()->getId();
            $r->getAuthorCharacter() !== null ? $characterIds[] = $r->getAuthorCharacter()->getId() : null;
            $r->getAuthorMule() !== null ? $muleIds[] = $r->getAuthorMule()->getId() : null;
        }
        foreach ($context['accepted'] as $list) {
            foreach ($list as $p) {
                $userIds[] = $p['userId'];
                [$type, $id] = explode(':', $p['played']) + [1 => null];
                $type === 'character' ? $characterIds[] = (int) $id : ($type === 'mule' ? $muleIds[] = (int) $id : null);
            }
        }
        foreach ($participations as $p) {
            $p->getCharacter() !== null ? $characterIds[] = $p->getCharacter()->getId() : null;
            $p->getMule() !== null ? $muleIds[] = $p->getMule()->getId() : null;
            $p->getInvitedBy() !== null ? $userIds[] = $p->getInvitedBy()->getId() : null;
        }

        $context['cards'] = $this->members->cards($userIds);
        $context['played'] = $this->members->characters($characterIds, $muleIds);
        $context['snapshots'] = $viewer !== null && $extraUserIds === [$viewer->userId]
            ? [$viewer->userId => $viewer]
            : $this->members->snapshots($extraUserIds);
        $context['playedByUser'] = $this->members->played(array_slice($extraUserIds, 0, 1));

        return $context;
    }

    private function playedKey(?int $characterId, ?int $muleId): string
    {
        return $characterId !== null ? 'character:' . $characterId : ($muleId !== null ? 'mule:' . $muleId : '-');
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
    }
}
