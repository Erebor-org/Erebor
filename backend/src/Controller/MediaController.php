<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Les images envoyées (spec 12, § 11), publiques sous une empreinte sha256 impossible à deviner
 * (décision du 16 décembre 2026 : « le plus opti ») : sans jeton, donc dans une balise <img> et
 * dans les vignettes Discord, et gardées un an par les navigateurs (elles ne changent jamais).
 * Seul le WebP réencodé est servi, jamais le fichier envoyé.
 */
final class MediaController
{
    public function __construct(private readonly Connection $db)
    {
    }

    #[Route('/media/{hash}.webp', name: 'media_full', methods: ['GET', 'HEAD'], requirements: ['hash' => '[0-9a-f]{64}'])]
    public function full(string $hash, Request $request): Response
    {
        return $this->serve($hash, 'data', '"' . $hash . '"', $request);
    }

    #[Route('/media/{hash}-480.webp', name: 'media_thumb', methods: ['GET', 'HEAD'], requirements: ['hash' => '[0-9a-f]{64}'], priority: 1)]
    public function thumb(string $hash, Request $request): Response
    {
        return $this->serve($hash, 'thumb', '"' . $hash . '-480"', $request);
    }

    private function serve(string $hash, string $column, string $etag, Request $request): Response
    {
        $response = new Response();
        $response->setPublic();
        $response->setMaxAge(31_536_000);
        $response->headers->addCacheControlDirective('immutable');
        $response->setEtag(trim($etag, '"'));
        $response->headers->set('Content-Type', 'image/webp');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");

        $exists = (bool) $this->db->fetchOne('SELECT 1 FROM media WHERE hash = :h', ['h' => $hash]);
        if (!$exists) {
            return new Response('', Response::HTTP_NOT_FOUND, ['Cache-Control' => 'no-store']);
        }
        if ($response->isNotModified($request)) {
            return $response;
        }
        $data = $this->db->fetchOne(sprintf('SELECT %s FROM media WHERE hash = :h', $column === 'thumb' ? 'thumb' : 'data'), ['h' => $hash], ['h' => ParameterType::STRING]);
        $response->setContent(is_resource($data) ? (string) stream_get_contents($data) : (string) $data);

        return $response;
    }
}
