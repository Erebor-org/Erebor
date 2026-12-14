<?php

namespace App\Tests\Entraide;

use App\Entity\User;

/**
 * L'API des demandes (spec 09, § 5) : accès connecté, format des refus, droits de l'auteur et
 * de la table ronde, confidentialité (aucun ID Discord, messages d'inscription visibles de
 * l'auteur et de l'inscrit seulement), cloche personnelle et réglage du rappel.
 */
class HelpRequestApiTest extends EntraideApiTestCase
{
    private User $author;
    private User $bob;
    private User $carol;

    protected function setUp(): void
    {
        parent::setUp();
        $this->author = $this->member('Siisko')->setDiscordId(self::DISCORD_ID);
        $this->bob = $this->member('Bob')->setDiscordId(self::OTHER_DISCORD_ID);
        $this->carol = $this->member('Carol');
        $this->em->flush();
    }

    public function testEveryEntraideRouteNeedsALogin(): void
    {
        foreach (['/help-requests', '/help-requests/1', '/directory/dungeons/popular', '/directory/can-help', '/notifications', '/me/help-requests', '/me/dm-reminders'] as $uri) {
            $this->client->request('GET', $uri);
            $this->assertSame(401, $this->client->getResponse()->getStatusCode(), $uri);
        }
    }

    public function testCreateShowAndBoardWithoutDiscordId(): void
    {
        $this->dungeonStatus($this->bob, self::VORTEX, 'CARRY');

        $created = $this->requestAs($this->author, 'POST', '/help-requests', [
            'type' => 'DONJON', 'dungeonId' => self::VORTEX, 'achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['SUCCES'],
            'slots' => 2, 'minLevel' => 0, 'acceptance' => 'MANUELLE', 'when' => 'DATE', 'startsAt' => '2026-12-18 21:00',
            'description' => 'Le Trio de Vortex',
        ]);
        $this->assertStatus(201);
        $this->assertNoDiscordId();
        $this->assertSame('Œil de Vortex', $created['title']);
        $this->assertSame('Vendredi 18 déc. · 21 h', $created['when']['label']);
        $this->assertTrue($created['viewer']['isAuthor']);
        $this->assertSame(['pending' => [], 'accepted' => [], 'refused' => [], 'invited' => []], $created['applications']);
        $this->assertSame(['Bob'], array_column($created['matchingMembers'], 'pseudo'));
        $this->assertNull($created['match']);

        $seen = $this->requestAs($this->bob, 'GET', '/help-requests/' . $created['id']);
        $this->assertStatus(200);
        $this->assertNoDiscordId();
        $this->assertFalse($seen['viewer']['isAuthor']);
        $this->assertArrayNotHasKey('applications', $seen);
        $this->assertArrayNotHasKey('matchingMembers', $seen);
        $this->assertSame('Tu fais passer ce donjon', $seen['match']);
        $this->assertSame([['id' => self::SUCCES_VORTEX, 'name' => 'Trio', 'description' => null, 'points' => 10, 'othersTargeting' => 0]], $seen['achievements']);
        $this->assertSame('2026-12-18T19:30:00+00:00', $seen['viewer']['reminder']['at'], 'Rappel 30 min avant 21 h à Paris (20 h UTC).');

        $board = $this->requestAs($this->bob, 'GET', '/help-requests?match=1');
        $this->assertNoDiscordId();
        $this->assertSame([$created['id']], array_column($board['items'], 'id'));
        $this->assertSame([], $this->requestAs($this->author, 'GET', '/help-requests')['items'], 'Le tableau ne montre pas mes propres demandes.');
        $this->assertSame([], $this->requestAs($this->bob, 'GET', '/help-requests?when=TODAY')['items']);
        $this->assertCount(1, $this->requestAs($this->bob, 'GET', '/help-requests?when=WEEK&q=vortex')['items']);
        $this->assertSame([], $this->requestAs($this->bob, 'GET', '/help-requests?q=bouftou')['items']);
    }

    public function testRefusalsUseTheEntraideFormat(): void
    {
        // Avant toute requête HTTP : le noyau redémarre entre deux requêtes et vide l'EntityManager.
        $request = $this->dungeonRequest($this->author);
        $this->assertSame('invalid', $this->requestAs($this->author, 'POST', '/help-requests', [])['error']);
        $this->assertStatus(400);
        $this->requestAs($this->author, 'POST', '/help-requests', ['oops']);
        $this->assertStatus(400);

        $this->assertSame('not_found', $this->requestAs($this->author, 'GET', '/help-requests/999999')['error']);
        $this->assertStatus(404);

        $refusal = $this->requestAs($this->bob, 'PATCH', '/help-requests/' . $request->getId(), ['slots' => 4]);
        $this->assertStatus(403);
        $this->assertSame('forbidden', $refusal['error']);
        $this->assertNotEmpty($refusal['message']);

        $this->requestAs($this->bob, 'POST', '/help-requests/' . $request->getId() . '/close');
        $this->assertStatus(403);
        $this->requestAs($this->bob, 'POST', '/help-requests/' . $request->getId() . '/members/' . $this->carol->getId() . '/accept');
        $this->assertStatus(403);
    }

