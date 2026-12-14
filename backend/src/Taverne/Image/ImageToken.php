<?php

namespace App\Taverne\Image;

use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Le jeton d'une image préparée par le serveur (spec 10, § 8 ; plan, § 3.4) : signé (HMAC avec le
 * secret de l'application), lié au membre, à la partie, au type d'image et à la manche (course
 * libre), valable 10 minutes. Il ne contient rien de la réponse : ni id de monstre, ni fichier.
 */
final class ImageToken
{
    public const TTL = 600;

    public function __construct(
        #[Autowire('%kernel.secret%')] private readonly string $secret,
        private readonly ClockInterface $clock,
    ) {
    }

    public function sign(int $userId, int $playId, string $kind, int $round = 0): string
    {
        $payload = self::b64(json_encode(['u' => $userId, 'p' => $playId, 'k' => $kind, 'r' => $round, 'e' => $this->clock->now()->getTimestamp() + self::TTL]));

        return $payload . '.' . self::b64(hash_hmac('sha256', $payload, $this->secret, true));
    }

    /** @return array{playId: int, kind: string, round: int}|null null si le jeton est faux, expiré ou d'un autre membre */
    public function verify(string $token, int $userId): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2 || !hash_equals(self::b64(hash_hmac('sha256', $parts[0], $this->secret, true)), $parts[1])) {
            return null;
        }
        $data = json_decode((string) base64_decode(strtr($parts[0], '-_', '+/'), true), true);
        if (!is_array($data) || ($data['u'] ?? null) !== $userId || ($data['e'] ?? 0) < $this->clock->now()->getTimestamp()) {
            return null;
        }

        return ['playId' => (int) $data['p'], 'kind' => (string) $data['k'], 'round' => (int) $data['r']];
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
