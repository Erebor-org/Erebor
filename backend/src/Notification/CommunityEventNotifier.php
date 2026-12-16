<?php

namespace App\Notification;

use App\Entity\Events\CommunityEvent;
use App\Entity\Events\Draw;
use App\Entity\Events\PotUpdate;
use App\Entity\User;
use App\Events\EventFormat;
use App\Events\EventVocabulary as V;
use App\Service\NotificationService;

/**
 * Les événements sur Discord (spec 12, § 10) : le salon #évènements (webhook n8n `evenements`) et
 * le rappel en message privé (webhook `entraide_dm`, le bot du lot 09). Aucun jeton Discord dans
 * le site : n8n poste.
 *
 * Le salon n'est utilisé que si l'événement le demande (`announce_discord`) ; les rappels que s'il
 * garde ses rappels (`reminders`). Ces deux règles sont vérifiées ici, une fois pour toutes.
 */
final class CommunityEventNotifier
{
    public const CHANNEL = 'evenements';
    private const FOOTER = 'Erebor · Événements';

    public function __construct(
        private readonly DiscordPublisher $discord,
        private readonly NotificationService $notifications,
        private readonly EventFormat $format,
    ) {
    }

    public function published(CommunityEvent $e): void
    {
        $fields = [['name' => $e->isSkin() ? 'Le concours' : 'Quand', 'value' => EventFormat::when($e), 'inline' => false]];
        if (!$e->isSkin() && $e->getRegistrationClosesAt()) {
            $fields[] = ['name' => 'Inscriptions', 'value' => 'jusqu\'au ' . EventFormat::date($e->getRegistrationClosesAt()), 'inline' => true];
        }
        if ($e->getLocation()) {
            $fields[] = ['name' => 'Rendez-vous', 'value' => $e->getLocation(), 'inline' => true];
        }
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];
        $fields[] = ['name' => 'Points', 'value' => $e->countsForSeason() ? 'Compte pour la saison ' . $e->getSeason() : 'Pour le plaisir', 'inline' => true];

