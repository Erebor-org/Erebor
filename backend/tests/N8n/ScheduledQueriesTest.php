<?php

namespace App\Tests\N8n;

use App\Dashboard\RecruitmentQueries;
use App\Tests\DatabaseTestCase;

/**
 * Requêtes SQL exécutées telles quelles par n8n (dossier n8n/) pour les messages Discord
 * programmés : récap recrutement du lundi et rappel fantômes.
 */
class ScheduledQueriesTest extends DatabaseTestCase
{
    /** Le début du suivi en dur dans le récap, ramené loin en arrière pour dater les recrues librement. */
    private const TRACK_ALL = ["DATE '" . RecruitmentQueries::RETENTION_SINCE . "'" => "DATE '2000-01-01'"];

    private function query(string $file, array $replace = []): ?array
    {
        $sql = strtr(file_get_contents(dirname(__DIR__, 2) . '/n8n/' . $file), $replace);
        $row = $this->em->getConnection()->fetchAssociative($sql);
        if ($row === false) {
            return null;
        }
        foreach ($row as $key => $value) {
            if (is_string($value) && in_array($value[0] ?? '', ['[', '{'], true)) {
                $row[$key] = json_decode($value, true);
            }
        }

        return $row;
    }

    public function testRecruitmentRecapCoversLastWeek(): void
    {
        $weekStart = (new \DateTimeImmutable())->setTime(0, 0)->modify('monday this week')->modify('-7 days');
        $at = fn (int $day) => $weekStart->modify("+$day days")->setTime(12, 0)->format('Y-m-d H:i:s');

        $rank = $this->makeRank('Néophyte', 1);
        $alice = $this->makeCharacter('Alice', $this->makeRank('Enroleur', null, false, true), '-900 days');
        $this->makeCharacter('Recrue1', $rank, $at(0), $alice);
        $this->makeCharacter('Recrue2', $rank, $at(2), $alice);
        $this->makeCharacter('Recrue3', $rank, $at(4));
        $this->makeCharacter('CetteSemaine', $rank, '-1 minute', $alice);   // pas dans le bilan
        $this->makeCharacter('Ancienne', $rank, '-200 days', $alice); // restée plus de 2 mois
        $partie = $this->makeCharacter('Partie', $rank, '-100 days', $alice);
        $suivie = $this->makeCharacter('Suivie', $rank, '-1 minute', $alice); // recrue du jour, avertie
        $this->em->flush();
        $partie->setIsArchived(true);
        $this->em->flush();
        $this->em->getConnection()->executeStatement('UPDATE characters SET archived_at = ? WHERE id = ?', [$at(3), $partie->getId()]);
        $this->em->getConnection()->executeStatement(
            "INSERT INTO warnings (character_id, description, created_at) VALUES (?, 'Absent du donjon prévu', now())",
            [$suivie->getId()]
        );

        $r = $this->query('recap-recrutement.sql', self::TRACK_ALL);

        $this->assertSame($weekStart->format('Y-m-d'), $r['week_start']);
        $this->assertSame($weekStart->modify('+6 days')->format('Y-m-d'), $r['week_end']);
        $this->assertSame([3, 0, 1, 2], [$r['recruits'], $r['previous'], $r['departures'], $r['net']]);
        $this->assertSame(['Recrue1', 'Recrue2', 'Recrue3'], array_column($r['recruits_list'], 'pseudo'));
        $this->assertEquals([['name' => 'Alice', 'count' => 2], ['name' => 'Sans recruteur', 'count' => 1]], $r['by_recruiter']);
        $this->assertEquals([['pseudo' => 'Alice', 'stayed' => 2]], $r['top'], 'Ancienne et Partie (partie après 2 mois)');
        $this->assertSame('Suivie', $r['watchlist'][0]['pseudo']);
        $this->assertSame(1, $r['watchlist'][0]['warnings']);
        $this->assertSame(0, $r['watchlist'][0]['days']);
    }

    public function testRecruitmentRecapFollowsTheHideDepartedRecruitersSetting(): void
    {
        $weekStart = (new \DateTimeImmutable())->setTime(0, 0)->modify('monday this week')->modify('-7 days');
        $rank = $this->makeRank('Néophyte', 1);
        $enroleur = $this->makeRank('Enroleur', null, false, true);
        $alice = $this->makeCharacter('Alice', $enroleur, '-900 days');
        $bob = $this->makeCharacter('Bob', $enroleur, '-900 days');
        $this->makeCharacter('A1', $rank, '-200 days', $alice);
        $this->makeCharacter('B1', $rank, '-200 days', $bob);
        $this->makeCharacter('B2', $rank, '-200 days', $bob);
        $this->makeCharacter('B3', $rank, $weekStart->modify('+1 day')->setTime(12, 0)->format('Y-m-d H:i:s'), $bob);
        $bob->setIsArchived(true);
        $this->em->flush();

        $r = $this->query('recap-recrutement.sql', self::TRACK_ALL);
        $this->assertSame(['Bob', 'Alice'], array_column($r['top'], 'pseudo'), 'réglage absent : décoché');
        $this->assertSame(['Bob'], array_column($r['by_recruiter'], 'name'));

        static::getContainer()->get(\App\Service\AppSettings::class)->set(\App\Service\AppSettings::RECRUITMENT_HIDE_DEPARTED, true);

        $r = $this->query('recap-recrutement.sql', self::TRACK_ALL);
        $this->assertSame(['Alice'], array_column($r['top'], 'pseudo'));
        $this->assertSame([], $r['by_recruiter']);
        $this->assertSame(1, $r['recruits'], 'la recrue de Bob compte toujours');
        $this->assertSame('Bob', $r['recruits_list'][0]['recruiter']);
    }

