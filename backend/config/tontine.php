<?php

return [
    'currency' => 'XOF',

    /*
    | Moyens de recharge proposés, séparés par des virgules dans PAYMENT_PROVIDERS ; le premier est celui
    | par défaut. FeexPay en premier : Mobile Money (MTN, Orange, Moov, Wave) en Côte d'Ivoire.
    */
    'payment_providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMENT_PROVIDERS', 'feexpay,paystack'))))),

    // Bornes d'une recharge, en XOF
    'deposit_min' => (int) env('DEPOSIT_MIN', 500),
    'deposit_max' => (int) env('DEPOSIT_MAX', 1_000_000),

    // Domaine servant à fabriquer l'adresse e-mail exigée par Paystack quand l'utilisateur n'en a pas
    'placeholder_email_domain' => env('PLACEHOLDER_EMAIL_DOMAIN', 'users.tontinepro.invalid'),
];
