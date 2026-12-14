<?php

namespace App\Command;

use App\Entraide\EntraideDeadlines;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Les échéances de l'entraide (spec 09, § 3) : clôture des demandes passées, rappels, purge des
 * notifications. Lancée toutes les 5 minutes par le CronJob Helm `entraide-echeances`.
 * Idempotente : la relancer aussitôt ne fait rien de plus.
 *
 *   php bin/console app:entraide:echeances
 */
#[AsCommand(name: 'app:entraide:echeances', description: 'Entraide : clôt les demandes passées, envoie les rappels, purge les vieilles notifications')]
class EntraideDeadlinesCommand extends Command
{
    public function __construct(private readonly EntraideDeadlines $deadlines)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->deadlines->run();
        (new SymfonyStyle($input, $output))->text(sprintf(
            'Demandes expirées : %d (participations retirées : %d) · rappels : %d (messages privés : %d) · notifications purgées : %d',
            $report['expired'], $report['withdrawn'], $report['reminders'], $report['messages'], $report['purged'],
        ));

        return Command::SUCCESS;
    }
}
