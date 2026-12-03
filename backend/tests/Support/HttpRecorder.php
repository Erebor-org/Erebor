<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Remplace les appels HTTP sortants en test (webhooks n8n) : enregistre chaque requête et
 * répond 200, ou le code forcé via $status pour simuler une panne.
 */
class HttpRecorder
{
    /** @var list<array{method: string, url: string, json: mixed}> */
    public static array $requests = [];
    public static int $status = 200;

    public static function reset(): void
    {
        self::$requests = [];
        self::$status = 200;
    }

    /** @return list<array> corps JSON envoyés au webhook donné */
    public static function sentTo(string $urlSuffix): array
    {
        return array_values(array_map(
            fn ($r) => $r['json'],
            array_filter(self::$requests, fn ($r) => str_ends_with($r['url'], $urlSuffix))
        ));
    }

    public function __invoke(string $method, string $url, array $options = []): MockResponse
    {
        self::$requests[] = [
            'method' => $method,
            'url' => $url,
            'json' => isset($options['body']) ? json_decode($options['body'], true) : null,
        ];

        return new MockResponse('{}', ['http_code' => self::$status]);
    }
}
