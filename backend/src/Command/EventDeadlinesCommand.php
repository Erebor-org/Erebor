<?php

namespace App\Command;

use App\Events\EventDeadlines;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Les échéances des événements (spec 12, § 12) : rappels, cagnotte, vote du skin, « à clôturer »,
 * sondages du prochain type, récompenses de la saison écoulée, images inutilisées. Lancée toutes
 * les 5 minutes par le CronJob Helm `events-echeances`. Idempotente.
 *
 *   php bin/console app:events:echeances
 */
#[AsCommand(name: 'app:events:echeances', description: 'Événements : rappels, cagnotte, vote du skin, récompenses de saison, purge des images')]
class EventDeadlinesCommand extends Command
{
    private const LABELS = [
        'closingSoon' => 'clôtures demain',
        'registrationClosed' => 'inscriptions closes',
        'potAnnounced' => 'cagnottes annoncées',
        'teamsShort' => 'capitaines prévenus (équipe incomplète)',
        'invitesLapsed' => 'invitations tombées',
        'startingSoon' => 'débuts dans 1 h',
        'reminders' => 'rappels',
        'messages' => 'messages privés',
        'voteOpened' => 'votes ouverts',
        'toClose' => 'à clôturer',
        'typePollsClosed' => 'sondages du prochain type fermés',
        'seasonRewards' => 'récompenses de saison',
        'mediaPurged' => 'images supprimées',
    ];

    public function __construct(private readonly EventDeadlines $deadlines)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $report = $this->deadlines->run();
        (new SymfonyStyle($input, $output))->text(implode(' · ', array_map(
            fn (string $key) => sprintf('%s : %d', self::LABELS[$key] ?? $key, $report[$key]),
            array_keys($report),
        )));

        return Command::SUCCESS;
    }
}
