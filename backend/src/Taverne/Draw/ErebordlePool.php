<?php

namespace App\Taverne\Draw;

use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le vivier d'Erebordle : les personnages principaux des membres actifs (non archivés) dont la
 * fiche est complète (spec 10.1, § 1 : classe, rang, mois d'arrivée, recruteur). On tire d'abord
 * ceux qui ne sont jamais sortis ; ensuite, pas deux fois le même en 30 jours.
 */
final class ErebordlePool implements TargetPool
{
    public function __construct(
        private readonly Eligibility $eligibility,
        #[Autowire('%app.taverne.erebordle_no_repeat_days%')] private readonly int $noRepeatDays = 30,
    ) {
    }

    public function game(): string
    {
        return V::EREBORDLE;
    }

    public function candidates(string $level): array
    {
        return $this->eligibility->ids(V::EREBORDLE);
    }

    public function noRepeatDays(): int
    {
        return $this->noRepeatDays;
    }

    public function preferNeverDrawn(): bool
    {
        return true;
    }
}
