<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les résultats (spec 12, § 5) : l'animateur saisit le classement des présents (places, gains,
 * objets, note), le serveur calcule les points, puis la publication fige tout (CLOSED).
 *
 * - Les présents : un inscrit non pointé absent ; pour un skin, un skin déposé et non exclu.
 * - À la publication, chaque présent a un résultat (place null = non classé, la participation) ;
 *   un absent n'en a pas. Les points sont recalculés et figés (un barème changé plus tard ne
 *   réécrit pas l'histoire). Un événement « pour le plaisir » ne rapporte aucun point.
 * - Rouvrir les résultats repasse en PUBLISHED sans rien effacer.
 * - Sans classement saisi, le loto prend les gagnants du tirage, le skin le décompte des votes.
 */
final class ResultsService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventScoring $scoring,
        private readonly PotService $pot,
        private readonly SkinService $skins,
        private readonly LotoService $loto,
    ) {
    }

    /** @return array<int, Registration> les présents, par id de compte */
    public function presents(CommunityEvent $e): array
    {
        $rows = $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => V::REGISTERED], ['registeredAt' => 'ASC', 'id' => 'ASC']);
        $eligible = $e->isSkin() ? $this->skinEntrants($e) : null;
        $out = [];
        foreach ($rows as $r) {
            $id = $r->getUser()->getId();
            if ($eligible !== null ? isset($eligible[$id]) : $r->countsAsPresent()) {
                $out[$id] = $r;
            }
        }

        return $out;
    }

    /** @return list<Result> les résultats enregistrés, classés d'abord */
    public function results(CommunityEvent $e): array
    {
        $rows = $this->em->getRepository(Result::class)->findBy(['event' => $e]);
        usort($rows, fn (Result $a, Result $b) => [$a->getPlace() === null, $a->getPlace(), $a->getId()] <=> [$b->getPlace() === null, $b->getPlace(), $b->getId()]);

        return $rows;
    }

    /**
     * Le classement proposé à la saisie : celui déjà enregistré, sinon les gagnants du loto ou le
     * décompte des votes du skin ; puis les autres présents, non classés. Points et gains calculés.
     *
     * @return list<array{userId: int, place: ?int, points: int, kamasWon: ?int, itemsWon: ?string, note: ?string, proposedKamas: ?int}>
     */
    public function proposal(CommunityEvent $e): array
    {
        $presents = $this->presents($e);
        $saved = [];
        foreach ($this->results($e) as $result) {
            if ($result->getUser() !== null) {
                $saved[$result->getUser()->getId()] = $result;
            }
        }
        $places = [];
        if ($saved !== []) {
            foreach ($saved as $id => $result) {
                $places[$id] = $result->getPlace();
            }
        } elseif ($e->isLoto()) {
            foreach ($this->loto->winningDraw($e)?->getWinnerUserIds() ?? [] as $id) {
                $places[$id] = 1;
            }
        } elseif ($e->isSkin()) {
            foreach ($this->skins->tally($e) as $row) {
                if (!$row['disqualified']) {
                    $places[$row['userId']] = $row['place'];
                }
            }
        }
        foreach (array_keys($presents) as $id) {
            $places[$id] ??= null;
        }
        $places = array_intersect_key($places, $presents);
        uasort($places, fn ($a, $b) => [$a === null, $a] <=> [$b === null, $b]);
        $gains = EventScoring::prizeShares($e->getPotKamas(), $this->pot->prizes($e), $places);

        $out = [];
        foreach ($places as $id => $place) {
            $result = $saved[$id] ?? null;
            $out[] = [
                'userId' => $id,
                'place' => $place,
                'points' => $this->scoring->points($place, $e->countsForSeason()),
                'kamasWon' => $result?->getKamasWon(),
                'itemsWon' => $result?->getItemsWon(),
                'note' => $result?->getNote(),
                'proposedKamas' => $gains[$id],
            ];
        }

        return $out;
    }

    /**
     * Le classement saisi (liste complète) : [{userId, place, kamasWon?, itemsWon?, note?}].
     * Les présents absents de la liste restent non classés.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Result>
     */
    public function save(CommunityEvent $e, array $rows): array
    {
        $this->assertCanEnter($e);
        $presents = $this->presents($e);
        $parsed = [];
        foreach ($rows as $row) {
            $id = filter_var($row['userId'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || !isset($presents[$id])) {
                throw EventError::invalid('Seuls les présents peuvent être classés.');
            }
            if (isset($parsed[$id])) {
                throw EventError::invalid('Un membre apparaît deux fois dans le classement.');
            }
            $place = $row['place'] ?? null;
            if ($place !== null && !is_int($place)) {
                throw EventError::invalid('Une place est un nombre de 1 à 10.');
            }
            $kamas = $row['kamasWon'] ?? null;
            if ($kamas !== null && (!is_int($kamas) || $kamas < 0 || $kamas > PotService::KAMAS_MAX)) {
                throw EventError::invalid('Les gains en kamas sont invalides.');
            }
            $parsed[$id] = [
                'place' => $place,
                'kamas' => $kamas,
                'items' => Text::clean($row['itemsWon'] ?? null, V::ITEMS_WON_MAX, 'Les objets gagnés'),
                'note' => Text::clean($row['note'] ?? null, V::NOTE_MAX, 'La note'),
            ];
        }
        EventScoring::assertValidPlaces(array_column($parsed, 'place'));

        $existing = [];
        foreach ($this->results($e) as $result) {
            if ($result->getUser() !== null) {
                $existing[$result->getUser()->getId()] = $result;
            }
        }
        foreach ($presents as $id => $registration) {
            $values = $parsed[$id] ?? ['place' => null, 'kamas' => null, 'items' => null, 'note' => null];
            $result = $existing[$id] ?? null;
            if ($result === null) {
                $result = new Result($e, $registration->getUser(), $registration->getCharacter(), $values['place']);
                $this->em->persist($result);
            }
            $result->setPlace($values['place'])
                ->setKamasWon($values['kamas'])
                ->setItemsWon($values['items'])
                ->setNote($values['note'])
                ->setPoints($this->scoring->points($values['place'], $e->countsForSeason()));
            unset($existing[$id]);
        }
        foreach ($existing as $gone) {
            $this->em->remove($gone); // un présent devenu absent
        }
        $this->em->flush();

        return $this->results($e);
    }

    /** Publier les résultats : chaque présent a son résultat, les points sont figés, l'événement est clos. */
    public function close(CommunityEvent $e): array
    {
        $this->assertCanEnter($e);
        if ($this->results($e) === []) {
            // Rien de saisi : le classement proposé (tirage du loto, votes du skin, ou personne).
            $this->save($e, array_map(fn (array $r) => ['userId' => $r['userId'], 'place' => $r['place'], 'kamasWon' => $r['proposedKamas']], $this->proposal($e)));
        } else {
            $this->save($e, array_map(fn (Result $r) => [
                'userId' => $r->getUser()?->getId(),
                'place' => $r->getPlace(),
                'kamasWon' => $r->getKamasWon(),
                'itemsWon' => $r->getItemsWon(),
                'note' => $r->getNote(),
            ], array_filter($this->results($e), fn (Result $r) => $r->getUser() !== null && isset($this->presents($e)[$r->getUser()->getId()]))));
        }
        $now = $this->clock->now();
        $e->setStatus(V::CLOSED)->setClosedAt($now)->touch($now);
        $this->em->flush();

        return $this->results($e);
    }

    /** Rouvrir des résultats publiés : rien n'est effacé ; une nouvelle publication recalcule. */
    public function reopen(CommunityEvent $e): void
    {
        if (!$e->isClosed()) {
            throw EventError::refused('not_closed', 'Les résultats ne sont pas publiés.');
        }
        $e->setStatus(V::PUBLISHED)->setClosedAt(null)->touch($this->clock->now());
        $this->em->flush();
    }

    public function setDelivered(CommunityEvent $e, int $userId, bool $delivered, User $by): Result
    {
        $result = $this->em->getRepository(Result::class)->findOneBy(['event' => $e, 'user' => $userId]);
        if ($result === null) {
            throw EventError::notFound('Ce membre n\'a pas de résultat.');
        }
        $result->setDelivered($delivered ? $by : null, $delivered ? $this->clock->now() : null);
        $this->em->flush();

        return $result;
    }

    private function assertCanEnter(CommunityEvent $e): void
    {
        if ($e->getStatus() !== V::PUBLISHED || !EventMoment::started($e, $this->clock->now())) {
            throw EventError::refused('not_started', $e->isClosed() ? 'Les résultats sont déjà publiés : rouvre-les d\'abord.' : 'Les résultats se saisissent une fois l\'événement commencé.');
        }
    }

    /** @return array<int, true> les comptes dont le skin est déposé et non exclu */
    private function skinEntrants(CommunityEvent $e): array
    {
        $out = [];
        foreach ($this->skins->entries($e) as $entry) {
            if (!$entry->isDisqualified()) {
                $out[$entry->getUser()->getId()] = true;
            }
        }

        return $out;
    }
}
