<?php

namespace App\Events;

/**
 * Un refus du service des événements : un code stable pour le front, un message en français à
 * afficher tel quel et le statut HTTP. Réponse JSON : { "error": code, "message": texte }.
 */
final class EventError extends \RuntimeException
{
    public function __construct(private string $errorCode, string $message, private int $status)
    {
        parent::__construct($message);
    }

    public function code(): string { return $this->errorCode; }
    public function status(): int { return $this->status; }

    /** @return array{error: string, message: string} */
    public function toArray(): array
    {
        return ['error' => $this->errorCode, 'message' => $this->getMessage()];
    }

    public static function invalid(string $message): self { return new self('invalid', $message, 400); }
    public static function notFound(string $message = 'Événement introuvable.'): self { return new self('not_found', $message, 404); }
    public static function forbidden(string $message): self { return new self('forbidden', $message, 403); }
    public static function conflict(string $code, string $message): self { return new self($code, $message, 409); }
    public static function refused(string $code, string $message): self { return new self($code, $message, 422); }
    public static function tooMany(string $message): self { return new self('too_many', $message, 429); }
    public static function noCharacter(): self
    {
        return new self('no_character', 'Relie d\'abord ton personnage principal actif à ton compte.', 403);
    }
}