    public function testTableRondeMayCloseAnyRequest(): void
    {
        $lead = $this->member('Galadriel', 200, ['ROLE_SUPER_ADMIN']);
        $request = $this->dungeonRequest($this->author);

        $seen = $this->requestAs($lead, 'GET', '/help-requests/' . $request->getId());
        $this->assertTrue($seen['viewer']['canModerate']);
        $this->assertFalse($this->requestAs($this->bob, 'GET', '/help-requests/' . $request->getId())['viewer']['canModerate']);

        $closed = $this->requestAs($lead, 'POST', '/help-requests/' . $request->getId() . '/close');
        $this->assertStatus(200);
        $this->assertSame('CLOSE', $closed['status']);
        $this->assertTrue($closed['closedByTableRonde']);
    }

    public function testApplicationMessagesStayBetweenAuthorAndApplicant(): void
    {
        $request = $this->dungeonRequest($this->author, ['acceptance' => 'MANUELLE']);
        $path = '/help-requests/' . $request->getId();

        $joined = $this->requestAs($this->bob, 'POST', $path . '/join', ['message' => 'Je connais la strat']);
        $this->assertStatus(200);
        $this->assertSame('EN_ATTENTE', $joined['viewer']['participation']['status']);
        $this->assertSame('Je connais la strat', $joined['viewer']['participation']['message']);

        $this->requestAs($this->carol, 'GET', $path);
        $this->assertStringNotContainsString('Je connais la strat', (string) $this->client->getResponse()->getContent());

        $forAuthor = $this->requestAs($this->author, 'GET', $path);
        $this->assertSame(['Bob'], array_column($forAuthor['applications']['pending'], 'pseudo'));
        $this->assertSame('Je connais la strat', $forAuthor['applications']['pending'][0]['message']);

        $accepted = $this->requestAs($this->author, 'POST', $path . '/members/' . $this->bob->getId() . '/accept');
        $this->assertSame(['Bob'], array_column($accepted['applications']['accepted'], 'pseudo'));
        $this->assertSame(['Siisko', 'Bob'], array_column($accepted['group'], 'pseudo'));
        $this->assertSame(['accepted' => 1, 'total' => 3], $accepted['slots']);

        $left = $this->requestAs($this->bob, 'POST', $path . '/leave');
        $this->assertSame('RETIRE', $left['viewer']['participation']['status']);
    }

    public function testInvitationRoutes(): void
    {
        $request = $this->dungeonRequest($this->author, ['acceptance' => 'MANUELLE']);
        $path = '/help-requests/' . $request->getId();

        $this->requestAs($this->author, 'POST', $path . '/invite', ['userId' => 'x']);
        $this->assertStatus(400);
        $invited = $this->requestAs($this->author, 'POST', $path . '/invite', ['userId' => $this->bob->getId(), 'message' => 'Viens !']);
        $this->assertSame(['Bob'], array_column($invited['applications']['invited'], 'pseudo'));

        $mine = $this->requestAs($this->bob, 'GET', '/me/help-requests');
        $this->assertSame([$request->getId()], array_column($mine['invitations'], 'id'));
        $this->assertSame('Siisko', $mine['invitations'][0]['invitedBy']['pseudo']);
        $this->assertSame('Viens !', $mine['invitations'][0]['invitationMessage']);
        $this->assertNoDiscordId();

        $answered = $this->requestAs($this->bob, 'POST', $path . '/invitation/accept', []);
        $this->assertSame('ACCEPTE', $answered['viewer']['participation']['status']);
        $mine = $this->requestAs($this->bob, 'GET', '/me/help-requests');
        $this->assertSame([], $mine['invitations']);
        $this->assertSame('ACCEPTE', $mine['joined'][0]['myStatus']);
        $this->assertSame('Bob', $mine['joined'][0]['myCharacter']['pseudo']);

        $this->requestAs($this->carol, 'POST', $path . '/invitation/decline');
        $this->assertStatus(409);
    }

    public function testMyListsAndHomeSummary(): void
    {
        $this->dungeonStatus($this->author, self::BOUFTOU, 'CHERCHE');
        $mine = $this->dungeonRequest($this->author, ['acceptance' => 'MANUELLE']);
        $this->service->join($mine->getId(), $this->bob, []);
        $this->dungeonRequest($this->carol, ['dungeonId' => self::BOUFTOU]);
        $invitation = $this->dungeonRequest($this->carol, ['acceptance' => 'MANUELLE']);
        $this->service->invite($invitation->getId(), $this->carol, $this->author->getId(), null);
        $joined = $this->dungeonRequest($this->bob, ['acceptance' => 'MANUELLE', 'dungeonId' => self::VORTEX]);
        $this->service->join($joined->getId(), $this->author, []);
        $old = $this->dungeonRequest($this->author, ['dungeonId' => self::VORTEX]);

        // Les quatre listes à la fois : elles sont calculées en une seule passe puis découpées.
        $this->requestAs($this->author, 'POST', '/help-requests/' . $old->getId() . '/close');
        $lists = $this->requestAs($this->author, 'GET', '/me/help-requests');
        $this->assertSame([$mine->getId()], array_column($lists['mine'], 'id'));
        $this->assertSame(1, $lists['mine'][0]['pendingCount']);
        $this->assertSame([$joined->getId()], array_column($lists['joined'], 'id'));
        $this->assertSame('EN_ATTENTE', $lists['joined'][0]['myStatus']);
        $this->assertSame([$invitation->getId()], array_column($lists['invitations'], 'id'));
        $this->assertSame('Carol', $lists['invitations'][0]['invitedBy']['pseudo']);
        $this->assertSame([$old->getId()], array_column($lists['done'], 'id'));

        $summary = $this->requestAs($this->author, 'GET', '/me/help-summary');
        $this->assertSame(['matching' => 1, 'toValidate' => 1, 'invitations' => 1, 'openRequests' => 1], $summary);

        $this->requestAs($this->author, 'POST', '/help-requests/' . $mine->getId() . '/close');
        $this->assertEqualsCanonicalizing([$old->getId(), $mine->getId()], array_column($this->requestAs($this->author, 'GET', '/me/help-requests')['done'], 'id'));
    }

