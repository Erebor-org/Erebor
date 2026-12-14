<?php

namespace App\Command;

use App\Taverne\Reward\RewardCatalogWriter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Écrit le catalogue des récompenses de la Taverne (RewardCatalog) dans la table `reward`.
 * Idempotente ; lancée à chaque déploiement (bin/deploy-migrate.sh).
 *
 *   php bin/console app:taverne:catalogue
 */
#[AsCommand(name: 'app:taverne:catalogue', description: 'Taverne : écrit le catalogue des récompenses (titres et ornements)')]
class TaverneCatalogCommand extends Command
{
    public function __construct(private readonly RewardCatalogWriter $writer)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $c = $this->writer->write();
        (new SymfonyStyle($input, $output))->text(sprintf('Récompenses : %d créées, %d mises à jour, %d inchangées.', $c['created'], $c['updated'], $c['unchanged']));

        return Command::SUCCESS;
    }
}
