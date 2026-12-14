<?php

namespace App\Tests\Taverne;

use App\Taverne\ParisDay;
use App\Taverne\Renown\LadderQueries;
use App\Taverne\Renown\RenownLedger;
use App\Taverne\Season\SeasonService;
use App\Taverne\TaverneVocabulary as V;

/**
 * La Renommée et les saisons (spec 10, § 12 « Saisons ») : registre sans doublon, deux classements
 * séparés, plafond des sorties d'entraide, clôture du mois (Gargandyas, Légende), idempotence.
 */
class RenownSeasonTest extends TaverneTestCase
{
    private function ledger(): RenownLedger
    {
        return static::getContainer()->get(RenownLedger::class);
    }

    private function seasons(): SeasonService
    {
        return static::getContainer()->get(SeasonService::class);
    }

    private function helpRequest(int $authorId): int
    {
        return (int) $this->db->fetchOne(<<<'SQL'
            INSERT INTO help_request (author_id, type, slots, min_level, acceptance, when_mode, expires_at, voice, status, created_at, updated_at)
            VALUES (?, 'AUTRE', 4, 0, 'AUTO', 'ASAP', now(), false, 'OUVERTE', now(), now()) RETURNING id
            SQL, [$authorId]);
    }

    public function testLedgerNeverCountsASourceTwiceAndLaddersStayApart(): void
    {
        $user = $this->member('Siisko');
        $day = ParisDay::parse('2026-12-14');
        $this->assertTrue($this->ledger()->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 7, 40, $day));
        $this->assertFalse($this->ledger()->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 7, 40, $day), 'même source');
        $this->assertFalse($this->ledger()->record($user->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 8, 0, $day), 'zéro point : rien');
        $this->ledger()->record($user->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 7, 30, $day);

        $ladders = static::getContainer()->get(LadderQueries::class);
        $this->assertSame(40, $ladders->total($user->getId(), V::LADDER_GAMES));
        $this->assertSame(30, $ladders->total($user->getId(), V::LADDER_HELP));
        $this->assertSame(0, $ladders->total($user->getId(), V::LADDER_GAMES, '2026-11'));
    }

    public function testOutingRenownIsCappedPerPairAndWeek(): void
    {
        [$author, $helper, $other] = [$this->member('Siisko'), $this->member('Bardrum'), $this->member('Murdrab')];
        $paid = [];
        foreach (['2026-12-14 20:00', '2026-12-15 20:00', '2026-12-16 20:00', '2026-12-17 20:00'] as $at) {
            $request = $this->helpRequest($author->getId());
            $paid[] = $this->ledger()->recordOuting($request, $author->getId(), [$helper->getId(), $author->getId(), $other->getId()], new \DateTimeImmutable($at, ParisDay::zone()));
        }
        $this->assertSame([$helper->getId(), $other->getId()], $paid[0], 'l\'auteur ne gagne rien');
        $this->assertSame([], $paid[3], 'la 4e sortie de la semaine avec le même auteur ne compte pas');
        $this->assertSame(90, $this->countSql("SELECT sum(points) FROM renown_entry WHERE user_id = ? AND ladder = 'ENTRAIDE'", [$helper->getId()]));

        // La semaine suivante (lundi 21), le compteur repart.
        $request = $this->helpRequest($author->getId());
        $this->assertSame([$helper->getId()], $this->ledger()->recordOuting($request, $author->getId(), [$helper->getId()], new \DateTimeImmutable('2026-12-21 20:00', ParisDay::zone())));
        $this->assertSame(0, $this->countSql("SELECT count(*) FROM renown_entry WHERE ladder = 'JEUX'"), 'jamais dans le classement des jeux');
    }

    public function testSeasonCloseGivesGargandyasOnceAndIgnoresInactiveMembers(): void
    {
        $day = ParisDay::parse('2026-11-20');
        $users = [];
        foreach (['Un' => 500, 'Deux' => 400, 'Trois' => 300, 'Quatre' => 200, 'Parti' => 900] as $pseudo => $points) {
            $users[$pseudo] = $this->member($pseudo);
            $this->ledger()->record($users[$pseudo]->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, $points, $day);
        }
        // Points d'une autre saison et d'entraide : hors du podium de novembre.
        $this->ledger()->record($users['Quatre']->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 2, 5000, ParisDay::parse('2026-12-01'));
        $this->ledger()->record($users['Quatre']->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 3, 5000, $day);
        $parti = $this->em->getRepository(\App\Entity\Characters::class)->findOneBy(['pseudo' => 'Parti']);
        $parti->setIsArchived(true);
        $this->em->flush();

        $result = $this->seasons()->close('2026-11');
        $this->assertSame(['Un', 'Deux', 'Trois'], array_map(fn ($r) => array_search($r['userId'], array_map(fn ($u) => $u->getId(), $users), true), $result['podium']));
        $this->assertSame(['GARG_1'], $this->rewardsOf($users['Un']));
        $this->assertSame(['GARG_3'], $this->rewardsOf($users['Trois']));
        $this->assertSame([], $this->rewardsOf($users['Parti']));
        $this->assertSame('2026-11', $this->db->fetchOne("SELECT season FROM member_reward WHERE reward_code = 'GARG_1'"));

        $this->assertSame([], $this->seasons()->close('2026-11')['granted'], 'idempotent');
        // Une autre saison : on peut regagner Gargandyas.
        $this->ledger()->record($users['Un']->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 4, 10, ParisDay::parse('2026-12-02'));
        $this->seasons()->close('2026-12');
        $this->assertSame('2026-12', $this->db->fetchOne("SELECT season FROM member_reward WHERE user_id = ? AND reward_code = 'GARG_1'", [$users['Quatre']->getId()]));
        $this->assertSame(['GARG_1/2026-11', 'GARG_2/2026-12'], $this->db->fetchFirstColumn("SELECT reward_code || '/' || season FROM member_reward WHERE user_id = ? ORDER BY season", [$users['Un']->getId()]), 'une récompense de saison se regagne chaque mois');
    }

    public function testSeasonCloseGivesLegendToTheFirstOfEachDuel(): void
    {
        [$a, $b] = [$this->member('Siisko'), $this->member('Bardrum')];
        $this->db->executeStatement("INSERT INTO duel_rating (user_id, game, season, elo, wins, losses, peak) VALUES (?, 'MELEE', '2026-11', 1290, 5, 1, 1300), (?, 'MELEE', '2026-11', 1180, 1, 5, 1210), (?, 'ZONE', '2026-11', 1500, 0, 0, 1500)", [$a->getId(), $b->getId(), $b->getId()]);

        $granted = $this->seasons()->close('2026-11')['granted'];
        $this->assertSame([['userId' => $a->getId(), 'code' => 'KOLI_LEGENDE', 'season' => '2026-11']], $granted, 'Mêlée : Siisko ; Chaîne de zone : personne n\'a joué');
    }
}
