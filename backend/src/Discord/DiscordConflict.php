<?php

namespace App\Discord;

/** Une liaison ou une déliaison refusée (409), avec son message à afficher tel quel. */
final class DiscordConflict extends \RuntimeException
{
    public const TAKEN = 'Ce Discord est déjà pris : il est relié à un autre compte.';
    public const OTHER_DISCORD = 'Ton compte est déjà relié à un autre Discord. Délie-le d\'abord depuis ton profil.';
    public const NO_PASSWORD = 'Ce compte n\'a pas de mot de passe : définis-en un avant de délier Discord, sinon tu ne pourrais plus te connecter.';

    public function __construct(string $message, public readonly string $reason)
    {
        parent::__construct($message);
    }
}
