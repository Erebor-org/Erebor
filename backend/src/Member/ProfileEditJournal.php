<?php

namespace App\Member;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Trace des modifications faites par la table ronde dans le profil d'entraide d'un membre
 * (lot 08, étape 6). Une ligne `profile.edited_by_lead` du journal guild_event, visible dans la
 * chronique de la table ronde seulement (ChronicleQueries la filtre pour les autres).
 *
 * Le profil s'enregistre à chaque saisie : un même auteur sur un même membre ne fait qu'une
 * ligne par heure, qui cumule les rubriques touchées.
 */
final class ProfileEditJournal
{
    public const WINDOW = 'PT1H';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function record(User $member, User $lead, string $section): void
    {
        if ($member->getId() === $lead->getId() || $member->getCharacterId() === null) {
            return;
        }
        $character = $this->em->find(Characters::class, $member->getCharacterId());
        if (!$character instanceof Characters) {
            return;
        }

        $since = (new \DateTimeImmutable())->sub(new \DateInterval(self::WINDOW));
        $last = $this->em->createQueryBuilder()
            ->select('e')->from(GuildEvent::class, 'e')
            ->where('e.type = :type AND e.character = :character AND e.actor = :actor AND e.occurredAt >= :since')
            ->setParameter('type', GuildEvent::PROFILE_EDITED_BY_LEAD)
            ->setParameter('character', $character)
            ->setParameter('actor', $lead)
            ->setParameter('since', $since)
            ->orderBy('e.occurredAt', 'DESC')
            ->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();

        if ($last instanceof GuildEvent) {
            $sections = $last->getPayload()['sections'] ?? [];
            if (!in_array($section, $sections, true)) {
                $sections[] = $section;
                $last->setPayload(['sections' => $sections]);
            }
        } else {
            $this->em->persist((new GuildEvent(GuildEvent::PROFILE_EDITED_BY_LEAD, $character))
                ->setActor($lead)
                ->setPayload(['sections' => [$section]]));
        }
        $this->em->flush();
    }
}
