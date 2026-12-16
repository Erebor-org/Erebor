<?php

namespace App\Security\Voter;

use App\Entity\User;
use App\Events\EventManagers;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * EVENT_MANAGE : gérer les événements de guilde (spec 12, § 7). Accordé à ROLE_ANIMATEUR ou
 * ROLE_SUPER_ADMIN (donc aussi ROLE_OWNERS et ROLE_DAMS par la hiérarchie) ; un ROLE_ADMIN seul
 * ne le peut pas. Vérifié sur chaque route d'administration des événements, côté serveur.
 * Le sujet est facultatif (un événement ou rien) : les droits ne dépendent pas de l'événement.
 *
 * @extends Voter<string, mixed>
 */
final class CommunityEventVoter extends Voter
{
    public const MANAGE = 'EVENT_MANAGE';

    public function __construct(private readonly EventManagers $managers)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return $token->getUser() instanceof User && $this->managers->rolesCanManage($token->getRoleNames());
    }
}
