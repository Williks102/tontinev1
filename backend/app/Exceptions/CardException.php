<?php

namespace App\Exceptions;

use RuntimeException;

/** Règle de la carte non respectée : le message est destiné à l'utilisateur. */
class CardException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}
