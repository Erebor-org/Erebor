<?php

namespace App\Tests\Ghost;

use App\Entity\Characters;
use App\Entity\GhostRound;
use App\Entity\User;
use App\Ghost\GhostRules;
use App\Tests\DatabaseTestCase;
use App\Tests\Support\HttpRecorder;

/**
 * Notifications Discord du vote fantômes (webhook n8n « ghost »), sans appel réseau réel.
 */
class GhostNotificationsTest extends DatabaseTestCase
{
    private const REASON = 'Absent des sorties depuis trois semaines';

    private User $owner;
    /** @var list<User> 4 leads + le Meneur = 5 votants → seuil = 3 */
    private array $leads = [];
    private Characters $ghost;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->ghost = $this->makeCharacter('Fantome', $this->makeRank('Néophyte', 1), '-200 days');
        $this->em->flush();
        $meneuse = $this->makeCharacter('Meneuse', $this->makeRank('Vieux roi', null, true, true), '-900 days');
        $this->em->flush(); // l'identifiant du personnage doit exister avant de le lier au compte
        $this->owner = $this->makeUser('meneur', ['ROLE_OWNERS'], $meneuse);
        for ($i = 1; $i <= 4; $i++) {
            $this->leads[] = $this->makeUser("lead$i", ['ROLE_ADMIN']);
        }
        $this->em->flush();
    }

    private function vote(User $who, string $reason = self::REASON): void
    {
        $this->requestAs($who, 'POST', "/ghost/characters/{$this->ghost->getId()}/vote", ['reason' => $reason]);
        $this->assertResponseIsSuccessful();
    }

    private function ghostMessages(): array
    {
        return HttpRecorder::sentTo('/webhook/ghost');
    }

    public function testVoteThenThresholdReachedSendsOneMessageEach(): void
    {
        $this->vote($this->leads[0]);
        $this->vote($this->leads[0], 'Je précise : aussi absent sur Discord'); // modification : pas de renotification
        $this->vote($this->leads[1]);
        $this->vote($this->leads[2]); // 3 sur 3 → retenu

        $events = array_column($this->ghostMessages(), 'event');
        $this->assertSame(['ghost_vote', 'ghost_vote', 'ghost_retained'], $events);

        $first = $this->ghostMessages()[0];
        $this->assertSame('👻 Fantome signalé comme inactif', $first['embeds'][0]['title']);
        $this->assertStringContainsString('**lead1**', $first['embeds'][0]['description']);
        $this->assertStringContainsString(self::REASON, $first['embeds'][0]['description']);
        $this->assertSame('1 signalement sur 3 nécessaires', $first['embeds'][0]['fields'][0]['value']);
        $this->assertSame(['retained' => 1, 'threshold' => 3, 'reached' => false], array_intersect_key($first['data'], array_flip(['retained', 'threshold', 'reached'])));

        $retained = $this->ghostMessages()[2];
        $this->assertSame('🚨 Fantome est retenu comme inactif', $retained['embeds'][0]['title']);
        $this->assertTrue($retained['data']['reached']);
    }

    public function testRepliesAndSeenActiveAreNotified(): void
    {
        $this->vote($this->leads[0]);
        $this->vote($this->leads[1]);
        $this->vote($this->leads[2]);
        HttpRecorder::reset();

        $this->requestAs($this->leads[3], 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Je lui écris ce soir']);
        $this->requestAs($this->owner, 'POST', "/ghost/characters/{$this->ghost->getId()}/comments", ['body' => 'Croisé hier en donjon', 'kind' => 'seen_active']);

        [$reply, $seen] = $this->ghostMessages();
        $this->assertSame('ghost_reply', $reply['event']);
        $this->assertSame('💬 Nouvelle réponse à propos de Fantome', $reply['embeds'][0]['title']);
        $this->assertSame('ghost_seen_active', $seen['event']);
        $this->assertStringContainsString('**Meneuse**', $seen['embeds'][0]['description'], 'pseudo du personnage plutôt que le login');
        $this->assertStringContainsString("il n'est plus retenu", $seen['embeds'][0]['description']);
        $this->assertSame(2, $seen['data']['retained']);
    }

    public function testRemovingAVoteOrAMessageSendsNothing(): void
    {
        $this->vote($this->leads[0]);
        HttpRecorder::reset();

        $this->requestAs($this->leads[0], 'DELETE', "/ghost/characters/{$this->ghost->getId()}/vote");

        $this->assertSame([], $this->ghostMessages());
    }

    public function testManualAndAutomaticClosingAreNotified(): void
    {
        foreach (array_slice($this->leads, 0, 3) as $lead) {
            $this->vote($lead);
        }
        HttpRecorder::reset();

        $this->requestAs($this->owner, 'POST', '/ghost/close');

        $closed = $this->ghostMessages()[0];
        $this->assertSame('ghost_round_closed', $closed['event']);
        $this->assertSame(['Fantome'], $closed['data']['retained']);
        $this->assertFalse($closed['data']['automatic']);
        $this->assertStringContainsString('Clôturée par Meneuse', $closed['embeds'][0]['footer']['text']);

        // Au changement de mois, la manche se clôt toute seule… et le dit sur Discord.
        HttpRecorder::reset();
        $this->em->getConnection()->executeStatement("UPDATE ghost_round SET opened_at = '2020-01-01' WHERE closed_at IS NULL");
        // La manche modifiée en SQL ne doit pas venir du cache de l'EntityManager du conteneur courant
        // (les requêtes HTTP précédentes ont redémarré le noyau).
        static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class)->clear();
        static::getContainer()->get(GhostRules::class)->currentRound(new \DateTimeImmutable());

        $auto = $this->ghostMessages()[0];
        $this->assertTrue($auto['data']['automatic']);
        $this->assertSame('📋 Manche de janvier 2020 terminée', $auto['embeds'][0]['title']);
        $this->assertStringContainsString('Clôturée automatiquement', $auto['embeds'][0]['footer']['text']);
    }

    public function testAnN8nOutageNeverBreaksTheVote(): void
    {
        HttpRecorder::$status = 500;

        $this->vote($this->leads[0]);

        $this->assertCount(1, $this->ghostMessages());
        $this->assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM ghost_vote'));
    }

    public function testMessagesLinkToTheGhostPageWithAValidUrl(): void
    {
        $this->vote($this->leads[0]);
        $message = $this->ghostMessages()[0];

        $this->assertSame('https://erebor-dofus.fr/fantomes', $message['embeds'][0]['url']);
        $this->assertSame('https://erebor-dofus.fr/fantomes', $message['data']['link']);
    }

    /** @dataProvider invalidSiteUrls */
    public function testInvalidSiteUrlIsNeverSentToDiscord(string $siteUrl): void
    {
        $notifier = new \App\Ghost\GhostNotifier(new \App\Notification\DiscordPublisher(
            static::getContainer()->get(\App\Service\NotificationService::class),
            new \App\Notification\SiteLinks($siteUrl)
        ));
        $notifier->roundClosed(['id' => 1, 'openedAt' => '2026-11-01', 'nomineeCount' => 0, 'reachedThreshold' => []], [], null);

        $message = $this->ghostMessages()[0];
        $this->assertArrayNotHasKey('url', $message['embeds'][0]);
        $this->assertNull($message['data']['link']);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidSiteUrls(): iterable
    {
        yield 'regex CORS' => ['^http://localhost:5173'];
        yield 'vide' => [''];
        yield 'sans protocole' => ['erebor-dofus.fr'];
    }
}
