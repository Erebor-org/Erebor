<?php

namespace App\Tests\Support;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Faux api.dofusdb.fr pour les tests : rejoue tests/Fixtures/dofusdb/ (instantané du
 * 11 décembre 2026). Comprend la pagination (`$limit`, `$skip`), les lots par id (`id[$in][]`)
 * et les images (`/img/…`, réponses PNG factices). `without()` retire une entrée pour simuler
 * sa disparition de dofusdb.
 */
class DofusdbReplay
{
    public const DIR = __DIR__ . '/../Fixtures/dofusdb';

    /** @var array<string, array<int, array<string, mixed>>> ressource => entrées par id */
    private array $data = [];

    /** @var string[] chemins demandés, dans l'ordre */
    public array $calls = [];

    public function __construct()
    {
        $this->data['jobs'] = $this->index(json_decode((string) file_get_contents(self::DIR . '/jobs.raw.json'), true)['data']);
        $this->data['dungeons'] = $this->index(json_decode((string) file_get_contents(self::DIR . '/dungeons.raw.json'), true)['data']);
        foreach (['subareas', 'areas', 'monsters', 'achievements', 'challenges'] as $resource) {
            $this->data[$resource] = $this->index(json_decode((string) file_get_contents(self::DIR . "/$resource.json"), true));
        }
    }

    public function client(): MockHttpClient
    {
        return new MockHttpClient($this, 'https://api.dofusdb.fr');
    }

    public function without(string $resource, int $id): self
    {
        unset($this->data[$resource][$id]);

        return $this;
    }

    /**
     * Remplace (ou ajoute) toutes les entrées d'une ressource : les tests de la Taverne posent
     * ainsi un petit bestiaire écrit à la main.
     *
     * @param array<array<string, mixed>> $items
     */
    public function with(string $resource, array $items): self
    {
        $this->data[$resource] = $this->index($items);

        return $this;
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    public function change(string $resource, int $id, callable $change): self
    {
        $this->data[$resource][$id] = $change($this->data[$resource][$id]);

        return $this;
    }

    public function __invoke(string $method, string $url): MockResponse
    {
        $parts = parse_url($url);
        $path = trim($parts['path'] ?? '', '/');
        $this->calls[] = $path;

        if (str_starts_with($path, 'img/')) {
            return new MockResponse("\x89PNG\r\n\x1a\nfaux-" . basename($path), ['http_code' => 200]);
        }
        if (!isset($this->data[$path])) {
            return new MockResponse('{"message":"Not found"}', ['http_code' => 404]);
        }

        $limit = 10;
        $skip = 0;
        $ids = null;
        foreach (explode('&', $parts['query'] ?? '') as $pair) {
            if ($pair === '') {
                continue;
            }
            [$key, $value] = array_map('rawurldecode', explode('=', $pair, 2) + [1 => '']);
            match ($key) {
                '$limit' => $limit = (int) $value,
                '$skip' => $skip = (int) $value,
                'id[$in][]' => $ids[] = (int) $value,
                default => null,
            };
        }

        $items = array_values($this->data[$path]);
        if ($ids !== null) {
            $items = array_values(array_filter($items, fn (array $i) => in_array((int) $i['id'], $ids, true)));
        }
        $total = count($items);

        return new MockResponse(json_encode([
            'total' => $total,
            'limit' => $limit,
            'skip' => $skip,
            'data' => array_slice($items, $skip, $limit),
        ]), ['http_code' => 200, 'response_headers' => ['content-type' => 'application/json']]);
    }

    /** @return array<int, array<string, mixed>> */
    private function index(array $items): array
    {
        $out = [];
        foreach ($items as $item) {
            $out[(int) $item['id']] = $item;
        }

        return $out;
    }
}
