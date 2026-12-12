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

    'peearns' => [
        'base_url' => env('PEEARNS_BASE_URL', 'https://peearns-api.peearns.com/api/bus/v1'),
        'api_key' => env('PEEARNS_API_KEY'),
        'api_secret' => env('PEEARNS_API_SECRET'),
        'webhook_secret' => env('PEEARNS_WEBHOOK_SECRET', env('PEEARNS_API_SECRET')),
        'callback_url' => env('PEEARNS_CALLBACK_URL', 'http://localhost:5173/logistics/payment-callback'),
        'timeout' => (int) env('PEEARNS_TIMEOUT', 15),
    ],

];
