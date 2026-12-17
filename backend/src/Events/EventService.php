<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\PollSlot;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Entraide\ParisTime;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\String\Slugger\AsciiSlugger;

/**
 * La gestion d'un événement (spec 12, § 3 et § 8) : créer, modifier, publier, le sondage de date,
 * annuler. Les dates arrivent en ISO 8601 (sans fuseau = heure de Paris) et sont gardées en UTC.
 *
 * Un brouillon peut rester incomplet ; publier exige un événement complet, cohérent et à venir.
 * Un événement publié se modifie encore (date déplacée…), avec les mêmes contrôles de cohérence.
 */
final class EventService
{
    public const POLL_SLOTS_MIN = 2;
    public const POLL_SLOTS_MAX = 10;
    public const CAPACITY_MAX = 500;
    public const DEFAULT_DURATION_MINUTES = 60;

    private const DATE_FIELDS = [
        'startsAt' => 'setStartsAt',
        'endsAt' => 'setEndsAt',
        'registrationClosesAt' => 'setRegistrationClosesAt',
        'resultsExpectedAt' => 'setResultsExpectedAt',
        'pollClosesAt' => 'setPollClosesAt',
        'skinVoteStartsAt' => 'setSkinVoteStartsAt',
        'skinVoteEndsAt' => 'setSkinVoteEndsAt',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventIllustrations $illustrations,
    ) {
    }

    public function find(int $id): CommunityEvent
    {
        return $this->em->find(CommunityEvent::class, $id) ?? throw EventError::notFound('Événement introuvable.');
    }

