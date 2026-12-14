<?php

namespace App\Entraide;

use App\Dofus\DofusAssets;
use App\Entity\Entraide\HelpRequest;
use App\Entity\Entraide\MemberNotification;
use App\Entity\User;
use App\Notification\DisplayNames;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * Les notifications du site (la cloche, spec 09 § 6). Écrites dans la transaction de l'action
 * qui les provoque : si l'action échoue, elles disparaissent avec elle. Le texte est prêt à
 * afficher ; payload garde aussi l'image et les ids utiles au front.
 */
final class SiteNotifications
{
    public const JOIN = 'JOIN';
    public const ACCEPTED = 'ACCEPTED';
    public const REFUSED = 'REFUSED';
    public const REMOVED = 'REMOVED';
    public const LEFT = 'LEFT';
    public const CONFLICT_WITHDRAWN = 'CONFLICT_WITHDRAWN';
    public const INVITED = 'INVITED';
    public const INVITATION_ANSWERED = 'INVITATION_ANSWERED';
    public const MATCH = 'MATCH';
    public const COMPLETE = 'COMPLETE';
    public const CHANGED = 'CHANGED';
    public const CLOSED = 'CLOSED';
    public const REMINDER = 'REMINDER';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly DisplayNames $names,
        private readonly ClockInterface $clock,
        private readonly DofusAssets $assets,
    ) {
    }

    public function name(User $user): string
    {
        return $this->names->of($user);
    }

    public function joined(HelpRequest $r, User $member): void
    {
        $this->send($r->getAuthor(), self::JOIN, $r, sprintf('%s s\'est inscrit à « %s »', $this->name($member), EntraideFormat::title($r)), $member);
    }

    public function decided(HelpRequest $r, User $member, bool $accepted): void
    {
        $text = sprintf('%s a %s ton inscription à « %s »', $this->name($r->getAuthor()), $accepted ? 'accepté' : 'refusé', EntraideFormat::title($r));
        $this->send($member, $accepted ? self::ACCEPTED : self::REFUSED, $r, $text, $r->getAuthor());
    }

    public function removed(HelpRequest $r, User $member): void
    {
        $this->send($member, self::REMOVED, $r, sprintf('%s t\'a retiré du groupe « %s »', $this->name($r->getAuthor()), EntraideFormat::title($r)), $r->getAuthor());
    }

    public function left(HelpRequest $r, User $member): void
    {
        $this->send($r->getAuthor(), self::LEFT, $r, sprintf('%s a quitté ta demande « %s »', $this->name($member), EntraideFormat::title($r)), $member);
    }

    /** Retiré de $lost parce qu'accepté sur $taken au même créneau : le membre et l'auteur de $lost. */
    public function conflictWithdrawn(HelpRequest $lost, HelpRequest $taken, User $member): void
    {
        $this->send($member, self::CONFLICT_WITHDRAWN, $lost, sprintf(
            'Retiré de « %s » : tu es accepté sur « %s » au même créneau',
            EntraideFormat::title($lost),
            EntraideFormat::title($taken),
        ), null, ['takenRequestId' => $taken->getId()]);
        $this->send($lost->getAuthor(), self::CONFLICT_WITHDRAWN, $lost, sprintf(
            '%s a quitté ta demande « %s » : accepté sur une autre sortie au même créneau',
            $this->name($member),
            EntraideFormat::title($lost),
        ), $member);
    }

    public function invited(HelpRequest $r, User $member): void
    {
        $this->send($member, self::INVITED, $r, sprintf('%s t\'invite à « %s »', $this->name($r->getAuthor()), EntraideFormat::title($r)), $r->getAuthor());
    }

    public function invitationAnswered(HelpRequest $r, User $member, bool $accepted): void
    {
        $this->send($r->getAuthor(), self::INVITATION_ANSWERED, $r, sprintf(
            '%s a %s ton invitation à « %s »',
            $this->name($member),
            $accepted ? 'accepté' : 'décliné',
            EntraideFormat::title($r),
        ), $member, ['accepted' => $accepted]);
    }

    public function match(HelpRequest $r, User $member, string $reason): void
    {
        $this->send($member, self::MATCH, $r, sprintf('Nouvelle demande qui te correspond : %s', EntraideFormat::title($r)), $r->getAuthor(), ['reason' => $reason]);
    }

    public function complete(HelpRequest $r): void
    {
        $this->send($r->getAuthor(), self::COMPLETE, $r, sprintf('« %s » est complète', EntraideFormat::title($r)));
    }

    public function moved(HelpRequest $r, User $member): void
    {
        $text = $r->getStartsAt() !== null
            ? sprintf('%s a déplacé « %s » au %s à %s', $this->name($r->getAuthor()), EntraideFormat::title($r), lcfirst(EntraideFormat::day($r->getStartsAt())), EntraideFormat::hour($r->getStartsAt()))
            : sprintf('%s a passé « %s » en « dès que possible »', $this->name($r->getAuthor()), EntraideFormat::title($r));
        $this->send($member, self::CHANGED, $r, $text, $r->getAuthor());
    }

    public function closed(HelpRequest $r, User $member, User $by): void
    {
        $text = $by->getId() === $r->getAuthor()->getId()
            ? sprintf('%s a clos « %s »', $this->name($by), EntraideFormat::title($r))
            : sprintf('« %s » a été close par la table ronde', EntraideFormat::title($r));
        $this->send($member, self::CLOSED, $r, $text, $by);
    }

    public function reminder(HelpRequest $r, User $member): void
    {
        $text = $r->getStartsAt() !== null
            ? sprintf('Rappel : « %s » à %s', EntraideFormat::title($r), EntraideFormat::hour($r->getStartsAt()))
            : sprintf('Rappel : « %s »', EntraideFormat::title($r));
        $this->send($member, self::REMINDER, $r, $text);
    }

    private function send(User $to, string $type, HelpRequest $r, string $text, ?User $actor = null, array $extra = []): void
    {
        $this->em->persist(new MemberNotification($to, $type, [
            'text' => $text,
            'image' => EntraideFormat::image($r, $this->assets),
            'requestId' => $r->getId(),
            'actorId' => $actor?->getId(),
        ] + $extra, EntraideFormat::link($r), $this->clock->now()));
    }
}
