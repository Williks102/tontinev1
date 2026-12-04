<?php

namespace App\Contracts;

use App\Exceptions\SmsUnavailableException;

/** Envoi de SMS (OTP). Aucun prestataire n'est encore choisi : voir NullSmsGateway. */
interface SmsGateway
{
    /** @throws SmsUnavailableException */
    public function send(string $phone, string $message): void;
}
