<?php

namespace App\Services;

use App\Contracts\SmsGateway;
use App\Exceptions\SmsUnavailableException;

/** Aucun prestataire SMS configuré : on refuse d'envoyer plutôt que de faire semblant (ni code dans les logs). */
class NullSmsGateway implements SmsGateway
{
    public function send(string $phone, string $message): void
    {
        throw new SmsUnavailableException('Aucun prestataire SMS n\'est configuré.');
    }
}
