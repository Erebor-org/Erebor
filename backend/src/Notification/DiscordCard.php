<?php

namespace App\Notification;

/**
 * Un message Discord en « Components V2 » (bloc à liseré de couleur, titre, grande image, boutons
 * lien), construit à partir d'un embed classique. n8n le poste tel quel sur un webhook appelé avec
 * `?with_components=true` (voir docs/discord-evenements.md) ; l'embed reste envoyé à côté pour un
 * workflow qui n'a pas encore changé.
 *
 * Discord ne permet ni de styler les boutons (gris, flèche de lien) ni de rendre une image
 * cliquable : le titre est un lien, et chaque message a ses boutons.
 */
final class DiscordCard
{
    public const IS_COMPONENTS_V2 = 1 << 15;

    /** Les couleurs du thème Royaume (--er-gold, --er-red de index.css). */
    public const GOLD = 0xD4A648;
    public const BORDEAUX = 0x9E1B32;

    private const TEXT_MAX = 3800; // 4000 caractères pour tous les textes du message
    private const BUTTONS_MAX = 5;
    private const LABEL_MAX = 80;

    /**
     * @param array  $embed   l'embed classique (author.name, title, url, description, fields, footer)
     * @param ?string $image  l'illustration en grand (adresse complète), sinon $logo en vignette
     * @param list<array{label: string, url: ?string}> $buttons les boutons lien, le principal en premier
     */
    public static function fromEmbed(array $embed, ?string $image, array $buttons, int $accent = self::GOLD, ?string $logo = null): array
    {
        $kicker = $embed['author']['name'] ?? null;
        $title = trim((string) ($embed['title'] ?? ''));
        $url = $embed['url'] ?? null;
        $heading = ($kicker ? '-# ' . self::escape($kicker) . "\n" : '')
            . '## ' . ($url ? sprintf('[%s](%s)', self::escape($title), $url) : self::escape($title));

        $components = [];
        if ($image === null && $logo !== null) {
            // Sans illustration : le blason de la guilde à côté du titre.
            $components[] = ['type' => 9, 'components' => [self::text($heading)], 'accessory' => ['type' => 11, 'media' => ['url' => $logo]]];
        } else {
            $components[] = self::text($heading);
        }
        if ($image !== null) {
            $components[] = ['type' => 12, 'items' => [['media' => ['url' => $image]]]];
        }

        $body = array_filter([
            trim((string) ($embed['description'] ?? '')),
            self::facts($embed['fields'] ?? []),
        ], fn (string $part) => $part !== '');
        if ($body !== []) {
            $components[] = self::text(self::cut(implode("\n\n", $body), self::TEXT_MAX - mb_strlen($heading)));
        }

        $links = array_values(array_filter($buttons, fn (array $b) => !empty($b['url'])));
        if ($links !== []) {
            $components[] = ['type' => 14, 'divider' => true, 'spacing' => 1];
            $components[] = ['type' => 1, 'components' => array_map(fn (array $b) => [
                'type' => 2,
                'style' => 5,
                'label' => self::cut($b['label'], self::LABEL_MAX),
                'url' => $b['url'],
            ], array_slice($links, 0, self::BUTTONS_MAX))];
        }
        if (!empty($embed['footer']['text'])) {
            $components[] = self::text('-# ' . self::escape($embed['footer']['text']));
        }

        return [
            'flags' => self::IS_COMPONENTS_V2,
            'allowed_mentions' => ['parse' => []],
            'components' => [['type' => 17, 'accent_color' => $accent, 'components' => $components]],
        ];
    }

    /** Les champs de l'embed en lignes : « **Quand** · samedi 19 décembre à 21 h ». */
    private static function facts(array $fields): string
    {
        $lines = [];
        foreach ($fields as $field) {
            $value = trim((string) ($field['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $name = '**' . self::escape((string) $field['name']) . '**';
            $lines[] = str_contains($value, "\n") ? $name . "\n" . $value : $name . ' · ' . $value;
        }

        return implode("\n", $lines);
    }

    private static function text(string $content): array
    {
        return ['type' => 10, 'content' => $content];
    }

    /** Les crochets d'un titre casseraient le lien Markdown ; les étoiles, le gras. */
    private static function escape(string $text): string
    {
        return addcslashes($text, '[]*_~`|');
    }

    private static function cut(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
