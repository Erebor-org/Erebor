<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Registration;
use App\Entity\User;
use App\Events\EventVocabulary as V;

/**
 * Lot 12.1, étape 2 : l'API des équipes (spec 12.1 § 8) et ses droits. Le capitaine seul gère son
 * équipe, l'invité seul répond à son invitation, un membre ne touche pas aux autres équipes ; la
 * gestion est réservée à l'animateur (un ROLE_ADMIN seul est refusé).
 *
 * Rappel : une requête HTTP redémarre le noyau et vide l'EntityManager.
 */
class TeamApiTest extends EventsTestCase
{
    private function teamEvent(string $formation = V::FREE, int $min = 2, int $max = 3, string $type = V::QUIZ): CommunityEvent
    {
        $e = $this->event($type);
        $e->setParticipation(V::TEAM, $formation, $min, $max);
        $this->em->flush();

        return $e;
    }

    private function error(): ?string
    {
        return json_decode($this->client->getResponse()->getContent() ?: '{}', true)['error'] ?? null;
    }

    public function testFreeTeamsFromTheMembersSide(): void
    {
        $e = $this->teamEvent();
        $slug = $e->getSlug();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $velyria = $this->member('Velyria');
        $other = $this->member('Vorgan');

        // On ne s'inscrit pas seul en équipes libres.
        $this->requestAs($kaelith, 'POST', "/events/$slug/registration", []);
        $this->assertSame([422, 'team_required'], [$this->status(), $this->error()]);

        // Créer mon équipe.
        $detail = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", ['name' => 'Les Bouftous savants']);
        $this->assertSame(201, $this->status());
        $this->assertSame([V::TEAM, V::FREE, 2, 3], [$detail['participation'], $detail['teamFormation'], $detail['teamMin'], $detail['teamMax']]);
        $this->assertSame('Les Bouftous savants', $detail['myTeam']['name']);
        $this->assertTrue($detail['myTeam']['isCaptain']);
        $this->assertSame(['state' => 'invite', 'size' => 1, 'missing' => 1], array_intersect_key($detail['myTeam'], ['state' => 1, 'size' => 1, 'missing' => 1]));
        $this->assertFalse($detail['me']['canCreateTeam']);
        $this->assertSame(V::REGISTERED, $detail['me']['registration']['status']);
        $teamId = $detail['myTeam']['id'];

        // Le capitaine cherche et invite ; un autre membre ne le peut pas.
        $found = $this->requestAs($kaelith, 'GET', "/events/$slug/teams/invitable?q=mire");
        $this->assertSame(['Mirelune'], array_column($found['items'], 'pseudo'));
        $this->requestAs($other, 'GET', "/events/$slug/teams/invitable?q=mire");
        $this->assertSame(403, $this->status());
        $this->requestAs($other, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $mirelune->getId()]);
        $this->assertSame(403, $this->status());
        $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => 'Mirelune']);
        $this->assertSame(400, $this->status());
        $detail = $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $mirelune->getId()]);
        $this->assertSame(201, $this->status());
        $this->assertSame('Mirelune', $detail['myTeam']['invites'][0]['user']['pseudo']);
        $this->assertTrue($this->requestAs($kaelith, 'GET', "/events/$slug/teams/invitable?q=mire")['items'][0]['invited']);

        // Les invitations ne se voient que par le capitaine.
        $seen = $this->requestAs($other, 'GET', "/events/$slug");
        $this->assertArrayNotHasKey('invites', $seen['teams'][0]);
        $this->assertNull($seen['myTeam']);
        $this->assertTrue($seen['me']['canCreateTeam']);

        // L'invité voit son invitation et l'accepte ; personne d'autre ne peut y répondre.
        $invited = $this->requestAs($mirelune, 'GET', "/events/$slug");
        $inviteId = $invited['myInvites'][0]['id'];
        $this->assertSame('Les Bouftous savants', $invited['myInvites'][0]['team']['name']);
        $this->assertSame('Kaelith', $invited['myInvites'][0]['invitedBy']['pseudo']);
        $this->requestAs($other, 'POST', "/events/$slug/invites/$inviteId/accept", []);
        $this->assertSame(404, $this->status());
        $detail = $this->requestAs($mirelune, 'POST', "/events/$slug/invites/$inviteId/accept", []);
        $this->assertSame(200, $this->status());
        $this->assertSame($teamId, $detail['myTeam']['id']);
        $this->assertFalse($detail['myTeam']['isCaptain']);
        $this->assertSame([], $detail['myInvites']);

        // Un membre de l'équipe (pas capitaine) ne la gère pas ; un autre membre non plus.
        $this->requestAs($mirelune, 'PATCH', "/events/$slug/teams/$teamId", ['open' => true]);
        $this->assertSame(403, $this->status());
        $this->requestAs($other, 'DELETE', "/events/$slug/teams/$teamId/members/" . $mirelune->getId());
        $this->assertSame(403, $this->status());

        // Le capitaine ouvre l'équipe : Velyria la rejoint.
        $this->requestAs($kaelith, 'PATCH', "/events/$slug/teams/$teamId", ['open' => true, 'name' => 'La Table ronde']);
        $this->assertSame(200, $this->status());
        $detail = $this->requestAs($velyria, 'POST', "/events/$slug/teams/$teamId/join", []);
        $this->assertSame('La Table ronde', $detail['myTeam']['name']);
        $this->assertSame('complete', $detail['myTeam']['state']);
        $this->requestAs($other, 'POST', "/events/$slug/teams/$teamId/join", []);
        $this->assertSame([422, 'team_full'], [$this->status(), $this->error()]);

        // Passer capitaine, retirer un membre, quitter.
        $this->requestAs($kaelith, 'PUT', "/events/$slug/teams/$teamId/captain", ['userId' => $mirelune->getId()]);
        $this->assertSame(200, $this->status());
        $this->requestAs($kaelith, 'DELETE', "/events/$slug/teams/$teamId/members/" . $velyria->getId());
        $this->assertSame(403, $this->status(), 'Kaelith n\'est plus capitaine');
        $detail = $this->requestAs($mirelune, 'DELETE', "/events/$slug/teams/$teamId/members/" . $velyria->getId());
        $this->assertSame(['Kaelith', 'Mirelune'], array_column($detail['myTeam']['members'], 'pseudo'));
        $detail = $this->requestAs($kaelith, 'DELETE', "/events/$slug/teams/$teamId/members/" . $kaelith->getId());
        $this->assertNull($detail['myTeam']);
        $this->assertNull($detail['me']['registration']);
    }

    public function testCreatingJoiningOrAcceptingNeedsAnActiveMain(): void
    {
        $e = $this->teamEvent();
        $slug = $e->getSlug();
        $kaelith = $this->member('Kaelith');
        $detail = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", []);
        $teamId = $detail['myTeam']['id'];
        $this->requestAs($kaelith, 'PATCH', "/events/$slug/teams/$teamId", ['open' => true]);
        // Un rôle de gestion : sans personnage, un simple compte est arrêté avant (MemberAccessListener).
        $sans = $this->makeUser('sans-perso', ['ROLE_ADMIN']);
        $this->em->flush();

        foreach ([['POST', "/events/$slug/teams"], ['POST', "/events/$slug/teams/$teamId/join"]] as [$method, $uri]) {
            $this->requestAs($sans, $method, $uri, []);
            $this->assertSame([403, 'no_character'], [$this->status(), $this->error()], "$method $uri");
        }
        $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $sans->getId()]);
        $this->assertSame([422, 'no_character'], [$this->status(), $this->error()], 'on n\'invite qu\'un membre qui a un principal');
        $this->assertSame([], $this->requestAs($kaelith, 'GET', "/events/$slug/teams/invitable?q=sans")['items']);
    }

    public function testCardsSayByTeams(): void
    {
        $e = $this->teamEvent(V::FREE, 2, 4);
        $kaelith = $this->member('Kaelith');
        $this->requestAs($kaelith, 'POST', '/events/' . $e->getSlug() . '/teams', []);
        $card = array_column($this->requestAs($kaelith, 'GET', '/events')['upcoming'], null, 'slug')[$e->getSlug()];
        $this->assertSame([V::TEAM, V::FREE, 2, 4, 1], [$card['participation'], $card['teamFormation'], $card['teamMin'], $card['teamMax'], $card['teamCount']]);

        $solo = $this->event();
        $card = array_column($this->requestAs($kaelith, 'GET', '/events')['upcoming'], null, 'slug')[$solo->getSlug()];
        $this->assertSame([V::INDIVIDUAL, null, null], [$card['participation'], $card['teamFormation'], $card['teamCount']]);
    }

    public function testSettingsThroughTheManagementApi(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $admin = $this->member('Admin', ['ROLE_ADMIN']);
        $e = $this->event();
        $id = $e->getId();

        $this->requestAs($admin, 'PUT', "/admin/events/$id", ['participation' => V::TEAM]);
        $this->assertSame(403, $this->status(), 'un ROLE_ADMIN seul ne gère pas les événements');

        $this->requestAs($animator, 'PUT', "/admin/events/$id", ['participation' => V::TEAM, 'teamFormation' => 'MIXTE']);
        $this->assertSame(400, $this->status());
        $detail = $this->requestAs($animator, 'PUT', "/admin/events/$id", ['participation' => V::TEAM, 'teamFormation' => V::DRAW, 'teamMin' => 2, 'teamMax' => 4]);
        $this->assertSame([V::TEAM, V::DRAW, 2, 4], [$detail['raw']['participation'], $detail['raw']['teamFormation'], $detail['raw']['teamMin'], $detail['raw']['teamMax']]);

        $this->requestAs($this->member('Inscrit'), 'POST', '/events/' . $e->getSlug() . '/registration', []);
        $this->assertSame(201, $this->status(), 'en tirage, on s\'inscrit seul');
        $this->requestAs($animator, 'PUT', "/admin/events/$id", ['participation' => V::INDIVIDUAL]);
        $this->assertSame([409, 'participation_locked'], [$this->status(), $this->error()]);
        $this->requestAs($animator, 'PUT', "/admin/events/$id", ['teamMax' => 3]);
        $this->assertSame(200, $this->status(), 'la taille change encore en tirage');
    }

    public function testTheAnimatorBuildsTheFreeTeams(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::FREE, 2, 3);
        $id = $e->getId();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $vorgan = $this->member('Vorgan');

        // Inscrire dans une nouvelle équipe, puis dans l'équipe voulue (même fermée).
        $detail = $this->requestAs($animator, 'POST', "/admin/events/$id/registrations", ['userId' => $kaelith->getId(), 'teamName' => 'Les Wabbits']);
        $this->assertSame(201, $this->status());
        $teamId = $detail['teams'][0]['id'];
        $this->requestAs($animator, 'POST', "/admin/events/$id/registrations", ['userId' => $mirelune->getId(), 'teamId' => $teamId]);
        $this->requestAs($animator, 'POST', "/admin/events/$id/registrations", ['userId' => $vorgan->getId()]);

        $teams = $this->requestAs($animator, 'GET', "/admin/events/$id/teams");
        $this->assertSame(['Les Wabbits', 'L\'équipe de Vorgan'], array_column($teams['teams'], 'name'));
        $this->assertSame(['Kaelith', 'Mirelune'], array_column($teams['teams'][0]['members'], 'pseudo'));
        $this->assertSame([], $teams['unplaced']);
        $other = $teams['teams'][1]['id'];

        // Composer (Vorgan passe dans les Wabbits : son équipe, vide, est dissoute), nommer le capitaine.
        $detail = $this->requestAs($animator, 'PUT', "/admin/events/$id/teams/$teamId/members", ['userIds' => [$kaelith->getId(), $mirelune->getId(), $vorgan->getId()]]);
        $this->assertCount(1, $detail['teams']);
        $detail = $this->requestAs($animator, 'PATCH', "/admin/events/$id/teams/$teamId", ['captainUserId' => $vorgan->getId(), 'name' => 'Krosmoz Academy']);
        $this->assertSame($vorgan->getId(), $detail['teams'][0]['captainUserId']);
        $this->requestAs($animator, 'PUT', "/admin/events/$id/teams/$other/members", ['userIds' => [$kaelith->getId()]]);
        $this->assertSame(404, $this->status(), 'une équipe dissoute');

        // Dissoudre : les membres restent inscrits, sans équipe.
        $detail = $this->requestAs($animator, 'DELETE', "/admin/events/$id/teams/$teamId");
        $this->assertSame([], $detail['teams']);
        $this->assertCount(3, $detail['unplaced']);
        $detail = $this->requestAs($animator, 'POST', "/admin/events/$id/teams", ['name' => 'Recomposée', 'userIds' => [$mirelune->getId(), $kaelith->getId()]]);
        $this->assertSame(201, $this->status());
        $this->assertSame('Recomposée', $detail['teams'][0]['name']);
        $this->assertSame($mirelune->getId(), $detail['teams'][0]['captainUserId']);
    }

    public function testDrawnTeamsShowOnceAnnounced(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::DRAW, 2, 2);
        $id = $e->getId();
        $slug = $e->getSlug();
        $players = [];
        foreach (['Azkar', 'Corbalt', 'Tisonne', 'Ondine'] as $pseudo) {
            $players[] = $this->member($pseudo);
            $this->requestAs(end($players), 'POST', "/events/$slug/registration", []);
        }
        $this->requestAs($players[0], 'POST', "/events/$slug/teams", []);
        $this->assertSame([422, 'not_free_teams'], [$this->status(), $this->error()]);

        $this->requestAs($animator, 'POST', "/admin/events/$id/teams/draw");
        $this->assertSame([422, 'registration_open'], [$this->status(), $this->error()]);
        $this->travel('2026-12-20 21:05');
        $detail = $this->requestAs($animator, 'POST', "/admin/events/$id/teams/draw");
        $this->assertSame(200, $this->status());
        $this->assertCount(2, $detail['teams']);
        $this->assertSame([], $detail['short']);
        $this->assertSame(['Équipe 1', 'Équipe 2'], array_column($detail['teams'], 'name'));

        $member = $this->requestAs($players[0], 'GET', "/events/$slug");
        $this->assertSame([], $member['teams'], 'pas avant l\'annonce');
        $this->assertNull($member['myTeam']);
        $this->assertArrayNotHasKey('teamId', $member['participants'][0]);

        $this->requestAs($animator, 'POST', "/admin/events/$id/teams/announce");
        $this->assertSame(200, $this->status());
        $this->requestAs($animator, 'POST', "/admin/events/$id/teams/announce");
        $this->assertSame([409, 'already_announced'], [$this->status(), $this->error()]);
        $member = $this->requestAs($players[0], 'GET', "/events/$slug");
        $this->assertCount(2, $member['teams']);
        $this->assertCount(2, $member['myTeam']['members']);

        // Le capitaine d'une équipe tirée la renomme ; il ne l'ouvre pas.
        $captain = $this->em->find(User::class, $member['myTeam']['captainUserId']);
        $teamId = $member['myTeam']['id'];
        $this->requestAs($captain, 'PATCH', "/events/$slug/teams/$teamId", ['name' => 'Les Tofus']);
        $this->assertSame(200, $this->status());
        $this->requestAs($captain, 'PATCH', "/events/$slug/teams/$teamId", ['open' => true]);
        $this->assertSame([422, 'draw_teams'], [$this->status(), $this->error()]);
    }

    public function testTeamResultsThroughTheApi(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::FREE, 1, 3);
        $e->setPotKamas(1000000);
        $this->em->flush();
        $id = $e->getId();
        $slug = $e->getSlug();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $vorgan = $this->member('Vorgan');
        $a = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", ['name' => 'A'])['myTeam']['id'];
        $this->requestAs($kaelith, 'PATCH', "/events/$slug/teams/$a", ['open' => true]);
        $this->requestAs($mirelune, 'POST', "/events/$slug/teams/$a/join", []);
        $b = $this->requestAs($vorgan, 'POST', "/events/$slug/teams", ['name' => 'B'])['myTeam']['id'];

        $this->travel('2026-12-20 22:30');
        $draft = $this->requestAs($animator, 'GET', "/admin/events/$id")['resultsDraft'];
        $this->assertSame([$a, $b], array_column($draft, 'teamId'));
        $this->assertSame(['Kaelith', 'Mirelune'], array_column($draft[0]['people'], 'pseudo'));

        $this->requestAs($animator, 'PUT', "/admin/events/$id/results", ['results' => [['userId' => $kaelith->getId(), 'place' => 1]]]);
        $this->assertSame(400, $this->status(), 'par équipes, on classe des équipes');
        $detail = $this->requestAs($animator, 'PUT', "/admin/events/$id/results", ['results' => [
            ['teamId' => $a, 'place' => 1, 'kamasWon' => 500000, 'note' => '38 / 40'],
            ['teamId' => $b, 'place' => 2, 'kamasWon' => 300000],
        ]]);
        $this->assertSame([500000, 250000], [$detail['resultsDraft'][0]['kamasWon'], $detail['resultsDraft'][0]['share']]);
        $this->requestAs($animator, 'PUT', "/admin/events/$id/results/" . $mirelune->getId() . '/delivered', ['delivered' => true]);
        $this->assertSame(200, $this->status());

        $this->requestAs($animator, 'POST', "/admin/events/$id/close");
        $this->assertSame(200, $this->status());
        $results = $this->requestAs($kaelith, 'GET', "/events/$slug")['results'];
        $byPseudo = array_column(array_map(fn ($r) => $r + ['pseudo' => $r['person']['pseudo']], $results), null, 'pseudo');
        $this->assertSame(['id' => $a, 'name' => 'A', 'kamasWon' => 500000], $byPseudo['Mirelune']['team']);
        $this->assertSame([1, 30, 250000, true], [$byPseudo['Mirelune']['place'], $byPseudo['Mirelune']['points'], $byPseudo['Mirelune']['kamasWon'], $byPseudo['Mirelune']['delivered']]);
        $this->assertSame([2, 23], [$byPseudo['Vorgan']['place'], $byPseudo['Vorgan']['points']]);

        // L'historique du profil donne les coéquipiers.
        $history = $this->requestAs($kaelith, 'GET', '/events/history')['history'][0];
        $this->assertSame(['name' => 'A', 'teammates' => ['Mirelune']], $history['team']);
    }

    public function testAnIndividualEventIsUnchanged(): void
    {
        $e = $this->event();
        $kaelith = $this->member('Kaelith');
        $detail = $this->requestAs($kaelith, 'POST', '/events/' . $e->getSlug() . '/registration', []);
        $this->assertSame(201, $this->status());
        $this->assertSame(V::INDIVIDUAL, $detail['participation']);
        $this->assertNull($detail['teams']);
        $this->assertNull($detail['myTeam']);
        $this->assertFalse($detail['me']['canCreateTeam']);
        $this->assertArrayNotHasKey('teamId', $detail['participants'][0]);
        $this->requestAs($kaelith, 'POST', '/events/' . $e->getSlug() . '/teams', []);
        $this->assertSame([422, 'not_free_teams'], [$this->status(), $this->error()]);
        $this->assertSame(1, $this->em->getRepository(Registration::class)->count(['event' => $e->getId()]));
    }
}
