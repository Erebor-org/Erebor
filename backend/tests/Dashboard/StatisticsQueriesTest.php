<?php

namespace App\Tests\Dashboard;

use App\Dashboard\StatisticsQueries;
use App\Entity\Characters;
use App\Entity\Ranks;
use App\Tests\DatabaseTestCase;

/**
 * Agrégations de la page Statistiques, exécutées sur PostgreSQL avec une date « maintenant » figée.
 *
 * Jeu commun (voir seed()), au 15 juin 2026 :
 *   Alice  Enroleur  2020-01-01  Cra   (recruteuse)
 *   Bob    Enroleur  2022-06-01  Iop   (recruteur)
 *   A1     Néophyte  2026-06-01  Iop   recrue d'Alice, 1 mule active + 1 archivée
 *   A2     Gardien   2025-01-10  Sram  recrue d'Alice
 *   B1     Gardien   2024-03-01  Iop   recrue de Bob, 3 mules actives
 *   B2     Néophyte  2026-05-20  Ecaflip recrue de Bob, ARCHIVÉ
 *   N      Néophyte  2026-06-10  Feca  sans recruteur
 */
class StatisticsQueriesTest extends DatabaseTestCase
{
    private const NOW = '2026-06-15 12:00:00';
    private const NO_FILTER = ['roleId' => null, 'recruiterId' => null, 'start' => null, 'end' => null];

