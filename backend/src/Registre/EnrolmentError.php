<?php

namespace App\Registre;

/** Une inscription refusée : le corps de la réponse et son code. */
final class EnrolmentError extends \RuntimeException
{
    /** @param array<string, mixed> $body */
    public function __construct(public readonly array $body, public readonly int $status)
    {
        parent::__construct((string) ($body['error'] ?? ''));
    }

    public static function because(string $message, int $status = 400): self
    {
        return new self(['error' => $message], $status);
    }
}
