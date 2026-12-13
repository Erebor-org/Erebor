<?php

namespace App\Notification;

use App\Service\NotificationService;

/**
 * Envoie un embed Discord prêt à poster à un webhook n8n (un webhook = un salon Discord).
 *
 * Corps envoyé à n8n :
 *   { "event": "...", "embeds": [ {...} ], "data": { ...informations brutes..., "link": "..." } }
 * n8n n'a qu'à transmettre "embeds" au webhook Discord du salon.
 */
final class DiscordPublisher
{
    // Limites Discord : au-delà, tout le message est refusé.
    private const TITLE_MAX = 256;
    private const DESCRIPTION_MAX = 4096;
    private const FIELD_VALUE_MAX = 1024;

    public const RED = 15158332;
    public const DARK_RED = 10038562;
    public const GOLD = 13421619;
    public const GREEN = 3066993;
    public const BLUE = 3447003;
    public const GREY = 9807270;

    public function __construct(
        private readonly NotificationService $notifications,
        private readonly SiteLinks $links,
    ) {
    }

    public function link(string $path): ?string
    {
        return $this->links->to($path);
    }

    /**
     * @param string      $channel clé du webhook dans NotificationService
     * @param string|null $path    page du site vers laquelle le titre pointe
     */
    public function publish(string $channel, string $event, array $embed, array $data, ?string $path, string $footer): void
    {
        $this->notifications->notify($channel, $this->message($event, $embed, $data, $path, $footer));
    }

    /**
     * Le corps envoyé à n8n, sans l'envoyer : { event, embeds, data }. Sert aussi aux messages
     * privés, qui y ajoutent le destinataire (EntraideNotifier::remind).
     */
    public function message(string $event, array $embed, array $data, ?string $path, string $footer): array
    {
        $link = $path !== null ? $this->links->to($path) : null;
        if ($link && !isset($embed['url'])) {
            $embed['url'] = $link; // le titre devient cliquable
        }
        $embed += [
            'timestamp' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'footer' => ['text' => $footer],
        ];

        return [
            'event' => $event,
            'embeds' => [self::fit($embed)],
            'data' => $data + ['link' => $link],
        ];
    }

    /**
     * Lignes d'une liste, coupées proprement : « … et 4 autres » plutôt qu'un message refusé.
     *
     * @param list<string> $lines
     */
    public static function lines(array $lines, int $max, int $maxLength = self::FIELD_VALUE_MAX): string
    {
        $shown = array_slice($lines, 0, $max);
        $more = count($lines) - count($shown);
        $suffix = fn (int $n) => $n > 0 ? sprintf("\n… et %d autre%s", $n, $n > 1 ? 's' : '') : '';

        while ($shown !== [] && mb_strlen(implode("\n", $shown) . $suffix($more)) > $maxLength) {
            array_pop($shown);
            $more++;
        }

        return implode("\n", $shown) . $suffix($more);
    }

    private static function fit(array $embed): array
    {
        foreach (['title' => self::TITLE_MAX, 'description' => self::DESCRIPTION_MAX] as $key => $max) {
            if (isset($embed[$key])) {
                $embed[$key] = self::cut($embed[$key], $max);
            }
        }
        foreach ($embed['fields'] ?? [] as $i => $field) {
            $embed['fields'][$i]['value'] = self::cut((string) $field['value'], self::FIELD_VALUE_MAX);
        }

        return $embed;
    }

    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
