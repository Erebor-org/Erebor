<?php

namespace App\Security;

use App\Entity\Characters;
use App\Entity\Member\MembershipRequest;
use App\Entity\Ranks;
use App\Entity\User;
use App\Member\AllCharacters;
use Doctrine\DBAL\Connection;

/**
 * Le compte tel que le renvoient la connexion, l'inscription et l'échange Discord (même forme
 * qu'avant le lot 08 : le front l'enregistre tel quel avec le JWT).
 */
class UserPayload
{
    public function __construct(
        private AllCharacters $characters,
        private EffectiveRoles $effectiveRoles,
        private MemberAccess $memberAccess,
        private Connection $db,
    ) {
    }

    public function of(User $user): array
    {
        $character = $this->characters->of($user);

        return [
            'id' => $user->getId(),
            'username' => $user->getUsername(),
            'roles' => $this->effectiveRoles->of($user),
            // Faux : aucun membre actif, le front n'affiche que la page « aucun membre actif ».
            'member' => $this->memberAccess->isMember($user),
            'status' => $this->memberAccess->payload($user),
            'request' => $this->request($user),
            'characterId' => $user->getCharacterId(),
            'character' => $character ? [
                'id' => $character->getId(),
                'pseudo' => $character->getPseudo(),
                'ankamaPseudo' => $character->getAnkamaPseudo(),
                'class' => $character->getClass(),
                'sex' => $character->getDisplaySex(),
                'recruitedAt' => $character->getRecruitedAt()?->format('Y-m-d'),
                'circle' => $character->getCircle(),
                'server' => $character->getServer(),
                'rank' => self::rank($character->getRank()),
            ] : null,
        ];
    }

    /**
     * Lot 16 : la dernière demande à vérifier (en attente ou refusée) d'un compte sans membre actif.
     *
     * @return array{state: string, kind: string, createdAt: string, pseudo: string, class: string, sex: int}|null
     */
    public function request(User $user): ?array
    {
        if ($this->memberAccess->isMember($user)) {
            return null;
        }
        $row = $this->db->fetchAssociative(<<<'SQL'
            SELECT r.state, r.kind, r.created_at, c.id, c.pseudo, c.class, c.sex
            FROM membership_request r JOIN characters c ON c.id = r.character_id
            WHERE r.user_id = ? ORDER BY r.id DESC LIMIT 1
        SQL, [$user->getId()]);
        if (!$row || $row['state'] === MembershipRequest::ACCEPTED) {
            return null;
        }

        return [
            'state' => $row['state'],
            'kind' => $row['kind'],
            'createdAt' => (new \DateTimeImmutable($row['created_at']))->format(DATE_ATOM),
            'pseudo' => $row['pseudo'],
            'class' => $row['class'],
            'sex' => Characters::displaySexOf($row['sex'], $row['id']),
        ];
    }

    /** Nul pour un personnage extérieur. */
    public static function rank(?Ranks $rank): ?array
    {
        return $rank ? [
            'id' => $rank->getId(),
            'name' => $rank->getName(),
            'description' => $rank->getDescription(),
            'requiredDays' => $rank->getRequiredDays(),
            'lead' => $rank->getLead(),
            'recruiter' => $rank->getRecruiter(),
            'needUpdate' => $rank->getNeedUpdate(),
        ] : null;
    }
}
