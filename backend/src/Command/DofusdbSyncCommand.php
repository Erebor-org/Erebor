<?php

namespace App\Command;

use App\Dofusdb\DofusdbSynchronizer;
use App\Dofusdb\SyncReport;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Copie les référentiels Dofus 3 de dofusdb dans notre base (métiers, zones, donjons, succès ;
 * et pour la Taverne, lot 10 : bestiaire, classes et sorts, objets, ornements), et les images de
 * secours des métiers et des boss dans le front (spec 08, § 1). Idempotente.
 *
 *   php bin/console app:dofusdb:sync                                   # tout
 *   php bin/console app:dofusdb:sync --only=jobs,dungeons,achievements,bestiary,breeds,items,ornaments
 *                                                                      # sans les images (CronJob)
 *   php bin/console app:dofusdb:sync --only=images --images-dir=…     # les images seules
 *   php bin/console app:dofusdb:sync --dry-run                         # compter sans rien écrire
 *   php bin/console app:dofusdb:sync --only=… --if-empty              # seulement si la base est vide
 *                                                                      (bin/deploy-migrate.sh)
 *
 * Les visuels viennent du pack dofus-assets (lot 10, tools/dofus-assets/) : --only=images ne
 * télécharge plus que les images qui lui manquent, en secours, dans frontend/public/img/metiers/
 * et frontend/public/img/donjons/ (commitées). En local seulement, jamais en production.
 */
#[AsCommand(name: 'app:dofusdb:sync', description: 'Synchronise les référentiels Dofus 3 (métiers, donjons, succès, Taverne, images) depuis dofusdb')]
class DofusdbSyncCommand extends Command
{
    /** La table qui dit si une partie a déjà été remplie (--if-empty). */
    private const TABLES = [
        DofusdbSynchronizer::JOBS => 'dofus_job',
        DofusdbSynchronizer::DUNGEONS => 'dofus_dungeon',
        DofusdbSynchronizer::ACHIEVEMENTS => 'dofus_achievement',
        DofusdbSynchronizer::BESTIARY => 'dofus_monster',
        DofusdbSynchronizer::BREEDS => 'dofus_breed',
        DofusdbSynchronizer::ITEMS => 'dofus_item',
        DofusdbSynchronizer::ORNAMENTS => 'dofus_ornament',
    ];

    public function __construct(
        private DofusdbSynchronizer $synchronizer,
        private Connection $db,
        #[Autowire('%kernel.project_dir%/../frontend/public/img')]
        private string $defaultImagesDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('only', null, InputOption::VALUE_REQUIRED, 'Parties à synchroniser, séparées par des virgules : ' . implode(', ', DofusdbSynchronizer::PARTS))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Tout lire et compter, sans rien écrire')
            ->addOption('images-dir', null, InputOption::VALUE_REQUIRED, 'Dossier public/img du front', null)
            ->addOption('if-empty', null, InputOption::VALUE_NONE, 'Ne rien faire si les tables des parties demandées sont déjà remplies (premier déploiement)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $only = $input->getOption('only');
        $parts = $only === null ? DofusdbSynchronizer::PARTS : array_filter(array_map('trim', explode(',', (string) $only)));
        $unknown = array_diff($parts, DofusdbSynchronizer::PARTS);
        if ($unknown !== [] || $parts === []) {
            $io->error(sprintf('--only accepte : %s (reçu : %s).', implode(', ', DofusdbSynchronizer::PARTS), (string) $only));

            return Command::INVALID;
        }
        if ($input->getOption('if-empty') && $this->allFilled($parts)) {
            $io->text('Référentiels dofusdb déjà remplis : rien à faire (--if-empty).');

            return Command::SUCCESS;
        }
        $dryRun = (bool) $input->getOption('dry-run');
        $imagesDir = (string) ($input->getOption('images-dir') ?? $this->defaultImagesDir);

        $io->title('Synchronisation dofusdb' . ($dryRun ? ' (à blanc : rien n\'est écrit)' : ''));
        $io->text('Parties : ' . implode(', ', $parts));

        try {
            $report = $this->synchronizer->run($parts, $dryRun, $imagesDir);
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        if ($report->counts() !== []) {
            $rows = [];
            foreach ($report->counts() as $table => $c) {
                $rows[] = [$table, $c[SyncReport::CREATED], $c[SyncReport::UPDATED], $c[SyncReport::DEACTIVATED], $c[SyncReport::UNCHANGED]];
            }
            $io->table(['Table', 'Créés', 'Mis à jour', 'Désactivés', 'Inchangés'], $rows);
        }
        if ($report->facts() !== []) {
            $io->definitionList(...array_map(fn ($k, $v) => [$k => (string) $v], array_keys($report->facts()), $report->facts()));
        }
        if ($report->images() !== []) {
            $rows = [];
            foreach ($report->images() as $folder => $c) {
                $rows[] = [$folder, $c['téléchargées'], $c['déjà là'], $c['introuvables']];
            }
            $io->table(['Images', 'Téléchargées', 'Déjà là', 'Introuvables'], $rows);
            $io->text('Dossier : ' . $imagesDir);
        }
        foreach ($report->warnings() as $warning) {
            $io->warning($warning);
        }

        $io->success($dryRun ? 'Fin de l\'exécution à blanc.' : 'Synchronisation terminée.');

        return Command::SUCCESS;
    }

    /** Vrai si la table principale de chaque partie demandée a déjà des lignes. */
    private function allFilled(array $parts): bool
    {
        foreach ($parts as $part) {
            $table = self::TABLES[$part] ?? null;
            if ($table !== null && !$this->db->fetchOne(sprintf('SELECT EXISTS (SELECT 1 FROM %s)', $table))) {
                return false;
            }
        }

        return true;
    }
}