    private StatisticsQueries $queries;
    private \DateTimeImmutable $now;
    /** @var array<string, Ranks> */
    private array $ranks = [];
    /** @var array<string, Characters> */
    private array $c = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->queries = static::getContainer()->get(StatisticsQueries::class);
        $this->now = new \DateTimeImmutable(self::NOW);
    }

    private function seed(): void
    {
        $this->ranks['Néophyte'] = $this->makeRank('Néophyte', 1);
        $this->ranks['Gardien'] = $this->makeRank('Gardien', 122);
        $this->ranks['Enroleur'] = $this->makeRank('Enroleur', null, false, true);

        $this->c['Alice'] = $this->member('Alice', 'Enroleur', '2020-01-01', 'Cra');
        $this->c['Bob'] = $this->member('Bob', 'Enroleur', '2022-06-01', 'Iop');
        $this->c['A1'] = $this->member('A1', 'Néophyte', '2026-06-01', 'Iop', $this->c['Alice']);
        $this->c['A2'] = $this->member('A2', 'Gardien', '2025-01-10', 'Sram', $this->c['Alice']);
        $this->c['B1'] = $this->member('B1', 'Gardien', '2024-03-01', 'Iop', $this->c['Bob']);
        $this->c['B2'] = $this->member('B2', 'Néophyte', '2026-05-20', 'Ecaflip', $this->c['Bob']);
        $this->c['N'] = $this->member('N', 'Néophyte', '2026-06-10', 'Feca');

        $this->makeMule('A1-mule', $this->c['A1']);
        $this->makeMule('A1-partie', $this->c['A1'])->setIsArchived(true);
        foreach ([1, 2, 3] as $i) {
            $this->makeMule("B1-mule{$i}", $this->c['B1']);
        }
        $this->makeMule('B2-mule', $this->c['B2']);
        $this->c['B2']->setIsArchived(true);
        $this->em->flush();
    }

    private function member(string $pseudo, string $rank, string $recruitedOn, string $class, ?Characters $recruiter = null): Characters
    {
        return $this->makeCharacter($pseudo, $this->ranks[$rank], $recruitedOn, $recruiter)->setClass($class);
    }

    private function overview(array $filters = []): array
    {
        return $this->queries->overview($filters + self::NO_FILTER, $this->now);
    }

    private function event(string $type, string $occurredAt, ?Characters $character, string $pseudo = 'X'): void
    {
        $this->em->getConnection()->insert('guild_event', [
            'type' => $type,
            'occurred_at' => $occurredAt,
            'character_pseudo' => $character?->getPseudo() ?? $pseudo,
            'payload' => '{}',
            'character_id' => $character?->getId(),
        ]);
    }

    // ---------------------------------------------------------------- clés historiques

    public function testOverviewWithoutFilter(): void
    {
        $this->seed();
        $s = $this->overview();

        $this->assertSame(6, $s['totalCharacters'], 'B2 est archivé');
        $this->assertSame(10, $s['totalCharactersIncludingMules'], '6 personnages + 4 mules actives');
        $this->assertSame(['B1' => 4, 'B2' => 1, 'B4' => 1], $s['bootyCounts']);
        $this->assertSame(['Cra' => 1, 'Feca' => 1, 'Iop' => 3, 'Sram' => 1], $s['classCounts']);
        $this->assertEquals(['Cra' => 17, 'Feca' => 17, 'Iop' => 50, 'Sram' => 17], $s['classDistribution']);
        $this->assertSame(['Alice', 'Bob'], array_keys($s['recruiterPerformance']));
        $this->assertSame(['count' => 2, 'class' => 'Cra', 'sex' => $this->c['Alice']->getDisplaySex(), 'id' => $this->c['Alice']->getId()], $s['recruiterPerformance']['Alice']);
        $this->assertSame(1, $s['recruiterPerformance']['Bob']['count'], 'la recrue archivée B2 ne compte pas');
        $this->assertSame(['Enroleur' => 2, 'Gardien' => 2, 'Néophyte' => 2], $s['memberRolesDistribution']);
        $this->assertSame(6, $s['activeMembersTotal']);
    }

    public function testRoleFilter(): void
    {
        $this->seed();
        $s = $this->overview(['roleId' => $this->ranks['Gardien']->getId()]);

        $this->assertSame(2, $s['totalCharacters']);
        $this->assertSame(5, $s['totalCharactersIncludingMules'], 'A2 et B1, plus les 3 mules de B1');
        $this->assertSame(['B1' => 1, 'B4' => 1], $s['bootyCounts']);
        $this->assertSame(['Gardien' => 2], $s['memberRolesDistribution']);
        $this->assertSame(6, $s['activeMembersTotal'], 'le total de la guilde ignore les filtres');
    }

    public function testRecruiterFilter(): void
    {
        $this->seed();
        $s = $this->overview(['recruiterId' => $this->c['Bob']->getId()]);

        $this->assertSame(1, $s['totalCharacters']);
        $this->assertSame(['Bob' => ['count' => 1, 'class' => 'Iop', 'sex' => $this->c['Bob']->getDisplaySex(), 'id' => $this->c['Bob']->getId()]], $s['recruiterPerformance']);
    }

    public function testRoleAndRecruiterCombined(): void
    {
        $this->seed();
        $s = $this->overview(['roleId' => $this->ranks['Gardien']->getId(), 'recruiterId' => $this->c['Alice']->getId()]);

        $this->assertSame(1, $s['totalCharacters'], 'seule A2 est Gardienne ET recrue d\'Alice');
        $this->assertSame(['Sram' => 1], $s['classCounts']);
    }

    public function testDateRangeIncludesBothBounds(): void
    {
        $this->seed();
        $s = $this->overview(['start' => new \DateTimeImmutable('2026-06-01'), 'end' => new \DateTimeImmutable('2026-06-10')]);

        $this->assertSame(2, $s['totalCharacters'], 'A1 (le 1er) et N (le 10)');
        $this->assertSame(3, $s['totalCharactersIncludingMules']);
    }

    // ---------------------------------------------------------------- médiane

    public function testMedianWithAnOddNumberOfMembers(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $this->makeCharacter('Dix', $rank, '2026-06-05');
        $this->makeCharacter('Vingt', $rank, '2026-05-26');
        $this->makeCharacter('Quatre-cents', $rank, '2025-05-11');
        $this->em->flush();

        $this->assertSame(20, $this->overview()['medianSeniorityDays']);
    }

    public function testMedianWithAnEvenNumberOfMembers(): void
    {
        $this->seed();

        // 5, 14, 521, 836, 1475, 2357 jours → (521 + 836) / 2 = 678,5, arrondi à 679.
        $this->assertSame(679, $this->overview()['medianSeniorityDays']);
    }

    public function testMedianCountsTheArrivalDayAsOneDay(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $this->makeCharacter('Arrive', $rank, '2026-06-15 08:00');
        $this->em->flush();

        $this->assertSame(1, $this->overview()['medianSeniorityDays'], 'même règle que seniority.js');
    }

    // ---------------------------------------------------------------- figures

    public function testRecords(): void
    {
        $this->seed();
        $r = $this->overview()['records'];

        $this->assertSame(['id' => $this->c['Alice']->getId(), 'pseudo' => 'Alice', 'class' => 'Cra', 'sex' => $this->c['Alice']->getDisplaySex(), 'recruitedAt' => '2020-01-01'], $r['elder']);
        $this->assertSame(['id' => $this->c['N']->getId(), 'pseudo' => 'N', 'class' => 'Feca', 'sex' => $this->c['N']->getDisplaySex(), 'recruitedAt' => '2026-06-10', 'recruiter' => null], $r['newest']);
        $this->assertSame(['id' => $this->c['B1']->getId(), 'pseudo' => 'B1', 'class' => 'Iop', 'sex' => $this->c['B1']->getDisplaySex(), 'mules' => 3], $r['biggestTeam']);
    }

    public function testRecordsFollowTheFilters(): void
    {
        $this->seed();
        $r = $this->overview(['recruiterId' => $this->c['Alice']->getId()])['records'];

        $this->assertSame('A2', $r['elder']['pseudo']);
        $this->assertSame('A1', $r['newest']['pseudo']);
        $this->assertSame('Alice', $r['newest']['recruiter']);
        $this->assertSame(['id' => $this->c['A1']->getId(), 'pseudo' => 'A1', 'class' => 'Iop', 'sex' => $this->c['A1']->getDisplaySex(), 'mules' => 1], $r['biggestTeam'], 'la mule archivée ne compte pas');
    }

    public function testEmptyGuild(): void
    {
        $s = $this->overview();

        $this->assertSame(0, $s['totalCharacters']);
        $this->assertSame([], $s['bootyCounts']);
        $this->assertSame([], $s['classDistribution']);
        $this->assertNull($s['medianSeniorityDays']);
        $this->assertSame(['elder' => null, 'newest' => null, 'biggestTeam' => null], $s['records']);
        $this->assertSame(0, $s['activeMembersTotal']);
    }

    public function testBiggestTeamIsNullWhenNobodyHasAMule(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $this->makeCharacter('Seul', $rank, '2026-01-01');
        $this->em->flush();

        $this->assertNull($this->overview()['records']['biggestTeam']);
    }

    // ---------------------------------------------------------------- arrivées et départs

    public function testFlowsBeforeAndAfterTheJournalOpens(): void
    {
        $this->seed();
        $this->event('rank_changed', '2026-04-20 10:00:00', $this->c['A2']);   // ouverture du journal
        $this->event('left', '2026-06-05 10:00:00', $this->c['B2']);
        $this->event('returned', '2026-06-06 10:00:00', $this->c['B2']);
        $this->event('left', '2026-06-07 10:00:00', $this->c['B2']);            // même personne, même mois : 1 départ
        $this->event('left', '2026-06-08 10:00:00', null, 'Supprimé');          // personnage supprimé depuis

        $f = $this->queries->flows($this->now, null);

        $this->assertSame('2026-04-20', $f['departuresTrackedSince']);
        $this->assertCount(12, $f['months']);
        $this->assertSame('2025-07', $f['months'][0]['month']);
        $this->assertSame('2026-06', $f['months'][11]['month']);

        $byMonth = array_column($f['months'], null, 'month');
        $this->assertNull($byMonth['2026-03']['departures'], 'avant l\'ouverture du journal : pas encore suivi');
        $this->assertSame(0, $byMonth['2026-04']['departures'], 'le mois d\'ouverture est suivi');
        $this->assertSame(0, $byMonth['2026-05']['departures']);
        $this->assertSame(2, $byMonth['2026-06']['departures'], 'B2 une fois, plus le personnage supprimé');
        $this->assertSame(1, $byMonth['2026-05']['arrivals'], 'B2, archivé, compte dans les arrivées');
        $this->assertSame(2, $byMonth['2026-06']['arrivals'], 'A1 et N');
        $this->assertSame(0, $byMonth['2025-07']['arrivals']);
    }

    public function testFlowsRecruiterFilterAppliesToArrivalsAndDepartures(): void
    {
        $this->seed();
        $this->event('left', '2026-06-05 10:00:00', $this->c['B2']);
        $this->event('left', '2026-06-08 10:00:00', null, 'Supprimé');

        $bob = array_column($this->queries->flows($this->now, $this->c['Bob']->getId())['months'], null, 'month');
        $this->assertSame(1, $bob['2026-05']['arrivals']);
        $this->assertSame(0, $bob['2026-06']['arrivals']);
        $this->assertSame(1, $bob['2026-06']['departures'], 'sans le personnage supprimé, dont le recruteur est inconnu');

        $alice = array_column($this->queries->flows($this->now, $this->c['Alice']->getId())['months'], null, 'month');
        $this->assertSame(1, $alice['2026-06']['arrivals']);
        $this->assertSame(0, $alice['2026-06']['departures']);
    }

    public function testFlowsWithAnEmptyJournal(): void
    {
        $this->seed();

        $f = $this->queries->flows($this->now, null);

        $this->assertNull($f['departuresTrackedSince']);
        $this->assertSame([null], array_values(array_unique(array_column($f['months'], 'departures'))));
    }
}
