<?php

namespace App\Entraide;

/**
 * Un refus du service de l'entraide : un code stable pour le front, un message en français à
 * afficher tel quel et le statut HTTP. Réponse JSON : { "error": code, "message": texte }.
 */
final class EntraideError extends \RuntimeException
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
    public static function notFound(string $message = 'Demande introuvable.'): self { return new self('not_found', $message, 404); }
    public static function forbidden(string $message): self { return new self('forbidden', $message, 403); }
    public static function noCharacter(): self
    {
        return new self('no_character', 'Relie d\'abord un personnage actif de la guilde à ton compte.', 403);
    }
    public static function limitReached(): self
    {
        return new self('limit_reached', sprintf('Tu as déjà %d demandes ouvertes : clos-en une avant d\'en poster une autre.', EntraideVocabulary::MAX_ACTIVE_PER_AUTHOR), 422);
    }
    public static function levelTooLow(int $min): self
    {
        return new self('level_too_low', sprintf('Ce personnage n\'a pas le niveau minimum (%d).', $min), 422);
    }
    public static function levelUnknown(): self
    {
        return new self('level_unknown', 'Renseigne le niveau de ce personnage sur ton profil pour t\'inscrire : cette demande a un niveau minimum.', 422);
    }
    public static function full(): self { return new self('full', 'Il n\'y a plus de place dans ce groupe.', 409); }
    public static function notOpen(): self { return new self('not_open', 'Cette demande n\'est plus ouverte.', 409); }
    public static function conflict(string $code, string $message): self { return new self($code, $message, 409); }
    public static function busy(): self
    {
        return new self('busy', 'Quelqu\'un modifie cette demande en même temps : réessaie dans un instant.', 409);
    }
}
