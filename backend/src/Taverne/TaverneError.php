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

    public static function invalid(string $message): self
    {
        return new self('invalid', $message, 400);
    }

    public static function unknownGame(): self
    {
        return new self('unknown_game', 'Ce jeu n\'existe pas (encore).', 404);
    }
}
