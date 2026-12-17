<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\Events\Result;
use App\Entity\Events\SkinEntry;
use App\Entity\Events\Team;
use App\Entity\User;
use App\Events\EventHistory;
use App\Events\EventScoring;
use App\Events\EventVocabulary as V;
use App\Events\LotoService;
use App\Events\ResultsService;
use App\Events\SkinService;
use App\Media\MediaStore;

/**
 * Lot 12.1, étape 1 : les résultats, les points et les gains par équipes (spec 12.1 § 6 et § 7),
 * le skin et le loto par équipes, et l'historique avec les coéquipiers. Les tests du lot 12
 * couvrent les événements individuels, qui ne changent pas.
 */
class TeamResultsTest extends EventsTestCase
{
    private function results(): ResultsService
    {
        return $this->service(ResultsService::class);
    }

    private function teamEvent(string $type = V::QUIZ, int $min = 2, int $max = 4, array $set = []): CommunityEvent
    {
        $e = $this->event($type, $set);
        $e->setParticipation(V::TEAM, V::FREE, $min, $max);
        $this->em->flush();

        return $e;
    }

    /**
     * Une équipe et ses membres inscrits (le premier capitaine).
     *
     * @param array<string, ?bool> $members pseudo → présent (null : pas pointé, compte présent)
     * @return array{0: Team, 1: list<User>}
     */
    private function team(CommunityEvent $e, int $number, ?string $name, array $members, array $prospections = []): array
    {
        $users = [];
        foreach (array_keys($members) as $pseudo) {
            $users[] = $this->member($pseudo);
        }
        $team = new Team($e, $number, $name, $users[0], static::paris('2026-12-10 12:00'));
        $this->em->persist($team);
        $i = 0;
        foreach ($members as $pseudo => $present) {
            $r = new Registration($e, $users[$i], $this->main($users[$i]), V::REGISTERED, static::paris('2026-12-10 12:00')->modify("+$i minutes"));
            $r->setTeam($team)->setPresent($present)->setProspection($prospections[$pseudo] ?? null);
            $this->em->persist($r);
            $i++;
        }
        $this->em->flush();

        return [$team, $users];
    }

    /** @return array<string, array{place: ?int, points: int, kamas: ?int, team: ?int}> par pseudo */
    private function lines(CommunityEvent $e): array
    {
        $out = [];
        foreach ($this->em->getRepository(Result::class)->findBy(['event' => $e]) as $r) {
            $out[$r->getCharacter()->getPseudo()] = ['place' => $r->getPlace(), 'points' => $r->getPoints(), 'kamas' => $r->getKamasWon(), 'team' => $r->getTeam()?->getId()];
        }
        ksort($out);

        return $out;
    }

    public function testMemberShareIsFlooredToTheThousand(): void
    {
        $this->assertSame(266000, EventScoring::memberShare(800000, 3));
        $this->assertSame(500000, EventScoring::memberShare(2000000, 4));
        $this->assertSame(0, EventScoring::memberShare(999, 1));
        $this->assertNull(EventScoring::memberShare(null, 3));
    }

