<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\PollAnswer;
use App\Entity\Events\PollSlot;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les réponses au sondage de date (spec 12, § 9.2) : Oui, Peut-être ou Non pour chaque créneau,
 * modifiables tant que le sondage est ouvert. Réservé aux membres avec un principal actif.
 */
final class PollService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventMembers $members,
    ) {
    }

    public function isOpen(CommunityEvent $e): bool
    {
        return $e->getStatus() === V::POLL && ($e->getPollClosesAt() === null || $e->getPollClosesAt() > $this->clock->now());
    }

    public function answer(CommunityEvent $e, User $user, int $slotId, mixed $answer): void
    {
        $this->members->main($user);
        if (!$this->isOpen($e)) {
            throw EventError::refused('poll_closed', 'Le sondage de date est clos.');
        }
        if ($answer !== null && !in_array($answer, V::ANSWERS, true)) {
            throw EventError::invalid('Réponds Oui, Peut-être ou Non.');
        }
        $slot = $this->em->find(PollSlot::class, $slotId);
        if ($slot === null || $slot->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Créneau introuvable.');
        }
        $existing = $this->em->getRepository(PollAnswer::class)->findOneBy(['slot' => $slot, 'user' => $user]);
        if ($answer === null) {
            if ($existing !== null) {
                $this->em->remove($existing);
            }
        } elseif ($existing === null) {
            $this->em->persist(new PollAnswer($slot, $user, $answer, $this->clock->now()));
        } else {
            $existing->setAnswer($answer, $this->clock->now());
        }
        $this->em->flush();
    }

    /**
     * Les réponses par créneau : nombres, ma réponse, et (pour les gestionnaires) qui.
     *
     * @param list<PollSlot> $slots
     * @return array<int, array{counts: array<string, int>, mine: ?string, userIds: array<string, list<int>>}>
     */
    public function tallies(array $slots, ?User $viewer): array
    {
        $out = [];
        foreach ($slots as $slot) {
            $out[$slot->getId()] = ['counts' => array_fill_keys(V::ANSWERS, 0), 'mine' => null, 'userIds' => array_fill_keys(V::ANSWERS, [])];
        }
        if ($out === []) {
            return [];
        }
        foreach ($this->em->getConnection()->fetchAllAssociative(
            'SELECT slot_id, user_id, answer FROM community_event_poll_answer WHERE slot_id IN (' . implode(',', array_map('intval', array_keys($out))) . ') ORDER BY updated_at',
        ) as $row) {
            $slot = (int) $row['slot_id'];
            $out[$slot]['counts'][$row['answer']]++;
            $out[$slot]['userIds'][$row['answer']][] = (int) $row['user_id'];
            if ($viewer !== null && (int) $row['user_id'] === $viewer->getId()) {
                $out[$slot]['mine'] = $row['answer'];
            }
        }

        return $out;
    }
}
