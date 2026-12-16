<?php

namespace App\Media;

/** Un fichier refusé (422), avec un message pour le membre. */
final class MediaError extends \RuntimeException
{
    public function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