    public function testEachPresentMemberGetsThePlaceOfTheirTeamAndAShare(): void
    {
        $e = $this->teamEvent(V::QUIZ, 2, 4, ['setPotKamas' => 4000000]);
        [$krosmoz] = $this->team($e, 1, 'Krosmoz Academy', ['Azkar' => true, 'Corbalt' => true, 'Tisonne' => true, 'Brumaire' => true]);
        [$bouftous] = $this->team($e, 2, 'Les Bouftous savants', ['Kaelith' => true, 'Mirelune' => null, 'Velyria' => false]);
        [$table] = $this->team($e, 3, 'La Table ronde', ['Siisko' => true, 'Vorgan' => true, 'Ysaline' => true]);
        $this->travel('2026-12-20 22:30');

        // La proposition : une ligne par équipe, classement vide, gains d'après la répartition.
        $proposal = $this->results()->proposal($e);
        $this->assertSame([$krosmoz->getId(), $bouftous->getId(), $table->getId()], array_column($proposal, 'teamId'));
        $this->assertSame(2, count($proposal[1]['members']), 'Velyria, pointée absente, ne compte pas');

        $this->results()->save($e, [
            ['teamId' => $krosmoz->getId(), 'place' => 1, 'kamasWon' => 2000000, 'note' => '38 / 40'],
            ['teamId' => $bouftous->getId(), 'place' => 2, 'kamasWon' => 1200000],
            ['teamId' => $table->getId(), 'place' => 3, 'kamasWon' => 800000],
        ]);
        $lines = $this->lines($e);
        $this->assertCount(9, $lines, 'un résultat par membre présent');
        $this->assertArrayNotHasKey('Velyria', $lines);
        $this->assertSame(['place' => 1, 'points' => 30, 'kamas' => 500000, 'team' => $krosmoz->getId()], $lines['Azkar']);
        $this->assertSame(['place' => 2, 'points' => 23, 'kamas' => 600000, 'team' => $bouftous->getId()], $lines['Mirelune']);
        $this->assertSame(['place' => 3, 'points' => 20, 'kamas' => 266000, 'team' => $table->getId()], $lines['Ysaline']);
        $this->assertSame(800000, $table->getKamasWon(), 'le gain saisi reste celui de l\'équipe');

        // Rechargée, la proposition reprend le classement et le gain saisis.
        $again = $this->results()->proposal($e);
        $this->assertSame([1, 2, 3], array_column($again, 'place'));
        $this->assertSame([2000000, 1200000, 800000], array_column($again, 'kamasWon'));
        $this->assertSame([500000, 600000, 266000], array_column($again, 'share'));

        // La publication fige le tout ; la note suit chaque membre.
        $this->results()->close($e);
        $this->assertTrue($e->isClosed());
        $this->assertSame(30, $this->lines($e)['Brumaire']['points']);
        $this->assertSame('38 / 40', $this->em->getRepository(Result::class)->findOneBy(['event' => $e, 'user' => $this->userId('Corbalt')])->getNote());
    }

    public function testTiedTeamsShareThePlace(): void
    {
        $e = $this->teamEvent(V::QUIZ, 1, 4, ['setPotKamas' => 1000000]);
        [$a] = $this->team($e, 1, 'A', ['Aa' => true, 'Ab' => true]);
        [$b] = $this->team($e, 2, 'B', ['Ba' => true]);
        [$c] = $this->team($e, 3, 'C', ['Ca' => true]);
        $this->travel('2026-12-20 22:30');
        $this->expectEventError('invalid', fn () => $this->results()->save($e, [
            ['teamId' => $a->getId(), 'place' => 1], ['teamId' => $b->getId(), 'place' => 1], ['teamId' => $c->getId(), 'place' => 2],
        ]));
        $this->results()->save($e, [['teamId' => $a->getId(), 'place' => 1], ['teamId' => $b->getId(), 'place' => 1], ['teamId' => $c->getId(), 'place' => 3]]);
        $lines = $this->lines($e);
        $this->assertSame([1, 25 + 5], [$lines['Ab']['place'], $lines['Ab']['points']]);
        $this->assertSame([1, 30], [$lines['Ba']['place'], $lines['Ba']['points']]);
        $this->assertSame(3, $lines['Ca']['place']);
    }

    public function testATeamUnderTheMinimumOfPresentsIsNotRanked(): void
    {
        $e = $this->teamEvent(V::QUIZ, 2, 4, ['setPotKamas' => 1000000]);
        [$full] = $this->team($e, 1, 'Complète', ['Fa' => true, 'Fb' => true]);
        [$short] = $this->team($e, 2, 'Les Wabbits', ['Ondine' => true, 'Morwen' => false]);
        $this->travel('2026-12-20 22:30');

        $proposal = $this->results()->proposal($e);
        $byTeam = array_column($proposal, null, 'teamId');
        $this->assertFalse($byTeam[$short->getId()]['classable']);
        $this->assertNull($byTeam[$short->getId()]['place']);
        $this->expectEventError('team_short', fn () => $this->results()->save($e, [['teamId' => $short->getId(), 'place' => 1]]));

        $this->results()->save($e, [['teamId' => $full->getId(), 'place' => 1]]);
        $this->assertSame(['place' => null, 'points' => 5, 'kamas' => null, 'team' => $short->getId()], $this->lines($e)['Ondine'], 'la participation seulement');
    }

    public function testProposedGainsAreSharedPerTeam(): void
    {
        $e = $this->teamEvent(V::QUIZ, 1, 4, ['setPotKamas' => 4000000]);
        [$a] = $this->team($e, 1, 'A', ['Aa' => true, 'Ab' => true, 'Ac' => true]);
        $this->team($e, 2, 'B', ['Ba' => true]);
        $this->travel('2026-12-20 22:30');
        $this->results()->save($e, [['teamId' => $a->getId(), 'place' => 1]]);
        $row = array_column($this->results()->proposal($e), null, 'teamId')[$a->getId()];
        $this->assertSame(2000000, $row['proposedKamas'], '50 % de la cagnotte pour l\'équipe');
        // Rien de saisi en kamas : la publication reprend le gain proposé.
        $this->em->getConnection()->executeStatement('DELETE FROM community_event_result WHERE event_id = :e', ['e' => $e->getId()]);
        $this->em->clear();
        $e = $this->em->find(CommunityEvent::class, $e->getId());
        $this->results()->close($e);
        $this->assertNull($this->lines($e)['Aa']['place'], 'rien de classé : personne n\'a de place');
    }

