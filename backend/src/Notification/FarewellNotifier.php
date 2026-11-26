<?php

namespace App\Notification;

use App\Entity\Characters;
use App\Entity\Mule;

/** Salon « au-revoir » : archivage en masse depuis le journal de guilde. */
final class FarewellNotifier
{
    public const CHANNEL = 'au_revoir';
    private const MAX_LINES = 30;

    public function __construct(private readonly DiscordPublisher $discord)
    {
    }

    /**
     * Un seul message pour tout le lot (rien si rien n'a été archivé, par exemple quand on
     * rejoue le même journal).
     *
     * @param list<Characters> $characters personnages archivés par ce lot
     * @param list<Mule>       $mules      mules archivées par ce lot (avec leur main ou seules)
     */
    public function massArchived(array $characters, array $mules, string $archivedBy, \DateTimeImmutable $now): void
    {
        if ($characters === [] && $mules === []) {
            return;
        }

        $members = array_map(function (Characters $c) use ($now) {
            $days = $c->getRecruitedAt() ? (int) \DateTimeImmutable::createFromInterface($c->getRecruitedAt())->diff($now)->days : null;

            return [
                'id' => $c->getId(),
                'pseudo' => $c->getPseudo(),
                'class' => $c->getClass(),
                'days' => $days,
                'recruiter' => $c->getRecruiter()?->getPseudo(),
            ];
        }, $characters);
        $leaving = array_flip(array_column($members, 'id'));
        $muleRows = array_map(fn (Mule $m) => [
            'id' => $m->getId(),
            'pseudo' => $m->getPseudo(),
            'class' => $m->getClass(),
            'main' => $m->getMainCharacter()?->getPseudo(),
            'withMain' => isset($leaving[$m->getMainCharacter()?->getId()]),
        ], $mules);

        $count = count($members);
        $title = $count > 0
            ? sprintf('👋 %d départ%s de la guilde', $count, $count > 1 ? 's' : '')
            : sprintf('🐴 %d mule%s archivée%s', count($muleRows), count($muleRows) > 1 ? 's' : '', count($muleRows) > 1 ? 's' : '');

        $lines = array_map(fn (array $m) => sprintf(
            '• **%s** · %s%s%s',
            $m['pseudo'],
            $m['class'],
            $m['days'] !== null ? ' · ' . FrenchDates::duration($m['days']) . ' dans la guilde' : '',
            $m['recruiter'] ? ' · recruté par ' . $m['recruiter'] : ''
        ), $members);

        $fields = [];
        if ($muleRows !== []) {
            $fields[] = [
                'name' => sprintf('🐴 Mules archivées · %d', count($muleRows)),
                'value' => DiscordPublisher::lines(array_map(
                    fn (array $m) => sprintf('%s (%s)', $m['pseudo'], $m['withMain'] ? 'avec ' . $m['main'] : 'mule de ' . $m['main'] . ', partie seule'),
                    $muleRows
                ), self::MAX_LINES),
                'inline' => false,
            ];
        }

        $this->discord->publish(self::CHANNEL, 'mass_archive', [
            'title' => $title,
            'description' => $lines === [] ? 'Seules des mules sont parties, leurs mains restent dans la guilde.' : DiscordPublisher::lines($lines, self::MAX_LINES, 4000),
            'color' => DiscordPublisher::GREY,
            'fields' => $fields,
        ], [
            'count' => $count,
            'members' => $members,
            'mules' => $muleRows,
            'archivedBy' => $archivedBy,
        ], null, sprintf('Archivés depuis le journal de guilde par %s · Système Erebor', $archivedBy));
    }
}