    public function testNotificationsBelongToTheirRecipientOnly(): void
    {
        $request = $this->dungeonRequest($this->author);
        $this->service->join($request->getId(), $this->bob, []);

        $bell = $this->requestAs($this->author, 'GET', '/notifications');
        $this->assertSame(1, $bell['unread']);
        $this->assertSame('JOIN', $bell['items'][0]['type']);
        $this->assertSame('/entraide/demandes/' . $request->getId(), $bell['items'][0]['link']);
        $this->assertNoDiscordId();
        $authorNotification = $bell['items'][0]['id'];

        $this->assertSame(['unread' => 0], $this->requestAs($this->bob, 'POST', '/notifications/read', ['ids' => [$authorNotification]]));
        $this->assertSame(1, $this->requestAs($this->author, 'GET', '/notifications')['unread'], 'Bob ne peut pas marquer la notification d\'un autre.');
        $this->requestAs($this->bob, 'POST', '/notifications/read');
        $this->assertSame(1, $this->requestAs($this->author, 'GET', '/notifications')['unread']);

        $this->requestAs($this->author, 'POST', '/notifications/read', ['ids' => ['x']]);
        $this->assertStatus(400);
        $this->assertSame(['unread' => 0], $this->requestAs($this->author, 'POST', '/notifications/read', ['ids' => [$authorNotification]]));
        $this->assertTrue($this->requestAs($this->author, 'GET', '/notifications')['items'][0]['read']);
    }

    public function testDmReminderSettings(): void
    {
        $this->assertSame(['enabled' => true, 'minutes' => 30, 'options' => [15, 30, 60], 'discordLinked' => true], $this->requestAs($this->bob, 'GET', '/me/dm-reminders'));
        $this->assertNoDiscordId();

        $this->requestAs($this->bob, 'PUT', '/me/dm-reminders', ['enabled' => false, 'minutes' => 45]);
        $this->assertStatus(400);
        $this->requestAs($this->bob, 'PUT', '/me/dm-reminders', ['enabled' => 'non', 'minutes' => 15]);
        $this->assertStatus(400);

        $saved = $this->requestAs($this->bob, 'PUT', '/me/dm-reminders', ['enabled' => false, 'minutes' => 60]);
        $this->assertSame(['enabled' => false, 'minutes' => 60, 'options' => [15, 30, 60], 'discordLinked' => true], $saved);
        $this->assertSame(['enabled' => true, 'minutes' => 30, 'options' => [15, 30, 60], 'discordLinked' => false], $this->requestAs($this->carol, 'GET', '/me/dm-reminders'));
    }

    public function testPreviewCountsMatchingMembersWithoutSaving(): void
    {
        $this->dungeonStatus($this->bob, self::VORTEX, 'PARTANT');
        $this->target($this->carol, self::SUCCES_VORTEX);

        $preview = $this->requestAs($this->author, 'POST', '/help-requests/preview', [
            'type' => 'DONJON', 'dungeonId' => self::VORTEX, 'achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['SUCCES'], 'slots' => 3, 'minLevel' => 0, 'acceptance' => 'AUTO', 'when' => 'ASAP',
        ]);
        $this->assertStatus(200);
        $this->assertSame(['matching' => 2, 'names' => ['Bob', 'Carol'], 'slot' => null], $preview);

        $this->available($this->bob, 4, 'SOIR');
        $this->available($this->author, 4, 'SOIR');
        $dated = $this->requestAs($this->author, 'POST', '/help-requests/preview', [
            'type' => 'DONJON', 'dungeonId' => self::VORTEX, 'tags' => ['MEME_NIVEAU'], 'slots' => 3, 'minLevel' => 0, 'acceptance' => 'AUTO', 'when' => 'DATE', 'startsAt' => '2026-12-18 21:00',
        ]);
        $this->assertSame(['day' => 4, 'slot' => 'SOIR', 'count' => 1, 'names' => ['Bob']], $dated['slot'], 'Vendredi soir, sans moi.');
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM help_request'));
    }
}