    // ── Le concours de skin ────────────────────────────────────────────────────────────────────

    private function skin(CommunityEvent $e, User $author): SkinEntry
    {
        $media = $this->service(MediaStore::class)->ingest(static::png(), $author);
        $entry = new SkinEntry($e, $author, $media, null, static::paris('2026-12-15 12:00'));
        $this->em->persist($entry);
        $this->em->flush();

        return $entry;
    }

    public function testSkinVotesSkipTeammatesAndAddUpPerTeam(): void
    {
        $e = $this->teamEvent(V::SKIN, 2, 3);
        [$a, [$aa, $ab]] = $this->team($e, 1, 'A', ['Aa' => true, 'Ab' => true]);
        [$b, [$ba, $bb, $bc]] = $this->team($e, 2, 'B', ['Ba' => true, 'Bb' => true, 'Bc' => true]);
        $sAa = $this->skin($e, $aa);
        $sAb = $this->skin($e, $ab);
        $sBa = $this->skin($e, $ba);
        $sBb = $this->skin($e, $bb);
        $sBc = $this->skin($e, $bc);
        $voter = $this->member('Électeur');
        $skins = $this->service(SkinService::class);
        $this->travel('2026-12-21 12:00');

        $this->expectEventError('own_skin', fn () => $skins->vote($e, $aa, $sAa->getId()));
        $this->expectEventError('teammate_skin', fn () => $skins->vote($e, $aa, $sAb->getId()));
        $skins->vote($e, $aa, $sBa->getId());
        $skins->vote($e, $ab, $sBa->getId());
        $skins->vote($e, $voter, $sBb->getId());
        $skins->vote($e, $ba, $sAa->getId());
        $skins->vote($e, $bb, $sAa->getId());
        $skins->vote($e, $bc, $sAb->getId());
        $skins->vote($e, $voter, $sAb->getId());
        // A : 2 + 2 = 4 ; B : 2 + 1 = 3, puis la pénalité et l'exclusion.
        $skins->judge($e, $sAb->getId(), 1, 'Retouche', false);
        $skins->judge($e, $sBc->getId(), 0, 'Hors thème', true);
        $tally = array_column($skins->teamTally($e, [$a->getId(), $b->getId()]), null, 'teamId');
        $this->assertSame(3, $tally[$a->getId()]['net']);
        $this->assertSame(3, $tally[$b->getId()]['net']);
        $this->assertSame([1, 1], [$tally[$a->getId()]['place'], $tally[$b->getId()]['place']], 'ex æquo');
        $this->assertSame([$sBa->getId(), $sBb->getId()], $tally[$b->getId()]['entries'], 'le skin exclu ne compte pas');

        // Le skin exclu rend son auteur absent : B garde 2 présents (minimum 2) et reste classée.
        $this->travel('2026-12-23 21:00');
        $rows = array_column($this->results()->proposal($e), null, 'teamId');
        $this->assertSame([1, 1], [$rows[$a->getId()]['place'], $rows[$b->getId()]['place']]);
        $this->assertSame([$ba->getId(), $bb->getId()], $rows[$b->getId()]['members']);
    }

