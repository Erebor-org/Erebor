<?php

namespace App\EventListener;

use App\Entity\Characters;
use App\Entity\GuildEvent;
use App\Entity\Mule;
use App\Entity\Ranks;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Alimente guild_event à chaque flush, quel que soit l'endpoint à l'origine du changement
 * (archivage unitaire, archivage depuis le log, cascade sur les mules, édition, rangs de
 * fonction…). Ainsi aucun contrôleur n'a à penser au journal.
 *
 * Journalisé : départs / réintégrations (personnages et mules), changements de rang faits sur
 * le site, nouvelles mules d'un membre existant, suppressions de personnages, renommages et
 * changements de classe (personnages et mules), corrections du recrutement (date, recruteur).
 * Non journalisé : arrivées et montées d'ancienneté (déduites de recruited_at + ranks), mules
 * créées en même temps que leur main, entités créées déjà archivées.
 *
 * Lot 16 : rien n'est journalisé pour un personnage hors de la guilde, ni au moment où il y entre
 * (une arrivée se déduit de recruited_at).
 *
 * La date d'archivage elle-même est tenue par Characters/Mule::setIsArchived().
 */
#[AsDoctrineListener(event: Events::onFlush)]
class GuildEventListener
{
    private bool $muted = false;

    public function __construct(private readonly Security $security)
    {
    }

    /**
     * Exécute $operation sans rien journaliser, pour les opérations qui écrivent elles-mêmes
     * un événement plus parlant (ex. changement de main = suppression + création techniques).
     */
    public function withoutRecording(callable $operation): mixed
    {
        $previous = $this->muted;
        $this->muted = true;
        try {
            return $operation();
        } finally {
            $this->muted = $previous;
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if ($this->muted) {
            return;
        }

        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $events = [];

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Mule && !$entity->isArchived()) {
                $main = $entity->getMainCharacter();
                // Mules déclarées à l'arrivée du membre : l'arrivée suffit dans le fil.
                if ($main?->isInGuild() && !$uow->isScheduledForInsert($main) && !isset($uow->getEntityChangeSet($main)['circle'])) {
                    $events[] = (new GuildEvent(GuildEvent::MULE_ADDED, $main))
                        ->setMule($entity)
                        ->setPayload(['class' => $entity->getClass()]);
                }
            }
        }

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $changes = $uow->getEntityChangeSet($entity);

            if ($entity instanceof Characters && $entity->isInGuild() && !isset($changes['circle'])) {
                if (isset($changes['isArchived']) && $changes['isArchived'][0] !== $changes['isArchived'][1]) {
                    $events[] = $entity->isArchived()
                        ? (new GuildEvent(GuildEvent::LEFT, $entity))->setPayload($this->departurePayload($entity))
                        : (new GuildEvent(GuildEvent::RETURNED, $entity))->setPayload(['rank' => $entity->getRank()->getName()]);
                }
                if (isset($changes['rank']) && $changes['rank'][0] !== $changes['rank'][1]) {
                    $events[] = (new GuildEvent(GuildEvent::RANK_CHANGED, $entity))->setPayload([
                        'from' => $this->rankPayload($changes['rank'][0]),
                        'to' => $this->rankPayload($changes['rank'][1]),
                    ]);
                }
                if ($this->changed($changes, 'pseudo')) {
                    $events[] = (new GuildEvent(GuildEvent::RENAMED, $entity))
                        ->setPayload(['from' => $changes['pseudo'][0], 'to' => $changes['pseudo'][1]]);
                }
                if ($this->changed($changes, 'class')) {
                    $events[] = (new GuildEvent(GuildEvent::CLASS_CHANGED, $entity))
                        ->setPayload(['from' => $changes['class'][0], 'to' => $changes['class'][1]]);
                }
                $recruitment = $this->recruitmentPayload($changes);
                if ($recruitment !== []) {
                    $events[] = (new GuildEvent(GuildEvent::RECRUITMENT_CORRECTED, $entity))->setPayload($recruitment);
                }
            }

