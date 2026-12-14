<?php

namespace App\Tests\Entraide;

use App\Entity\User;
use App\Notification\DiscordPublisher;
use App\Tests\Support\HttpRecorder;

/**
 * Le salon #entraide (spec 09, § 6) : une annonce par demande, à la création seulement, sans
 * mention ni ID Discord, et jamais pour une demande annulée (offer-passage qui échoue).
 */
class EntraideDiscordTest extends EntraideTestCase
{
    private const DISCORD_ID = '412345678901234567';

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        HttpRecorder::reset();
        $this->author = $this->member('Siisko')->setDiscordId(self::DISCORD_ID)->setDiscordInGuild(true);
        $this->em->flush();
    }

    private function posts(): array
    {
        return HttpRecorder::sentTo('/webhook/entraide');
    }

    public function testANewRequestIsAnnouncedOnceWithoutMention(): void
    {
        $request = $this->datedRequest($this->author, '2026-12-18 21:00', [
            'achievementIds' => [self::SUCCES_VORTEX], 'tags' => ['SUCCES', 'MEME_NIVEAU'], 'minLevel' => 190, 'acceptance' => 'MANUELLE',
            'description' => 'Le Trio de Vortex, il me le faut !',
        ]);

        $this->assertCount(1, $this->posts());
        $message = $this->posts()[0];
        $embed = $message['embeds'][0];
        $this->assertSame('help_request_created', $message['event']);
        $this->assertArrayNotHasKey('content', $message, 'Aucune mention : pas de texte hors de l\'embed.');
        $this->assertSame(['name' => 'Siisko cherche de l\'aide'], $embed['author']);
        $this->assertSame('DONJON · Œil de Vortex', $embed['title']);
        $this->assertSame('https://erebor-dofus.fr/entraide/demandes/' . $request->getId(), $embed['url']);
        $this->assertSame('Le Trio de Vortex, il me le faut !', $embed['description']);
        $this->assertSame([
            ['name' => 'Quand', 'value' => 'Vendredi 18 déc. · 21 h', 'inline' => true],
            ['name' => 'Places', 'value' => '3 places · niveau 190 minimum · le demandeur choisit', 'inline' => true],
            ['name' => 'Étiquettes', 'value' => 'Succès, Groupe de même niveau', 'inline' => false],
            ['name' => 'Succès', 'value' => 'Trio', 'inline' => false],
        ], $embed['fields']);
        $this->assertSame(['url' => 'https://erebor-dofus.fr/img/donjons/3000.png'], $embed['thumbnail']);
        $this->assertSame(DiscordPublisher::GOLD, $embed['color']);
        $this->assertSame('Erebor · Entraide', $embed['footer']['text']);
        $this->assertSame($request->getId(), $message['data']['requestId']);

        $raw = json_encode($message);
        $this->assertStringNotContainsString(self::DISCORD_ID, $raw);
        $this->assertStringNotContainsString('@everyone', $raw);
        $this->assertStringNotContainsString('<@', $raw);
        $this->assertNotNull($this->reload($request)->getDiscordPostedAt());

        // Rien d'autre dans le salon : ni modification, ni inscription, ni complète, ni close.
        $this->service->update($request->getId(), $this->author, ['slots' => 1]);
        $bob = $this->member('Bob');
        $this->service->join($request->getId(), $bob, []);
        $this->service->decide($request->getId(), $this->author, $bob->getId(), 'accept');
        $this->service->close($request->getId(), $this->author);
        $this->assertCount(1, $this->posts());
    }

    public function testJobRequestAndEmptyDescription(): void
    {
        $this->service->create($this->author, [
            'type' => 'METIER', 'jobId' => self::COSTUMAGE, 'jobMinLevel' => 160, 'tags' => ['CRAFT'],
            'slots' => 1, 'minLevel' => 0, 'acceptance' => 'AUTO', 'when' => 'ASAP',
        ]);

        $embed = $this->posts()[0]['embeds'][0];
        $this->assertSame('MÉTIER · Costumage 160 et plus', $embed['title']);
        $this->assertSame('Pas de description.', $embed['description']);
        $this->assertSame(['Quand', 'Places', 'Étiquettes'], array_column($embed['fields'], 'name'));
        $this->assertSame('Dès que possible', $embed['fields'][0]['value']);
        $this->assertSame('1 place · premiers inscrits', $embed['fields'][1]['value']);
        $this->assertSame(['url' => 'https://erebor-dofus.fr/img/metiers/27.png'], $embed['thumbnail']);
    }

    public function testOfferPassageIsAnnouncedAfterItsInvitationsOnly(): void
    {
        $carol = $this->member('Carol');
        $this->expectEntraideError('not_found', fn () => $this->service->offerPassage($this->author, self::VORTEX, [$carol->getId(), 999999]));
        $this->assertSame([], $this->posts(), 'Demande annulée : pas d\'annonce.');
        $this->assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM help_request'));

        $this->service->offerPassage($this->author, self::VORTEX, [$carol->getId()]);
        $this->assertCount(1, $this->posts());
        $this->assertSame('1 place · le demandeur choisit', $this->posts()[0]['embeds'][0]['fields'][1]['value']);
    }

    public function testAnUnreachableN8nNeverBreaksTheCreation(): void
    {
        HttpRecorder::$status = 500;
        $request = $this->dungeonRequest($this->author);
        $this->assertNotNull($request->getId());
        $this->assertCount(1, $this->posts());
    }
}