    public function testDrawnSkinTeamsMustBeAnnouncedBeforeTheVote(): void
    {
        $e = $this->event(V::SKIN);
        $e->setParticipation(V::TEAM, V::DRAW, 1, 2);
        $this->em->flush();
        $author = $this->member('Auteur');
        $r = new Registration($e, $author, $this->main($author), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $this->em->persist($r);
        $entry = $this->skin($e, $author);
        $voter = $this->member('Électeur');
        $this->travel('2026-12-21 12:00');
        $this->expectEventError('teams_pending', fn () => $this->service(SkinService::class)->vote($e, $voter, $entry->getId()));
    }

    // ── Le Loto Skeunk ─────────────────────────────────────────────────────────────────────────

    public function testLotoTeamWinsThroughAPresentMember(): void
    {
        $e = $this->teamEvent(V::LOTO, 2, 4, ['setPotKamas' => 6500000]);
        $by = $this->member('Animateur');
        [$one] = $this->team($e, 1, null, ['Kaelith' => true, 'Mirelune' => true], ['Kaelith' => 352, 'Mirelune' => 329]);
        [$two] = $this->team($e, 2, null, ['Azkar' => true, 'Corbalt' => true, 'Tisonne' => true, 'Ondine' => true], ['Azkar' => 341, 'Corbalt' => 337, 'Tisonne' => 344, 'Ondine' => 321]);
        [$three] = $this->team($e, 3, null, ['Vorgan' => true, 'Faldor' => false], ['Vorgan' => 356, 'Faldor' => 349]);
        $loto = $this->service(LotoService::class);
        $this->travel('2026-12-20 21:30');

        // Faldor est absent : son numéro ne fait gagner personne.
        $nobody = $loto->record($e, 349, $by);
        $this->assertFalse($nobody->hasWinner());
        $this->assertSame([], $nobody->getWinnerTeamIds());

        $won = $loto->record($e, 341, $by);
        $this->assertSame([$this->userId('Azkar')], $won->getWinnerUserIds());
        $this->assertSame([$two->getId()], $won->getWinnerTeamIds());

        $this->results()->close($e);
        $lines = $this->lines($e);
        foreach (['Azkar', 'Corbalt', 'Tisonne', 'Ondine'] as $pseudo) {
            $this->assertSame(1, $lines[$pseudo]['place'], $pseudo);
            $this->assertSame(1625000, $lines[$pseudo]['kamas'], $pseudo);
        }
        $this->assertNull($lines['Kaelith']['place']);
        $this->assertSame(5, $lines['Kaelith']['points']);
    }

    public function testTwoLotoTeamsShareThePotBetweenTeamsThenMembers(): void
    {
        $e = $this->teamEvent(V::LOTO, 1, 4, ['setPotKamas' => 6000000]);
        $by = $this->member('Animateur');
        [$one] = $this->team($e, 1, null, ['Kaelith' => true], ['Kaelith' => 330]);
        [$two] = $this->team($e, 2, null, ['Azkar' => true, 'Corbalt' => true, 'Tisonne' => true], ['Azkar' => 330, 'Corbalt' => 320, 'Tisonne' => 310]);
        $this->travel('2026-12-20 21:30');
        $draw = $this->service(LotoService::class)->record($e, 330, $by);
        $this->assertEqualsCanonicalizing([$one->getId(), $two->getId()], $draw->getWinnerTeamIds());

        $this->results()->close($e);
        $lines = $this->lines($e);
        $this->assertSame(3000000, $lines['Kaelith']['kamas']);
        $this->assertSame(1000000, $lines['Corbalt']['kamas']);
        $this->assertSame([1, 1], [$lines['Kaelith']['place'], $lines['Tisonne']['place']]);
    }

    // ── L'historique du profil ─────────────────────────────────────────────────────────────────

    public function testHistoryNamesTheTeamAndTheTeammates(): void
    {
        $e = $this->teamEvent(V::QUIZ, 1, 4);
        [$team, [$kaelith]] = $this->team($e, 1, null, ['Kaelith' => true, 'Mirelune' => true, 'Velyria' => true]);
        $upcoming = $this->service(EventHistory::class)->of($kaelith->getId())['upcoming'][0];
        $this->assertSame(['name' => 'L\'équipe de Kaelith', 'teammates' => ['Mirelune', 'Velyria']], $upcoming['team']);

        $this->travel('2026-12-20 22:30');
        $this->results()->save($e, [['teamId' => $team->getId(), 'place' => 1]]);
        $this->results()->close($e);
        $history = $this->service(EventHistory::class)->of($this->userId('Mirelune'))['history'][0];
        $this->assertSame(['name' => 'L\'équipe de Kaelith', 'teammates' => ['Kaelith', 'Velyria']], $history['team']);
        $this->assertSame(1, $history['place']);

        // Un événement individuel n'a pas d'équipe.
        $solo = $this->event();
        $r = new Registration($solo, $kaelith, $this->main($kaelith), V::REGISTERED, static::paris('2026-12-10 12:00'));
        $this->em->persist($r);
        $this->em->flush();
        $this->travel('2026-12-16 12:00');
        $this->assertNull($this->service(EventHistory::class)->of($kaelith->getId())['upcoming'][0]['team']);
    }

    private function userId(string $pseudo): int
    {
        return (int) $this->em->getConnection()->fetchOne('SELECT u.id FROM "user" u JOIN characters c ON c.id = u.character_id WHERE c.pseudo = :p', ['p' => $pseudo]);
    }
}
