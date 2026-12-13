<?php

namespace App\Entraide;

use App\Entity\Characters;
use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\HelpRequestMember;
use App\Entity\GuildEvent;
use App\Entity\Mule;
use App\Entity\Referential\DofusAchievement;
use App\Entity\Referential\DofusDungeon;
use App\Entity\Referential\DofusJob;
use App\Entity\User;
use App\Entraide\EntraideVocabulary as V;
use App\Member\HelpProfileError;
use App\Member\MemberProfileService;
use App\Notification\EntraideNotifier;
use App\Repository\Entraide\HelpRequestMemberRepository;
use App\Repository\Entraide\HelpRequestRepository;
use Doctrine\DBAL\Exception\DeadlockException;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Les règles de l'entraide (spec 09, § 3), toutes côté serveur.
 *
 * Chaque changement d'état se fait dans une transaction, après avoir verrouillé (SELECT … FOR
 * UPDATE) la demande et, s'il le faut, les autres demandes du même créneau, par id croissant :
 * deux acceptations simultanées ne dépassent jamais les places, et deux transactions croisées
 * prennent leurs verrous dans le même ordre. Si PostgreSQL signale malgré tout un interblocage,
 * l'action est refusée (409 busy) sans rien changer.
 *
 * Les contrôles passent toujours avant la première écriture : un refus ne laisse rien en attente
 * dans l'unité de travail de Doctrine.
 */
