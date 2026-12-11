<?php

namespace App\Member;

/**
 * Une demande refusée par le service du profil d'entraide, avec son code HTTP et un message
 * en français à afficher tel quel (400 : saisie invalide, 403 : pas à toi, 404 : introuvable).
 */
final class HelpProfileError extends \RuntimeException
{
    public function __construct(string $message, private int $status = 400)
    {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }

    public static function invalid(string $message): self
    {
        return new self($message, 400);
    }

    public static function forbidden(string $message = 'Ce personnage n\'est pas le tien.'): self
    {
        return new self($message, 403);
    }

    public static function notFound(string $message): self
    {
        return new self($message, 404);
    }
}