    public function create(array $data, User $by): CommunityEvent
    {
        $type = $data['type'] ?? null;
        if (!is_string($type) || !isset(V::TYPES[$type])) {
            throw EventError::invalid('Choisis le type de l\'événement.');
        }
        $title = Text::required(self::string($data, 'title'), V::TITLE_MAX, 'Le titre');
        $slug = array_key_exists('slug', $data) && $data['slug'] !== null && $data['slug'] !== ''
            ? $this->checkSlug(self::string($data, 'slug'), null)
            : $this->uniqueSlug($title);
        $event = new CommunityEvent($type, $title, $slug, $by, $this->clock->now());
        $this->apply($event, $data);
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    public function update(CommunityEvent $e, array $data): CommunityEvent
    {
        if ($e->isClosed() || $e->isCancelled()) {
            throw EventError::refused('locked', $e->isClosed() ? 'Les résultats sont publiés : rouvre-les pour modifier l\'événement.' : 'Cet événement est annulé.');
        }
        if (array_key_exists('type', $data) && $data['type'] !== $e->getType()) {
            if (!is_string($data['type']) || !isset(V::TYPES[$data['type']])) {
                throw EventError::invalid('Type inconnu.');
            }
            if ($this->hasActivity($e)) {
                throw EventError::refused('type_locked', 'Des membres sont déjà inscrits : le type ne change plus.');
            }
            $e->setType($data['type']);
        }
        if (array_key_exists('title', $data)) {
            $e->setTitle(Text::required(self::string($data, 'title'), V::TITLE_MAX, 'Le titre'));
        }
        if (array_key_exists('slug', $data) && $data['slug'] !== $e->getSlug()) {
            if (!in_array($e->getStatus(), [V::DRAFT, V::POLL], true)) {
                throw EventError::refused('slug_locked', 'L\'adresse ne change plus une fois l\'événement publié (les liens sont partis).');
            }
            $e->setSlug($this->checkSlug(self::string($data, 'slug'), $e->getId()));
        }
        $this->apply($e, $data);
        if ($e->getStatus() === V::PUBLISHED) {
            $this->assertComplete($e, false);
        }
        $this->em->flush();

        return $e;
    }

    public function delete(CommunityEvent $e): void
    {
        if (!$e->isDraft()) {
            throw EventError::refused('not_draft', 'Seul un brouillon se supprime : annule plutôt l\'événement.');
        }
        $this->em->remove($e);
        $this->em->flush();
    }

    public function publish(CommunityEvent $e): CommunityEvent
    {
        if (!in_array($e->getStatus(), [V::DRAFT, V::POLL], true)) {
            throw EventError::refused('not_draft', 'Cet événement est déjà publié.');
        }
        $this->assertComplete($e, true);
        $now = $this->clock->now();
        $e->setStatus(V::PUBLISHED)->setPublishedAt($now)->touch($now);
        $this->em->flush();

        return $e;
    }

    public function cancel(CommunityEvent $e, ?string $reason): CommunityEvent
    {
        if (!in_array($e->getStatus(), [V::POLL, V::PUBLISHED], true)) {
            throw EventError::refused('not_cancellable', $e->isDraft() ? 'Un brouillon se supprime, il ne s\'annule pas.' : 'Cet événement ne peut plus être annulé.');
        }
        $e->cancel(Text::required($reason, V::CANCEL_REASON_MAX, 'La raison de l\'annulation'), $this->clock->now());
        $this->em->flush();

        return $e;
    }

    // ── Le sondage de date ──────────────────────────────────────────────────────────────────────

    /** @return list<PollSlot> dans l'ordre chronologique */
    public function slots(CommunityEvent $e): array
    {
        return $this->em->getRepository(PollSlot::class)->findBy(['event' => $e], ['startsAt' => 'ASC', 'id' => 'ASC']);
    }

    public function addSlot(CommunityEvent $e, mixed $startsAt): PollSlot
    {
        $this->assertPollEditable($e);
        if (count($this->slots($e)) >= self::POLL_SLOTS_MAX) {
            throw EventError::invalid(sprintf('%d créneaux au plus.', self::POLL_SLOTS_MAX));
        }
        $at = $this->futureDate($startsAt, 'Le créneau');
        foreach ($this->slots($e) as $slot) {
            if ($slot->getStartsAt() == $at) {
                throw EventError::conflict('duplicate_slot', 'Ce créneau est déjà proposé.');
            }
        }
        $slot = new PollSlot($e, $at, count($this->slots($e)));
        $this->em->persist($slot);
        $this->em->flush();

        return $slot;
    }

    public function moveSlot(CommunityEvent $e, int $slotId, mixed $startsAt): PollSlot
    {
        $this->assertPollEditable($e);
        $slot = $this->slot($e, $slotId);
        $slot->setStartsAt($this->futureDate($startsAt, 'Le créneau'));
        // Les réponses portaient sur l'ancienne date : elles ne valent plus.
        $this->em->getConnection()->executeStatement('DELETE FROM community_event_poll_answer WHERE slot_id = :s', ['s' => $slot->getId()]);
        $this->em->flush();

        return $slot;
    }

    public function removeSlot(CommunityEvent $e, int $slotId): void
    {
        $this->assertPollEditable($e);
        $slot = $this->slot($e, $slotId);
        if ($e->getStatus() === V::POLL && count($this->slots($e)) <= self::POLL_SLOTS_MIN) {
            throw EventError::refused('slots_min', sprintf('Un sondage ouvert garde au moins %d créneaux.', self::POLL_SLOTS_MIN));
        }
        $this->em->remove($slot);
        $this->em->flush();
    }

    public function openPoll(CommunityEvent $e, mixed $pollClosesAt): CommunityEvent
    {
        if (!$e->isDraft()) {
            throw EventError::refused('not_draft', 'Le sondage s\'ouvre depuis un brouillon.');
        }
        if (count($this->slots($e)) < self::POLL_SLOTS_MIN) {
            throw EventError::invalid(sprintf('Propose au moins %d créneaux.', self::POLL_SLOTS_MIN));
        }
        $closes = $pollClosesAt === null || $pollClosesAt === '' ? null : $this->futureDate($pollClosesAt, 'La fin du sondage');
        foreach ($this->slots($e) as $slot) {
            if ($closes !== null && $closes > $slot->getStartsAt()) {
                throw EventError::invalid('Le sondage doit finir avant le premier créneau.');
            }
            if ($slot->getStartsAt() <= $this->clock->now()) {
                throw EventError::invalid('Un créneau est déjà passé : retire-le.');
            }
        }
        $this->assertText($e);
        $e->setPollClosesAt($closes)->setStatus(V::POLL)->touch($this->clock->now());
        $this->em->flush();

        return $e;
    }

    /**
     * Choisir un créneau : il fixe le début ; la fin garde la durée prévue (1 h par défaut) ; la
     * clôture des inscriptions est la veille à 20 h (heure de Paris) sauf si elle est donnée. Puis
     * l'événement est publié.
     */
    public function chooseSlot(CommunityEvent $e, int $slotId, array $data): CommunityEvent
    {
        if ($e->getStatus() !== V::POLL) {
            throw EventError::refused('not_poll', 'Aucun sondage de date n\'est ouvert.');
        }
        $slot = $this->slot($e, $slotId);
        $starts = $slot->getStartsAt();
        $duration = $data['durationMinutes'] ?? null;
        if ($duration === null) {
            $duration = $e->getStartsAt() && $e->getEndsAt() ? intdiv($e->getEndsAt()->getTimestamp() - $e->getStartsAt()->getTimestamp(), 60) : self::DEFAULT_DURATION_MINUTES;
        }
        if (!is_int($duration) || $duration < 15 || $duration > 60 * 24 * 14) {
            throw EventError::invalid('La durée va de 15 minutes à 14 jours.');
        }
        $closes = isset($data['registrationClosesAt']) ? $this->date($data['registrationClosesAt'], 'La clôture des inscriptions') : self::eveAt20($starts);
        if ($e->isSkin()) {
            throw EventError::refused('skin_poll', 'Le concours de skin se règle par ses dates de dépôt et de vote.');
        }
        $e->setStartsAt($starts)
            ->setEndsAt($starts->modify(sprintf('+%d minutes', $duration)))
            ->setRegistrationClosesAt($closes)
            ->setSeason(EventSeason::of($starts));

        return $this->publish($e);
    }

    /** La veille à 20 h, heure de Paris (ou une heure avant si le créneau est plus tôt). */
    public static function eveAt20(\DateTimeImmutable $starts): \DateTimeImmutable
    {
        $eve = ParisTime::local($starts)->modify('-1 day')->setTime(20, 0)->setTimezone(new \DateTimeZone('UTC'));

        return $eve < $starts ? $eve : $starts->modify('-1 hour');
    }

    // ── Les champs ──────────────────────────────────────────────────────────────────────────────

    private function apply(CommunityEvent $e, array $data): void
    {
        foreach (['theme' => [V::THEME_MAX, 'Le thème', 'setTheme'], 'location' => [V::LOCATION_MAX, 'Le lieu', 'setLocation'], 'description' => [V::DESCRIPTION_MAX, 'La description', 'setDescription']] as $key => [$max, $label, $setter]) {
            if (array_key_exists($key, $data)) {
                $e->{$setter}(Text::clean(self::string($data, $key), $max, $label));
            }
        }
        if (array_key_exists('illustration', $data)) {
            $e->setIllustration($this->illustrations->check(self::string($data, 'illustration')));
        }
        if (array_key_exists('hostUserId', $data)) {
            $host = $data['hostUserId'] === null ? null : (is_int($data['hostUserId']) ? $this->em->find(User::class, $data['hostUserId']) : null);
            if ($data['hostUserId'] !== null && $host === null) {
                throw EventError::invalid('Animateur introuvable.');
            }
            $e->setHost($host);
        }
        foreach (self::DATE_FIELDS as $key => $setter) {
            if (array_key_exists($key, $data)) {
                $e->{$setter}($data[$key] === null || $data[$key] === '' ? null : $this->date($data[$key], $key));
            }
        }
        if (array_key_exists('capacity', $data)) {
            $capacity = $data['capacity'];
            if ($capacity !== null && (!is_int($capacity) || $capacity < 1 || $capacity > self::CAPACITY_MAX)) {
                throw EventError::invalid(sprintf('Les places vont de 1 à %d (vide : sans limite).', self::CAPACITY_MAX));
            }
            $e->setCapacity($capacity);
        }
        if (array_key_exists('potGoalKamas', $data)) {
            $goal = $data['potGoalKamas'];
            if ($goal !== null && (!is_int($goal) || $goal < 1 || $goal > PotService::KAMAS_MAX)) {
                throw EventError::invalid('L\'objectif de la cagnotte est invalide.');
            }
            $e->setPotGoalKamas($goal);
        }
        if (array_key_exists('skinVotesPerMember', $data)) {
            $votes = $data['skinVotesPerMember'];
            if (!is_int($votes) || $votes < V::SKIN_VOTES_MIN || $votes > V::SKIN_VOTES_MAX) {
                throw EventError::invalid(sprintf('De %d à %d votes par membre.', V::SKIN_VOTES_MIN, V::SKIN_VOTES_MAX));
            }
            $e->setSkinVotesPerMember($votes);
        }
        foreach (['countsForSeason' => 'setCountsForSeason', 'announceDiscord' => 'setAnnounceDiscord', 'reminders' => 'setReminders'] as $key => $setter) {
            if (array_key_exists($key, $data)) {
                if (!is_bool($data[$key])) {
                    throw EventError::invalid(sprintf('%s : vrai ou faux.', $key));
                }
                $e->{$setter}($data[$key]);
            }
        }
        $this->applyParticipation($e, $data);
        if ($e->isSkin() && $e->getSkinVoteEndsAt() !== null) {
            $e->setEndsAt($e->getSkinVoteEndsAt()); // la fin du concours est la fin du vote (§ 3)
        }
        $e->setSeason(EventSeason::of($e->getStartsAt()));
        $this->assertCoherent($e);
        $e->touch($this->clock->now());
    }

    /** Les dates présentes sont dans l'ordre (§ 8). */
    private function assertCoherent(CommunityEvent $e): void
    {
        $closes = $e->getRegistrationClosesAt();
        $starts = $e->getStartsAt();
        $ends = $e->getEndsAt();
        if ($e->isSkin()) {
            $voteStarts = $e->getSkinVoteStartsAt();
            $voteEnds = $e->getSkinVoteEndsAt();
            if ($starts && $closes && $closes <= $starts) {
                throw EventError::invalid('Le dépôt doit finir après son ouverture.');
            }
            if ($closes && $voteStarts && $voteStarts < $closes) {
                throw EventError::invalid('Le vote commence après la fin du dépôt.');
            }
            if ($voteStarts && $voteEnds && $voteEnds <= $voteStarts) {
                throw EventError::invalid('Le vote doit finir après son ouverture.');
            }

            return;
        }
        if ($closes && $starts && $closes > $starts) {
            throw EventError::invalid('Les inscriptions ferment au plus tard au début de l\'événement.');
        }
        if ($starts && $ends && $ends <= $starts) {
            throw EventError::invalid('L\'événement doit finir après son début.');
        }
    }

    /** Tout ce qu'il faut pour publier ; à la publication, rien de passé. */
    private function assertComplete(CommunityEvent $e, bool $publishing): void
    {
        $required = $e->isSkin()
            ? ['startsAt' => $e->getStartsAt(), 'registrationClosesAt' => $e->getRegistrationClosesAt(), 'skinVoteStartsAt' => $e->getSkinVoteStartsAt(), 'skinVoteEndsAt' => $e->getSkinVoteEndsAt()]
            : ['startsAt' => $e->getStartsAt(), 'endsAt' => $e->getEndsAt(), 'registrationClosesAt' => $e->getRegistrationClosesAt()];
        $labels = ['startsAt' => $e->isSkin() ? 'l\'ouverture du dépôt' : 'le début', 'endsAt' => 'la fin', 'registrationClosesAt' => $e->isSkin() ? 'la fin du dépôt' : 'la clôture des inscriptions', 'skinVoteStartsAt' => 'le début du vote', 'skinVoteEndsAt' => 'la fin du vote'];
        foreach ($required as $key => $value) {
            if ($value === null) {
                throw EventError::invalid(sprintf('Il manque %s.', $labels[$key]));
            }
        }
        $this->assertCoherent($e);
        $this->assertText($e);
        if ($publishing && $e->getRegistrationClosesAt() <= $this->clock->now()) {
            throw EventError::invalid($e->isSkin() ? 'La fin du dépôt est déjà passée.' : 'La clôture des inscriptions est déjà passée.');
        }
    }

    private function assertText(CommunityEvent $e): void
    {
        if (trim($e->getTitle()) === '') {
            throw EventError::invalid('Le titre est obligatoire.');
        }
    }

    private function assertPollEditable(CommunityEvent $e): void
    {
        if (!in_array($e->getStatus(), [V::DRAFT, V::POLL], true)) {
            throw EventError::refused('not_poll', 'Les créneaux se règlent avant la publication.');
        }
        if ($e->isSkin()) {
            throw EventError::refused('skin_poll', 'Le concours de skin se règle par ses dates de dépôt et de vote.');
        }
    }

    private function slot(CommunityEvent $e, int $slotId): PollSlot
    {
        $slot = $this->em->find(PollSlot::class, $slotId);
        if ($slot === null || $slot->getEvent()->getId() !== $e->getId()) {
            throw EventError::notFound('Créneau introuvable.');
        }

        return $slot;
    }

    /**
     * La participation (lot 12.1, spec 12.1 § 2) : `participation`, `teamFormation`, `teamMin`,
     * `teamMax`. Modifiable tant que personne n'est inscrit (inscriptions actives, réponse 10) ; en
     * tirage au sort, la taille change encore, pour retirer au sort, jusqu'aux résultats.
     *
     * @param array<string, mixed> $data
     */
    private function applyParticipation(CommunityEvent $e, array $data): void
    {
        $keys = ['participation', 'teamFormation', 'teamMin', 'teamMax'];
        if (array_intersect($keys, array_keys($data)) === []) {
            return;
        }
        $participation = array_key_exists('participation', $data) ? $data['participation'] : $e->getParticipation();
        if (!is_string($participation) || !in_array($participation, V::PARTICIPATIONS, true)) {
            throw EventError::invalid('La participation est individuelle ou par équipes.');
        }
        $formation = $min = $max = null;
        if ($participation === V::TEAM) {
            $formation = array_key_exists('teamFormation', $data) ? $data['teamFormation'] : ($e->getTeamFormation() ?? V::FREE);
            if (!is_string($formation) || !in_array($formation, V::FORMATIONS, true)) {
                throw EventError::invalid('Les équipes sont libres ou tirées au sort.');
            }
            $min = array_key_exists('teamMin', $data) ? $data['teamMin'] : ($e->getTeamMin() ?? V::TEAM_MIN_DEFAULT);
            $max = array_key_exists('teamMax', $data) ? $data['teamMax'] : ($e->getTeamMax() ?? V::TEAM_MAX_DEFAULT);
            foreach ([$min, $max] as $size) {
                if (!is_int($size) || $size < V::TEAM_SIZE_MIN || $size > V::TEAM_SIZE_MAX) {
                    throw EventError::invalid(sprintf('Une équipe a de %d à %d membres.', V::TEAM_SIZE_MIN, V::TEAM_SIZE_MAX));
                }
            }
            if ($min > $max) {
                throw EventError::invalid('« Au moins » ne dépasse pas « au plus ».');
            }
        }
        $unchanged = $participation === $e->getParticipation() && $formation === $e->getTeamFormation() && $min === $e->getTeamMin() && $max === $e->getTeamMax();
        if ($unchanged) {
            return;
        }
        if ($e->getId() !== null && $this->hasActiveRegistrations($e)) {
            $sizeOnly = $participation === $e->getParticipation() && $formation === $e->getTeamFormation();
            // En tirage, la taille change encore (pour retirer au sort si une équipe est trop
            // petite), tant qu'aucun résultat n'est saisi.
            $entered = $this->em->getConnection()->fetchOne('SELECT count(*) FROM community_event_result WHERE event_id = :e', ['e' => $e->getId()]) > 0;
            if (!($sizeOnly && $e->isDrawTeams() && !$entered)) {
                throw EventError::conflict('participation_locked', $e->isDrawTeams() && $sizeOnly
                    ? 'Des résultats sont saisis : la taille des équipes ne change plus.'
                    : 'Des membres sont inscrits : la participation ne change plus.');
            }
        }
        $e->setParticipation($participation, $formation, $min, $max);
    }

    private function hasActiveRegistrations(CommunityEvent $e): bool
    {
        return (int) $this->em->getConnection()->fetchOne(
            'SELECT count(*) FROM community_event_registration WHERE event_id = :e AND status <> :w',
            ['e' => $e->getId(), 'w' => V::WITHDRAWN],
        ) > 0;
    }

    private function hasActivity(CommunityEvent $e): bool
    {
        return $this->em->getRepository(Registration::class)->count(['event' => $e]) > 0;
    }

    private function date(mixed $value, string $label): \DateTimeImmutable
    {
        $date = is_string($value) ? ParisTime::parse($value) : null;
        if ($date === null) {
            throw EventError::invalid(sprintf('Date invalide (%s).', $label));
        }

        return $date;
    }

    private function futureDate(mixed $value, string $label): \DateTimeImmutable
    {
        $date = $this->date($value, $label);
        if ($date <= $this->clock->now()) {
            throw EventError::invalid(sprintf('%s est déjà passé.', $label));
        }

        return $date;
    }

    private function checkSlug(?string $slug, ?int $ownId): string
    {
        if ($slug === null || !preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 80) {
            throw EventError::invalid('L\'adresse : lettres minuscules, chiffres et tirets.');
        }
        if (in_array($slug, V::RESERVED_SLUGS, true)) {
            throw EventError::invalid('Cette adresse est réservée.');
        }
        $other = $this->em->getRepository(CommunityEvent::class)->findOneBy(['slug' => $slug]);
        if ($other !== null && $other->getId() !== $ownId) {
            throw EventError::conflict('slug_taken', 'Cette adresse est déjà prise.');
        }

        return $slug;
    }

    private function uniqueSlug(string $title): string
    {
        $base = (string) (new AsciiSlugger('fr'))->slug($title)->lower()->truncate(60, '', false)->trim('-');
        $base = $base !== '' ? $base : 'evenement';
        $taken = array_flip($this->em->getConnection()->fetchFirstColumn('SELECT slug FROM community_event WHERE slug = :b OR slug LIKE :p', ['b' => $base, 'p' => $base . '-%']));
        $slug = $base;
        for ($n = 2; isset($taken[$slug]) || in_array($slug, V::RESERVED_SLUGS, true); $n++) {
            $slug = $base . '-' . $n;
        }

        return $slug;
    }

    private static function string(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;
        if ($value !== null && !is_string($value)) {
            throw EventError::invalid(sprintf('%s : un texte est attendu.', $key));
        }

        return $value;
    }
}
