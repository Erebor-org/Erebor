<?php

namespace App\Member;

use App\Doctrine\GuildFilter;
use App\Entity\Characters;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lot 16 : le seul endroit qui lit les personnages hors de la guilde (amis et voyageurs). Partout
 * ailleurs, le filtre Doctrine et la vue `characters` ne montrent que la guilde. Pour le propre
 * personnage d'un compte, la page Utilisateurs et « Les portes » ; jamais pour une liste de membres.
 */
final class AllCharacters
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function find(int $id): ?Characters
    {
        return $this->reading(fn () => $this->em->find(Characters::class, $id));
    }

    public function of(User $user): ?Characters
    {
        return $user->getCharacterId() !== null ? $this->find($user->getCharacterId()) : null;
    }

    /**
     * Lève le filtre le temps de $read, qui doit rendre des objets déjà chargés.
     *
     * @template T
     * @param callable(): T $read
     * @return T
     */
    public function reading(callable $read): mixed
    {
        $filters = $this->em->getFilters();
        if (!$filters->isEnabled(GuildFilter::NAME)) {
            return $read();
        }
        $filters->suspend(GuildFilter::NAME);
        try {
            return $read();
        } finally {
            $filters->restore(GuildFilter::NAME);
        }
    }
}
