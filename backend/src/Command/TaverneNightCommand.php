<?php

namespace App\Command;

use App\Taverne\TaverneNight;
use App\Taverne\TaverneVocabulary as V;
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
        $io = new SymfonyStyle($input, $output);
        $io->text(sprintf(
            'Jour %s · nouvelles récompenses : %s (annoncées : %d) · raretés recalculées : %s · lignes de progression : %s',
            $r['day'], $show($r['rewards']), $r['announced'], $show($r['rarity']), $show($r['progress']),
        ));
        $lines = [];
        foreach ($r['excluded'] ?? [] as $game => $e) {
            $reasons = implode(', ', array_map(fn (string $why, int $n) => sprintf('%s : %d', $why, $n), array_keys($e['reasons']), $e['reasons']));
            $lines[] = sprintf('%s : %d écartées sur %d%s', V::GAME_LABELS[$game] ?? $game, $e['excluded'], $e['total'], $reasons !== '' ? ' (' . $reasons . ')' : '');
        }
        if ($lines !== []) {
            $io->text(['Cibles incomplètes, écartées des jeux :', ...array_map(fn (string $l) => '  ' . $l, $lines)]);
        }

        return Command::SUCCESS;
    }
}