    public function testRecruitmentRecapRankingOnlyCountsRecruitsSinceTheTrackingStart(): void
    {
        $sql = file_get_contents(dirname(__DIR__, 2) . '/n8n/recap-recrutement.sql');
        $this->assertStringContainsString("DATE '" . RecruitmentQueries::RETENTION_SINCE . "' AS tracked_since", $sql, 'même date que le dashboard');

        $rank = $this->makeRank('Néophyte', 1);
        $alice = $this->makeCharacter('Alice', $this->makeRank('Enroleur', null, false, true), '-900 days');
        $before = (new \DateTimeImmutable(RecruitmentQueries::RETENTION_SINCE))->modify('-100 days')->format('Y-m-d');
        $this->makeCharacter('Ancienne', $rank, $before, $alice);  // restée plus de 2 mois, mais arrivée avant le suivi
        $this->em->flush();

        $this->assertSame([], $this->query('recap-recrutement.sql')['top'], 'arrivée avant le suivi : pas de classement');
        $this->assertSame('Alice', $this->query('recap-recrutement.sql', self::TRACK_ALL)['top'][0]['pseudo'] ?? null);
    }

    public function testGhostReminderOnlyOnTheRightDayAndNamesWhoIsMissing(): void
    {
        $ghost = $this->makeCharacter('Fantome', $this->makeRank('Néophyte', 1), '-200 days');
        $lead1Char = $this->makeCharacter('Lead1', $this->makeRank('Conseiller', null, true), '-900 days');
        $this->em->flush();
        $lead1 = $this->makeUser('lead1', ['ROLE_SUPER_ADMIN'], $lead1Char);
        $lead2 = $this->makeUser('lead2', ['ROLE_ADMIN']);
        $this->makeUser('lead3', ['ROLE_ADMIN']);
        $this->makeUser('membre', ['ROLE_USER']);
        $this->em->flush();

        $closesOn = (new \DateTimeImmutable('first day of next month'))->setTime(0, 0);
        $daysLeft = (int) (new \DateTimeImmutable('today'))->diff($closesOn)->days;
        $today = ['3     AS days_before_end' => "$daysLeft AS days_before_end"];
        $otherDay = ['3     AS days_before_end' => ($daysLeft + 1) . ' AS days_before_end'];

        $this->assertNull($this->query('rappel-fantomes.sql', $today), "personne n'est signalé");

        $this->requestAs($lead1, 'POST', "/ghost/characters/{$ghost->getId()}/vote", ['reason' => 'Plus vu depuis un mois']);
        $this->assertResponseIsSuccessful();
        $this->requestAs($lead2, 'POST', "/ghost/characters/{$ghost->getId()}/comments", ['body' => 'Je lui écris ce soir']);

        $this->assertNull($this->query('rappel-fantomes.sql', $otherDay), 'pas le bon jour');
        $this->assertNotNull($this->query('rappel-fantomes.sql', $otherDay + ['false AS force' => 'true AS force']), 'forcé pour tester');

        $r = $this->query('rappel-fantomes.sql', $today);
        $this->assertSame($daysLeft, $r['days_left']);
        $this->assertSame($closesOn->format('Y-m-d'), $r['closes_on']);
        $this->assertSame(2, $r['threshold'], 'la moitié de 3 votants, arrondie au-dessus');
        $this->assertEquals([['pseudo' => 'Fantome', 'retained' => 1, 'reached' => false, 'missing' => 1]], $r['nominees']);
        $this->assertEquals([['name' => 'lead3', 'count' => 1]], $r['waiting'], 'lead1 a signalé, lead2 a répondu');

        // Tout le monde a donné son avis : pas de rappel.
        $this->requestAs($this->em->getRepository(\App\Entity\User::class)->findOneBy(['username' => 'lead3']), 'POST', "/ghost/characters/{$ghost->getId()}/comments", ['body' => 'Vu hier en donjon', 'kind' => 'seen_active']);
        $this->assertNull($this->query('rappel-fantomes.sql', $today));
    }
}
