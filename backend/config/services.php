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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Payment gateways (M4). Keys come from the environment only; never commit them.
    // Moodle web services (M5). Leave blank until the LMS is ready; USIMS then shows Moodle as not configured.
    'moodle' => [
        'url' => env('MOODLE_URL'),
        'token' => env('MOODLE_TOKEN'),
    ],

    // Institutional sign-on (Keycloak or another OpenID Connect provider). Blank means password sign-in only.
    'oidc' => [
        'issuer' => env('OIDC_ISSUER'), // e.g. https://sso.example.edu/realms/university
        'client_id' => env('OIDC_CLIENT_ID'),
        'client_secret' => env('OIDC_CLIENT_SECRET'),
        'label' => env('OIDC_LABEL', 'Sign in with your institution account'),
    ],

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'base_url' => env('PAYSTACK_BASE_URL', 'https://api.paystack.co'),
    ],

    'remita' => [
        'merchant_id' => env('REMITA_MERCHANT_ID'),
        'service_type_id' => env('REMITA_SERVICE_TYPE_ID'),
        'api_key' => env('REMITA_API_KEY'),
        // https://remitademo.net for the sandbox, https://login.remita.net for live.
        'base_url' => env('REMITA_BASE_URL', 'https://remitademo.net'),
    ],

];
