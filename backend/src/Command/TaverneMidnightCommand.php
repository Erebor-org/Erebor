<?php

namespace App\Command;

use App\Taverne\TaverneMidnight;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Le minuit de la Taverne (spec 10, § 11) : clôture des parties de la veille, tirage du jour et du
 * lendemain, fin de saison le 1er du mois. Lancée toutes les 5 minutes par le CronJob Helm
 * `taverne-minuit` ; chaque étape n'est faite qu'une fois par jour de Paris (`taverne_run`).
 *
 *   php bin/console app:taverne:minuit
 */
#[AsCommand(name: 'app:taverne:minuit', description: 'Taverne : clôt les parties de la veille, tire les énigmes, clôt la saison le 1er du mois')]
class TaverneMidnightCommand extends Command
{
    public function __construct(private readonly TaverneMidnight $midnight)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $r = $this->midnight->run();
        (new SymfonyStyle($input, $output))->text(sprintf(
            'Jour %s · parties closes : %d · énigmes tirées : %d · saison close : %s · récompenses : %d (annoncées : %d) · courses libres closes : %d · messages : %s',
            $r['day'], $r['closed'], $r['drawn'], $r['season'] ?? 'non', $r['rewards'], $r['announced'], $r['freeRuns'], $r['messages'] === [] ? 'aucun' : implode(', ', $r['messages']),
        ));

        return Command::SUCCESS;
    }
}
