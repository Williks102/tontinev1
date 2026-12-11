<?php

/*
| Supervision des erreurs (Sentry). Sans SENTRY_LARAVEL_DSN, rien n'est envoyé.
| Aucune donnée personnelle : pas d'IP ni de cookies (send_default_pii), et les corps de requête, en-têtes
| d'autorisation, numéros de téléphone et mots de passe sont retirés avant l'envoi (voir before_send).
*/
return [
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),
    'release' => env('SENTRY_RELEASE'),
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),
    'send_default_pii' => false,
    'traces_sample_rate' => 0.0,
    'before_send' => [\App\Support\SentryScrubber::class, 'scrub'],
];
