<?php

namespace App\Tests\Taverne;

use App\Entity\User;
use App\Notification\DiscordPublisher;
use App\Notification\TaverneNotifier;
use App\Service\NotificationService;
use App\Taverne\Reward\RewardAnnouncer;
use App\Taverne\Reward\RewardCatalog;
use App\Taverne\Reward\RewardService;
use App\Taverne\TaverneDigest;
use App\Taverne\TaverneMidnight;
use App\Taverne\TaverneVocabulary as V;
use App\Tests\Support\HttpRecorder;

/**
 * La Taverne sur Discord et dans la cloche (spec 10, § 9 et § 12 « Discord ») : chaque message
 * une fois, forme enregistrée, mention du rôle seulement à l'ouverture, pseudos masqués respectés,
 * récompenses Rares ou plus rares seulement ; l'ornement en PNG, public et sans donnée de membre.
 */
class TaverneDiscordTest extends TaverneTestCase
{
    private const ROLE_ID = '123456789012345678';

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->rewards()->takeUnannounced();
    }

    private function posts(): array
    {
        return HttpRecorder::sentTo('/webhook/taverne');
    }

    private function rewards(): RewardService
    {
        return static::getContainer()->get(RewardService::class);
    }

    private function announcer(): RewardAnnouncer
    {
        return static::getContainer()->get(RewardAnnouncer::class);
    }

    private function midnight(): TaverneMidnight
    {
        return static::getContainer()->get(TaverneMidnight::class);
    }

    /** Une récompense du catalogue qui répond au filtre. */
    private static function code(callable $filter): string
    {
        foreach (RewardCatalog::all() as $code => $r) {
            if ($filter($r)) {
                return $code;
            }
        }
        self::fail('aucune récompense de ce genre dans le catalogue');
    }

    private function bells(User $user): array
    {
        return array_map(
            fn (array $r) => ['link' => $r['link'], 'payload' => json_decode($r['payload'], true)],
            $this->db->fetchAllAssociative("SELECT link, payload FROM member_notification WHERE user_id = ? AND type = 'REWARD' ORDER BY id", [$user->getId()]),
        );
    }

    private function hide(User $user): void
    {
        $this->db->executeStatement('INSERT INTO member_appearance (user_id, ladder_hidden, favorites, updated_at) VALUES (?, true, \'[]\', now())', [$user->getId()]);
    }

    // ── récompenses ─────────────────────────────────────────────────────────

    public function testARareRewardRingsTheBellAndPostsOnceACommonOneDoesNot(): void
    {
        $user = $this->member('Mirelune');
        $common = self::code(fn ($r) => $r['rarity'] === V::COMMUN && !$r['hidden']);
        $rare = self::code(fn ($r) => $r['series'] === RewardCatalog::SCORE && $r['rarity'] !== V::COMMUN && $r['asset'] !== null);
        $catalog = RewardCatalog::all()[$rare];

        $this->rewards()->grant($user->getId(), $common);
        $this->assertSame(0, $this->announcer()->flush(), 'une Commune : ni cloche ni message');
        $this->assertSame([], $this->posts());
        $this->assertSame([], $this->bells($user));

        $this->rewards()->grant($user->getId(), $rare);
        $this->assertSame(1, $this->announcer()->flush());
        $this->assertSame(0, $this->announcer()->flush(), 'annoncée une seule fois');

        $this->assertCount(1, $this->posts());
        $message = $this->posts()[0];
        $embed = $message['embeds'][0];
        $this->assertSame('taverne_reward', $message['event']);
        $this->assertSame('Bravo Mirelune : ' . $catalog['m'], $embed['title']);
        $this->assertStringStartsWith(sprintf('%s de Renommée des jeux. Obtenu par ', number_format($catalog['condition']['min'], 0, ',', "\u{202F}")), $embed['description']);
        $this->assertStringContainsString('de la guilde.', $embed['description']);
        $this->assertSame(sprintf('https://api.erebor-dofus.fr/taverne/ornaments/%d.png', $catalog['asset']), $embed['thumbnail']['url']);
        $this->assertSame('https://erebor-dofus.fr/taverne/apparence', $embed['url']);
        $this->assertSame('Erebor · La Taverne', $embed['footer']['text']);
        $this->assertSame(['parse' => []], $message['allowed_mentions']);
        $this->assertArrayNotHasKey('content', $message);

        $bells = $this->bells($user);
        $this->assertCount(1, $bells);
        $this->assertSame('/taverne/apparence', $bells[0]['link']);
        $this->assertSame(sprintf('Nouvelle récompense : « %s » (%s)', $catalog['m'], V::RARITY_LABELS[$catalog['rarity']]), $bells[0]['payload']['text']);
        $this->assertSame([$rare], $bells[0]['payload']['rewards']);
    }

    public function testHiddenPseudoHiddenFeatAndFeminineTitle(): void
    {
        $user = $this->member('Discrete');
        $this->hide($user);
        $feat = self::code(fn ($r) => $r['hidden'] && V::isRareOrMore($r['rarity']));
        $this->rewards()->grant($user->getId(), $feat);
        $this->announcer()->flush();

        $embed = $this->posts()[0]['embeds'][0];
        $this->assertSame('Bravo Un membre d\'Erebor : un haut fait caché', $embed['title']);
        $this->assertArrayNotHasKey('thumbnail', $embed, 'un haut fait caché ne montre pas son ornement');
        $raw = json_encode($this->posts());
        $this->assertStringNotContainsString('Discrete', $raw);
        $this->assertStringNotContainsString(RewardCatalog::all()[$feat]['m'], $raw);
        $this->assertStringContainsString(RewardCatalog::all()[$feat]['m'], $this->bells($user)[0]['payload']['text'], 'la cloche, elle, le nomme à son détenteur');

        HttpRecorder::reset();
        $helper = $this->member('Aidante');
        $this->db->executeStatement('INSERT INTO member_appearance (user_id, title_gender, favorites, updated_at) VALUES (?, \'F\', \'[]\', now())', [$helper->getId()]);
        $code = self::code(fn ($r) => $r['series'] === RewardCatalog::ENTRAIDE && $r['f'] !== null && $r['f'] !== $r['m'] && V::isRareOrMore($r['rarity']));
        $this->rewards()->grant($helper->getId(), $code);
        $this->announcer()->flush();
        $this->assertSame('Bravo Aidante : ' . RewardCatalog::all()[$code]['f'], $this->posts()[0]['embeds'][0]['title']);
    }

    public function testManyRewardsAtOnceMakeOneMessageAndOneBellPerMember(): void
    {
        $rares = array_keys(array_filter(RewardCatalog::all(), fn ($r) => V::isRareOrMore($r['rarity']) && !$r['hidden'] && !$r['seasonal']));
        $a = $this->member('Alpha');
        $b = $this->member('Beta');
        foreach (array_slice($rares, 0, 3) as $code) {
            $this->rewards()->grant($a->getId(), $code);
        }
        $this->rewards()->grant($b->getId(), $rares[0]);
        $this->assertSame(4, $this->announcer()->flush());

        $this->assertCount(1, $this->posts(), 'à partir de ' . TaverneNotifier::GROUP_FROM . ' : un seul message');
        $embed = $this->posts()[0]['embeds'][0];
        $this->assertSame('taverne_rewards', $this->posts()[0]['event']);
        $this->assertSame('4 récompenses rares', $embed['title']);
        $this->assertCount(4, explode("\n", $embed['description']));
        $this->assertCount(1, $this->bells($a));
        $this->assertStringStartsWith('3 nouvelles récompenses : « ', $this->bells($a)[0]['payload']['text']);
        $this->assertCount(1, $this->bells($b));
    }

    public function testSeasonRewardsLeaveDiscordToThePodiumAndTheBellToTheClosing(): void
    {
        $user = $this->member('Championne');
        $this->rewards()->grant($user->getId(), 'GARG_1', '2026-11');
        $this->assertSame(1, $this->announcer()->flush());
        $this->assertSame([], $this->posts());
        $this->assertCount(0, $this->bells($user), 'la cloche des champions part de la clôture du mois (spec 10.1, § 11)');
    }

    public function testARolledBackRewardIsNotAnnounced(): void
    {
        $user = $this->member('Malchance');
        $code = self::code(fn ($r) => V::isRareOrMore($r['rarity']) && !$r['hidden'] && !$r['seasonal']);
        $this->db->beginTransaction();
        $this->rewards()->grant($user->getId(), $code);
        $this->db->rollBack();
        $this->assertSame(0, $this->announcer()->flush());
        $this->assertSame([], $this->posts());
        $this->assertSame([], $this->bells($user));
    }

    public function testRewardsOfARequestAreAnnouncedOnceTheResponseIsSent(): void
    {
        $user = $this->member('Joueuse');
        $code = self::code(fn ($r) => V::isRareOrMore($r['rarity']) && !$r['hidden'] && !$r['seasonal']);
        $this->rewards()->grant($user->getId(), $code);
        $this->requestAs($user, 'GET', '/taverne/today');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->bells($user), 'kernel.terminate vide le tampon');
        $this->assertCount(1, $this->posts());
    }

    public function testFailingWebhookNeverBreaksTheAnnouncement(): void
    {
        HttpRecorder::$status = 500;
        $user = $this->member('Tenace');
        $this->rewards()->grant($user->getId(), self::code(fn ($r) => V::isRareOrMore($r['rarity']) && !$r['hidden'] && !$r['seasonal']));
        $this->assertSame(1, $this->announcer()->flush());
        $this->assertCount(1, $this->bells($user));
    }

    // ── minuit : récap, ouverture, podium ───────────────────────────────────

    public function testMidnightSendsTheRecapThenTheOpeningOnceAndWithoutMentionByDefault(): void
    {
        $this->monster(5001, 'Kimbo', V::MONSTER_BOSS);
        $fast = $this->member('Rapide');
        $slow = $this->member('Lente');
        $hidden = $this->member('Masque');
        $this->hide($hidden);
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 5001, '2026-12-14');
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $slow->getCharacterId(), '2026-12-14', true);
        $this->db->executeStatement('UPDATE taverne_play SET duration_ms = ? WHERE id = ?', [42000, $this->finishedPlay($fast, '2026-12-14', V::DOFUSDLE, V::LEVEL_NORMAL, V::STATUS_WON, 3)]);
        $this->db->executeStatement('UPDATE taverne_play SET duration_ms = ? WHERE id = ?', [90000, $this->finishedPlay($slow, '2026-12-14', V::DOFUSDLE, V::LEVEL_NORMAL, V::STATUS_WON, 2)]);
        $this->db->executeStatement('UPDATE taverne_play SET duration_ms = ? WHERE id = ?', [65000, $this->finishedPlay($hidden, '2026-12-14', V::EREBORDLE, V::LEVEL_NORMAL, V::STATUS_WON, 4)]);
        $this->finishedPlay($fast, '2026-12-14', V::EREBORDLE, V::LEVEL_NORMAL, V::STATUS_LOST, 10);

        // Le 15 décembre à 00 h 02 (heure de Paris).
        $this->moveClockTo('2026-12-14 23:02:00');
        $report = $this->midnight()->run();
        $this->assertSame([TaverneMidnight::RECAP, TaverneMidnight::OPEN], $report['messages']);

        [$recap, $opening] = $this->posts();
        $this->assertSame('taverne_recap', $recap['event']);
        $embed = $recap['embeds'][0];
        $this->assertSame('Le récap du 14 décembre', $embed['title']);
        $this->assertSame('3 membres ont joué.', $embed['description']);
        $this->assertSame('Dofusdle Normal', $embed['fields'][0]['name']);
        $this->assertSame("2 joueurs · 2 trouvés\nLe moins d'essais : **Lente**, 2 essais (1 min 30 s)\nLa réponse : ||Kimbo||", $embed['fields'][0]['value'], 'le moins d\'essais avant le plus rapide');
        $this->assertSame('Erebordle', $embed['fields'][1]['name']);
        $this->assertSame("2 joueurs · 1 trouvé\nLe moins d'essais : **Un membre d'Erebor**, 4 essais (1 min 05 s)\nLa réponse : ||Lente||", $embed['fields'][1]['value']);
        $this->assertStringNotContainsString('Masque', json_encode($recap));

        $this->assertSame('taverne_opening', $opening['event']);
        $this->assertSame('Les jeux du jour sont ouverts', $opening['embeds'][0]['title']);
        $this->assertSame('https://erebor-dofus.fr/taverne', $opening['embeds'][0]['url']);
        $this->assertArrayNotHasKey('content', $opening, 'sans id de rôle configuré : pas de mention');
        $this->assertSame(['parse' => []], $opening['allowed_mentions']);

        // Un second passage cinq minutes plus tard ne renvoie rien.
        $this->moveClockTo('2026-12-14 23:07:00');
        $this->assertSame([], $this->midnight()->run()['messages']);
        $this->assertCount(2, $this->posts());

        foreach ($this->posts() as $message) {
            $raw = json_encode($message);
            $this->assertStringNotContainsString('@everyone', $raw);
            $this->assertStringNotContainsString('@here', $raw);
        }
    }

    /** Le récap et l'ouverture couvrent les 7 jeux du jour (10b, étape 6), pas seulement ceux de la 10a. */
    public function testTheRecapCoversTheGamesOf10b(): void
    {
        $this->monster(5001, 'Kimbo', V::MONSTER_BOSS);
        $player = $this->member('Rapide');
        $this->setPuzzle(V::AVIS, V::LEVEL_NORMAL, 5001, '2026-12-14');
        $this->finishedPlay($player, '2026-12-14', V::AVIS, V::LEVEL_NORMAL, V::STATUS_WON, 2);

        $digest = static::getContainer()->get(TaverneDigest::class);
        $recap = $digest->recap(new \DateTimeImmutable('2026-12-14'));
        $this->assertSame(['Avis de recherche', 1, 1, 'Kimbo'], [$recap['puzzles'][0]['label'], $recap['puzzles'][0]['players'], $recap['puzzles'][0]['found'], $recap['puzzles'][0]['answer']]);
        $this->assertSame([V::AVIS], array_column($digest->opening(new \DateTimeImmutable('2026-12-14'))['games'], 'game'));
    }

    public function testALateMidnightRunNotesTheOpeningWithoutRingingAndSkipsAnEmptyRecap(): void
    {
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, $this->member('Cible')->getCharacterId(), '2026-12-15');
        // Le CronJob reprend à 11 h : ni récap (personne n'a joué la veille) ni ouverture.
        $this->moveClockTo('2026-12-15 10:00:00');
        $this->assertSame([], $this->midnight()->run()['messages']);
        $this->assertSame([], $this->posts());
        $this->assertSame(1, $this->countSql("SELECT count(*) FROM taverne_run WHERE step = 'OPEN' AND day = '2026-12-15'"));
    }

    public function testTheOpeningMentionsOnlyTheConfiguredRole(): void
    {
        $container = static::getContainer();
        $notifier = new TaverneNotifier($container->get(DiscordPublisher::class), $container->get(NotificationService::class), self::ROLE_ID, 'https://api.erebor-dofus.fr');
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_NORMAL, 1, '2026-12-15', true);
        $this->setPuzzle(V::DOFUSDLE, V::LEVEL_EXPERT, 2, '2026-12-15', true);
        $this->setPuzzle(V::EREBORDLE, V::LEVEL_NORMAL, 3, '2026-12-15');
        $notifier->opening($container->get(TaverneDigest::class)->opening(new \DateTimeImmutable('2026-12-15')));

        $message = $this->posts()[0];
        $this->assertSame('<@&' . self::ROLE_ID . '> les énigmes du jour vous attendent.', $message['content']);
        $this->assertSame(['parse' => [], 'roles' => [self::ROLE_ID]], $message['allowed_mentions']);
        $this->assertSame(
            "• **Dofusdle** (Normal et Expert) · Renommée ×2\n• **Erebordle**\n\nAujourd'hui, **Dofusdle** compte double.\n\nUne partie par énigme, jusqu'à minuit.",
            $message['embeds'][0]['description'],
        );
        $this->assertSame(['day' => '2026-12-15', 'games' => [V::DOFUSDLE, V::EREBORDLE], 'x2' => 'Dofusdle', 'link' => 'https://erebor-dofus.fr/taverne'], $message['data']);
    }

    public function testThePodiumOfTheMonthOnTheFirst(): void
    {
        $ledger = static::getContainer()->get(\App\Taverne\Renown\RenownLedger::class);
        $first = $this->member('Premiere');
        $second = $this->member('Second');
        $this->hide($second);
        $helper = $this->member('Aide');
        $ledger->record($first->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 1, 1200, \App\Taverne\ParisDay::parse('2026-12-10'));
        $ledger->record($second->getId(), V::LADDER_GAMES, V::SOURCE_DAILY, 2, 800, \App\Taverne\ParisDay::parse('2026-12-11'));
        $ledger->record($helper->getId(), V::LADDER_HELP, V::SOURCE_OUTING, 3, 60, \App\Taverne\ParisDay::parse('2026-12-12'));

        // Le 1er janvier 2027 à 00 h 01 (heure de Paris).
        $this->moveClockTo('2026-12-31 23:01:00');
        $report = $this->midnight()->run();
        $this->assertContains(TaverneMidnight::PODIUM, $report['messages']);

        $podium = array_values(array_filter($this->posts(), fn ($m) => $m['event'] === 'taverne_podium'));
        $this->assertCount(1, $podium);
        $embed = $podium[0]['embeds'][0];
        $this->assertSame('Le podium de décembre 2026', $embed['title']);
        $this->assertSame([
            ['name' => 'Les jeux', 'value' => "🥇 **Premiere** · 1\u{202F}200\n🥈 **Un membre d'Erebor** · 800", 'inline' => false],
            ['name' => 'L\'entraide', 'value' => '🥇 **Aide** · 60', 'inline' => false],
        ], $embed['fields']);
        $this->assertSame([], array_values(array_filter($this->posts(), fn ($m) => $m['event'] === 'taverne_reward')), 'Gargandyas : annoncé par le podium seulement');
        $champion = $this->db->fetchAllAssociative("SELECT payload FROM member_notification WHERE user_id = ? AND type = 'CHAMPION'", [$first->getId()]);
        $this->assertCount(1, $champion, 'mais la cloche sonne pour le gagnant');
        // « 1ᵉʳ » ou « 1ʳᵉ » selon le sexe affiché du principal.
        $this->assertMatchesRegularExpression('/^Tu finis 1(ᵉʳ|ʳᵉ) de l\'Ascension en décembre : l\'ornement Gargandyas #1 et la couronne sont à toi jusqu\'au 31 janvier\.$/u', json_decode($champion[0]['payload'], true)['text']);
        $this->assertSame([], $this->bells($first), 'pas de seconde cloche générique');

        $this->moveClockTo('2026-12-31 23:06:00');
        $this->midnight()->run();
        $this->assertCount(1, array_filter($this->posts(), fn ($m) => $m['event'] === 'taverne_podium'), 'une fois');
    }

    // ── l'ornement en PNG ───────────────────────────────────────────────────

    public function testTheOrnamentImageIsPublicAndOnlyForRewardOrnaments(): void
    {
        $this->client->request('GET', '/taverne/ornaments/170.png');
        $this->assertResponseIsSuccessful();
        $this->assertSame('image/png', $this->client->getResponse()->headers->get('Content-Type'));
        $file = $this->client->getResponse()->getFile();
        $size = getimagesize($file->getPathname());
        $this->assertSame(IMAGETYPE_PNG, $size[2]);
        $this->assertGreaterThan(40, $size[0], 'la plaque et ses pièces');

        $this->client->request('GET', '/taverne/ornaments/1.png');
        $this->assertResponseStatusCodeSame(404, 'un ornement hors du catalogue des récompenses');
        $this->client->request('GET', '/taverne/today');
        $this->assertResponseStatusCodeSame(401, 'le reste de la Taverne demande un compte');
    }
}
