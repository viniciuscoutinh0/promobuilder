<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Entra ID (login only; permissions live in the PromoBuilder admin).
    'azure' => [
        'client_id' => env('AZURE_CLIENT_ID'),
        'client_secret' => env('AZURE_CLIENT_SECRET'),
        'redirect' => env('AZURE_REDIRECT_URI', '/auth/microsoft/callback'),
        // No default: "common" would accept any Microsoft account, not only Promofarma's tenant.
        'tenant' => env('AZURE_TENANT_ID'),
        'proxy' => env('PROXY'),
    ],

    'builder' => [
        'url' => env('BUILDER_URL', 'http://promobuilder_builder:8080'),
        // Build gate (checks, up to 100 s, waiting included) plus tsc and both vite builds (120 s).
        'timeout' => (int) env('BUILDER_TIMEOUT', 260),
        // Shared with the builder only: the checker container, which runs untrusted tests next to
        // the builder, must not be able to start builds.
        'token' => env('BUILDER_TOKEN'),
        // Type check, tests and lint of one commit (the checker itself stops at 90 s).
        'check_timeout' => (int) env('BUILDER_CHECK_TIMEOUT', 120),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
