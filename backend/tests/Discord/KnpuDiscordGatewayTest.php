<?php

namespace App\Tests\Discord;

use App\Discord\KnpuDiscordGateway;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Lot 16 : ce qu'on retient de la fiche d'un joueur sur le serveur Discord. */
class KnpuDiscordGatewayTest extends TestCase
{
    private const GUILD = '821401499653374012';
    private const MEMBER = '821442521334939678';
    private const FRIEND = '821457248969556029';

    /** @dataProvider answers */
    public function testRoles(MockResponse $response, array $expected, string $guild = self::GUILD, string $member = self::MEMBER): void
    {
        $gateway = new KnpuDiscordGateway(
            $this->createMock(ClientRegistry::class),
            new MockHttpClient($response, 'https://discord.test/'),
            new NullLogger(),
            'id',
            'secret',
            $guild,
            $member,
            self::FRIEND,
        );
        $read = new \ReflectionMethod($gateway, 'membership');
        $this->assertSame($expected, array_values($read->invoke($gateway, 'jeton')));
    }

    public static function answers(): iterable
    {
        $with = static fn (string ...$roles) => new MockResponse(json_encode(['roles' => $roles, 'nick' => 'x']));
        yield 'membre' => [$with('111111111111111111', self::MEMBER), [true, true, false]];
        yield 'ancien' => [$with(self::FRIEND), [true, false, true]];
        yield 'sans rôle' => [$with(), [true, false, false]];
        yield 'hors du serveur' => [new MockResponse('{}', ['http_code' => 404]), [false, false, false]];
        yield 'Discord en panne' => [new MockResponse('', ['http_code' => 503]), [null, null, null]];
        yield 'réponse illisible' => [new MockResponse('pas du JSON'), [null, null, null]];
        yield 'serveur non configuré' => [$with(self::MEMBER), [null, null, null], ''];
        yield 'rôle non configuré' => [$with(self::FRIEND), [true, null, true], self::GUILD, ''];
    }
}
