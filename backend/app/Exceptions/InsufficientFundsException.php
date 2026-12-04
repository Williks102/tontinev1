<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientFundsException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Solde insuffisant. Rechargez votre compte.');
    }
}
