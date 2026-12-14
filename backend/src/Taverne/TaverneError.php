<?php

namespace App\Taverne;

/**
 * Un refus de la Taverne, avec le code et le message renvoyés au navigateur
 * (`{ "error": code, "message": texte }`, spec 10, § 8) et le statut HTTP.
 */
final class TaverneError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status = 400)
    {
        parent::__construct($message);
    }

    public static function notFound(string $message = 'Énigme introuvable.'): self
    {
        return new self('not_found', $message, 404);
    }

    public static function finished(): self
    {
        return new self('finished', 'Ta partie du jour est déjà finie.', 409);
    }

    public static function noMoreHints(): self
    {
        return new self('no_more_hints', 'Tous les indices sont déjà donnés.', 409);
    }

    public static function hintLocked(int $after): self
    {
        return new self('hint_locked', sprintf('Cet indice s\'ouvre après %d essais ratés.', $after), 409);
    }

    public static function invalid(string $message): self
    {
        return new self('invalid', $message, 400);
    }

    public static function inactive(): self
    {
        return new self('inactive', 'La Taverne est réservée aux membres actifs de la guilde.', 403);
    }

    public static function forbidden(string $message = 'Action non autorisée.'): self
    {
        return new self('forbidden', $message, 403);
    }

    public static function tooFast(): self
    {
        return new self('too_many_requests', 'Doucement : trop d\'essais en une minute.', 429);
    }

    public static function expired(): self
    {
        return new self('expired', 'Le temps de la partie est écoulé.', 409);
    }

    /** @return array{error: string, message: string} */
    public function toArray(): array
    {
        return ['error' => $this->error, 'message' => $this->getMessage()];
    }

    public static function unknownGame(): self
    {
        return new self('unknown_game', 'Ce jeu n\'existe pas (encore).', 404);
    }
}
