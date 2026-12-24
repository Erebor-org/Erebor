<?php

namespace App\Member;

/** Lot 16 : une entrée refusée, avec son message à afficher tel quel et un code pour le front. */
final class EntryError extends \RuntimeException
{
    /** Une seule réponse pour « introuvable », « déjà relié », « blacklist » : elle n'apprend rien. */
    public const NOT_FOUND = 'Aucune fiche libre à ce nom. Si c\'est la tienne, écris à la table ronde.';

    /** @param array<string, mixed> $extra */
    private function __construct(string $message, public readonly string $reason, public readonly int $status, public readonly array $extra = [])
    {
        parent::__construct($message);
    }

    public static function notFound(): self
    {
        return new self(self::NOT_FOUND, 'not_found', 404);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 'invalid', 400);
    }

    public static function already(): self
    {
        return new self('Ton compte a déjà un personnage.', 'already', 409);
    }

    public static function inRegistry(): self
    {
        return new self('Ta fiche est au registre : un enrôleur peut la corriger.', 'in_registry', 409);
    }

    public static function pending(): self
    {
        return new self('Tu as déjà une demande en attente : un enrôleur va te répondre.', 'pending', 409);
    }

    /** Le pseudo est pris sur Tylezia ; `inRegistry` : par la guilde, donc « C'est moi » a un sens. */
    public static function pseudoTaken(string $pseudo, bool $inRegistry): self
    {
        return new self(sprintf('Le pseudo « %s » est déjà pris.', $pseudo), 'pseudo_taken', 409, ['pseudo' => $pseudo, 'inRegistry' => $inRegistry]);
    }

    /** Blacklist : refus neutre, sans raison. */
    public static function refused(): self
    {
        return new self('Nous ne pouvons pas ouvrir ce compte. Si tu penses que c\'est une erreur, écris à la table ronde sur notre Discord.', 'refused', 403);
    }

    public static function usernameTaken(): self
    {
        return new self('Cet identifiant est déjà utilisé. Choisis-en un autre.', 'username_taken', 409);
    }

    public static function discordTaken(): self
    {
        return new self(\App\Discord\DiscordConflict::TAKEN, 'discord_taken', 409);
    }
}
