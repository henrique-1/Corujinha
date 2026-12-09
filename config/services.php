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

    'clarity' => [
        'id' => env('MICROSOFT_CLARITY_ID', 'zfl6cyyfh8'),
    ],

    'bing' => [
        'site_verification' => env('BING_SITE_VERIFICATION'),
    ],

    'indexnow' => [
        'key' => env('INDEXNOW_KEY', '0ac12cfc2bcf4188acd8597706efecb7'),
    ],

    'sandbox_runner' => [
        'url' => env('SANDBOX_RUNNER_URL', 'http://127.0.0.1:4100'),
        'secret' => env('SANDBOX_RUNNER_SECRET', ''),
        'timeout_seconds' => (int) env('SANDBOX_RUNNER_TIMEOUT', 20),
    ],

];
