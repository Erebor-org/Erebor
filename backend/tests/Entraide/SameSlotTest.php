<?php

namespace App\Tests\Entraide;

use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\HelpRequestMember;
use App\Entity\User;

/** Spec 09, § 3 « Le même créneau » et § 9 « Même créneau ». Heures de Paris, le vendredi 18 décembre. */
class SameSlotTest extends EntraideTestCase
{
    public function testAcceptedOnAWithdrawsFromTheOtherOutingsOfTheSameSlot(): void
    {
        $member = $this->member('Corbalt');
        [$authorA, $authorB, $authorC, $authorD] = [$this->member('Tisonne'), $this->member('Oxalis'), $this->member('Vorgan'), $this->member('Kaelith')];

        $b = $this->datedRequest($authorB, '2026-12-18 20:00', ['slots' => 1]);      // 1 h avant A : même créneau
        $c = $this->datedRequest($authorC, '2026-12-18 23:05');                    // 2 h 05 après A : non touchée
        $d = $this->dungeonRequest($authorD);                                       // dès que possible : non touchée
        $own = $this->datedRequest($member, '2026-12-18 21:30');                   // sa propre demande : non touchée
        $a = $this->datedRequest($authorA, '2026-12-18 21:00', ['acceptance' => 'MANUELLE']);

        $this->service->join($b->getId(), $member, []);                            // accepté, B complète
        $this->assertSame('COMPLETE', $this->reload($b)->getStatus());
        foreach ([$c, $d] as $other) {
            $this->service->join($other->getId(), $member, []);
        }
        $this->service->join($a->getId(), $member, []);                            // en attente : rien ne bouge
        $this->assertSame('ACCEPTE', $this->participation($b, $member)->getStatus());

        $this->service->decide($a->getId(), $authorA, $member->getId(), 'accept');

        $lost = $this->participation($b, $member);
        $this->assertSame(['RETIRE', 'CONFLIT_CRENEAU'], [$lost->getStatus(), $lost->getWithdrawnReason()]);
        $this->assertSame($a->getId(), $lost->getConflictRequest()?->getId());
        $this->assertSame('OUVERTE', $this->reload($b)->getStatus(), 'B avait sa place prise : elle se rouvre');
        $this->assertSame('ACCEPTE', $this->participation($c, $member)->getStatus());
        $this->assertSame('ACCEPTE', $this->participation($d, $member)->getStatus());
        $this->assertSame('OUVERTE', $this->reload($own)->getStatus());

        $this->assertSame([
            'Retiré de « Œil de Vortex » : tu es accepté sur « Œil de Vortex » au même créneau',
        ], array_column(array_filter($this->notifications($member), fn ($n) => $n['type'] === 'CONFLICT_WITHDRAWN'), 'text'));
        $this->assertContains('CONFLICT_WITHDRAWN', $this->notificationTypes($authorB));
    }

    public function testAutomaticEntryAndAcceptedInvitationApplyTheRuleToo(): void
    {
        $member = $this->member('Corbalt');
        [$authorA, $authorB, $authorC] = [$this->member('Tisonne'), $this->member('Oxalis'), $this->member('Vorgan')];
        $b = $this->datedRequest($authorB, '2026-12-18 21:00', ['acceptance' => 'MANUELLE']);
        $this->service->join($b->getId(), $member, []);                            // en attente sur B

        $a = $this->datedRequest($authorA, '2026-12-18 22:00');                    // entrée automatique
        $this->service->join($a->getId(), $member, []);
        $this->assertSame('RETIRE', $this->participation($b, $member)->getStatus(), 'une inscription en attente est retirée aussi');

        $c = $this->datedRequest($authorC, '2026-12-18 23:30');                    // 1 h 30 après A
        $this->service->invite($c->getId(), $authorC, $member->getId(), null);
        $this->service->acceptInvitation($c->getId(), $member, []);
        $this->assertSame(['RETIRE', 'CONFLIT_CRENEAU'], [$this->participation($a, $member)->getStatus(), $this->participation($a, $member)->getWithdrawnReason()]);
    }

    public function testMovingARequestReplaysTheRuleAndResetsTheReminders(): void
    {
        $member = $this->member('Corbalt');
        [$authorA, $authorB] = [$this->member('Tisonne'), $this->member('Oxalis')];
        $a = $this->datedRequest($authorA, '2026-12-18 17:00');
        $b = $this->datedRequest($authorB, '2026-12-18 21:30');
        $this->service->join($a->getId(), $member, []);
        $this->service->join($b->getId(), $member, []);
        $a->setAuthorRemindedAt(new \DateTimeImmutable(self::NOW));
        $this->participation($a, $member)->setRemindedAt(new \DateTimeImmutable(self::NOW));
        $this->em->flush();

        $moved = $this->service->update($a->getId(), $authorA, ['when' => 'DATE', 'startsAt' => '2026-12-18 21:00']);

        $this->assertSame('2026-12-19 00:00:00', $moved->getExpiresAt()->format('Y-m-d H:i:s'));
        $this->assertNull($moved->getAuthorRemindedAt());
        $this->assertNull($this->participation($a, $member)->getRemindedAt());
        $this->assertSame('ACCEPTE', $this->participation($a, $member)->getStatus(), 'les acceptés de la demande déplacée restent');
        $this->assertSame('RETIRE', $this->participation($b, $member)->getStatus(), 'c\'est l\'autre sortie qui perd le membre');
        $this->assertContains('Tisonne a déplacé « Œil de Vortex » au vendredi 18 déc. à 21 h', array_column($this->notifications($member), 'text'));
    }

    public function testTheAuthorsOwnRequestsAreNeverTouched(): void
    {
        $author = $this->member('Corbalt');
        $other = $this->member('Tisonne');
        $mine = $this->datedRequest($author, '2026-12-18 21:00');
        $theirs = $this->datedRequest($other, '2026-12-18 21:00');

        $this->service->join($theirs->getId(), $author, []);

        $this->assertSame('OUVERTE', $this->reload($mine)->getStatus());
        $this->assertSame([], $this->notificationTypes($author));
        // L'écran l'avertit seulement : depuis sa demande, on voit sa participation à l'autre sortie.
        $seen = $this->service->sameSlot($author, $mine, $mine->getStartsAt());
        $this->assertSame([[$theirs->getId(), 'ACCEPTE']], array_map(fn ($p) => [$p->getRequest()->getId(), $p->getStatus()], $seen));
    }

    private function participation(HelpRequest $request, User $user): HelpRequestMember
    {
        $participation = $this->em->getRepository(HelpRequestMember::class)->findOneBy(['request' => $request, 'user' => $user]);
        $this->em->refresh($participation);

        return $participation;
    }
}
