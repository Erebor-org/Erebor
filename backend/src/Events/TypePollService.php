<?php

namespace App\Events;

use App\Entity\Events\Idea;
use App\Entity\Events\TypeOption;
use App\Entity\Events\TypePoll;
use App\Entity\Events\TypeVote;
use App\Entity\User;
use App\Entraide\ParisTime;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Le vote du prochain type d'événement et la boîte à idées (spec 12, § 9.1, maquette Q1). Un seul
 * vote ouvert à la fois ; un vote par membre, modifiable jusqu'à la fin.
 */
final class TypePollService
{
    public const OPTIONS_MIN = 2;
    public const OPTIONS_MAX = 6;
    public const IDEAS_PER_DAY = 5;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventMembers $members,
    ) {
    }

    public function current(): ?TypePoll
    {
        foreach ($this->em->getRepository(TypePoll::class)->findBy(['closedAt' => null], ['closesAt' => 'ASC']) as $poll) {
            if ($poll->isOpen($this->clock->now())) {
                return $poll;
            }
        }

        return null;
    }

    /** Le dernier vote, ouvert ou clos (pour afficher le résultat après la fin). */
    public function latest(): ?TypePoll
    {
        return $this->current() ?? $this->em->getRepository(TypePoll::class)->findOneBy([], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    public function find(int $id): TypePoll
    {
        return $this->em->find(TypePoll::class, $id) ?? throw EventError::notFound('Vote introuvable.');
    }

    /** @return list<TypeOption> */
    public function options(TypePoll $poll): array
    {
        return $this->em->getRepository(TypeOption::class)->findBy(['poll' => $poll], ['position' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array{counts: array<int, int>, total: int, mine: ?int} */
    public function tally(TypePoll $poll, ?User $viewer): array
    {
        $counts = array_fill_keys(array_map(fn (TypeOption $o) => $o->getId(), $this->options($poll)), 0);
        $mine = null;
        foreach ($this->em->getConnection()->fetchAllAssociative('SELECT user_id, option_id FROM community_event_type_vote WHERE poll_id = :p', ['p' => $poll->getId()]) as $row) {
            $counts[(int) $row['option_id']] = ($counts[(int) $row['option_id']] ?? 0) + 1;
            if ($viewer !== null && (int) $row['user_id'] === $viewer->getId()) {
                $mine = (int) $row['option_id'];
            }
        }

        return ['counts' => $counts, 'total' => array_sum($counts), 'mine' => $mine];
    }

    public function vote(int $pollId, User $user, mixed $optionId): void
    {
        $this->members->main($user);
        $poll = $this->find($pollId);
        if (!$poll->isOpen($this->clock->now())) {
            throw EventError::refused('poll_closed', 'Ce vote est clos.');
        }
        $option = is_int($optionId) ? $this->em->find(TypeOption::class, $optionId) : null;
        if ($option === null || $option->getPoll()->getId() !== $poll->getId()) {
            throw EventError::invalid('Choisis une des propositions.');
        }
        $vote = $this->em->getRepository(TypeVote::class)->findOneBy(['poll' => $poll, 'user' => $user]);
        if ($vote === null) {
            $this->em->persist(new TypeVote($poll, $user, $option));
        } else {
            $vote->setOption($option);
        }
        $this->em->flush();
    }

    /** @param array{question?: mixed, closesAt?: mixed, options?: mixed} $data */
    public function create(array $data, User $by): TypePoll
    {
        if ($this->current() !== null) {
            throw EventError::conflict('poll_open', 'Un vote est déjà ouvert : clos-le d\'abord.');
        }
        $question = Text::required(is_string($data['question'] ?? null) ? $data['question'] : 'Quel événement le mois prochain ?', V::TYPE_POLL_QUESTION_MAX, 'La question');
        $closes = $this->closesAt($data['closesAt'] ?? null);
        $labels = $data['options'] ?? null;
        if (!is_array($labels) || count($labels) < self::OPTIONS_MIN || count($labels) > self::OPTIONS_MAX) {
            throw EventError::invalid(sprintf('De %d à %d propositions.', self::OPTIONS_MIN, self::OPTIONS_MAX));
        }
        $clean = [];
        foreach ($labels as $label) {
            $label = Text::required(is_string($label) ? $label : null, V::TYPE_OPTION_MAX, 'Une proposition');
            if (in_array(mb_strtolower($label), array_map('mb_strtolower', $clean), true)) {
                throw EventError::invalid('Deux propositions sont identiques.');
            }
            $clean[] = $label;
        }
        $poll = new TypePoll($question, $closes, $by, $this->clock->now());
        $this->em->persist($poll);
        foreach ($clean as $i => $label) {
            $this->em->persist(new TypeOption($poll, $label, $i));
        }
        $this->em->flush();

        return $poll;
    }

    /** Modifier la question ou la fin, ou clore (`close: true`). Les propositions ne changent plus. */
    public function update(int $id, array $data): TypePoll
    {
        $poll = $this->find($id);
        if ($poll->getClosedAt() !== null) {
            throw EventError::refused('poll_closed', 'Ce vote est clos.');
        }
        if (array_key_exists('question', $data)) {
            $poll->setQuestion(Text::required(is_string($data['question']) ? $data['question'] : null, V::TYPE_POLL_QUESTION_MAX, 'La question'));
        }
        if (array_key_exists('closesAt', $data)) {
            $poll->setClosesAt($this->closesAt($data['closesAt']));
        }
        if (($data['close'] ?? false) === true) {
            $poll->close($this->clock->now());
        }
        $this->em->flush();

        return $poll;
    }

    public function submitIdea(User $user, mixed $text): Idea
    {
        $this->members->main($user);
        $text = Text::required(is_string($text) ? $text : null, V::IDEA_MAX, 'L\'idée');
        $today = (int) $this->em->getConnection()->fetchOne(
            'SELECT count(*) FROM community_event_idea WHERE user_id = :u AND created_at > :since',
            ['u' => $user->getId(), 'since' => $this->clock->now()->modify('-1 day')->format('Y-m-d H:i:sP')],
        );
        if ($today >= self::IDEAS_PER_DAY) {
            throw EventError::refused('too_many_ideas', 'Tu as déjà proposé 5 idées aujourd\'hui : merci, reviens demain !');
        }
        $idea = new Idea($user, $text, $this->clock->now());
        $this->em->persist($idea);
        $this->em->flush();

        return $idea;
    }

    /** @return list<Idea> les plus récentes d'abord */
    public function ideas(): array
    {
        return $this->em->getRepository(Idea::class)->findBy([], ['createdAt' => 'DESC', 'id' => 'DESC'], 200);
    }

    public function markIdeasSeen(): int
    {
        return $this->em->getConnection()->executeStatement('UPDATE community_event_idea SET seen_at = :now WHERE seen_at IS NULL', ['now' => $this->clock->now()->format('Y-m-d H:i:sP')]);
    }

    private function closesAt(mixed $value): \DateTimeImmutable
    {
        $date = is_string($value) ? ParisTime::parse($value) : null;
        if ($date === null || $date <= $this->clock->now()) {
            throw EventError::invalid('Donne une fin de vote à venir.');
        }

        return $date;
    }
}
