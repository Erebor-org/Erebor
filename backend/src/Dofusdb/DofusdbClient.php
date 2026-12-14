<?php

namespace App\Dofusdb;

use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lecture de l'API publique https://api.dofusdb.fr, utilisée seulement par `app:dofusdb:sync`
 * (le site ne l'appelle jamais pendant la navigation).
 *
 * - toujours `lang=fr` ;
 * - pagination par `$limit=50&$skip=…` (la limite par défaut de l'API est 10) ;
 * - lectures par lots d'id : `id[$in][]=…`, 50 par appel, avec `$select[]` pour ne recevoir
 *   que les champs utiles ;
 * - un délai court entre deux appels, et jusqu'à 3 essais sur 429 ou 5xx.
 *
 * Le User-Agent qui nomme le site est posé sur le client à portée `dofusdb.client`
 * (config/packages/framework.yaml).
 */
class DofusdbClient
{
    public const PAGE = 50;
    private const ATTEMPTS = 3;

    private ?float $lastCallAt = null;

    public function __construct(
        private HttpClientInterface $dofusdbClient,
        private int $delayMs = 250,
    ) {
    }

    /**
     * Toutes les entrées d'une ressource paginée (`/jobs`, `/dungeons`…), dans l'ordre de l'API.
     *
     * @param string[] $fields les champs à lire en plus de `id` (tous si vide) : à donner pour
     *                         les grosses ressources (monstres, objets), sinon chaque page pèse lourd
     *
     * @return array<array<string, mixed>>
     */
    public function all(string $resource, array $fields = []): array
    {
        $items = [];
        $skip = 0;
        $select = $fields === [] ? [] : array_map(fn (string $f) => ['$select[]', $f], array_merge(['id'], $fields));
        $keep = $fields === [] ? null : array_flip(array_map(fn (string $f) => explode('.', $f)[0], array_merge(['id'], $fields)));
        do {
            $page = $this->getJson($resource, array_merge([['$limit', (string) self::PAGE], ['$skip', (string) $skip]], $select));
            $data = $page['data'] ?? [];
            if ($keep !== null) {
                // dofusdb joint parfois des objets entiers malgré $select (recettes) : on ne garde
                // que les champs demandés, page par page, pour tenir en mémoire.
                $data = array_map(fn (array $item) => array_intersect_key($item, $keep), $data);
            }
            $items = array_merge($items, $data);
            $skip += self::PAGE;
            $total = (int) ($page['total'] ?? 0);
        } while ($data !== [] && $skip < $total);

        return $items;
    }

    /**
     * Les entrées d'une ressource par id, indexées par id. Un id inconnu de dofusdb est absent.
     *
     * @param int[]    $ids
     * @param string[] $fields les champs à lire en plus de `id`
     *
     * @return array<int, array<string, mixed>>
     */
    public function byIds(string $resource, array $ids, array $fields): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        sort($ids);
        $out = [];
        foreach (array_chunk($ids, self::PAGE) as $chunk) {
            $query = [['$limit', (string) self::PAGE]];
            foreach ($chunk as $id) {
                $query[] = ['id[$in][]', (string) $id];
            }
            foreach (array_merge(['id'], $fields) as $field) {
                $query[] = ['$select[]', $field];
            }
            foreach ($this->getJson($resource, $query)['data'] ?? [] as $item) {
                $out[(int) $item['id']] = $item;
            }
        }

        return $out;
    }

    /** Le contenu d'une image PNG (`img/jobs/14.png`…), ou null si elle n'existe pas. */
    public function image(string $path): ?string
    {
        $response = $this->request('img/' . ltrim($path, '/'), []);
        if ($response === null) {
            return null;
        }
        $content = $response->getContent(false);

        return str_starts_with($content, "\x89PNG") ? $content : null;
    }

    /** @param array<array{0: string, 1: string}> $query */
    private function getJson(string $resource, array $query): array
    {
        $query[] = ['lang', 'fr'];
        $response = $this->request($resource, $query);
        if ($response === null) {
            throw new \RuntimeException(sprintf('dofusdb : /%s introuvable.', $resource));
        }

        return $response->toArray();
    }

    /** @param array<array{0: string, 1: string}> $query */
    private function request(string $path, array $query): ?\Symfony\Contracts\HttpClient\ResponseInterface
    {
        $url = '/' . ltrim($path, '/');
        if ($query !== []) {
            $url .= '?' . implode('&', array_map(fn (array $p) => rawurlencode($p[0]) . '=' . rawurlencode($p[1]), $query));
        }

        for ($attempt = 1; ; $attempt++) {
            $this->pause();
            try {
                $response = $this->dofusdbClient->request('GET', $url);
                $status = $response->getStatusCode();
            } catch (TransportExceptionInterface $e) {
                if ($attempt >= self::ATTEMPTS) {
                    throw new \RuntimeException(sprintf('dofusdb injoignable (%s) : %s', $url, $e->getMessage()), 0, $e);
                }
                continue;
            }
            if ($status === 404) {
                return null;
            }
            if (($status === 429 || $status >= 500) && $attempt < self::ATTEMPTS) {
                usleep($this->delayMs * 1000 * 4 * $attempt);
                continue;
            }
            if ($status >= 400) {
                throw new \RuntimeException(sprintf('dofusdb a répondu %d pour %s', $status, $url));
            }

            return $response;
        }
    }

    private function pause(): void
    {
        if ($this->delayMs > 0 && $this->lastCallAt !== null) {
            $wait = $this->delayMs / 1000 - (microtime(true) - $this->lastCallAt);
            if ($wait > 0) {
                usleep((int) ($wait * 1_000_000));
            }
        }
        $this->lastCallAt = microtime(true);
    }
}
