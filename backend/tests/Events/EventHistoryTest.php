<?php

namespace App\Tests\Events;

use App\Events\EventVocabulary as V;

/**
 * Les événements d'un membre sur son profil (GET /events/history) : sa place au classement de la
 * saison, ses inscriptions à venir, ses participations passées et ses absences.
 */
class EventHistoryTest extends EventsTestCase
{
    public function testStandingUpcomingAndPastParticipations(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        $members = [];
        foreach (['Azkar', 'Brumaire', 'Corbalt'] as $pseudo) {
            $members[$pseudo] = $this->member($pseudo);
        }
        $quiz = $this->event(V::QUIZ, ['setTitle' => 'Quiz du Krosmoz']);
        foreach ($members as $member) {
            $this->requestAs($member, 'POST', '/events/' . $quiz->getSlug() . '/registration', []);
            $this->assertSame(201, $this->status());
        }
        $later = $this->event(V::TOURNOI, [
            'setTitle' => 'Tournoi de janvier',
            'setRegistrationClosesAt' => static::paris('2027-01-09 18:00'),
            'setStartsAt' => static::paris('2027-01-10 21:00'),
            'setEndsAt' => static::paris('2027-01-10 23:00'),
        ]);
        $this->requestAs($members['Azkar'], 'POST', '/events/' . $later->getSlug() . '/registration', []);

        $this->travel('2026-12-20 22:30');
        $id = $quiz->getId();
        $this->requestAs($animator, 'PUT', "/admin/events/$id/registrations/" . $members['Corbalt']->getId() . '/present', ['present' => false]);
        $this->assertSame(200, $this->status());
        $this->requestAs($animator, 'PUT', "/admin/events/$id/results", ['results' => [
            ['userId' => $members['Azkar']->getId(), 'place' => 1, 'kamasWon' => 500_000, 'itemsWon' => 'Coiffe du Bouftou'],
            ['userId' => $members['Brumaire']->getId(), 'place' => null],
        ]]);
        $this->assertSame(200, $this->status());
        $this->requestAs($animator, 'POST', "/admin/events/$id/close");
        $this->assertSame(200, $this->status());

        $mine = $this->requestAs($members['Azkar'], 'GET', '/events/history');
        $this->assertSame(200, $this->status(), json_encode($mine));
        $this->assertSame(2026, $mine['season']);
        $this->assertSame(['rank' => 1, 'of' => 2, 'points' => 30, 'wins' => 1, 'podiums' => 1, 'participations' => 1, 'kamas' => 500_000], $mine['standing']);
        $this->assertSame($mine['standing'], $mine['allTime']);
        $this->assertSame(['Tournoi de janvier'], array_column($mine['upcoming'], 'title'));
        $this->assertSame(V::REGISTERED, $mine['upcoming'][0]['status']);
        $this->assertCount(1, $mine['history']);
        $this->assertSame(
            ['title' => 'Quiz du Krosmoz', 'present' => true, 'place' => 1, 'points' => 30, 'kamasWon' => 500_000, 'itemsWon' => 'Coiffe du Bouftou', 'participants' => 2],
            array_intersect_key($mine['history'][0], array_flip(['title', 'present', 'place', 'points', 'kamasWon', 'itemsWon', 'participants'])),
        );
        $this->assertSame('2026-12-20T20:00:00+00:00', $mine['history'][0]['startsAt']);

        $absent = $this->requestAs($members['Azkar'], 'GET', '/events/history?user=' . $members['Corbalt']->getId());
        $this->assertNull($absent['standing'], 'un absent n\'est pas classé');
        $this->assertSame([false, null], [$absent['history'][0]['present'], $absent['history'][0]['points']]);

        $byCharacter = $this->requestAs($members['Brumaire'], 'GET', '/events/history?character=' . $members['Azkar']->getCharacterId());
        $this->assertSame($mine['standing'], $byCharacter['standing'], 'le profil d\'un membre passe par son personnage');
        $this->requestAs($members['Brumaire'], 'GET', '/events/history?character=999999');
        $this->assertSame(404, $this->status());

        $none = $this->requestAs($animator, 'GET', '/events/history');
        $this->assertSame([null, [], []], [$none['standing'], $none['upcoming'], $none['history']]);
    }

    public function testHistoryIsNeverAnEventAddress(): void
    {
        $this->requestAs($this->member('Azkar'), 'GET', '/events/history/registration');
        $this->assertSame(404, $this->status());
    }
}
