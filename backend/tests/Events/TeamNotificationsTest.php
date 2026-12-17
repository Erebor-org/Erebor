<?php

namespace App\Tests\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\TeamInvite;
use App\Entity\User;
use App\Events\EventDeadlines;
use App\Events\EventSiteNotifications;
use App\Events\EventVocabulary as V;
use App\Events\TeamNotifications as N;
use App\Tests\Support\HttpRecorder;

/**
 * Lot 12.1, étape 3 : la cloche des équipes, Discord (#évènements par n8n) et les échéances
 * (spec 12.1 § 10 et § 11). Personne n'est prévenu de sa propre action.
 */
class TeamNotificationsTest extends EventsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
    }

    private function teamEvent(string $formation = V::FREE, int $min = 2, int $max = 3): CommunityEvent
    {
        $e = $this->event();
        $e->setParticipation(V::TEAM, $formation, $min, $max);
        $this->em->flush();

        return $e;
    }

    /** @return list<array> les messages du salon #évènements */
    private function channel(): array
    {
        return HttpRecorder::sentTo('/webhook/evenements');
    }

    /** @return list<array{string, string}> [type, texte] de la cloche d'un membre */
    private function rings(User $to): array
    {
        return array_map(fn ($b) => [$b['type'], $b['text']], $this->bell($to));
    }

    public function testInvitationsAnswersAndDepartures(): void
    {
        $e = $this->teamEvent();
        $slug = $e->getSlug();
        $title = $e->getTitle();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $velyria = $this->member('Velyria');
        $vorgan = $this->member('Vorgan');

        $teamId = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", ['name' => 'Les Bouftous'])['myTeam']['id'];
        $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $mirelune->getId()]);
        $this->assertSame([[N::INVITE, "Kaelith t'invite dans « Les Bouftous » pour « $title » : accepte ou refuse sur la page"]], $this->rings($mirelune));

        $invite = $this->requestAs($mirelune, 'GET', "/events/$slug")['myInvites'][0]['id'];
        $this->requestAs($mirelune, 'POST', "/events/$slug/invites/$invite/accept", []);
        $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $velyria->getId()]);
        $invite = $this->requestAs($velyria, 'GET', "/events/$slug")['myInvites'][0]['id'];
        $this->requestAs($velyria, 'POST', "/events/$slug/invites/$invite/refuse");
        $this->requestAs($kaelith, 'PATCH', "/events/$slug/teams/$teamId", ['open' => true]);
        $this->requestAs($vorgan, 'POST', "/events/$slug/teams/$teamId/join", []);
        $this->assertSame([
            [N::ANSWER, 'Mirelune a accepté ton invitation dans « Les Bouftous »'],
            [N::ANSWER, 'Velyria a refusé ton invitation dans « Les Bouftous »'],
            [N::ANSWER, 'Vorgan a rejoint « Les Bouftous »'],
        ], $this->rings($kaelith));

        // Retiré par le capitaine : lui seul est prévenu.
        $this->requestAs($kaelith, 'DELETE', "/events/$slug/teams/$teamId/members/" . $vorgan->getId());
        $this->assertSame([[N::LEFT, "Tu n'es plus dans « Les Bouftous » pour « $title »"]], $this->rings($vorgan));
        $this->assertCount(3, $this->bell($kaelith));

        // Capitaine nommé, puis le capitaine part : le membre restant le devient.
        $this->requestAs($kaelith, 'PUT', "/events/$slug/teams/$teamId/captain", ['userId' => $mirelune->getId()]);
        $this->requestAs($mirelune, 'DELETE', "/events/$slug/teams/$teamId/members/" . $mirelune->getId());
        $this->assertSame([N::CAPTAIN, "Tu es le capitaine de « Les Bouftous » pour « $title »"], array_slice($this->rings($mirelune), -1)[0]);
        $this->assertSame([N::CAPTAIN, 'Mirelune a quitté « Les Bouftous » : tu en es le capitaine'], array_slice($this->rings($kaelith), -1)[0]);

        // Le dernier qui part : personne à prévenir.
        $before = count($this->bell());
        $this->requestAs($kaelith, 'DELETE', "/events/$slug/teams/$teamId/members/" . $kaelith->getId());
        $this->assertSame(200, $this->status());
        $this->assertCount($before, $this->bell());
        $this->assertSame([], $this->channel(), 'rien sur Discord pour la vie des équipes libres');
    }

    public function testTheAnimatorsChangesRingTheMembers(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent();
        $id = $e->getId();
        $title = $e->getTitle();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');

        $teamId = $this->requestAs($animator, 'POST', "/admin/events/$id/registrations", ['userId' => $kaelith->getId(), 'teamName' => 'Les Wabbits'])['teams'][0]['id'];
        $this->requestAs($animator, 'POST', "/admin/events/$id/registrations", ['userId' => $mirelune->getId(), 'teamId' => $teamId]);
        $this->requestAs($animator, 'PATCH', "/admin/events/$id/teams/$teamId", ['captainUserId' => $mirelune->getId()]);
        $this->assertSame([[N::CAPTAIN, "Tu es le capitaine de « Les Wabbits » pour « $title »"]], $this->rings($mirelune));
        $this->assertSame([[N::ANSWER, 'Mirelune a rejoint « Les Wabbits »']], $this->rings($kaelith));

        $this->requestAs($animator, 'DELETE', "/admin/events/$id/registrations/" . $kaelith->getId());
        $this->assertSame([N::LEFT, "Tu n'es plus dans « Les Wabbits » pour « $title »"], array_slice($this->rings($kaelith), -1)[0]);
        $this->assertSame([N::LEFT, 'Kaelith n\'est plus dans « Les Wabbits »'], array_slice($this->rings($mirelune), -1)[0]);

        $this->requestAs($animator, 'DELETE', "/admin/events/$id/teams/$teamId");
        $this->assertSame([N::DISSOLVED, "« Les Wabbits » est dissoute : tu restes inscrit à « $title », l'animateur te place dans une équipe"], array_slice($this->rings($mirelune), -1)[0]);
        $this->assertSame([], $this->bell($animator));
    }

    public function testDrawnTeamsAreAnnouncedOnceThenOnlyTheConcernedAreRung(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::DRAW, 2, 2);
        $id = $e->getId();
        $slug = $e->getSlug();
        $title = $e->getTitle();
        $players = [];
        foreach (['Azkar', 'Corbalt', 'Tisonne', 'Ondine'] as $pseudo) {
            $players[$pseudo] = $this->member($pseudo);
            $this->requestAs($players[$pseudo], 'POST', "/events/$slug/registration", []);
        }
        $this->travel('2026-12-20 21:05');
        $this->requestAs($animator, 'POST', "/admin/events/$id/teams/draw");
        $this->assertSame([], $this->bell(), 'rien avant l\'annonce');
        $this->assertSame([], $this->channel());

        $teams = $this->requestAs($animator, 'POST', "/admin/events/$id/teams/announce")['teams'];
        $this->assertSame(200, $this->status());

        // La cloche : chacun, avec son coéquipier ; le capitaine le sait.
        foreach ($teams as $team) {
            [$a, $b] = array_column($team['members'], 'pseudo');
            foreach ([[$a, $b], [$b, $a]] as [$me, $mate]) {
                $captain = $team['captainUserId'] === $players[$me]->getId() ? ', dont tu es le capitaine' : '';
                $this->assertSame([[N::DRAWN, "Les équipes sont tirées pour « $title » : tu es dans « {$team['name']} » avec $mate$captain"]], $this->rings($players[$me]));
            }
        }

        // Discord : les équipes et leurs capitaines.
        $sent = $this->channel();
        $this->assertSame(['event_teams'], array_column($sent, 'event'));
        $embed = $sent[0]['embeds'][0];
        $this->assertSame("Les équipes de « $title »", $embed['title']);
        $this->assertStringStartsWith('2 équipes tirées au sort parmi les présents', $embed['description']);
        $this->assertSame(['Équipe 1', 'Équipe 2'], array_column($embed['fields'], 'name'));
        $captain = array_column($teams[0]['members'], 'pseudo', 'userId')[$teams[0]['captainUserId']];
        $this->assertStringContainsString("👑 $captain", $embed['fields'][0]['value']);
        $this->assertStringContainsString(json_encode('https://erebor-dofus.fr/evenements/' . $slug . '#equipes'), json_encode($sent[0]['discord']), 'le bouton « Voir les équipes »');

        // Une modification ensuite : seulement les membres concernés.
        $stay = $teams[0]['members'][0];
        $moved = $teams[1]['members'][0];
        $out = $teams[0]['members'][1];
        $left = $teams[1]['members'][1];
        $this->requestAs($animator, 'PUT', "/admin/events/$id/teams/{$teams[0]['id']}/members", ['userIds' => [$stay['userId'], $moved['userId']]]);
        $this->assertSame(200, $this->status());
        $last = fn (array $m) => array_slice($this->rings($players[$m['pseudo']]), -1)[0][1];
        $this->assertStringStartsWith("Ton équipe change pour « $title » : tu es dans « Équipe 1 » avec {$moved['pseudo']}", $last($stay));
        $this->assertStringStartsWith("Ton équipe change pour « $title » : tu es dans « Équipe 1 » avec {$stay['pseudo']}", $last($moved));
        $this->assertStringStartsWith("Ton équipe change pour « $title » : tu es dans « Équipe 2 »", $last($left));
        $this->assertSame("Ton équipe change pour « $title » : tu n'es plus dans « Équipe 1 », l'animateur te place", $last($out));
        $this->assertCount(1, $this->channel(), 'Discord n\'annonce les équipes qu\'une fois');
    }

    public function testThePublishedAnnouncementSaysByTeams(): void
    {
        $animator = $this->member('Faldor', ['ROLE_ANIMATEUR']);
        foreach ([[V::FREE, 2, 4, 'Par équipes de 2 à 4 : crée ton équipe et invite tes coéquipiers, ou rejoins une équipe ouverte, sur le site.'],
                  [V::DRAW, 3, 3, 'Par équipes de 3, tirées au sort parmi les présents : inscris-toi seul, les équipes seront annoncées le jour J.']] as [$formation, $min, $max, $text]) {
            HttpRecorder::reset();
            $created = $this->requestAs($animator, 'POST', '/admin/events', [
                'type' => V::QUIZ, 'title' => 'Quiz par équipes ' . $formation, 'startsAt' => '2026-12-20T21:00', 'endsAt' => '2026-12-20T22:00', 'registrationClosesAt' => '2026-12-19T18:30',
                'participation' => V::TEAM, 'teamFormation' => $formation, 'teamMin' => $min, 'teamMax' => $max,
            ]);
            $this->requestAs($animator, 'POST', "/admin/events/{$created['id']}/publish");
            $fields = array_column($this->channel()[0]['embeds'][0]['fields'], 'value', 'name');
            $this->assertSame($text, $fields['Par équipes']);
        }
    }

    public function testTeamResultsOnTheBellAndDiscord(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::FREE, 1, 3);
        $e->setPotKamas(1000000);
        $this->em->flush();
        $id = $e->getId();
        $slug = $e->getSlug();
        $title = $e->getTitle();
        $kaelith = $this->member('Kaelith');
        $mirelune = $this->member('Mirelune');
        $vorgan = $this->member('Vorgan');
        $a = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", ['name' => 'Les Bouftous'])['myTeam']['id'];
        $this->requestAs($kaelith, 'PATCH', "/events/$slug/teams/$a", ['open' => true]);
        $this->requestAs($mirelune, 'POST', "/events/$slug/teams/$a/join", []);
        $b = $this->requestAs($vorgan, 'POST', "/events/$slug/teams", ['name' => 'Les Wabbits'])['myTeam']['id'];

        $this->travel('2026-12-20 22:30');
        $this->requestAs($animator, 'PUT', "/admin/events/$id/results", ['results' => [
            ['teamId' => $a, 'place' => 1, 'kamasWon' => 500000],
            ['teamId' => $b, 'place' => 2, 'kamasWon' => 300000],
        ]]);
        HttpRecorder::reset();
        $this->requestAs($animator, 'POST', "/admin/events/$id/close");
        $this->assertSame(200, $this->status());

        $nbsp = "\u{202F}";
        $this->assertSame([EventSiteNotifications::RESULTS, "Résultats de « $title » : « Les Bouftous » est 1ʳᵉ, ta part : 250{$nbsp}000 kamas (30 pts)"], array_slice($this->rings($mirelune), -1)[0]);
        $this->assertSame([EventSiteNotifications::RESULTS, "Résultats de « $title » : « Les Wabbits » est 2ᵉ, ta part : 300{$nbsp}000 kamas (23 pts)"], array_slice($this->rings($vorgan), -1)[0]);

        $sent = $this->channel();
        $this->assertSame(['event_results'], array_column($sent, 'event'));
        $embed = $sent[0]['embeds'][0];
        $this->assertSame('Bravo à Les Bouftous !', $embed['description']);
        $fields = array_column($embed['fields'], 'value', 'name');
        $this->assertStringContainsString("🥇 **Les Bouftous** · 30 pts chacun · 500{$nbsp}000 kamas\n• Kaelith\n• Mirelune", $fields['Podium']);
        $this->assertStringContainsString("🥈 **Les Wabbits** · 23 pts chacun · 300{$nbsp}000 kamas\n• Vorgan", $fields['Podium']);
        $this->assertSame(['2', '3'], [$fields['Équipes'], $fields['Participants']]);
    }

    public function testDeadlinesRemindCaptainsAndDropInvites(): void
    {
        $animator = $this->member('Animatrice', ['ROLE_ANIMATEUR']);
        $e = $this->teamEvent(V::FREE, 3, 4);
        $slug = $e->getSlug();
        $kaelith = $this->member('Kaelith');
        $teamId = $this->requestAs($kaelith, 'POST', "/events/$slug/teams", ['name' => 'Les Bouftous'])['myTeam']['id'];
        $this->requestAs($kaelith, 'POST', "/events/$slug/teams/$teamId/invites", ['userId' => $this->member('Mirelune')->getId()]);
        $full = $this->requestAs($vorgan = $this->member('Vorgan'), 'POST', "/events/$slug/teams", ['name' => 'Complète'])['myTeam']['id'];
        $this->requestAs($vorgan, 'PATCH', "/events/$slug/teams/$full", ['open' => true]);
        foreach (['Ondine', 'Tisonne'] as $pseudo) {
            $this->requestAs($this->member($pseudo), 'POST', "/events/$slug/teams/$full/join", []);
        }

        // La veille de la clôture (samedi 19 décembre à 18 h 30) : le capitaine d'une équipe incomplète.
        $this->travel('2026-12-18 19:00');
        $report = $this->service(EventDeadlines::class)->run();
        $this->assertSame([1, 1], [$report['closingSoon'], $report['teamsShort']]);
        $this->assertSame([N::SHORT, 'Il manque 2 coéquipiers à « Les Bouftous » avant la clôture, samedi 19 décembre à 18 h 30 : invite ou ouvre ton équipe'], array_slice($this->rings($kaelith), -1)[0]);
        $this->assertSame(0, $this->service(EventDeadlines::class)->run()['teamsShort'], 'une seule fois');
        $this->assertCount(2, $this->bell($vorgan), 'une équipe complète ne reçoit rien');

        // À la clôture : l'invitation sans réponse tombe ; l'équipe sous le minimum est « à régler ».
        $this->travel('2026-12-19 18:35');
        $this->assertSame(1, $this->service(EventDeadlines::class)->run()['invitesLapsed']);
        $this->em->clear();
        $invites = $this->em->getRepository(TeamInvite::class)->findBy(['team' => $teamId]);
        $this->assertFalse($invites[0]->isPending());
        $this->assertNull($invites[0]->getAccepted());
        $teams = $this->requestAs($animator, 'GET', '/admin/events/' . $e->getId() . '/teams');
        $this->assertTrue($teams['toSettle']);
        $this->assertSame([true, false], array_column($teams['teams'], 'toSettle'));
        $this->assertTrue(array_column($this->requestAs($animator, 'GET', '/admin/events')['items'], null, 'id')[$e->getId()]['pending']['teams']);
    }
}
