<?php

namespace App\Tests\Notification;

use App\Notification\DiscordCard;
use PHPUnit\Framework\TestCase;

/** Les messages Discord en Components V2 des événements (bloc, image, boutons lien). */
class DiscordCardTest extends TestCase
{
    private const EMBED = [
        'author' => ['name' => 'Nouvel événement · Loto Skeunk'],
        'title' => 'Loto [Kwismas]',
        'url' => 'https://erebor.test/evenements/loto',
        'description' => 'Un loto sur le donjon Skeunk.',
        'fields' => [
            ['name' => 'Quand', 'value' => 'Dimanche 20 décembre à 21 h'],
            ['name' => 'Créneaux', 'value' => "• Lundi\n• Mardi"],
            ['name' => 'Vide', 'value' => ''],
        ],
        'footer' => ['text' => 'Erebor · Événements'],
    ];

    public function testTheIllustrationIsShownLargeUnderTheTitle(): void
    {
        $card = DiscordCard::fromEmbed(self::EMBED, 'https://erebor.test/dofus/a.webp', [
            ['label' => 'S\'inscrire', 'url' => 'https://erebor.test/evenements/loto#participer'],
            ['label' => 'Sans adresse', 'url' => null],
        ], DiscordCard::GOLD, 'https://erebor.test/og-image.png');

        $this->assertSame(1 << 15, $card['flags']);
        [$block] = $card['components'];
        $this->assertSame(17, $block['type']);
        $this->assertSame(0xD4A648, $block['accent_color']);
        $types = array_column($block['components'], 'type');
        $this->assertSame([10, 12, 10, 14, 1, 10], $types, 'titre, image, texte, séparateur, boutons, pied');

        $this->assertSame("-# Nouvel événement · Loto Skeunk\n## [Loto \\[Kwismas\\]](https://erebor.test/evenements/loto)", $block['components'][0]['content']);
        $this->assertSame('https://erebor.test/dofus/a.webp', $block['components'][1]['items'][0]['media']['url']);
        $this->assertSame(
            "Un loto sur le donjon Skeunk.\n\n**Quand** · Dimanche 20 décembre à 21 h\n**Créneaux**\n• Lundi\n• Mardi",
            $block['components'][2]['content'],
        );
        $this->assertSame([['type' => 2, 'style' => 5, 'label' => 'S\'inscrire', 'url' => 'https://erebor.test/evenements/loto#participer']], $block['components'][4]['components'], 'un bouton sans adresse disparaît');
        $this->assertSame('-# Erebor · Événements', $block['components'][5]['content']);
    }

    public function testWithoutIllustrationTheGuildCrestSitsBesideTheTitle(): void
    {
        $card = DiscordCard::fromEmbed(self::EMBED, null, [], DiscordCard::BORDEAUX, 'https://erebor.test/og-image.png');
        [$block] = $card['components'];
        $this->assertSame(0x9E1B32, $block['accent_color']);
        $this->assertSame(9, $block['components'][0]['type']);
        $this->assertSame('https://erebor.test/og-image.png', $block['components'][0]['accessory']['media']['url']);
        $this->assertNotContains(1, array_column($block['components'], 'type'), 'pas de rangée de boutons vide');
        $this->assertNotContains(12, array_column($block['components'], 'type'));
    }

    public function testDiscordLimitsAreRespected(): void
    {
        $embed = ['title' => 'Long', 'description' => str_repeat('a', 5000)];
        $buttons = array_fill(0, 7, ['label' => str_repeat('b', 100), 'url' => 'https://erebor.test']);
        [$block] = DiscordCard::fromEmbed($embed, null, $buttons)['components'];

        $text = implode('', array_column(array_filter($block['components'], fn ($c) => $c['type'] === 10), 'content'));
        $this->assertLessThanOrEqual(4000, mb_strlen($text));
        $row = array_values(array_filter($block['components'], fn ($c) => $c['type'] === 1))[0]['components'];
        $this->assertCount(5, $row);
        $this->assertSame(80, mb_strlen($row[0]['label']));
    }
}
