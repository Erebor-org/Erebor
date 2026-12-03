<?php

namespace App\Ghost;

use App\Notification\DiscordPublisher;
use App\Notification\FrenchDates;

/**
 * Notifications Discord du vote fantômes, envoyées au webhook n8n « ghost ».
 *
 * Corps envoyé à n8n :
 *   {
 *     "event": "ghost_vote" | "ghost_retained" | "ghost_reply" | "ghost_seen_active" | "ghost_round_closed",
 *     "embeds": [ ...embed Discord prêt à poster... ],
 *     "data":   { ...mêmes informations, brutes, pour filtrer ou router dans n8n... }
 *   }
 * n8n n'a qu'à transmettre "embeds" au webhook Discord (voir le guide n8n).
 */
class GhostNotifier
{
    public const CHANNEL = 'ghost';
    private const PAGE = '/fantomes';
    private const RED = DiscordPublisher::RED;
    private const DARK_RED = DiscordPublisher::DARK_RED;
    private const GOLD = DiscordPublisher::GOLD;
    private const GREEN = DiscordPublisher::GREEN;
    private const GREY = DiscordPublisher::GREY;

    public function __construct(private readonly DiscordPublisher $discord)
    {
    }

    /**
     * Nouveau signalement. Si c'est lui qui fait atteindre le seuil, un seul message
     * « retenu comme inactif » est envoyé à la place.
     */
    public function voted(array $nominee, array $round, string $author, string $reason): void
    {
        $reached = $nominee['retained'] >= $round['threshold'];
        $newlyReached = $nominee['retained'] === $round['threshold'];

        if ($newlyReached) {
            $this->send('ghost_retained', [
                'title' => sprintf('🚨 %s est retenu comme inactif', $nominee['pseudo']),
                'description' => sprintf(
                    "**%d leads** l'ont signalé ce mois-ci (il en fallait %d).\n\nDernier signalement, par **%s** :\n> %s",
                    $nominee['retained'],
                    $round['threshold'],
                    $author,
                    $this->quote($reason)
                ),
                'color' => self::DARK_RED,
                'fields' => $this->nomineeFields($nominee, $round, true),
            ], $nominee, $round, ['author' => $author, 'reason' => $reason]);

            return;
        }

        $this->send('ghost_vote', [
            'title' => sprintf('👻 %s signalé comme inactif', $nominee['pseudo']),
            'description' => sprintf("Signalé par **%s** :\n> %s", $author, $this->quote($reason)),
            'color' => self::RED,
            'fields' => $this->nomineeFields($nominee, $round, $reached),
        ], $nominee, $round, ['author' => $author, 'reason' => $reason]);
    }

    /** Réponse dans le fil, ou « Je l'ai vu actif ». */
    public function commented(array $nominee, array $round, string $author, string $kind, string $body): void
    {
        if ($kind === 'seen_active') {
            $droppedBelow = $nominee['retained'] === $round['threshold'] - 1;
            $this->send('ghost_seen_active', [
                'title' => sprintf('👋 %s a été vu actif', $nominee['pseudo']),
                'description' => sprintf(
                    "**%s** l'a vu actif :\n> %s\n\nUn signalement est annulé%s.",
                    $author,
                    $this->quote($body),
                    $droppedBelow ? ' : il n\'est plus retenu comme inactif' : ''
                ),
                'color' => self::GREEN,
                'fields' => $this->nomineeFields($nominee, $round, $nominee['retained'] >= $round['threshold']),
            ], $nominee, $round, ['author' => $author, 'text' => $body]);

            return;
        }

        $this->send('ghost_reply', [
            'title' => sprintf('💬 Nouvelle réponse à propos de %s', $nominee['pseudo']),
            'description' => sprintf("**%s** :\n> %s", $author, $this->quote($body)),
            'color' => self::GOLD,
            'fields' => $this->nomineeFields($nominee, $round, $nominee['retained'] >= $round['threshold']),
        ], $nominee, $round, ['author' => $author, 'text' => $body]);
    }

