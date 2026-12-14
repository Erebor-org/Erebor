<?php

namespace App\Command;

use App\Taverne\TaverneNight;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * La nuit de la Taverne (spec 10, § 11) : récompenses de tous les membres actifs, rareté réelle,
 * progression de la veille. Lancée chaque nuit par le CronJob Helm `taverne-nuit` ; idempotente.
 *
 *   php bin/console app:taverne:nuit [--force]
 */
#[AsCommand(name: 'app:taverne:nuit', description: 'Taverne : récompenses, rareté réelle et progression de la veille')]
class TaverneNightCommand extends Command
{
    public function __construct(private readonly TaverneNight $night)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('force', null, InputOption::VALUE_NONE, 'Refaire les étapes déjà faites aujourd\'hui');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $r = $this->night->run((bool) $input->getOption('force'));
        $show = fn ($v) => $v === null ? 'déjà fait' : (string) $v;
        (new SymfonyStyle($input, $output))->text(sprintf(
            'Jour %s · nouvelles récompenses : %s (annoncées : %d) · raretés recalculées : %s · lignes de progression : %s',
            $r['day'], $show($r['rewards']), $r['announced'], $show($r['rarity']), $show($r['progress']),
        ));

        return Command::SUCCESS;
    }
}
