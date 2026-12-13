<?php

namespace App\Tests\Entraide;

use App\Entity\Entraide\HelpRequestMember;
use App\Entity\GuildEvent;

/** Spec 09, § 3 « Inscription », « Décision », « Invitation », « Places et statut », « Clôture » ; § 9 « Inscriptions et places » et « Droits ». */
class HelpRequestMembershipTest extends EntraideTestCase
{
    public function testAutoAcceptanceFillsTheSlotsThenRefuses(): void
    {
        $author = $this->member('Siisko');
        [$a, $b, $c] = [$this->member('Corbalt'), $this->member('Mirelune'), $this->member('Pepin')];
        $request = $this->dungeonRequest($author, ['slots' => 2]);

        $this->assertSame('ACCEPTE', $this->service->join($request->getId(), $a, ['message' => 'Je viens !'])->getStatus());
        $this->assertSame('OUVERTE', $request->getStatus());
        $this->service->join($request->getId(), $b, []);
        $this->assertSame('COMPLETE', $this->reload($request)->getStatus());
        $this->assertSame(['JOIN', 'JOIN', 'COMPLETE'], $this->notificationTypes($author));

        $this->expectEntraideError('full', fn () => $this->service->join($request->getId(), $c, []));
        $this->expectEntraideError('already_joined', fn () => $this->service->join($request->getId(), $a, []));

        $this->service->leave($request->getId(), $b);
        $this->assertSame('OUVERTE', $this->reload($request)->getStatus(), 'un retrait rouvre la demande');
        $this->assertSame('ACCEPTE', $this->service->join($request->getId(), $c, [])->getStatus());
        $this->assertSame('COMPLETE', $this->reload($request)->getStatus());
        $this->expectEntraideError('full', fn () => $this->service->join($request->getId(), $b, []));
    }

    public function testManualAcceptanceAndAuthorDecisions(): void
    {
        $author = $this->member('Siisko');
        [$a, $b] = [$this->member('Corbalt'), $this->member('Mirelune')];
        $request = $this->dungeonRequest($author, ['slots' => 1, 'acceptance' => 'MANUELLE']);

        $this->assertSame('EN_ATTENTE', $this->service->join($request->getId(), $a, [])->getStatus());
        $this->assertSame('EN_ATTENTE', $this->service->join($request->getId(), $b, [])->getStatus());

        $this->assertSame('ACCEPTE', $this->service->decide($request->getId(), $author, $a->getId(), 'accept')->getStatus());
        $this->assertSame('COMPLETE', $this->reload($request)->getStatus());
        $this->expectEntraideError('full', fn () => $this->service->decide($request->getId(), $author, $b->getId(), 'accept'));

        $this->assertSame('REFUSE', $this->service->decide($request->getId(), $author, $b->getId(), 'refuse')->getStatus());
        $removed = $this->service->decide($request->getId(), $author, $a->getId(), 'remove');
        $this->assertSame(['RETIRE', 'AUTEUR'], [$removed->getStatus(), $removed->getWithdrawnReason()]);
        $this->assertSame('OUVERTE', $this->reload($request)->getStatus());

        // L'auteur change d'avis : un refusé peut être accepté.
        $this->assertSame('ACCEPTE', $this->service->decide($request->getId(), $author, $b->getId(), 'accept')->getStatus());
        $this->assertSame(['ACCEPTED', 'REMOVED'], $this->notificationTypes($a));
        $this->assertSame(['REFUSED', 'ACCEPTED'], $this->notificationTypes($b));

        // Un retiré se réinscrit : la même ligne repasse en attente.
        $this->service->decide($request->getId(), $author, $b->getId(), 'remove');
        $this->assertSame('EN_ATTENTE', $this->service->join($request->getId(), $a, [])->getStatus());
        $this->assertSame(2, $this->em->getRepository(HelpRequestMember::class)->count(['request' => $request]));
    }

    public function testCharacterMustBeMineAndHaveTheLevel(): void
    {
        $author = $this->member('Siisko');
        $low = $this->member('Brindille', 150);
        $unknown = $this->member('Oxalis', null);
        $other = $this->member('Vorgan');
        $otherMule = $this->mule($other, 'Mulette', 200);
        $highMule = $this->mule($low, 'Grande', 199);
        $request = $this->dungeonRequest($author, ['minLevel' => 190]);

        $this->expectEntraideError('level_too_low', fn () => $this->service->join($request->getId(), $low, []));
        $this->expectEntraideError('level_unknown', fn () => $this->service->join($request->getId(), $unknown, []));
        $this->expectEntraideError('forbidden', fn () => $this->service->join($request->getId(), $low, ['characterType' => 'mule', 'characterId' => $otherMule->getId()]));
        $this->expectEntraideError('author', fn () => $this->service->join($request->getId(), $author, []));

        $joined = $this->service->join($request->getId(), $low, ['characterType' => 'mule', 'characterId' => $highMule->getId()]);
        $this->assertSame($highMule->getId(), $joined->getMule()?->getId());
        $this->assertNull($joined->getCharacter());
    }