        $this->post($e, 'event_published', [
            'author' => ['name' => 'Nouvel événement · ' . (V::TYPES[$e->getType()] ?? $e->getType())],
            'title' => $e->getTitle(),
            'description' => self::excerpt($e->getDescription()) ?: ($e->getTheme() ? 'Thème : ' . $e->getTheme() : 'Inscris-toi sur le site.'),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], $this->image($e, 'image'));
    }

    /** @param list<\DateTimeImmutable> $slots */
    public function pollOpened(CommunityEvent $e, array $slots, bool $reminder): void
    {
        $this->post($e, $reminder ? 'event_poll_reminder' : 'event_poll_opened', [
            'title' => sprintf('%s : donne tes disponibilités', $e->getTitle()),
            'description' => ($reminder ? 'Pense à répondre au sondage de date !' : 'L\'animateur propose plusieurs créneaux : dis lesquels te vont.')
                . ($e->getPollClosesAt() ? "\nRéponses jusqu'au " . EventFormat::date($e->getPollClosesAt()) . '.' : ''),
            'color' => DiscordPublisher::BLUE,
            'fields' => [['name' => 'Créneaux', 'value' => DiscordPublisher::lines(array_map(fn ($at) => '• ' . ucfirst(EventFormat::date($at)), $slots), 10), 'inline' => false]],
        ]);
    }

    /** Les hausses de la cagnotte des 15 dernières minutes, en un message. @param list<PotUpdate> $increases */
    public function potIncreased(CommunityEvent $e, array $increases): void
    {
        $gain = array_sum(array_map(fn (PotUpdate $u) => max(0, $u->getKamas() - $u->getPreviousKamas()), $increases));
        $notes = array_values(array_filter(array_map(fn (PotUpdate $u) => $u->getNote(), $increases)));
        $this->post($e, 'event_pot_increased', [
            'title' => sprintf('La cagnotte de « %s » passe à %s', $e->getTitle(), EventFormat::kamas($e->getPotKamas())),
            'description' => trim(sprintf('+%s%s. Merci !', EventFormat::kamas($gain), $notes !== [] ? ' (' . implode(', ', $notes) . ')' : '')
                . ($e->getPotItems() ? "\nObjets : " . $e->getPotItems() : '')),
            'color' => DiscordPublisher::GREEN,
        ] + self::progress($e));
    }

    /**
     * À la clôture des inscriptions (et des dons) : le message final de la cagnotte.
     * $count : les inscrits, ou pour un skin les skins déposés.
     */
    public function potFinal(CommunityEvent $e, int $count): void
    {
        $who = $e->isSkin()
            ? sprintf('%d skin%s déposé%s', $count, $count > 1 ? 's' : '', $count > 1 ? 's' : '')
            : sprintf('%d inscrit%s', $count, $count > 1 ? 's' : '');
        $next = $e->isSkin()
            ? ($e->getSkinVoteStartsAt() ? 'Le vote ouvre le ' . EventFormat::date($e->getSkinVoteStartsAt()) . '.' : '')
            : ($e->getStartsAt() ? 'Rendez-vous ' . EventFormat::date($e->getStartsAt()) . '.' : '');
        $this->post($e, 'event_registration_closed', [
            'title' => sprintf('%s : %s', $e->getTitle(), $e->isSkin() ? 'dépôt des skins clos' : 'inscriptions closes'),
            'description' => trim(sprintf("%s. Cagnotte finale : %s.\n%s", $who, $this->pot($e), $next)),
            'color' => DiscordPublisher::GOLD,
        ]);
    }

    public function closingSoon(CommunityEvent $e, \DateTimeImmutable $now): void
    {
        if (!$e->sendsReminders() || $e->getRegistrationClosesAt() === null) {
            return;
        }
        $closes = $e->getRegistrationClosesAt();
        $when = EventFormat::isTomorrow($closes, $now) ? 'demain à ' . EventFormat::hour($closes) : EventFormat::date($closes);
        $this->post($e, 'event_closing_soon', [
            'title' => $e->isSkin()
                ? sprintf('Le dépôt des skins pour « %s » ferme %s', $e->getTitle(), $when)
                : sprintf('Les inscriptions pour « %s » ferment %s', $e->getTitle(), $when),
            'description' => 'Cagnotte : ' . $this->pot($e) . '.',
            'color' => DiscordPublisher::BLUE,
        ]);
    }

    public function startingSoon(CommunityEvent $e): void
    {
        if (!$e->sendsReminders()) {
            return;
        }
        $this->post($e, 'event_starting_soon', [
            'title' => sprintf('« %s » commence dans 1 heure', $e->getTitle()),
            'description' => $e->getLocation() ? 'Rendez-vous : ' . $e->getLocation() . '.' : 'À tout à l\'heure !',
            'color' => DiscordPublisher::BLUE,
        ]);
    }

    public function voteOpened(CommunityEvent $e, int $entries): void
    {
        $this->post($e, 'event_vote_opened', [
            'title' => sprintf('Le vote de « %s » est ouvert', $e->getTitle()),
            'description' => sprintf('Jusqu\'au %s : %d skin%s en lice. %d vote%s par membre, pas pour soi.', EventFormat::date($e->getSkinVoteEndsAt() ?? $e->getEndsAt()), $entries, $entries > 1 ? 's' : '', $e->getSkinVotesPerMember(), $e->getSkinVotesPerMember() > 1 ? 's' : ''),
            'color' => DiscordPublisher::GOLD,
        ], $this->image($e, 'thumbnail'));
    }

    /**
     * Les résultats : le podium (ou les gagnants du tirage), le nombre de participants, la cagnotte.
     *
     * @param list<array{pseudo: string, place: ?int, points: int}> $results
     */
    public function results(CommunityEvent $e, array $results, ?Draw $draw, bool $corrected): void
    {
        $ranked = array_values(array_filter($results, fn ($r) => $r['place'] !== null && $r['place'] <= 3));
        $medals = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
        $lines = array_map(fn ($r) => sprintf('%s %s · %s', $medals[$r['place']], $r['pseudo'], $e->countsForSeason() ? $r['points'] . ' pts' : EventFormat::place($r['place'])), $ranked);
        if ($draw !== null) {
            array_unshift($lines, sprintf('Numéro tiré : **%d**', $draw->getNumber()));
        }
        $fields = [];
        if ($lines !== []) {
            $fields[] = ['name' => $draw !== null ? 'Tirage' : 'Podium', 'value' => DiscordPublisher::lines($lines, 8), 'inline' => false];
        }
        $fields[] = ['name' => 'Participants', 'value' => (string) count($results), 'inline' => true];
        $fields[] = ['name' => 'Cagnotte', 'value' => $this->pot($e), 'inline' => true];

        $this->post($e, $corrected ? 'event_results_corrected' : 'event_results', [
            'title' => sprintf('%s · %s', $corrected ? 'Résultats corrigés' : 'Résultats', $e->getTitle()),
            'description' => $ranked === [] ? 'Merci à tous les participants !' : sprintf('Bravo %s !', implode(', ', array_unique(array_map(fn ($r) => $r['pseudo'], array_filter($ranked, fn ($r) => $r['place'] === 1))))),
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ], $this->image($e, 'thumbnail'));
    }

    public function cancelled(CommunityEvent $e): void
    {
        $this->post($e, 'event_cancelled', [
            'title' => sprintf('« %s » est annulé', $e->getTitle()),
            'description' => 'Raison : ' . ($e->getCancelReason() ?? '—'),
            'color' => DiscordPublisher::RED,
        ]);
    }

    /**
     * Le rappel en message privé, une heure avant (spec 12, § 10), par le bot du lot 09. L'appelant
     * vérifie Discord relié, présence sur le serveur et `dm_reminders`.
     */
    public function remind(CommunityEvent $e, User $to): void
    {
        if ($to->getDiscordId() === null || $e->getStartsAt() === null || !$e->sendsReminders()) {
            return;
        }
        $link = $this->discord->link(EventFormat::link($e));
        $lines = [ucfirst(EventFormat::date($e->getStartsAt()))];
        if ($e->getLocation()) {
            $lines[] = 'Rendez-vous : ' . $e->getLocation();
        }
        if ($link !== null) {
            $lines[] = sprintf('[Voir l\'événement sur %s](%s)', parse_url($link, PHP_URL_HOST) ?: 'le site', $link);
        }
        $message = $this->discord->message('community_event_reminder', [
            'title' => sprintf('⏰ %s, dans 1 heure', $e->getTitle()),
            'description' => implode("\n", $lines),
            'color' => DiscordPublisher::BLUE,
        ] + $this->image($e, 'thumbnail'), [
            'type' => 'event',
            'eventId' => $e->getId(),
            'userId' => $to->getId(),
            'startsAt' => $e->getStartsAt()->format(\DATE_ATOM),
        ], EventFormat::link($e), self::FOOTER);

        $this->notifications->notify(EntraideNotifier::DM_CHANNEL, ['event' => $message['event'], 'type' => 'event', 'discordId' => $to->getDiscordId()] + $message);
    }

    private function post(CommunityEvent $e, string $event, array $embed, array $image = []): void
    {
        if (!$e->announcesOnDiscord()) {
            return;
        }
        $this->discord->publish(self::CHANNEL, $event, $embed + $image, [
            'eventId' => $e->getId(),
            'slug' => $e->getSlug(),
            'type' => $e->getType(),
            'title' => $e->getTitle(),
            'startsAt' => $e->getStartsAt()?->format(\DATE_ATOM),
            'potKamas' => $e->getPotKamas(),
        ], EventFormat::link($e), self::FOOTER);
    }

    private function pot(CommunityEvent $e): string
    {
        $text = $e->getPotKamas() > 0 ? EventFormat::kamas($e->getPotKamas()) : 'à venir';
        if ($e->getPotItems()) {
            $text .= ' + ' . $e->getPotItems();
        }

        return $text . ($e->getPotGoalKamas() ? ' (objectif ' . EventFormat::kamas($e->getPotGoalKamas()) . ')' : '');
    }

    private static function progress(CommunityEvent $e): array
    {
        $goal = $e->getPotGoalKamas();
        if (!$goal) {
            return [];
        }
        $pct = min(100, (int) floor($e->getPotKamas() * 100 / $goal));

        return ['fields' => [['name' => 'Objectif', 'value' => sprintf('%s · %d %%', EventFormat::kamas($goal), $pct), 'inline' => false]]];
    }

    /** L'illustration en adresse complète (sinon rien : une adresse invalide fait refuser le message). */
    private function image(CommunityEvent $e, string $slot): array
    {
        $image = $this->format->image($e);
        $url = $image === null ? null : (preg_match('#^https?://#', $image) ? $image : $this->discord->link($image));

        return $url !== null ? [$slot => ['url' => $url]] : [];
    }

    private static function excerpt(?string $markdown): ?string
    {
        if ($markdown === null) {
            return null;
        }
        $text = trim($markdown);

        return mb_strlen($text) > 600 ? mb_substr($text, 0, 599) . '…' : $text;
    }
}
