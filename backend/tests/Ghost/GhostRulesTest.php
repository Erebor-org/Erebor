<?php

namespace App\Tests\Ghost;

use App\Entity\Characters;
use App\Entity\GhostRound;
use App\Entity\User;
use App\Ghost\GhostRules;
use App\Service\AppSettings;
use App\Tests\DatabaseTestCase;

class GhostRulesTest extends DatabaseTestCase
{
    private GhostRules $rules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rules = static::getContainer()->get(GhostRules::class);
    }

    private function admins(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            $this->makeUser("admin$i", ['ROLE_ADMIN']);
        }
        $this->makeUser('membre', ['ROLE_USER']); // ne vote pas
        $this->em->flush();
    }

    // ---------------------------------------------------------------- seuil relatif

    /** @return iterable<string, array{int, int, int}> votants, pourcentage, seuil attendu */
    public static function thresholds(): iterable
    {
        yield '4 votants, la moitié' => [4, 50, 2];
        yield '7 votants, la moitié' => [7, 50, 4];
        yield '6 votants, un tiers' => [6, 33, 2];
        yield '9 votants, deux tiers' => [9, 67, 7];
        yield '3 votants, un tiers : au moins 2' => [3, 33, 2];
        yield '1 seul votant' => [1, 50, 1];
    }

    /** @dataProvider thresholds */
    public function testThresholdIsAShareOfPossibleVoters(int $voters, int $percent, int $expected): void
    {
        $this->admins($voters);
        static::getContainer()->get(AppSettings::class)->set(AppSettings::GHOST_THRESHOLD_PERCENT, $percent);

        $this->assertSame($voters, $this->rules->eligibleVoterCount(), 'seuls ROLE_ADMIN et plus votent');
        $this->assertSame($expected, $this->rules->currentThreshold());
    }

    public function testOwnersAndSuperAdminsCountAsVoters(): void
    {
        $this->makeUser('conseiller', ['ROLE_SUPER_ADMIN']);
        $this->makeUser('meneur', ['ROLE_OWNERS']);
        $this->em->flush();

        $this->assertSame(2, $this->rules->eligibleVoterCount());
    }

    // ---------------------------------------------------------------- manche mensuelle

    public function testFirstReadOfTheMonthClosesThePreviousRound(): void
    {
        $this->admins(4);
        $old = (new GhostRound())->setOpenedAt(new \DateTime('2026-10-01'))->setThreshold(9);
        $this->em->persist($old);
        $this->em->flush();

        $current = $this->rules->currentRound(new \DateTimeImmutable('2026-11-03 10:00:00'));

        $this->assertNotSame($old->getId(), $current->getId());
        $this->assertSame('2026-11-01', $current->getOpenedAt()->format('Y-m-d'));
        $this->em->refresh($old);
        $this->assertSame('2026-11-03', $old->getClosedAt()->format('Y-m-d'));
        $this->assertNull($old->getClosedBy(), 'clôture automatique');
        $this->assertSame(2, $old->getThreshold(), 'seuil figé à la clôture');

        $again = $this->rules->currentRound(new \DateTimeImmutable('2026-11-20'));
        $this->assertSame($current->getId(), $again->getId(), 'même manche tout le mois');
    }

    public function testOpenRoundThresholdFollowsVotersUntilClosed(): void
    {
        $this->admins(4);
        $round = $this->rules->currentRound(new \DateTimeImmutable('2026-11-10'));
        $this->assertSame(2, $round->getThreshold());

        foreach (['a', 'b', 'c', 'd'] as $n) {
            $this->makeUser("nouvel$n", ['ROLE_ADMIN']);
        }
        $this->em->flush();

        $this->assertSame(4, $this->rules->currentRound(new \DateTimeImmutable('2026-11-12'))->getThreshold(), '8 votants → 4');
    }

    public function testManualCloseOpensANewRoundImmediately(): void
    {
        $this->admins(4);
        $meneur = $this->makeUser('meneur', ['ROLE_OWNERS']);
        $this->em->flush();
        $round = $this->rules->currentRound(new \DateTimeImmutable('2026-11-10'));

        $next = $this->rules->closeRound($round, $meneur, new \DateTimeImmutable('2026-11-15 18:00:00'));

        $this->assertSame($meneur->getId(), $round->getClosedBy()->getId());
        $this->assertNull($next->getClosedAt());
        $this->assertSame('2026-11-15', $next->getOpenedAt()->format('Y-m-d'));
    }

    public function testClosingAnAlreadyClosedRoundIsRefused(): void
    {
        $this->admins(4);
        $meneur = $this->makeUser('meneur', ['ROLE_OWNERS']);
        $this->em->flush();
        $round = $this->rules->currentRound(new \DateTimeImmutable('2026-11-10'));
        $this->rules->closeRound($round, $meneur, new \DateTimeImmutable('2026-11-15 18:00:00'));

        // Second clic (requête concurrente) sur la même manche : refusé, pas de seconde manche ouverte.
        $this->expectException(\DomainException::class);
        try {
            $this->rules->closeRound($round, $meneur, new \DateTimeImmutable('2026-11-15 18:00:01'));
        } finally {
            $open = (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ghost_round WHERE closed_at IS NULL');
            $this->assertSame(1, $open);
        }
    }

    // ---------------------------------------------------------------- qui peut être signalé

    public function testNominationRefusals(): void
    {
        $rank = $this->makeRank('Néophyte', 1);
        $mine = $this->makeCharacter('MonPerso', $rank, '2025-01-01');
        $recent = $this->makeCharacter('Recrue', $rank, '2026-11-01');
        $old = $this->makeCharacter('Ancien', $rank, '2025-01-01');
        $gone = $this->makeCharacter('Parti', $rank, '2025-01-01');
        $gone->setIsArchived(true);
        $this->em->flush();
        $user = $this->makeUser('lead', ['ROLE_ADMIN'], $mine);
        $this->em->flush();
        $now = new \DateTimeImmutable('2026-11-26');

        $this->assertStringContainsString('vous-même', $this->rules->nominationRefusal($user, $mine, $now));
        $this->assertStringContainsString("moins d'un mois", $this->rules->nominationRefusal($user, $recent, $now));
        $this->assertStringContainsString('quitté', $this->rules->nominationRefusal($user, $gone, $now));
        $this->assertNull($this->rules->nominationRefusal($user, $old, $now));
    }

    public function testReasonValidation(): void
    {
        $this->assertSame([null, 'Expliquez en quelques mots (au moins 10 caractères).'], $this->rules->validateText('  court ', 10));
        $this->assertSame(['Absent depuis 3 semaines', null], $this->rules->validateText('  Absent depuis 3 semaines ', 10));
        $this->assertNotNull($this->rules->validateText(str_repeat('a', 1001), 10)[1]);
        $this->assertNotNull($this->rules->validateText(null, 10)[1]);
    }
}
