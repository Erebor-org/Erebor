<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Draw;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Le Loto Skeunk (décision du 16 décembre 2026) : chaque inscrit déclare sa prospection ; le soir
 * venu, l'animateur fait tourner la roue des nombres sur la page, puis saisit le numéro sorti. Le
 * serveur enregistre le tirage et désigne les gagnants : les présents qui ont cette prospection
 * (plusieurs = ils se partagent les gains). Personne ? On relance, sans les numéros déjà sortis.
 *
 * Est « présent » un inscrit qui n'a pas été pointé absent. La plage de la roue va de la plus
 * petite à la plus grande prospection des présents, sauf si l'animateur la règle (200 nombres au
 * plus).
 *
 * Par équipes (lot 12.1) : si le numéro est celui d'un membre présent, son équipe gagne
 * (`winner_team_ids`) ; deux équipes touchées se partagent la cagnotte.
 */
final class LotoService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
        private readonly EventLock $lock,
    ) {
    }

    /** @return list<Registration> les présents qui ont déclaré leur prospection */
    public function presents(CommunityEvent $e): array
    {
        $rows = $this->em->getRepository(Registration::class)->findBy(['event' => $e, 'status' => V::REGISTERED], ['registeredAt' => 'ASC']);

        return array_values(array_filter($rows, fn (Registration $r) => $r->countsAsPresent() && $r->getProspection() !== null));
    }

    /** @return ?array{min: int, max: int, auto: bool} la plage de la roue, ou null sans présent */
    public function range(CommunityEvent $e): ?array
    {
        if ($e->getLotoRangeMin() !== null && $e->getLotoRangeMax() !== null) {
            return ['min' => $e->getLotoRangeMin(), 'max' => $e->getLotoRangeMax(), 'auto' => false];
        }
        $values = array_map(fn (Registration $r) => $r->getProspection(), $this->presents($e));

        return $values === [] ? null : ['min' => min($values), 'max' => max($values), 'auto' => true];
    }

    /** Régler la plage (ou la remettre en automatique avec deux null). */
    public function setRange(CommunityEvent $e, ?int $min, ?int $max): void
    {
        $this->assertLoto($e);
        if (($min === null) !== ($max === null)) {
            throw EventError::invalid('Donne les deux bornes, ou aucune.');
        }
        if ($min !== null) {
            if ($min < V::PROSPECTION_MIN || $max > V::PROSPECTION_MAX || $min > $max) {
                throw EventError::invalid(sprintf('La plage va de %d à %d, la plus petite borne d\'abord.', V::PROSPECTION_MIN, V::PROSPECTION_MAX));
            }
            if ($max - $min + 1 > V::LOTO_RANGE_MAX) {
                throw EventError::invalid(sprintf('La roue a %d nombres au plus : resserre les bornes.', V::LOTO_RANGE_MAX));
            }
        }
        $e->setLotoRange($min, $max)->touch($this->clock->now());
        $this->em->flush();
    }

    /** @return list<Draw> dans l'ordre */
    public function draws(CommunityEvent $e): array
    {
        return $this->em->getRepository(Draw::class)->findBy(['event' => $e], ['drawnAt' => 'ASC', 'id' => 'ASC']);
    }

    public function winningDraw(CommunityEvent $e): ?Draw
    {
        foreach (array_reverse($this->draws($e)) as $draw) {
            if ($draw->hasWinner()) {
                return $draw;
            }
        }

        return null;
    }

    /** L'animateur saisit le numéro sorti de la roue. */
    public function record(CommunityEvent $e, int $number, User $by): Draw
    {
        $this->assertLoto($e);

        return $this->lock->run($e, function (CommunityEvent $e) use ($number, $by) {
            $now = $this->clock->now();
            if (!EventMoment::started($e, $now)) {
                throw EventError::refused('not_started', $e->isClosed() ? 'Les résultats sont publiés.' : 'Le tirage se fait le soir de l\'événement.');
            }
            if ($this->winningDraw($e) !== null) {
                throw EventError::conflict('already_won', 'Le gagnant est déjà tiré.');
            }
            $range = $this->range($e);
            if ($range === null) {
                throw EventError::refused('no_present', 'Aucun présent n\'a déclaré sa prospection.');
            }
            if ($range['max'] - $range['min'] + 1 > V::LOTO_RANGE_MAX) {
                throw EventError::refused('range_too_wide', sprintf('La roue a %d nombres au plus : resserre les bornes.', V::LOTO_RANGE_MAX));
            }
            if ($number < $range['min'] || $number > $range['max']) {
                throw EventError::invalid(sprintf('Le numéro doit être sur la roue, de %d à %d.', $range['min'], $range['max']));
            }
            foreach ($this->draws($e) as $draw) {
                if ($draw->getNumber() === $number) {
                    throw EventError::conflict('already_drawn', sprintf('Le %d est déjà sorti.', $number));
                }
            }
            $winners = array_map(
                fn (Registration $r) => $r->getUser()->getId(),
                array_filter($this->presents($e), fn (Registration $r) => $r->getProspection() === $number),
            );
            $draw = new Draw($e, $number, $range['min'], $range['max'], array_values($winners), $by, $now);
            if ($e->isTeam()) {
                // Par équipes (spec 12.1 § 6) : l'équipe d'un présent qui a le numéro gagne.
                $teams = [];
                foreach ($this->presents($e) as $r) {
                    if ($r->getProspection() === $number && $r->getTeam() !== null && !$r->getTeam()->isDissolved()) {
                        $teams[$r->getTeam()->getId()] = true;
                    }
                }
                $draw->setWinnerTeamIds(array_keys($teams));
            }
            $this->em->persist($draw);
            $this->em->flush();

            return $draw;
        });
    }

    private function assertLoto(CommunityEvent $e): void
    {
        if (!$e->isLoto()) {
            throw EventError::notFound('Cet événement n\'est pas un loto.');
        }
    }
}