    /**
     * Fin d'une manche (à la main par le Meneur, ou automatiquement au changement de mois).
     *
     * @param array $closed    manche close, au format GhostBoard::closedRounds()
     * @param list<array> $toExclude membres « à exclure » (registre), non archivés
     */
    public function roundClosed(array $closed, array $toExclude, ?string $closedBy): void
    {
        $retained = array_column($closed['reachedThreshold'], 'pseudo');
        $month = FrenchDates::monthYear($closed['openedAt']);

        $lines = [];
        $lines[] = $retained === []
            ? "Personne n'a été retenu comme inactif."
            : sprintf("**Retenu%s comme inactif%s** : %s", count($retained) > 1 ? 's' : '', count($retained) > 1 ? 's' : '', implode(', ', $retained));
        if ($toExclude !== []) {
            $lines[] = sprintf(
                "\n⚠️ **À exclure** (retenus au moins %d fois sur les %d derniers mois) : %s",
                GhostRules::EXCLUSION_FLAGS,
                GhostRules::RECENT_ROUNDS,
                implode(', ', array_column($toExclude, 'pseudo'))
            );
        }
        $lines[] = sprintf("\n%d membre%s signalé%s ce mois-là.", $closed['nomineeCount'], $closed['nomineeCount'] > 1 ? 's' : '', $closed['nomineeCount'] > 1 ? 's' : '');

        $this->post('ghost_round_closed', [
            'title' => sprintf('📋 Manche de %s terminée', $month),
            'description' => implode("\n", $lines),
            'color' => $toExclude !== [] ? self::DARK_RED : self::GREY,
            'footer' => ['text' => $closedBy ? "Clôturée par $closedBy · Système Erebor" : 'Clôturée automatiquement · Système Erebor'],
        ], [
            'roundId' => $closed['id'],
            'month' => $month,
            'retained' => $retained,
            'toExclude' => array_column($toExclude, 'pseudo'),
            'nomineeCount' => $closed['nomineeCount'],
            'closedBy' => $closedBy,
            'automatic' => $closedBy === null,
        ]);
    }

    private function send(string $event, array $embed, array $nominee, array $round, array $extra): void
    {
        $this->post($event, $embed, [
            'characterId' => $nominee['id'],
            'pseudo' => $nominee['pseudo'],
            'retained' => $nominee['retained'],
            'votes' => $nominee['voteCount'],
            'seenActive' => $nominee['seenActiveCount'],
            'threshold' => $round['threshold'],
            'reached' => $nominee['retained'] >= $round['threshold'],
            'eligibleExclusion' => $nominee['eligibleExclusion'] ?? false,
        ] + $extra);
    }

    private function post(string $event, array $embed, array $data): void
    {
        $this->discord->publish(self::CHANNEL, $event, $embed, $data, self::PAGE, 'Membres fantômes · Système Erebor');
    }

    private function nomineeFields(array $nominee, array $round, bool $reached): array
    {
        $progress = $reached
            ? sprintf('✅ Retenu (%d sur %d)', $nominee['retained'], $round['threshold'])
            : sprintf('%d signalement%s sur %d nécessaires', $nominee['retained'], $nominee['retained'] > 1 ? 's' : '', $round['threshold']);
        if ($nominee['seenActiveCount'] > 0) {
            $progress .= sprintf(' · %d « vu actif »', $nominee['seenActiveCount']);
        }

        $fields = [
            ['name' => 'Où en est-il', 'value' => $progress, 'inline' => true],
            ['name' => 'Fin de la manche', 'value' => FrenchDates::day($round['closesOn']), 'inline' => true],
        ];
        if (!empty($nominee['eligibleExclusion'])) {
            $fields[] = ['name' => '⚠️ À exclure ?', 'value' => sprintf('Déjà retenu %d fois sur les %d derniers mois.', $nominee['flagsRecent'], GhostRules::RECENT_ROUNDS), 'inline' => false];
        }
        if ($link = $this->discord->link(self::PAGE)) {
            $fields[] = ['name' => 'Donner son avis', 'value' => sprintf('[Ouvrir la page Fantômes](%s)', $link), 'inline' => false];
        }

        return $fields;
    }

    /** Texte cité sur une ligne Discord (« > »), tronqué pour rester lisible. */
    private function quote(string $text): string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text));

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 297) . '…' : $text;
    }
}
