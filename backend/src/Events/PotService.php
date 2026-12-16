<?php

namespace App\Events;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\PotUpdate;
use App\Entity\Events\Prize;
use App\Entity\User;
use App\Events\EventVocabulary as V;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/**
 * La cagnotte (décision du 16 décembre 2026) : un montant en kamas et des objets (PotItems), saisis
 * par l'animateur, sans liste de donateurs. Chaque mise à jour est gardée (historique) ; une hausse
 * sera annoncée sur Discord (étape 3), une baisse non. Et la répartition : un pourcentage par place.
 */
final class PotService
{
    public const KAMAS_MAX = 1_000_000_000_000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @param ?array $itemList les objets du sélecteur (PotItems::clean) ; null : `$items` en texte libre
     */
    public function update(CommunityEvent $e, int $kamas, ?string $items, ?string $note, User $by, ?array $itemList = null): PotUpdate
    {
        if ($e->isClosed() || $e->isCancelled()) {
            throw EventError::refused('closed', 'La cagnotte de cet événement est figée.');
        }
        if ($kamas < 0 || $kamas > self::KAMAS_MAX) {
            throw EventError::invalid('Le montant de la cagnotte est invalide.');
        }
        $items = $itemList !== null ? PotItems::text($itemList) : Text::clean($items, V::POT_ITEMS_MAX, 'La liste des objets');
        $note = Text::clean($note, V::POT_NOTE_MAX, 'La note');
        if ($kamas === $e->getPotKamas() && $items === $e->getPotItems() && ($itemList === null || $itemList === $e->getPotItemList())) {
            throw EventError::invalid('La cagnotte n\'a pas changé.');
        }
        $update = new PotUpdate($e, $e->getPotKamas(), $kamas, $e->getPotItems(), $items, $note, $by, $this->clock->now());
        if (!$update->isIncrease()) {
            $update->setAnnouncedAt($this->clock->now()); // une baisse (ou les objets seuls) n'est pas annoncée
        }
        $e->setPotKamas($kamas)->setPotItems($items)->touch($this->clock->now());
        $e->setPotItemList($itemList ?: null); // un texte libre remplace la liste
        $this->em->persist($update);
        $this->em->flush();

        return $update;
    }

    /** @return list<PotUpdate> la plus récente d'abord */
    public function history(CommunityEvent $e): array
    {
        return $this->em->getRepository(PotUpdate::class)->findBy(['event' => $e], ['createdAt' => 'DESC', 'id' => 'DESC']);
    }

    /** @return array<int, int> place → pourcentage ; par défaut 50/30/20, le loto 100 au gagnant */
    public function prizes(CommunityEvent $e): array
    {
        $rows = $this->em->getRepository(Prize::class)->findBy(['event' => $e], ['place' => 'ASC']);
        if ($rows === []) {
            return $e->isLoto() ? V::LOTO_PRIZES : V::DEFAULT_PRIZES;
        }
        $out = [];
        foreach ($rows as $prize) {
            $out[$prize->getPlace()] = $prize->getPercent();
        }

        return $out;
    }

    /**
     * La répartition complète. Une liste vide remet celle par défaut ; « rien à gagner » s'écrit
     * avec une part à 0 %.
     *
     * @param array<int|string, int> $prizes place → pourcentage
     */
    public function setPrizes(CommunityEvent $e, array $prizes): array
    {
        $clean = [];
        foreach ($prizes as $place => $percent) {
            $place = filter_var($place, FILTER_VALIDATE_INT);
            if ($place === false || $place < 1 || $place > V::PLACES_MAX || !is_int($percent) || $percent < 0 || $percent > 100) {
                throw EventError::invalid('Une part va de 0 à 100 %, pour une place de 1 à 10.');
            }
            $clean[$place] = $percent;
        }
        if (array_sum($clean) > 100) {
            throw EventError::invalid('La répartition dépasse 100 %.');
        }
        ksort($clean);
        $this->em->getConnection()->executeStatement('DELETE FROM community_event_prize WHERE event_id = :e', ['e' => $e->getId()]);
        foreach ($clean as $place => $percent) {
            $this->em->persist(new Prize($e, $place, $percent));
        }
        $this->em->flush();

        return $clean;
    }
}
