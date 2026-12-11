<?php

use App\Services\Builder\BuilderContract;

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
        // The default /me answer has no department: ask for the profile fields the apps get (ADR 0013).
        'graph_url' => 'https://graph.microsoft.com/v1.0/me?$select=id,displayName,mail,userPrincipalName,department,jobTitle,officeLocation',
    ],

    'builder' => [
        'url' => env('BUILDER_URL', 'http://builder_builder:8080'),
        // Seconds; above the builder's own budget (.docker/builder/contract.json), so the builder
        // reports its timeout first.
        'timeout' => BuilderContract::buildSeconds() + 40,
        // Shared with the builder only: the checker container, which runs untrusted tests next to
        // the builder, must not be able to start builds.
        'token' => env('BUILDER_TOKEN'),
        'check_timeout' => BuilderContract::checkSeconds() + 20,
    ],

    // Exporter of the presentations (ADR 0016).
    'exporter' => [
        'url' => env('EXPORTER_URL', 'http://builder_exporter:8080'),
        'token' => env('EXPORTER_TOKEN'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'youtube' => [
        'base_url' => env('YOUTUBE_BASE_URL', 'https://www.googleapis.com/youtube/v3'),
        'key' => env('YOUTUBE_API_KEY'),
        'timeout' => (int) env('YOUTUBE_TIMEOUT', 10),
    ],

];
