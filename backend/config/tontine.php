<?php

return [
    'currency' => 'XOF',

    // Double authentification des administrateurs : à passer à true une fois leurs comptes inscrits (sinon ils sont renvoyés vers l'inscription)
    'admin_mfa_required' => (bool) env('ADMIN_MFA_REQUIRED', false),

    // Mise à jour forcée : version minimale acceptée (ex. 1.1.0) et lien de téléchargement ; vides = aucune exigence
    'min_app_version' => (string) env('MIN_APP_VERSION', ''),
    'app_store_url' => (string) env('APP_STORE_URL', ''),

    /*
    | Moyens de recharge proposés, séparés par des virgules dans PAYMENT_PROVIDERS ; le premier est celui
    | par défaut. FeexPay en premier : Mobile Money (MTN, Orange, Moov, Wave) en Côte d'Ivoire.
    */
    'payment_providers' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYMENT_PROVIDERS', 'feexpay,paystack'))))),

    // Bornes d'une recharge, en XOF
    'deposit_min' => (int) env('DEPOSIT_MIN', 500),
    'deposit_max' => (int) env('DEPOSIT_MAX', 1_000_000),

    /*
    | Carte d'épargne individuelle (SPEC.md §2). Valeurs par défaut à confirmer avec la cliente.
    | La commission de la plateforme est d'une cotisation (daily_amount), retenue au retrait.
    */
    'card' => [
        'daily_min' => (int) env('CARD_DAILY_MIN', 500),
        'daily_max' => (int) env('CARD_DAILY_MAX', 100_000),
        'days_min' => 2,
        'days_max' => (int) env('CARD_DAYS_MAX', 366),
        // Cartes actives simultanées par utilisateur (anti-abus)
        'max_active' => (int) env('CARD_MAX_ACTIVE', 10),
        // L'utilisateur peut arrêter sa carte à tout moment (décision de la cliente), avec la même commission
        // d'une cotisation. Mettre CARD_EARLY_WITHDRAWAL=false pour n'autoriser le retrait qu'à la fin.
        'early_withdrawal' => (bool) env('CARD_EARLY_WITHDRAWAL', true),
    ],

    /*
    | Bulle collective (SPEC.md §3). La commission s'ajoute à la cotisation de chaque position.
    */
    'bubble' => [
        // Commission en points de base : 1000 = 10 %
        'commission_bps' => (int) env('BUBBLE_COMMISSION_BPS', 1000),
        'max_positions_per_member' => (int) env('BUBBLE_MAX_POSITIONS_PER_MEMBER', 2),
        'max_positions' => 100,
        'min_contribution' => 500,
    ],

    /*
    | Retraits vers Mobile Money. Plafonds par défaut à valider avec la cliente ; aucun frais de retrait prévu.
    */
    'withdrawal' => [
        'min' => (int) env('WITHDRAWAL_MIN', 1000),
        'max' => (int) env('WITHDRAWAL_MAX', 500000),
        'max_pending' => (int) env('WITHDRAWAL_MAX_PENDING', 3),
    ],

    /*
    | Vérification du numéro par SMS. Activer OTP_REQUIRED seulement quand un prestataire SMS est branché
    | (SmsGateway) : sinon plus personne ne pourrait recharger ni retirer.
    */
    'otp' => [
        'required' => (bool) env('OTP_REQUIRED', false),
        'ttl_minutes' => 5,
        'max_attempts' => 5,
        'resend_seconds' => 60,
    ],

    // Vérification d'identité (pièce + selfie, validée par un administrateur)
    'identity' => [
        'required_for_withdrawal' => (bool) env('IDENTITY_REQUIRED_FOR_WITHDRAWAL', true),
        // Montant par retrait (FCFA) au-dessus duquel l'identité vérifiée est exigée
        'withdrawal_threshold' => (int) env('IDENTITY_WITHDRAWAL_THRESHOLD', 50_000),
    ],

    // Compte de service Firebase (JSON brut ou base64), uniquement par l'environnement. Absent : push désactivé.
    'push' => [
        'firebase_credentials' => env('FIREBASE_CREDENTIALS'),
    ],

    // Domaine servant à fabriquer l'adresse e-mail exigée par Paystack quand l'utilisateur n'en a pas
    'placeholder_email_domain' => env('PLACEHOLDER_EMAIL_DOMAIN', 'users.tontinepro.invalid'),
];
