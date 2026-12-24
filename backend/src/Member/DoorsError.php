<?php

namespace App\Member;

/** « Les portes » : une action refusée, avec son message à afficher tel quel. */
final class DoorsError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }
}
