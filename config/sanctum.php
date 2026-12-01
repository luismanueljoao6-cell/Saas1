<?php

use Illuminate\\Cookie\\Middleware\\EncryptCookies;
use Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken;
use Laravel\\Sanctum\\Http\\Middleware\\AuthenticateSession;
use Laravel\\Sanctum\\Sanctum;

return [
    'stateful' => explode(',', env('SANCTUM_STATEFUL_DOMAINS', sprintf(
        '%s%s',
        'localhost,localhost:3000,127.0.0.1,127.0.0.1:8000,::1',
        Sanctum::currentApplicationUrlWithPort(),
    ))),

    'guard' => ['web'],

    // Sem expiração global até existir um fluxo de emissão com política de migração.
    // Evita invalidar tokens já emitidos apenas pela instalação desta configuração.
    'expiration' => env('SANCTUM_EXPIRATION'),

    // Prefixo reconhecível por ferramentas de deteção de segredos.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'saas1_'),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
