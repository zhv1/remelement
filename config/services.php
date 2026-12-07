<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],
    'bazon' => [
        'auth_url' => env('BAZON_AUTH_URL', 'https://a.baz-on.ru'),
        'api_url' => env('BAZON_API_V2_URL', 'https://avoilnsk.baz-on.ru/external-api/v2'),
        'login' => env('BAZON_LOGIN'),
        'password' => env('BAZON_PASSWORD'),
        'orders' => [
            'enabled' => env('BAZON_ORDER_EXPORT_ENABLED', false),
            'storage_id' => env('BAZON_ORDER_STORAGE_ID'),
            'source' => env('BAZON_ORDER_SOURCE', 'bazon-prototype'),
        ],
    ],
];