final class HelpRequestService
{
    private const ACHIEVEMENTS_MAX = 30;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly HelpRequestRepository $requests,
        private readonly HelpRequestMemberRepository $members,
        private readonly MemberProfileService $profiles,
        private readonly SiteNotifications $notify,
        private readonly MatchNotifications $matches,
        private readonly EntraideNotifier $discord,
        private readonly ClockInterface $clock,
        private readonly RoleHierarchyInterface $roleHierarchy,
        #[Autowire('%app.entraide.conflict_window%')] private readonly int $conflictWindow,
    ) {
    }

    // ---------------------------------------------------------------- création et modification

    /** Crée une demande (spec § 3, Création), puis l'annonce. */
    public function create(User $author, array $data): HelpRequest
    {
        $request = $this->insert($author, $data);
        $this->announce($request);

        return $request;
    }

    /** Enregistre la demande, limite de 5 comprise, sans l'annoncer. */
    private function insert(User $author, array $data): HelpRequest
    {
        $request = $this->draft($author, $data);

        $this->transactional(function () use ($author, $request) {
            // La limite est relue dans la transaction : deux créations simultanées ne la passent pas.
            $this->em->getConnection()->executeStatement('SELECT pg_advisory_xact_lock(:key, :author)', ['key' => 9001, 'author' => $author->getId()]);
            if ($this->requests->countActiveByAuthor($author) >= V::MAX_ACTIVE_PER_AUTHOR) {
                throw EntraideError::limitReached();
            }
            $this->em->persist($request);
        });

        return $request;
    }

    /**
     * Après le commit, une seule fois par demande : « Nouvelle demande qui te correspond » dans
     * la cloche, et l'annonce du salon #entraide (discord_posted_at rempli).
     */
    private function announce(HelpRequest $request): void
    {
        $this->matches->send($request);
        if ($request->getDiscordPostedAt() === null) {
            $this->discord->posted($request);
            $request->setDiscordPostedAt($this->now());
            $this->em->flush();
        }
    }

    /**
     * « Proposer un passage » (M5) : une demande DONJON à mon nom (étiquette PASSAGE, dès que
     * possible, une place par invité, acceptation manuelle) et une invitation par membre. Tout ou
     * rien, soumis à la limite de 5.
     *
     * @param int[] $userIds
     */
    public function offerPassage(User $author, int $dungeonId, mixed $userIds): HelpRequest
    {
        if (!is_array($userIds) || !array_is_list($userIds) || $userIds === [] || count(array_unique($userIds, SORT_REGULAR)) > V::SLOTS_MAX) {
            throw EntraideError::invalid(sprintf('Choisis de 1 à %d membres à inviter.', V::SLOTS_MAX));
        }
        $ids = array_values(array_unique($userIds, SORT_REGULAR));
        foreach ($ids as $id) {
            if (!is_int($id)) {
                throw EntraideError::invalid('Membre inconnu.');
            }
        }

        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $request = $this->insert($author, [
                'type' => V::DONJON,
                'dungeonId' => $dungeonId,
                'tags' => [V::TAG_PASSAGE],
                'slots' => count($ids),
                'minLevel' => 0,
                'acceptance' => V::ACCEPTANCE_MANUAL,
                'when' => V::WHEN_ASAP,
            ]);
            foreach ($ids as $id) {
                $this->invite($request->getId(), $author, $id, null);
            }
            $connection->commit();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
        $this->announce($request);

        return $request;
    }

    /**
     * Une demande contrôlée mais pas enregistrée : la création, et l'aperçu « n membres
     * correspondent » de l'assistant (M2).
     */
    public function draft(User $author, array $data): HelpRequest
    {
        $main = $this->activeMain($author);
        $now = $this->now();
        $type = $data['type'] ?? null;
        if (!is_string($type) || !isset(V::TYPES[$type])) {
            throw EntraideError::invalid('Choisis le type de la demande.');
        }

        $request = new HelpRequest($author, $type, $now);
        $request->setAuthorPlayed($this->played($author, $data, $main));
        $this->applyObjective($request, $data);
        $this->apply($request, $this->editable($request, $data, true, $now));

        return $request;
    }

    /**
     * Modifie une demande (auteur seulement). Le type et l'objectif ne changent pas. Un changement
     * d'heure recalcule l'échéance, remet les rappels à zéro, rejoue la règle du même créneau pour
     * chaque accepté et prévient les inscrits.
     */
    public function update(int $id, User $actor, array $data): HelpRequest
    {
        $request = $this->find($id);
        $this->assertAuthor($request, $actor);
        $this->assertSameObjective($request, $data);

        $now = $this->now();
        $values = $this->editable($request, $data, false, $now); // tout est contrôlé avant d'écrire
        $timeChanged = array_key_exists('when', $values)
            && ($values['when'] !== $request->getWhenMode() || $values['startsAt']?->getTimestamp() !== $request->getStartsAt()?->getTimestamp());

        $accepted = $timeChanged ? $this->members->findByRequest($request, [V::MEMBER_ACCEPTED]) : [];
        $lockIds = [$request->getId()];
        foreach ($accepted as $participation) {
            $lockIds = [...$lockIds, ...$this->sameSlotRequestIds($participation->getUser(), $request, $values['startsAt'])];
        }

        return $this->transactional(function () use ($request, $values, $now, $timeChanged, $lockIds) {
            $locked = $this->requests->lock($lockIds);
            if (!$request->isActive()) {
                throw EntraideError::notOpen();
            }
            if (isset($values['slots']) && $values['slots'] < $this->members->countAccepted($request)) {
                throw EntraideError::invalid('Il y a déjà plus d\'acceptés que de places : retire d\'abord quelqu\'un du groupe.');
            }
            $this->apply($request, $values);
            $request->touch($now);

            if ($timeChanged) {
                $request->setAuthorRemindedAt(null);
                foreach ($this->members->findByRequest($request, V::MEMBER_ACTIVE_STATUSES) as $participation) {
                    $participation->setRemindedAt(null);
                    $this->notify->moved($request, $participation->getUser());
                    if ($participation->getStatus() === V::MEMBER_ACCEPTED) {
                        $this->withdrawSameSlot($participation->getUser(), $request, $locked, $now);
                    }
                }
            }
            $this->em->flush();
            $this->refreshStatus($request);

            return $request;
        });
    }

    /** Clôture par l'auteur, ou par la table ronde (ROLE_SUPER_ADMIN et plus) avec une ligne de journal. */
    public function close(int $id, User $actor): HelpRequest
    {
        $request = $this->find($id);
        $isAuthor = $request->isAuthor($actor);
        if (!$isAuthor && !$this->isTableRonde($actor)) {
            throw EntraideError::forbidden('Seul l\'auteur (ou la table ronde) peut clore cette demande.');
        }

        return $this->transactional(function () use ($request, $actor, $isAuthor) {
            $this->requests->lock([$request->getId()]);
            if (!$request->isActive()) {
                throw EntraideError::notOpen();
            }
            $now = $this->now();
            $request->close($actor, V::STATUS_CLOSED, $now)->touch($now);
            // Comme à l'échéance, les acceptés restent ACCEPTE : la sortie reste dans leurs
            // « Terminées » 30 jours (spec § 3). Les invités et les inscrits en attente sont retirés.
            foreach ($this->members->findByRequest($request, V::MEMBER_ACTIVE_STATUSES) as $participation) {
                if ($participation->getStatus() !== V::MEMBER_ACCEPTED) {
                    $participation->moveTo(V::MEMBER_WITHDRAWN, $now, V::WITHDRAWN_CLOSURE);
                }
                $this->notify->closed($request, $participation->getUser(), $actor);
            }
            if (!$isAuthor) {
                $this->journalLeadClosure($request, $actor);
            }

            return $request;
        });
    }

    // ---------------------------------------------------------------- inscriptions

    /** « Je viens » / « Rejoindre le groupe ». */
    public function join(int $id, User $member, array $data): HelpRequestMember
    {
        $request = $this->find($id);
        $main = $this->activeMain($member);
        if ($request->isAuthor($member)) {
            throw EntraideError::conflict('author', 'C\'est ta demande : tu fais déjà partie du groupe.');
        }
        $played = $this->played($member, $data, $main);
        $this->assertLevel($request, $played);
        $message = $this->text($data['message'] ?? null, HelpRequestMember::MESSAGE_MAX, 'Le message');
        $lockIds = [$request->getId()];
        if ($request->isAutoAcceptance()) {
            $lockIds = [...$lockIds, ...$this->sameSlotRequestIds($member, $request, $request->getStartsAt())];
        }

        return $this->transactional(function () use ($request, $member, $played, $message, $lockIds) {
            $locked = $this->requests->lock($lockIds);
            $participation = $this->members->findOne($request, $member);
            match ($participation?->getStatus()) {
                V::MEMBER_INVITED => throw EntraideError::conflict('invited', 'Tu es invité à cette demande : accepte l\'invitation.'),
                V::MEMBER_PENDING, V::MEMBER_ACCEPTED => throw EntraideError::conflict('already_joined', 'Tu es déjà inscrit à cette demande.'),
                default => null,
            };
            $this->assertJoinable($request);
            $accept = $request->isAutoAcceptance();
            if ($accept && $this->members->countAccepted($request) >= $request->getSlots()) {
                throw EntraideError::full();
            }

            $now = $this->now();
            if ($participation === null) {
                $participation = new HelpRequestMember($request, $member, V::MEMBER_PENDING, $now);
                $this->em->persist($participation);
            }
            $participation->setPlayed($played)->setMessage($message)->setInvitedBy(null)->setRemindedAt(null);
            $participation->moveTo($accept ? V::MEMBER_ACCEPTED : V::MEMBER_PENDING, $now);
            $this->notify->joined($request, $member);
            if ($accept) {
                $this->withdrawSameSlot($member, $request, $locked, $now);
            }
            $this->em->flush();
            $this->refreshStatus($request);

            return $participation;
        });
    }

    /** Le membre se retire (en attente) ou se désiste (accepté). */
    public function leave(int $id, User $member): HelpRequestMember
    {
        $request = $this->find($id);

        return $this->transactional(function () use ($request, $member) {
            $this->requests->lock([$request->getId()]);
            if (!$request->isActive()) {
                throw EntraideError::notOpen();
            }
            $participation = $this->members->findOne($request, $member);
            if (!in_array($participation?->getStatus(), [V::MEMBER_PENDING, V::MEMBER_ACCEPTED], true)) {
                throw EntraideError::conflict('not_joined', 'Tu n\'es pas inscrit à cette demande.');
            }
            $participation->moveTo(V::MEMBER_WITHDRAWN, $this->now(), V::WITHDRAWN_MEMBER);
            $this->notify->left($request, $member);
            $this->em->flush();
            $this->refreshStatus($request);

            return $participation;
        });
    }

    /**
     * Décision de l'auteur : accept (en attente ou refusé → accepté, s'il reste une place),
     * refuse (en attente → refusé), remove (accepté → retiré du groupe).
     */
    public function decide(int $id, User $author, int $userId, string $decision): HelpRequestMember
    {
        $request = $this->find($id);
        $this->assertAuthor($request, $author);
        $target = $this->user($userId);
        $lockIds = [$request->getId()];
        if ($decision === 'accept') {
            $lockIds = [...$lockIds, ...$this->sameSlotRequestIds($target, $request, $request->getStartsAt())];
        }

        return $this->transactional(function () use ($request, $target, $decision, $lockIds) {
            $locked = $this->requests->lock($lockIds);
            if (!$request->isActive()) {
                throw EntraideError::notOpen();
            }
            $participation = $this->members->findOne($request, $target);
            $status = $participation?->getStatus();
            $now = $this->now();

            switch ($decision) {
                case 'accept':
                    if (!in_array($status, [V::MEMBER_PENDING, V::MEMBER_REFUSED], true)) {
                        throw EntraideError::conflict('bad_state', 'Cette inscription n\'est pas en attente.');
                    }
                    if ($this->members->countAccepted($request) >= $request->getSlots()) {
                        throw EntraideError::full();
                    }
                    $participation->moveTo(V::MEMBER_ACCEPTED, $now);
                    $this->notify->decided($request, $target, true);
                    $this->withdrawSameSlot($target, $request, $locked, $now);
                    break;
                case 'refuse':
                    if ($status !== V::MEMBER_PENDING) {
                        throw EntraideError::conflict('bad_state', 'Cette inscription n\'est pas en attente.');
                    }
                    $participation->moveTo(V::MEMBER_REFUSED, $now);
                    $this->notify->decided($request, $target, false);
                    break;
                case 'remove':
                    if ($status !== V::MEMBER_ACCEPTED) {
                        throw EntraideError::conflict('bad_state', 'Ce membre n\'est pas dans le groupe.');
                    }
                    $participation->moveTo(V::MEMBER_WITHDRAWN, $now, V::WITHDRAWN_AUTHOR);
                    $this->notify->removed($request, $target);
                    break;
                default:
                    throw EntraideError::invalid('Décision inconnue.');
            }
            $this->em->flush();
            $this->refreshStatus($request);

            return $participation;
        });
    }

    // ---------------------------------------------------------------- invitations

    /** L'auteur invite un membre (demande ouverte, pas de participation active). */
    public function invite(int $id, User $author, int $userId, mixed $message): HelpRequestMember
    {
        $request = $this->find($id);
        $this->assertAuthor($request, $author);
        $target = $this->user($userId);
        if ($target->getId() === $author->getId()) {
            throw EntraideError::invalid('Tu fais déjà partie de ton groupe.');
        }
        if ($this->activeMainOrNull($target) === null) {
            throw EntraideError::invalid('Ce membre n\'a pas de personnage actif dans la guilde.');
        }
        $text = $this->text($message, HelpRequestMember::MESSAGE_MAX, 'Le message');

        return $this->transactional(function () use ($request, $author, $target, $text) {
            $this->requests->lock([$request->getId()]);
            if ($request->getStatus() !== V::STATUS_OPEN) {
                throw $request->getStatus() === V::STATUS_COMPLETE ? EntraideError::full() : EntraideError::notOpen();
            }
            $participation = $this->members->findOne($request, $target);
            if (in_array($participation?->getStatus(), V::MEMBER_ACTIVE_STATUSES, true)) {
                throw EntraideError::conflict('already_member', 'Ce membre est déjà invité ou inscrit.');
            }
            $now = $this->now();
            if ($participation === null) {
                $participation = new HelpRequestMember($request, $target, V::MEMBER_INVITED, $now);
                $this->em->persist($participation);
            }
            $participation->setPlayed(null)->setMessage($text)->setInvitedBy($author)->setRemindedAt(null);
            $participation->moveTo(V::MEMBER_INVITED, $now);
            $this->notify->invited($request, $target);

            return $participation;
        });
    }

    /** Le membre accepte l'invitation (accepté d'office, s'il reste une place) avec un de ses personnages. */
    public function acceptInvitation(int $id, User $member, array $data): HelpRequestMember
    {
        $request = $this->find($id);
        $played = $this->played($member, $data, $this->activeMain($member));
        $this->assertLevel($request, $played);
        $lockIds = [$request->getId(), ...$this->sameSlotRequestIds($member, $request, $request->getStartsAt())];

        return $this->transactional(function () use ($request, $member, $played, $lockIds) {
            $locked = $this->requests->lock($lockIds);
            $participation = $this->invitation($request, $member);
            $this->assertJoinable($request);
            if ($this->members->countAccepted($request) >= $request->getSlots()) {
                throw EntraideError::full();
            }
            $now = $this->now();
            $participation->setPlayed($played)->moveTo(V::MEMBER_ACCEPTED, $now);
            $this->notify->invitationAnswered($request, $member, true);
            $this->withdrawSameSlot($member, $request, $locked, $now);
            $this->em->flush();
            $this->refreshStatus($request);

            return $participation;
        });
    }

    public function declineInvitation(int $id, User $member): HelpRequestMember
    {
        $request = $this->find($id);

        return $this->transactional(function () use ($request, $member) {
            $this->requests->lock([$request->getId()]);
            $participation = $this->invitation($request, $member);
            $participation->moveTo(V::MEMBER_WITHDRAWN, $this->now(), V::WITHDRAWN_MEMBER);
            $this->notify->invitationAnswered($request, $member, false);

            return $participation;
        });
    }

    // ---------------------------------------------------------------- lectures utiles aux vues

    public function find(int $id): HelpRequest
    {
        return $this->requests->find($id) ?? throw EntraideError::notFound();
    }

    public function isTableRonde(User $user): bool
    {
        return in_array('ROLE_SUPER_ADMIN', $this->roleHierarchy->getReachableRoleNames($user->getRoles()), true);
    }

    /**
     * Les autres demandes datées, ouvertes ou complètes, où le membre est invité, en attente ou
     * accepté à moins de 2 heures de $startsAt (l'avertissement de M3 et la règle du créneau).
     *
     * @return HelpRequestMember[]
     */
    public function sameSlot(User $member, HelpRequest $request, ?\DateTimeImmutable $startsAt): array
    {
        return $startsAt === null ? [] : $this->members->sameSlot($member, $request, $startsAt, $this->conflictWindow);
    }

    public function conflictWindow(): int
    {
        return $this->conflictWindow;
    }

    // ---------------------------------------------------------------- règles internes

    /**
     * Le membre vient d'être accepté sur $taken : ses participations actives aux autres sorties du
     * même créneau sont retirées (motif CONFLIT_CRENEAU), avec deux notifications par sortie.
     * Les demandes dont il est l'auteur n'ont pas de ligne : jamais touchées.
     *
     * @param array<int, HelpRequest> $locked les demandes déjà verrouillées, par id
     */
    private function withdrawSameSlot(User $member, HelpRequest $taken, array $locked, \DateTimeImmutable $now): void
    {
        $conflicts = $this->sameSlot($member, $taken, $taken->getStartsAt());
        if ($conflicts === []) {
            return;
        }
        // Une sortie apparue entre la lecture et le verrou : on la verrouille aussi (cas rare).
        $missing = array_filter(array_map(fn (HelpRequestMember $p) => $p->getRequest()->getId(), $conflicts), fn (int $id) => !isset($locked[$id]));
        if ($missing !== []) {
            $locked += $this->requests->lock($missing);
            $conflicts = $this->sameSlot($member, $taken, $taken->getStartsAt());
        }
        foreach ($conflicts as $participation) {
            $lost = $participation->getRequest();
            $participation->moveTo(V::MEMBER_WITHDRAWN, $now, V::WITHDRAWN_CONFLICT, $taken);
            $this->notify->conflictWithdrawn($lost, $taken, $member);
        }
        $this->em->flush();
        foreach ($conflicts as $participation) {
            $this->refreshStatus($participation->getRequest());
        }
    }

    /** @return int[] ids des demandes à verrouiller avant la règle du créneau */
    private function sameSlotRequestIds(User $member, HelpRequest $request, ?\DateTimeImmutable $startsAt): array
    {
        return array_map(fn (HelpRequestMember $p) => $p->getRequest()->getId(), $this->sameSlot($member, $request, $startsAt));
    }

    /** Places et statut : complète quand les acceptés remplissent les places, sinon ouverte. */
    private function refreshStatus(HelpRequest $request): void
    {
        if (!$request->isActive()) {
            return;
        }
        $full = $this->members->countAccepted($request) >= $request->getSlots();
        $status = $full ? V::STATUS_COMPLETE : V::STATUS_OPEN;
        if ($status === $request->getStatus()) {
            return;
        }
        $request->setStatus($status);
        if ($full) {
            $this->notify->complete($request);
        }
        $this->em->flush();
    }

    private function assertJoinable(HelpRequest $request): void
    {
        if ($request->getStatus() === V::STATUS_COMPLETE) {
            throw EntraideError::full();
        }
        if ($request->getStatus() !== V::STATUS_OPEN) {
            throw EntraideError::notOpen();
        }
    }

    private function invitation(HelpRequest $request, User $member): HelpRequestMember
    {
        $participation = $this->members->findOne($request, $member);
        if ($participation?->getStatus() !== V::MEMBER_INVITED) {
            throw EntraideError::conflict('not_invited', 'Tu n\'as pas d\'invitation en attente pour cette demande.');
        }
        if (!$request->isActive()) {
            throw EntraideError::notOpen();
        }

        return $participation;
    }

    private function assertAuthor(HelpRequest $request, User $user): void
    {
        if (!$request->isAuthor($user)) {
            throw EntraideError::forbidden('Seul l\'auteur de la demande peut faire cela.');
        }
    }

    /** Niveau minimum : niveau inconnu refusé (décision du 13 décembre 2026), niveau trop bas refusé. */
    private function assertLevel(HelpRequest $request, Characters|Mule $played): void
    {
        if ($request->getMinLevel() <= 0) {
            return;
        }
        $level = $this->profiles->playedProfile($played, false)?->getLevel();
        if ($level === null) {
            throw EntraideError::levelUnknown();
        }
        if ($level < $request->getMinLevel()) {
            throw EntraideError::levelTooLow($request->getMinLevel());
        }
    }

    /** Le personnage principal actif (non archivé) du membre, sans quoi il ne peut ni poster ni s'inscrire. */
    private function activeMain(User $user): Characters
    {
        return $this->activeMainOrNull($user) ?? throw EntraideError::noCharacter();
    }

    private function activeMainOrNull(User $user): ?Characters
    {
        $main = $this->profiles->mainCharacter($user);

        return $main !== null && !$main->isArchived() ? $main : null;
    }

    /**
     * Le personnage choisi (characterType : character ou mule, characterId), qui doit appartenir
     * au membre ; à défaut, son principal.
     */
    private function played(User $user, array $data, ?Characters $default): Characters|Mule
    {
        $id = $data['characterId'] ?? null;
        if ($id === null && $default !== null) {
            return $default;
        }
        if (!is_int($id)) {
            throw EntraideError::invalid('Choisis le personnage avec lequel tu viens.');
        }
        $type = $data['characterType'] ?? 'character';
        try {
            $played = $this->profiles->ownedPlayed($user, is_string($type) ? $type : '', $id);
        } catch (HelpProfileError $e) {
            throw new EntraideError($e->status() === 403 ? 'forbidden' : 'invalid', $e->getMessage(), $e->status() === 403 ? 403 : 400);
        }
        if ($played instanceof Characters && $played->isArchived()) {
            throw EntraideError::noCharacter();
        }

        return $played;
    }

    private function user(int $id): User
    {
        return $this->em->find(User::class, $id) ?? throw EntraideError::notFound('Membre introuvable.');
    }

    /** Type, donjon, succès, métier, activité et objectif : fixés à la création. */
    private function applyObjective(HelpRequest $request, array $data): void
    {
        switch ($request->getType()) {
            case V::DONJON:
                $dungeon = is_int($data['dungeonId'] ?? null) ? $this->em->find(DofusDungeon::class, $data['dungeonId']) : null;
                if ($dungeon === null || !$dungeon->isActive() || $dungeon->getKind() !== DofusDungeon::CLASSIQUE) {
                    throw EntraideError::invalid('Choisis un donjon.');
                }
                $request->setDungeon($dungeon);
                foreach ($this->achievements($dungeon, $data['achievementIds'] ?? []) as $achievement) {
                    $request->addAchievement($achievement);
                }
                break;
            case V::METIER:
                $job = is_int($data['jobId'] ?? null) ? $this->em->find(DofusJob::class, $data['jobId']) : null;
                if ($job === null || !$job->isActive()) {
                    throw EntraideError::invalid('Choisis un métier.');
                }
                $request->setJob($job)->setJobMinLevel($this->level($data['jobMinLevel'] ?? 0, 'Le niveau du métier'));
                break;
            case V::QUETE:
            case V::AUTRE:
                if ($request->getType() === V::AUTRE) {
                    $activity = $data['activity'] ?? null;
                    if (!is_string($activity) || !isset(V::ACTIVITIES[$activity])) {
                        throw EntraideError::invalid('Choisis l\'activité.');
                    }
                    $request->setActivity($activity);
                }
                $objective = $this->text($data['objective'] ?? null, HelpRequest::OBJECTIVE_MAX, 'L\'objectif');
                if ($objective === null || mb_strlen($objective) < V::OBJECTIVE_MIN) {
                    throw EntraideError::invalid(sprintf('Décris l\'objectif en %d caractères au moins.', V::OBJECTIVE_MIN));
                }
                $request->setObjective($objective);
                break;
        }
    }

    /** @return DofusAchievement[] */
    private function achievements(DofusDungeon $dungeon, mixed $ids): array
    {
        if (!is_array($ids) || !array_is_list($ids) || count($ids) > self::ACHIEVEMENTS_MAX) {
            throw EntraideError::invalid('Liste de succès invalide.');
        }
        $achievements = [];
        foreach (array_unique($ids, SORT_REGULAR) as $id) {
            $achievement = is_int($id) ? $this->em->find(DofusAchievement::class, $id) : null;
            if ($achievement === null || !$achievement->isActive() || $achievement->getDungeon()->getId() !== $dungeon->getId()) {
                throw EntraideError::invalid('Un des succès n\'appartient pas à ce donjon.');
            }
            $achievements[] = $achievement;
        }

        return $achievements;
    }

    /**
     * Les champs modifiables, contrôlés et normalisés : étiquettes, description, vocal, niveau
     * minimum, places, acceptation, date et heure. À la création tout est obligatoire ; à la
     * modification, seules les clés présentes sont rendues. Rien n'est écrit ici.
     *
     * @return array<string, mixed>
     */
    private function editable(HelpRequest $request, array $data, bool $creating, \DateTimeImmutable $now): array
    {
        $values = [];
        if ($creating || array_key_exists('slots', $data)) {
            $slots = $data['slots'] ?? null;
            if (!is_int($slots) || $slots < V::SLOTS_MIN || $slots > V::SLOTS_MAX) {
                throw EntraideError::invalid(sprintf('Le nombre de places va de %d à %d.', V::SLOTS_MIN, V::SLOTS_MAX));
            }
            $values['slots'] = $slots;
        }
        if ($creating || array_key_exists('minLevel', $data)) {
            $values['minLevel'] = $this->level($data['minLevel'] ?? 0, 'Le niveau minimum');
        }
        if ($creating || array_key_exists('acceptance', $data)) {
            $acceptance = $data['acceptance'] ?? null;
            if (!is_string($acceptance) || !isset(V::ACCEPTANCES[$acceptance])) {
                throw EntraideError::invalid('Choisis comment les inscrits entrent dans le groupe.');
            }
            $values['acceptance'] = $acceptance;
        }
        if ($creating || array_key_exists('voice', $data)) {
            if (!is_bool($data['voice'] ?? false)) {
                throw EntraideError::invalid('Le vocal est oui ou non.');
            }
            $values['voice'] = $data['voice'] ?? false;
        }
        if ($creating || array_key_exists('description', $data)) {
            $values['description'] = $this->text($data['description'] ?? null, HelpRequest::DESCRIPTION_MAX, 'La description');
        }
        if ($creating || array_key_exists('when', $data) || array_key_exists('startsAt', $data)) {
            $when = $data['when'] ?? ($creating ? null : $request->getWhenMode());
            if (!in_array($when, V::WHEN_MODES, true)) {
                throw EntraideError::invalid('Choisis une date et une heure, ou « dès que possible ».');
            }
            $startsAt = null;
            if ($when === V::WHEN_DATE) {
                $startsAt = is_string($data['startsAt'] ?? null) ? ParisTime::parse($data['startsAt']) : null;
                if ($startsAt === null) {
                    throw EntraideError::invalid('Choisis la date et l\'heure.');
                }
                if ($startsAt <= $now || $startsAt > $now->modify(sprintf('+%d days', V::MAX_DAYS_AHEAD))) {
                    throw EntraideError::invalid(sprintf('La date doit être dans les %d prochains jours.', V::MAX_DAYS_AHEAD));
                }
            }
            $values['when'] = $when;
            $values['startsAt'] = $startsAt;
        }
        if ($creating || array_key_exists('tags', $data)) {
            $values['tags'] = $this->tags($request, $data['tags'] ?? null);
        }

        return $values;
    }

    /** @param array<string, mixed> $values rendues par editable() */
    private function apply(HelpRequest $request, array $values): void
    {
        if (array_key_exists('slots', $values)) {
            $request->setSlots($values['slots']);
        }
        if (array_key_exists('minLevel', $values)) {
            $request->setMinLevel($values['minLevel']);
        }
        if (array_key_exists('acceptance', $values)) {
            $request->setAcceptance($values['acceptance']);
        }
        if (array_key_exists('voice', $values)) {
            $request->setVoice($values['voice']);
        }
        if (array_key_exists('description', $values)) {
            $request->setDescription($values['description']);
        }
        if (array_key_exists('when', $values)) {
            $request->schedule($values['when'], $values['startsAt']);
        }
        if (array_key_exists('tags', $values)) {
            $request->replaceTags($values['tags']);
        }
    }

    /** @return string[] étiquettes du vocabulaire du type, au moins une ; SUCCES d'office avec un succès. */
    private function tags(HelpRequest $request, mixed $tags): array
    {
        if (!is_array($tags) || !array_is_list($tags)) {
            throw EntraideError::invalid('Choisis au moins une étiquette.');
        }
        $codes = [];
        foreach ($tags as $code) {
            if (!is_string($code) || !V::isTag($request->getType(), $code)) {
                throw EntraideError::invalid('Étiquette inconnue pour ce type de demande.');
            }
            $codes[$code] = true;
        }
        if (!$request->getAchievements()->isEmpty()) {
            $codes[V::TAG_SUCCES] = true;
        }
        if ($codes === []) {
            throw EntraideError::invalid('Choisis au moins une étiquette.');
        }

        return array_keys($codes);
    }

    private function assertSameObjective(HelpRequest $request, array $data): void
    {
        $current = [
            'type' => $request->getType(),
            'dungeonId' => $request->getDungeon()?->getId(),
            'jobId' => $request->getJob()?->getId(),
            'jobMinLevel' => $request->getJobMinLevel(),
            'activity' => $request->getActivity(),
            'objective' => $request->getObjective(),
        ];
        foreach ($current as $key => $value) {
            if (array_key_exists($key, $data) && $data[$key] !== $value) {
                throw EntraideError::invalid('Le type et l\'objectif ne se modifient pas : crée une autre demande.');
            }
        }
        if (array_key_exists('achievementIds', $data)) {
            $ids = is_array($data['achievementIds']) ? $data['achievementIds'] : [];
            $mine = array_map(fn (DofusAchievement $a) => $a->getId(), $request->getAchievements()->toArray());
            sort($ids);
            sort($mine);
            if ($ids !== $mine) {
                throw EntraideError::invalid('Le type et l\'objectif ne se modifient pas : crée une autre demande.');
            }
        }
    }

    private function level(mixed $value, string $label): int
    {
        if (!is_int($value) || $value < 0 || $value > 200) {
            throw EntraideError::invalid(sprintf('%s va de 0 (peu importe) à 200.', $label));
        }

        return $value;
    }

    private function text(mixed $value, int $max, string $label): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_string($value)) {
            throw EntraideError::invalid(sprintf('%s doit être un texte.', $label));
        }
        $value = trim($value);
        if (mb_strlen($value) > $max) {
            throw EntraideError::invalid(sprintf('%s fait %d caractères au plus.', $label, $max));
        }

        return $value === '' ? null : $value;
    }

    private function journalLeadClosure(HelpRequest $request, User $lead): void
    {
        $main = $this->profiles->mainCharacter($request->getAuthor());
        if ($main === null) {
            return;
        }
        $this->em->persist((new GuildEvent(GuildEvent::HELP_REQUEST_CLOSED_BY_LEAD, $main))
            ->setActor($lead)
            ->setPayload([
                'requestId' => $request->getId(),
                'title' => EntraideFormat::title($request),
                'authorUserId' => $request->getAuthor()->getId(),
            ]));
    }

    private function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        $connection = $this->em->getConnection();
        $connection->beginTransaction();
        try {
            $result = $work();
            $this->em->flush();
            $connection->commit();

            return $result;
        } catch (DeadlockException|LockWaitTimeoutException) {
            $connection->rollBack();
            throw EntraideError::busy();
        } catch (\Throwable $e) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
            throw $e;
        }
    }
}
