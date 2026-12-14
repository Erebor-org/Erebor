<?php

namespace App\Notification;

use App\Dofus\DofusAssets;
use App\Entity\Entraide\HelpRequest;
use App\Entity\User;
use App\Entraide\EntraideFormat;
use App\Entraide\EntraideVocabulary as V;
use App\Service\NotificationService;

/**
 * L'entraide sur Discord (spec 09, § 6) :
 * - salon #entraide : une annonce par demande, à la création, sans mention ; rien d'autre ;
 * - rappel en message privé : n8n reçoit le destinataire et l'embed, et le bot Discord (dont le
 *   jeton vit dans n8n, jamais dans le site) ouvre la conversation et l'envoie.
 *
 * L'ID Discord ne quitte le site que dans le corps du message privé envoyé à n8n.
 */
final class EntraideNotifier
{
    public const CHANNEL = 'entraide';
    public const DM_CHANNEL = 'entraide_dm';
    private const FOOTER = 'Erebor · Entraide';

    public function __construct(
        private readonly DiscordPublisher $discord,
        private readonly NotificationService $notifications,
        private readonly DisplayNames $names,
        private readonly DofusAssets $assets,
    ) {
    }

    /** L'annonce du salon #entraide. */
    public function posted(HelpRequest $r): void
    {
        $author = $this->names->of($r->getAuthor());
        $tags = array_map(fn (string $code) => V::tagLabel($r->getType(), $code), $r->getTagCodes());
        $achievements = array_map(fn ($a) => $a->getShortName(), $r->getAchievements()->toArray());

        $fields = [
            ['name' => 'Quand', 'value' => EntraideFormat::when($r), 'inline' => true],
            ['name' => 'Places', 'value' => $this->places($r), 'inline' => true],
        ];
        if ($tags !== []) {
            $fields[] = ['name' => 'Étiquettes', 'value' => implode(', ', $tags), 'inline' => false];
        }
        if ($achievements !== []) {
            $fields[] = ['name' => 'Succès', 'value' => DiscordPublisher::lines($achievements, 10), 'inline' => false];
        }

        $embed = [
            'author' => ['name' => sprintf('%s cherche de l\'aide', $author)],
            'title' => sprintf('%s · %s', mb_strtoupper(V::TYPE_SHORT[$r->getType()]), EntraideFormat::title($r)),
            'description' => $r->getDescription() ?: 'Pas de description.',
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ] + $this->thumbnail($r);

        $this->discord->publish(self::CHANNEL, 'help_request_created', $embed, [
            'requestId' => $r->getId(),
            'type' => $r->getType(),
            'title' => EntraideFormat::title($r),
            'when' => EntraideFormat::when($r),
            'startsAt' => $r->getStartsAt()?->format(\DATE_ATOM),
            'slots' => $r->getSlots(),
            'minLevel' => $r->getMinLevel(),
            'acceptance' => $r->getAcceptance(),
            'voice' => $r->hasVoice(),
            'tags' => $r->getTagCodes(),
            'achievements' => $achievements,
            'authorUserId' => $r->getAuthor()->getId(),
            'author' => $author,
        ], EntraideFormat::link($r), self::FOOTER);
    }

    /**
     * Le rappel en message privé, à un destinataire qui a relié Discord, est sur le serveur et a
     * gardé le rappel actif (vérifié par l'appelant, App\Entraide\EntraideDeadlines).
     *
     * @param list<string> $group pseudos de l'auteur et des acceptés
     */
    public function remind(HelpRequest $r, User $to, \DateTimeImmutable $now, array $group): void
    {
        if ($to->getDiscordId() === null || $r->getStartsAt() === null) {
            return;
        }
        $minutes = max(1, (int) ceil(($r->getStartsAt()->getTimestamp() - $now->getTimestamp()) / 60));
        $isAuthor = $r->isAuthor($to);
        $link = $this->discord->link(EntraideFormat::link($r));
        $lines = [sprintf('%s · %s', EntraideFormat::when($r), $isAuthor ? 'ta demande' : 'demande de ' . $this->names->of($r->getAuthor()))];
        if ($link !== null) {
            $lines[] = sprintf('[Voir la demande sur %s](%s)', parse_url($link, PHP_URL_HOST) ?: 'le site', $link);
        }

        $message = $this->discord->message('help_request_reminder', [
            'title' => sprintf('⏰ %s, %s', EntraideFormat::title($r), self::inMinutes($minutes)),
            'description' => implode("\n", $lines),
            'color' => DiscordPublisher::BLUE,
            'fields' => [['name' => 'Groupe', 'value' => DiscordPublisher::lines($group, 8), 'inline' => false]],
        ] + $this->thumbnail($r), [
            'requestId' => $r->getId(),
            'userId' => $to->getId(),
            'startsAt' => $r->getStartsAt()->format(\DATE_ATOM),
            'minutes' => $minutes,
            'isAuthor' => $isAuthor,
        ], EntraideFormat::link($r), self::FOOTER);

        $this->notifications->notify(self::DM_CHANNEL, ['event' => $message['event'], 'discordId' => $to->getDiscordId()] + $message);
    }

    /** « dans 30 minutes », « dans 1 heure » */
    public static function inMinutes(int $minutes): string
    {
        if ($minutes === 60) {
            return 'dans 1 heure';
        }

        return sprintf('dans %d minute%s', $minutes, $minutes > 1 ? 's' : '');
    }

    private function places(HelpRequest $r): string
    {
        $text = sprintf('%d place%s', $r->getSlots(), $r->getSlots() > 1 ? 's' : '');
        if ($r->getMinLevel() > 0) {
            $text .= sprintf(' · niveau %d minimum', $r->getMinLevel());
        }

        return $text . ($r->getAcceptance() === V::ACCEPTANCE_AUTO ? ' · premiers inscrits' : ' · le demandeur choisit');
    }

    /** La vignette : image du boss ou icône du métier, en adresse complète (sinon rien). */
    private function thumbnail(HelpRequest $r): array
    {
        $image = EntraideFormat::image($r, $this->assets);
        $url = $image !== null ? $this->discord->link($image) : null;

        return $url !== null ? ['thumbnail' => ['url' => $url]] : [];
    }
}
