<?php

namespace App\Notification;

use App\Service\NotificationService;
use App\Taverne\ParisDay;
use App\Taverne\TaverneVocabulary as V;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le salon #taverne sur Discord (spec 10, § 9 ; docs/discord-taverne.md), par le webhook n8n
 * `taverne`. Quatre messages, et aucun autre :
 * - l'ouverture des jeux du jour (seul message qui mentionne le rôle @Joueurs, si son id est
 *   configuré ; allowed_mentions n'autorise que ce rôle, jamais @everyone ni @here) ;
 * - le récap de la veille (joueurs, le meilleur de chaque énigme au moins d'essais, réponses,
 *   jalons de série) ;
 * - les récompenses Rares ou plus rares, avec l'ornement composé par le site ;
 * - le podium du mois, le 1er.
 * Les noms arrivent déjà masqués (TaverneDigest, RewardAnnouncer). Aucun ID Discord.
 */
final class TaverneNotifier
{
    public const CHANNEL = 'taverne';
    private const FOOTER = 'Erebor · La Taverne';
    private const PURPLE = 10181046;
    private const MEDALS = [1 => '🥇', 2 => '🥈', 3 => '🥉'];
    /** Au-delà, les récompenses d'un même passage partent en un seul message. */
    public const GROUP_FROM = 4;

    public function __construct(
        private readonly DiscordPublisher $discord,
        private readonly NotificationService $notifications,
        #[Autowire('%env(DISCORD_TAVERNE_ROLE_ID)%')] private readonly string $roleId = '',
        #[Autowire('%env(API_URL)%')] private readonly string $apiUrl = '',
    ) {
    }

    /** @param array{day: string, games: list<array{game: string, label: string, levels: string[], x2: bool}>} $o */
    public function opening(array $o): void
    {
        $lines = [];
        $x2 = null;
        foreach ($o['games'] as $g) {
            $levels = count($g['levels']) > 1 ? ' (Normal et Expert)' : '';
            $lines[] = sprintf('• **%s**%s%s', $g['label'], $levels, $g['x2'] ? ' · Renommée ×2' : '');
            $x2 = $g['x2'] ? $g['label'] : $x2;
        }
        $embed = [
            'title' => 'Les jeux du jour sont ouverts',
            'description' => implode("\n", $lines) . ($x2 ? sprintf("\n\nAujourd'hui, **%s** compte double.", $x2) : '') . "\n\nUne partie par énigme, jusqu'à minuit.",
            'color' => DiscordPublisher::GOLD,
        ];
        $message = $this->discord->message('taverne_opening', $embed, [
            'day' => $o['day'],
            'games' => array_column($o['games'], 'game'),
            'x2' => $x2,
        ], '/taverne', self::FOOTER);

        $role = $this->role();
        if ($role !== null) {
            $message['content'] = sprintf('<@&%s> les énigmes du jour vous attendent.', $role);
            $message['allowed_mentions'] = ['parse' => [], 'roles' => [$role]];
        } else {
            $message['allowed_mentions'] = ['parse' => []];
        }
        $this->notifications->notify(self::CHANNEL, $message);
    }

    /** @param array{day: string, players: int, puzzles: list<array<string, mixed>>, streaks: list<array{name: string, days: int}>} $r */
    public function recap(array $r): void
    {
        $fields = [];
        foreach ($r['puzzles'] as $p) {
            $lines = [sprintf('%d joueur%s · %d trouvé%s', $p['players'], $p['players'] > 1 ? 's' : '', $p['found'], $p['found'] > 1 ? 's' : '')];
            if ($p['best'] !== null) {
                $lines[] = sprintf('Le moins d\'essais : **%s**, %d essai%s (%s)', $p['best']['name'], $p['best']['guesses'], $p['best']['guesses'] > 1 ? 's' : '', self::duration($p['best']['durationMs']));
            }
            if ($p['answer'] !== null) {
                $lines[] = sprintf('La réponse : ||%s||', $p['answer']);
            }
            $fields[] = ['name' => $p['label'], 'value' => implode("\n", $lines), 'inline' => false];
        }
        if ($r['streaks'] !== []) {
            $fields[] = [
                'name' => 'Séries',
                'value' => DiscordPublisher::lines(array_map(fn (array $s) => sprintf('**%s** : %d jours d\'affilée', $s['name'], $s['days']), $r['streaks']), 10),
                'inline' => false,
            ];
        }
        $embed = [
            'title' => sprintf('Le récap du %s', FrenchDates::day(ParisDay::parse($r['day']))),
            'description' => sprintf('%d membre%s %s joué.', $r['players'], $r['players'] > 1 ? 's' : '', $r['players'] > 1 ? 'ont' : 'a'),
            'color' => DiscordPublisher::BLUE,
            'fields' => $fields,
        ];
        $this->send('taverne_recap', $embed, ['day' => $r['day'], 'players' => $r['players']], '/taverne');
    }

