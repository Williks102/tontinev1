<?php

namespace App\Exceptions;

use RuntimeException;

/** Échec d'un appel à un prestataire de paiement (refus, indisponibilité, réponse inattendue). */
class PaymentGatewayException extends RuntimeException {}
