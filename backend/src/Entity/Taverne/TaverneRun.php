<?php

namespace App\Entity\Taverne;

use Doctrine\ORM\Mapping as ORM;

/**
 * Les étapes des commandes de la Taverne déjà faites pour un jour de Paris (tirage, clôture, fin
 * de saison…) : les commandes passent toutes les 5 minutes et ne refont jamais une étape notée
 * ici.
 */
#[ORM\Entity]
#[ORM\Table(name: 'taverne_run')]
class TaverneRun
{
    #[ORM\Id]
    #[ORM\Column(name: 'step', type: 'string', length: 32)]
    private string $step;

    #[ORM\Id]
    #[ORM\Column(name: 'day', type: 'date_immutable')]
    private \DateTimeImmutable $day;

    #[ORM\Column(name: 'done_at', type: 'datetimetz_immutable')]
    private \DateTimeImmutable $doneAt;

    public function __construct(string $step, \DateTimeImmutable $day, \DateTimeImmutable $doneAt)
    {
        $this->step = $step;
        $this->day = $day;
        $this->doneAt = $doneAt;
    }

    public function getStep(): string
    {
        return $this->step;
    }

    public function getDay(): \DateTimeImmutable
    {
        return $this->day;
    }

    public function getDoneAt(): \DateTimeImmutable
    {
        return $this->doneAt;
    }

    public function setDoneAt(\DateTimeImmutable $doneAt): static
    {
        $this->doneAt = $doneAt;

        return $this;
    }
}