    /**
     * Les récompenses Rares ou plus rares d'un passage : une par message, ou toutes en un seul
     * au-delà de GROUP_FROM (par exemple la première nuit, quand les rangs sont donnés d'un coup).
     *
     * @param list<array{name: string, title: string, condition: string, rarity: string, pctLabel: ?string, ornament: ?int, hidden: bool}> $items
     */
    public function rewards(array $items): void
    {
        if ($items === []) {
            return;
        }
        if (count($items) >= self::GROUP_FROM) {
            $lines = array_map(fn (array $i) => sprintf('**%s** · %s (%s)', $i['name'], $i['hidden'] ? 'un haut fait caché' : $i['title'], V::RARITY_LABELS[$i['rarity']]), $items);
            $embed = [
                'title' => sprintf('%d récompenses rares', count($items)),
                'description' => DiscordPublisher::lines($lines, 25, 4000),
                'color' => self::color($items[0]['rarity']),
            ];
            $this->send('taverne_rewards', $embed, ['count' => count($items)], '/taverne/classements');

            return;
        }
        foreach ($items as $i) {
            $embed = [
                'title' => $i['hidden']
                    ? sprintf('Bravo %s : un haut fait caché', $i['name'])
                    : sprintf('Bravo %s : %s', $i['name'], $i['title']),
                'description' => trim(($i['hidden'] ? '' : $i['condition'] . '. ') . ($i['pctLabel'] !== null ? sprintf('Obtenu par %s de la guilde.', $i['pctLabel']) : '')),
                'color' => self::color($i['rarity']),
                'fields' => [['name' => 'Rareté', 'value' => V::RARITY_LABELS[$i['rarity']], 'inline' => true]],
            ];
            $image = !$i['hidden'] && $i['ornament'] !== null ? $this->ornamentUrl($i['ornament']) : null;
            if ($image !== null) {
                $embed['thumbnail'] = ['url' => $image];
            }
            $this->send('taverne_reward', $embed, ['rarity' => $i['rarity'], 'ornament' => $i['hidden'] ? null : $i['ornament']], '/taverne/apparence');
        }
    }

    /** @param array{season: string, games: list<array{rank: int, name: string, points: int}>, help: list<array{rank: int, name: string, points: int}>} $p */
    public function podium(array $p): void
    {
        $lines = fn (array $rows) => implode("\n", array_map(fn (array $r) => sprintf('%s **%s** · %s', self::MEDALS[$r['rank']] ?? $r['rank'] . '.', $r['name'], self::number($r['points'])), $rows));
        $fields = [];
        if ($p['games'] !== []) {
            $fields[] = ['name' => 'Les jeux', 'value' => $lines($p['games']), 'inline' => false];
        }
        if ($p['help'] !== []) {
            $fields[] = ['name' => 'L\'entraide', 'value' => $lines($p['help']), 'inline' => false];
        }
        if ($fields === []) {
            return;
        }
        $embed = [
            'title' => sprintf('Le podium de %s', FrenchDates::monthYear(ParisDay::parse($p['season'] . '-01'))),
            'description' => $p['games'] !== []
                ? 'Le podium des jeux reçoit son ornement et son titre : À l\'échelle de Gargandyas #1, #2 et #3. Une nouvelle saison commence.'
                : 'Une nouvelle saison commence.',
            'color' => DiscordPublisher::GOLD,
            'fields' => $fields,
        ];
        $this->send('taverne_podium', $embed, ['season' => $p['season']], '/taverne/classements?periode=saison');
    }

    /** L'adresse publique du PNG de l'ornement (servi par l'API), ou null si API_URL n'est pas une URL. */
    public function ornamentUrl(int $assetId): ?string
    {
        $base = rtrim(trim($this->apiUrl), '/');
        if ($base === '' || !filter_var($base, FILTER_VALIDATE_URL) || !preg_match('#^https?://#', $base)) {
            return null;
        }

        return sprintf('%s/taverne/ornaments/%d.png', $base, $assetId);
    }

    private function send(string $event, array $embed, array $data, string $path): void
    {
        $message = $this->discord->message($event, $embed, $data, $path, self::FOOTER);
        $message['allowed_mentions'] = ['parse' => []];
        $this->notifications->notify(self::CHANNEL, $message);
    }

    private function role(): ?string
    {
        $id = trim($this->roleId);

        return preg_match('/^\d{5,25}$/', $id) ? $id : null;
    }

    private static function color(string $rarity): int
    {
        return match ($rarity) {
            V::LEGENDAIRE => DiscordPublisher::GOLD,
            V::EPIQUE => self::PURPLE,
            default => DiscordPublisher::BLUE,
        };
    }

    private static function duration(int $ms): string
    {
        $s = intdiv($ms + 500, 1000);

        return $s >= 60 ? sprintf('%d min %02d s', intdiv($s, 60), $s % 60) : sprintf('%d s', $s);
    }

    private static function number(int $n): string
    {
        return number_format($n, 0, ',', "\u{202F}");
    }
}
