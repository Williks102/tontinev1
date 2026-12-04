<?php

namespace App\Support;

/** Numéros de téléphone de Côte d'Ivoire. */
class Phone
{
    /**
     * Forme canonique stockée en base : +225 suivi de 10 chiffres. Accepte 0707000000, 07 07 00 00 00,
     * +225 07 07 00 00 00, 2250707000000. Retourne null si le numéro n'est pas ivoirien valide.
     */
    public static function normalize(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';

        if (strlen($digits) === 10) {
            return '+225'.$digits;
        }

        return strlen($digits) === 13 && str_starts_with($digits, '225') ? '+'.$digits : null;
    }

    /** Format attendu par FeexPay : indicatif sans « + » (2250707000000). */
    public static function forFeexPay(?string $phone): ?string
    {
        $normalized = self::normalize($phone);

        return $normalized === null ? null : ltrim($normalized, '+');
    }
}
