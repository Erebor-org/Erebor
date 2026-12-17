<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\Team;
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
 *
 * Par équipes (lot 12.1, spec 12.1 § 7) : on classe les équipes. Chaque membre présent reçoit
 * une ligne de résultat (avec `team_id`), la place de son équipe et les points de cette place ;
 * le gain de l'équipe (proposé d'après la répartition, modifiable) est partagé à parts égales
 * entre ses présents, arrondi au millier inférieur. Une équipe qui a moins de `team_min` présents
 * n'est pas classée (réponse 7 du 17 décembre) : ses présents n'ont que la participation.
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
        private readonly TeamRoster $roster,
        private readonly CourseQueries $course,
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
        if ($e->isTeam()) {
            return $this->teamProposal($e);
        }
        $presents = $this->presents($e);
        $saved = [];
        foreach ($this->results($e) as $result) {
            if ($result->getUser() !== null) {
                $saved[$result->getUser()->getId()] = $result;
            }
        }
        $places = [];
        $notes = [];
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
        } elseif ($e->isOrientation()) {
            foreach ($this->courseRanking($e) as ['runner' => $runner, 'place' => $place, 'note' => $note]) {
                if ($runner->getUser() !== null) {
                    $places[$runner->getUser()->getId()] = $place;
                    $notes[$runner->getUser()->getId()] = $note;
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
                'note' => $result !== null ? $result->getNote() : ($notes[$id] ?? null),
                'proposedKamas' => $gains[$id],
            ];
        }

        return $out;
    }

    /**
     * La course d'orientation terminée (lot 12.2, spec 12.2 § 3) : son classement préremplit les
     * résultats, places de 1 à 10 (au-delà, la participation seule), avec le chrono et les aides en
     * note (réponse 8). Rien avant « Terminer la course ».
     *
     * @return list<array{runner: \App\Entity\Events\CourseRunner, place: ?int, note: string}>
     */
    private function courseRanking(CommunityEvent $e): array
    {
        if ($e->getCourseFinishedAt() === null) {
            return [];
        }
        $stepCount = count($this->course->steps($e));

        return array_map(fn (array $row) => [
            'runner' => $row['runner'],
            'place' => $row['place'] <= V::PLACES_MAX ? $row['place'] : null,
            'note' => $this->course->resultNote($row, $stepCount),
        ], $this->course->ranking($e));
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
        if ($e->isTeam()) {
            return $this->saveTeams($e, $rows);
        }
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
        if ($e->isTeam()) {
            $this->save($e, $this->results($e) === []
                ? array_values(array_filter(array_map(fn (array $r) => $r['teamId'] === null ? null : ['teamId' => $r['teamId'], 'place' => $r['place'], 'kamasWon' => $r['proposedKamas'], 'note' => $r['note']], $this->proposal($e))))
                : $this->savedTeamRows($e));
        } elseif ($this->results($e) === []) {
            // Rien de saisi : le classement proposé (tirage du loto, votes du skin, ou personne).
            $this->save($e, array_map(fn (array $r) => ['userId' => $r['userId'], 'place' => $r['place'], 'kamasWon' => $r['proposedKamas'], 'note' => $r['note']], $this->proposal($e)));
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

    // ── Par équipes ────────────────────────────────────────────────────────────────────────────

    /**
     * Les présents groupés par équipe (clé : id de l'équipe) ; les présents sans équipe à part.
     *
     * @return array{teams: array<int, array{team: Team, members: list<Registration>, classable: bool}>, unplaced: list<Registration>}
     */
    public function presentTeams(CommunityEvent $e): array
    {
        $teams = [];
        $unplaced = [];
        foreach ($this->presents($e) as $registration) {
            $team = $registration->getTeam();
            if ($team === null || $team->isDissolved()) {
                $unplaced[] = $registration;
                continue;
            }
            $teams[$team->getId()] ??= ['team' => $team, 'members' => [], 'classable' => false];
            $teams[$team->getId()]['members'][] = $registration;
        }
        foreach ($teams as $id => $row) {
            $teams[$id]['classable'] = count($row['members']) >= max(1, (int) $e->getTeamMin());
        }
        uasort($teams, fn ($a, $b) => $a['team']->getNumber() <=> $b['team']->getNumber());

        return ['teams' => $teams, 'unplaced' => $unplaced];
    }

    /**
     * Le classement proposé, une ligne par équipe présente (puis une par présent sans équipe) :
     * celui déjà enregistré, sinon les équipes gagnantes du loto ou la somme des votes du skin.
     *
     * @return list<array{teamId: ?int, members: list<int>, classable: bool, place: ?int, points: int, kamasWon: ?int, share: ?int, itemsWon: ?string, note: ?string, proposedKamas: ?int}>
     */
    private function teamProposal(CommunityEvent $e): array
    {
        ['teams' => $teams, 'unplaced' => $unplaced] = $this->presentTeams($e);
        $notes = [];
        $saved = [];
        foreach ($this->results($e) as $result) {
            if ($result->getTeam() !== null && !isset($saved[$result->getTeam()->getId()])) {
                $saved[$result->getTeam()->getId()] = $result;
            }
        }
        $places = [];
        if ($saved !== []) {
            foreach ($saved as $id => $result) {
                $places[$id] = $result->getPlace();
            }
        } elseif ($e->isLoto()) {
            foreach ($this->loto->winningDraw($e)?->getWinnerTeamIds() ?? [] as $id) {
                $places[$id] = 1;
            }
        } elseif ($e->isSkin()) {
            $classable = array_keys(array_filter($teams, fn ($t) => $t['classable']));
            foreach ($this->skins->teamTally($e, $classable) as $row) {
                $places[$row['teamId']] = $row['place'];
            }
        } elseif ($e->isOrientation()) {
            foreach ($this->courseRanking($e) as ['runner' => $runner, 'place' => $place, 'note' => $note]) {
                if ($runner->getTeam() !== null) {
                    $places[$runner->getTeam()->getId()] = $place;
                    $notes[$runner->getTeam()->getId()] = $note;
                }
            }
        }
        foreach ($teams as $id => $row) {
            $places[$id] = $row['classable'] ? ($places[$id] ?? null) : null;
        }
        $places = array_intersect_key($places, $teams);
        uksort($places, fn ($a, $b) => [$places[$a] === null, $places[$a], $teams[$a]['team']->getNumber()] <=> [$places[$b] === null, $places[$b], $teams[$b]['team']->getNumber()]);
        $gains = EventScoring::prizeShares($e->getPotKamas(), $this->pot->prizes($e), $places);

        $out = [];
        foreach ($places as $id => $place) {
            $team = $teams[$id]['team'];
            $result = $saved[$id] ?? null;
            $n = count($teams[$id]['members']);
            $out[] = [
                'teamId' => $id,
                'members' => array_map(fn (Registration $r) => $r->getUser()->getId(), $teams[$id]['members']),
                'classable' => $teams[$id]['classable'],
                'place' => $place,
                'points' => $this->scoring->points($place, $e->countsForSeason()),
                'kamasWon' => $result !== null ? $team->getKamasWon() : null,
                'share' => EventScoring::memberShare($result !== null ? $team->getKamasWon() : $gains[$id], $n),
                'itemsWon' => $result?->getItemsWon(),
                'note' => $result !== null ? $result->getNote() : ($notes[$id] ?? null),
                'proposedKamas' => $gains[$id],
            ];
        }
        foreach ($unplaced as $registration) {
            $out[] = [
                'teamId' => null,
                'members' => [$registration->getUser()->getId()],
                'classable' => false,
                'place' => null,
                'points' => $this->scoring->points(null, $e->countsForSeason()),
                'kamasWon' => null,
                'share' => null,
                'itemsWon' => null,
                'note' => null,
                'proposedKamas' => null,
            ];
        }

        return $out;
    }

    /**
     * Le classement des équipes saisi : [{teamId, place, kamasWon (de l'équipe), itemsWon?, note?}].
     * Le serveur écrit une ligne par membre présent ; les équipes absentes de la liste et les
     * présents sans équipe restent non classés.
     *
     * @param list<array<string, mixed>> $rows
     * @return list<Result>
     */
    private function saveTeams(CommunityEvent $e, array $rows): array
    {
        ['teams' => $teams, 'unplaced' => $unplaced] = $this->presentTeams($e);
        $parsed = [];
        foreach ($rows as $row) {
            $id = filter_var($row['teamId'] ?? null, FILTER_VALIDATE_INT);
            if ($id === false || !isset($teams[$id])) {
                throw EventError::invalid('Seules les équipes présentes peuvent être classées.');
            }
            if (isset($parsed[$id])) {
                throw EventError::invalid('Une équipe apparaît deux fois dans le classement.');
            }
            $place = $row['place'] ?? null;
            if ($place !== null && !is_int($place)) {
                throw EventError::invalid('Une place est un nombre de 1 à 10.');
            }
            if ($place !== null && !$teams[$id]['classable']) {
                $n = count($teams[$id]['members']);
                throw EventError::refused('team_short', sprintf('« %s » n\'a que %d présent%s : il en faut %d pour être classée.', TeamRoster::label($teams[$id]['team'], null), $n, $n > 1 ? 's' : '', $e->getTeamMin()));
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
        $empty = ['place' => null, 'kamas' => null, 'items' => null, 'note' => null];
        $write = function (Registration $registration, ?Team $team, array $values, ?int $share) use ($e, &$existing) {
            $id = $registration->getUser()->getId();
            $result = $existing[$id] ?? null;
            if ($result === null) {
                $result = new Result($e, $registration->getUser(), $registration->getCharacter(), $values['place']);
                $this->em->persist($result);
            }
            $result->setTeam($team)
                ->setPlace($values['place'])
                ->setKamasWon($share)
                ->setItemsWon($values['items'])
                ->setNote($values['note'])
                ->setPoints($this->scoring->points($values['place'], $e->countsForSeason()));
            unset($existing[$id]);
        };
        foreach ($teams as $id => $row) {
            $values = $parsed[$id] ?? $empty;
            $row['team']->setKamasWon($values['kamas']);
            $share = EventScoring::memberShare($values['kamas'], count($row['members']));
            foreach ($row['members'] as $registration) {
                $write($registration, $row['team'], $values, $share);
            }
        }
        foreach ($unplaced as $registration) {
            $write($registration, null, $empty, null);
        }
        foreach ($existing as $gone) {
            $this->em->remove($gone); // un présent devenu absent
        }
        $this->em->flush();

        return $this->results($e);
    }

    /** @return list<array<string, mixed>> les lignes d'équipe déjà enregistrées (pour republier) */
    private function savedTeamRows(CommunityEvent $e): array
    {
        $rows = [];
        foreach ($this->results($e) as $result) {
            $team = $result->getTeam();
            if ($team === null || isset($rows[$team->getId()])) {
                continue;
            }
            $rows[$team->getId()] = [
                'teamId' => $team->getId(),
                'place' => $result->getPlace(),
                'kamasWon' => $team->getKamasWon(),
                'itemsWon' => $result->getItemsWon(),
                'note' => $result->getNote(),
            ];
        }
        $present = $this->presentTeams($e)['teams'];

        return array_values(array_filter($rows, fn ($r) => isset($present[$r['teamId']]) && ($r['place'] === null || $present[$r['teamId']]['classable'])));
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
