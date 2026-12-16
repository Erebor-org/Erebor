<?php

namespace App\Events;

use App\Entity\Characters;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le personnage principal d'un membre (spec 12, § 4) : celui de `user.character_id`, actif (non
 * archivé). On ne s'inscrit, ne vote et ne dépose qu'avec lui.
 */
final class EventMembers
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function main(User $user): Characters
    {
        $character = $user->getCharacterId() !== null ? $this->em->find(Characters::class, $user->getCharacterId()) : null;
        if ($character === null || $character->isArchived()) {
            throw EventError::noCharacter();
        }

        return $character;
    }
}