            if ($entity instanceof Mule && $entity->getMainCharacter()?->isInGuild()) {
                foreach (['pseudo' => GuildEvent::RENAMED, 'class' => GuildEvent::CLASS_CHANGED] as $field => $type) {
                    if ($this->changed($changes, $field)) {
                        $events[] = (new GuildEvent($type, $entity->getMainCharacter()))
                            ->setMule($entity)
                            ->setPayload(['mule' => true, 'from' => $changes[$field][0], 'to' => $changes[$field][1]]);
                    }
                }
            }

            if ($entity instanceof Mule && $entity->getMainCharacter()?->isInGuild()
                && isset($changes['isArchived']) && $changes['isArchived'][0] !== $changes['isArchived'][1]) {
                $main = $entity->getMainCharacter();
                $mainChanges = $uow->isScheduledForUpdate($main) ? $uow->getEntityChangeSet($main) : [];
                $events[] = (new GuildEvent($entity->isArchived() ? GuildEvent::MULE_LEFT : GuildEvent::MULE_RETURNED, $main))
                    ->setMule($entity)
                    // Mule entraînée par le départ / retour de son main dans le même flush.
                    ->setPayload(['withMain' => isset($mainChanges['isArchived'])]);
            }
        }

        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($entity instanceof Characters && $entity->isInGuild()) {
                $events[] = (new GuildEvent(GuildEvent::CHARACTER_DELETED, $entity))
                    ->detachCharacter()
                    ->setPayload(['characterId' => $entity->getId(), 'wasArchived' => $entity->isArchived()]);
            }
        }

        if ($events === []) {
            return;
        }

        $actor = $this->resolveActor($em);
        $metadata = $em->getClassMetadata(GuildEvent::class);
        foreach ($events as $event) {
            $event->setActor($actor);
            $em->persist($event);
            $uow->computeChangeSet($metadata, $event);
        }
    }

    private function departurePayload(Characters $character): array
    {
        $recruitedAt = $character->getRecruitedAt();
        $leftAt = $character->getArchivedAt() ?? new \DateTime();

        return [
            'class' => $character->getClass(),
            'rank' => $character->getRank()->getName(),
            'recruitedAt' => $recruitedAt->format('Y-m-d'),
            'daysInGuild' => (int) $recruitedAt->diff($leftAt)->days,
            'recruiter' => $character->getRecruiter()?->getPseudo(),
        ];
    }

    /** Texte vraiment modifié (un pseudo ré-enregistré à l'identique ne fait pas d'événement). */
    private function changed(array $changes, string $field): bool
    {
        return isset($changes[$field]) && (string) $changes[$field][0] !== (string) $changes[$field][1];
    }

    /**
     * Date d'arrivée (comparée au jour : un nouvel objet DateTime du même jour n'est pas une
     * correction) et recruteur. Vide si rien n'a vraiment changé.
     */
    private function recruitmentPayload(array $changes): array
    {
        $payload = [];
        if (isset($changes['recruitedAt'])) {
            [$from, $to] = array_map(fn ($d) => $d?->format('Y-m-d'), $changes['recruitedAt']);
            if ($from !== $to) {
                $payload['date'] = ['from' => $from, 'to' => $to];
            }
        }
        if (isset($changes['recruiter']) && $changes['recruiter'][0] !== $changes['recruiter'][1]) {
            $payload['recruiter'] = [
                'from' => $changes['recruiter'][0]?->getPseudo(),
                'to' => $changes['recruiter'][1]?->getPseudo(),
            ];
        }

        return $payload;
    }

    private function rankPayload(?Ranks $rank): ?array
    {
        return $rank ? ['id' => $rank->getId(), 'name' => $rank->getName()] : null;
    }

    /**
     * Utilisateur connecté, rattaché à l'EntityManager courant : après un $em->clear() l'objet
     * du token est détaché et ne peut pas être référencé tel quel.
     */
    public function resolveActor(EntityManagerInterface $em): ?User
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->getId() === null) {
            return null;
        }
        if ($em->contains($user)) {
            return $user;
        }
        return $em->getReference(User::class, $user->getId());
    }
}
