<?php

namespace App\Doctrine;

use App\Entity\Characters;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Lot 16 : l'entité vise `all_characters`, mais Doctrine ne voit que la guilde. Actif par défaut
 * (doctrine.yaml) ; seul App\Member\AllCharacters le lève, le temps d'une lecture. C'est le pendant,
 * pour l'ORM, de la vue `characters` qui protège les requêtes SQL.
 */
final class GuildFilter extends SQLFilter
{
    public const NAME = 'guild_only';

    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        return $targetEntity->getName() === Characters::class
            ? sprintf("%s.circle = '%s'", $targetTableAlias, Characters::CIRCLE_GUILD)
            : '';
    }
}
