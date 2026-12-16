<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Media;
use App\Entity\User;
use App\Events\EventRankingQueries;
use App\Events\EventSeason;
use App\Events\EventVocabulary as V;
use App\Events\LotoService;
use App\Events\PotService;
use App\Events\RegistrationService;
use App\Events\ResultsService;
use App\Events\SkinService;

/** Lot 12, étape 1d : les résultats, les points figés et le classement (spec 12, § 5 et § 15). */
class ResultsTest extends EventsTestCase
{
    private ResultsService $results;
    private RegistrationService $registrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->results = $this->service(ResultsService::class);
        $this->registrations = $this->service(RegistrationService::class);
    }

    /** @return array<string, User> */
    private function register(CommunityEvent $e, array $pseudos, ?int $prospection = null): array
    {
        $out = [];
        foreach ($pseudos as $i => $pseudo) {
            $out[$pseudo] = $this->member($pseudo);
            $this->registrations->register($e, $out[$pseudo], $prospection !== null ? $prospection + $i : null);
        }

        return $out;
    }

    /** @return array<int, array{place: ?int, points: int, kamas: ?int}> par id de compte */
    private function published(CommunityEvent $e): array
    {
        $out = [];
        foreach ($this->results->results($e) as $r) {
            $out[$r->getUser()->getId()] = ['place' => $r->getPlace(), 'points' => $r->getPoints(), 'kamas' => $r->getKamasWon()];
        }

        return $out;
    }

    public function testCloseGivesParticipationToUnrankedAndNothingToAbsents(): void
    {
        $e = $this->event();
        $m = $this->register($e, ['Azkar', 'Brumaire', 'Corbalt', 'Faldor', 'Grimbald']);
        $this->registrations->setPresent($e, $m['Grimbald'], false);
        $this->expectEventError('not_started', fn () => $this->results->save($e, []));

        $this->travel('2026-12-20 22:15');
        $this->service(PotService::class)->update($e, 6_500_000, null, null, $m['Azkar']);
        $proposal = $this->results->save($e, [
            ['userId' => $m['Azkar']->getId(), 'place' => 1, 'kamasWon' => 3_250_000],
            ['userId' => $m['Brumaire']->getId(), 'place' => 2],
            ['userId' => $m['Corbalt']->getId(), 'place' => 2, 'itemsWon' => 'Coiffe du Bouftou royal'],
        ]);
        $this->assertCount(4, $proposal, 'les 4 présents');
        $this->expectEventError('invalid', fn () => $this->results->save($e, [['userId' => $m['Grimbald']->getId(), 'place' => 1]]));
        $this->expectEventError('invalid', fn () => $this->results->save($e, [['userId' => $m['Azkar']->getId(), 'place' => 1], ['userId' => $m['Brumaire']->getId(), 'place' => 1], ['userId' => $m['Corbalt']->getId(), 'place' => 2]]));

        $this->results->close($e);
        $this->assertSame(V::CLOSED, $e->getStatus());
        $published = $this->published($e);
        $this->assertSame(['place' => 1, 'points' => 30, 'kamas' => 3_250_000], $published[$m['Azkar']->getId()]);
        $this->assertSame(23, $published[$m['Brumaire']->getId()]['points'], 'deux 2ᵉ : 18 + 5 chacun');
        $this->assertSame(23, $published[$m['Corbalt']->getId()]['points']);
        $this->assertSame(['place' => null, 'points' => 5, 'kamas' => null], $published[$m['Faldor']->getId()], 'présent non classé');
        $this->assertArrayNotHasKey($m['Grimbald']->getId(), $published, 'un absent n\'a pas de résultat');

        // Gains proposés : deux 2ᵉ se partagent 30 + 20 %.
        $this->results->reopen($e);
        $proposed = array_column($this->results->proposal($e), 'proposedKamas', 'userId');
        $this->assertSame(1_625_000, $proposed[$m['Brumaire']->getId()]);
        $this->assertSame(V::PUBLISHED, $e->getStatus());
        $this->assertCount(4, $this->results->results($e), 'rouvrir n\'efface rien');
    }

    public function testJustForFunGivesNoPoint(): void
    {
        $e = $this->event(V::QUIZ, ['setCountsForSeason' => false]);
        $m = $this->register($e, ['Azkar', 'Brumaire']);
        $this->travel('2026-12-20 22:15');
        $this->results->save($e, [['userId' => $m['Azkar']->getId(), 'place' => 1]]);
        $this->results->close($e);
        $this->assertSame([0, 0], array_column($this->published($e), 'points'));
    }

    public function testLotoPublishesTheDrawWinners(): void
    {
        $e = $this->event(V::LOTO);
        $m = $this->register($e, ['Azkar', 'Brumaire', 'Corbalt'], 330); // 330, 331, 332
        $this->travel('2026-12-20 21:40');
        $this->service(PotService::class)->update($e, 2_000_000, null, null, $m['Azkar']);
        $this->service(LotoService::class)->record($e, 331, $m['Azkar']);

        $this->results->close($e);
        $published = $this->published($e);
        $this->assertSame(['place' => 1, 'points' => 30, 'kamas' => 2_000_000], $published[$m['Brumaire']->getId()]);
        $this->assertSame(5, $published[$m['Azkar']->getId()]['points']);
        $this->assertSame(5, $published[$m['Corbalt']->getId()]['points']);
    }

    public function testSkinPublishesTheVotesAndExcludedGetsNothing(): void
    {
        $e = $this->event(V::SKIN);
        $skins = $this->service(SkinService::class);
        $users = [];
        $entries = [];
        foreach (['Velyria', 'Ondine', 'Brumaire'] as $pseudo) {
            $users[] = $u = $this->member($pseudo);
            $media = new Media(hash('sha256', $pseudo), 'x', 10, 10, 'y', 10, 10, null, static::paris('2026-12-16 12:00'));
            $this->em->persist($media);
            $this->em->flush();
            $entries[] = $skins->submit($e, $u, $media, null)->getId();
        }
        $this->travel('2026-12-21 12:00');
        $skins->vote($e, $users[0], $entries[1]);
        $skins->vote($e, $users[2], $entries[1]);
        $skins->vote($e, $users[1], $entries[0]);
        $skins->judge($e, $entries[2], 0, 'Hors thème', true);

        $this->travel('2026-12-23 20:30');
        $this->results->close($e);
        $published = $this->published($e);
        $this->assertSame(1, $published[$users[1]->getId()]['place']);
        $this->assertSame(2, $published[$users[0]->getId()]['place']);
        $this->assertArrayNotHasKey($users[2]->getId(), $published, 'un skin exclu ne rapporte rien');
    }

    public function testPointsAreFrozenAndRankedBySeasonInParisTime(): void
    {
        $this->assertSame(2026, EventSeason::of(static::paris('2026-12-31 23:30')));
        $this->assertSame(2027, EventSeason::of(static::paris('2027-01-01 00:30')), '23 h 30 UTC le 31 = 2027 à Paris');

        $e = $this->event();
        $m = $this->register($e, ['Azkar', 'Brumaire']);
        $this->travel('2026-12-20 22:15');
        $this->results->save($e, [['userId' => $m['Brumaire']->getId(), 'place' => 1]]);
        $this->results->close($e);

        // Le barème change plus tard : les points publiés ne bougent pas.
        $this->em->getConnection()->executeStatement('UPDATE community_event_result SET points = 99 WHERE user_id = :u', ['u' => $m['Brumaire']->getId()]);
        $ranking = $this->service(EventRankingQueries::class)->ranking(2026);
        $this->assertSame([$m['Brumaire']->getId(), $m['Azkar']->getId()], array_column($ranking, 'userId'));
        $this->assertSame(99, $ranking[0]['points'], 'le classement lit les points figés');
        $this->assertSame([], $this->service(EventRankingQueries::class)->ranking(2027));
        $this->assertCount(2, $this->service(EventRankingQueries::class)->ranking(null));
    }
}
