<?php

namespace App\Command;

use App\Doctrine\GuildSchema;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** Appelée par `make test-db` après doctrine:schema:create. En production, la migration s'en charge. */
#[AsCommand(name: 'app:guilde:schema', description: 'Crée la vue characters (la guilde seule) et les contraintes de all_characters')]
final class GuildSchemaCommand extends Command
{
    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach (GuildSchema::statements() as $sql) {
            $this->connection->executeStatement($sql);
        }
        $output->writeln('Vue characters et contraintes en place.');

        return Command::SUCCESS;
    }
}
