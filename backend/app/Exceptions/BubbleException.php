<?php

namespace App\Exceptions;

use RuntimeException;

/** Règle de la bulle non respectée : le message est destiné à l'utilisateur. */
class BubbleException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly ?string $errorCode = null)
    {
        parent::__construct($message);
    }
}