    public function testInvitations(): void
    {
        $author = $this->member('Oxalis');
        [$vorgan, $kaelith, $corbalt] = [$this->member('Vorgan'), $this->member('Kaelith'), $this->member('Corbalt')];
        $request = $this->dungeonRequest($author, ['acceptance' => 'MANUELLE', 'slots' => 2]);

        $invite = $this->service->invite($request->getId(), $author, $vorgan->getId(), 'Viens avec ton Pandawa');
        $this->assertSame('INVITE', $invite->getStatus());
        $this->assertNull($invite->getPlayed());
        $this->assertSame(['INVITED'], $this->notificationTypes($vorgan));
        $this->expectEntraideError('already_member', fn () => $this->service->invite($request->getId(), $author, $vorgan->getId(), null));
        $this->expectEntraideError('invited', fn () => $this->service->join($request->getId(), $vorgan, []));

        // Invitation acceptée : dans le groupe sans validation, même en acceptation manuelle.
        $this->assertSame('ACCEPTE', $this->service->acceptInvitation($request->getId(), $vorgan, [])->getStatus());

        $this->service->invite($request->getId(), $author, $kaelith->getId(), null);
        $declined = $this->service->declineInvitation($request->getId(), $kaelith);
        $this->assertSame(['RETIRE', 'MEMBRE'], [$declined->getStatus(), $declined->getWithdrawnReason()]);
        $this->assertSame(['INVITATION_ANSWERED', 'INVITATION_ANSWERED'], $this->notificationTypes($author));

        // Pas d'invitation pour qui est déjà inscrit ; ni pour l'auteur ; ni sans invitation.
        $this->service->join($request->getId(), $corbalt, []);
        $this->expectEntraideError('already_member', fn () => $this->service->invite($request->getId(), $author, $corbalt->getId(), null));
        $this->expectEntraideError('invalid', fn () => $this->service->invite($request->getId(), $author, $author->getId(), null));
        $this->expectEntraideError('not_invited', fn () => $this->service->acceptInvitation($request->getId(), $corbalt, []));
    }

    public function testLastSlotGoesToOneAcceptanceOnly(): void
    {
        $author = $this->member('Siisko');
        $request = $this->dungeonRequest($author, ['slots' => 1, 'acceptance' => 'MANUELLE']);
        [$a, $b] = [$this->member('Corbalt'), $this->member('Mirelune')];
        $this->service->join($request->getId(), $a, []);
        $this->service->invite($request->getId(), $author, $b->getId(), null);

        // Le contrôle des places est fait sous verrou, dans la transaction : le second échoue.
        $this->service->decide($request->getId(), $author, $a->getId(), 'accept');
        $this->expectEntraideError('full', fn () => $this->service->acceptInvitation($request->getId(), $b, []));
        $accepted = $this->em->getConnection()->fetchOne("SELECT COUNT(*) FROM help_request_member WHERE request_id = ? AND status = 'ACCEPTE'", [$request->getId()]);
        $this->assertSame(1, (int) $accepted);
    }

    public function testOnlyTheAuthorManagesTheRequest(): void
    {
        $author = $this->member('Siisko');
        $stranger = $this->member('Intrus');
        $member = $this->member('Corbalt');
        $request = $this->dungeonRequest($author, ['acceptance' => 'MANUELLE']);
        $this->service->join($request->getId(), $member, []);

        $this->expectEntraideError('forbidden', fn () => $this->service->decide($request->getId(), $stranger, $member->getId(), 'accept'));
        $this->expectEntraideError('forbidden', fn () => $this->service->invite($request->getId(), $stranger, $member->getId(), null));
        $this->expectEntraideError('forbidden', fn () => $this->service->update($request->getId(), $stranger, ['slots' => 1]));
        $this->expectEntraideError('forbidden', fn () => $this->service->close($request->getId(), $stranger));
        $this->assertSame('OUVERTE', $this->reload($request)->getStatus());
    }

    public function testClosureWithdrawsEveryoneAndTheTableRondeLeavesATrace(): void
    {
        $author = $this->member('Siisko');
        $lead = $this->member('Conseiller', 200, ['ROLE_SUPER_ADMIN']);
        [$a, $b] = [$this->member('Corbalt'), $this->member('Mirelune')];
        $request = $this->dungeonRequest($author, ['acceptance' => 'MANUELLE']);
        $this->service->join($request->getId(), $a, []);
        $this->service->decide($request->getId(), $author, $a->getId(), 'accept');
        $this->service->join($request->getId(), $b, []);

        $this->service->close($request->getId(), $lead);

        $this->assertSame('CLOSE', $request->getStatus());
        $this->assertSame($lead->getId(), $request->getClosedBy()?->getId());
        $rows = $this->em->getConnection()->fetchAllKeyValue('SELECT user_id, status || \'/\' || COALESCE(withdrawn_reason, \'-\') FROM help_request_member WHERE request_id = ? ORDER BY user_id', [$request->getId()]);
        $this->assertSame([$a->getId() => 'ACCEPTE/-', $b->getId() => 'RETIRE/CLOTURE'], $rows, 'les acceptés gardent leur trace, les autres sont retirés');
        $this->assertContains('CLOSED', $this->notificationTypes($a));
        $this->assertContains('CLOSED', $this->notificationTypes($b));

        $events = $this->events(GuildEvent::HELP_REQUEST_CLOSED_BY_LEAD);
        $this->assertCount(1, $events);
        $this->assertSame($lead->getId(), (int) $events[0]['actor_user_id']);
        $this->assertEquals(['requestId' => $request->getId(), 'title' => 'Œil de Vortex', 'authorUserId' => $author->getId()], $events[0]['payload']);

        $this->expectEntraideError('not_open', fn () => $this->service->close($request->getId(), $author));
        $this->expectEntraideError('not_open', fn () => $this->service->join($request->getId(), $this->member('Tard'), []));
    }

    public function testTheAuthorClosingLeavesNoJournalLine(): void
    {
        $author = $this->member('Siisko');
        $request = $this->dungeonRequest($author);

        $this->service->close($request->getId(), $author);

        $this->assertSame('CLOSE', $request->getStatus());
        $this->assertSame([], $this->events(GuildEvent::HELP_REQUEST_CLOSED_BY_LEAD));
    }
}
