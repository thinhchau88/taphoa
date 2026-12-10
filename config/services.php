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

    /*
    | Payment gateways and Zalo. Every secret comes from the environment only; nothing here is
    | stored in the database. Defaults point at the providers' SANDBOX hosts so a missing .env
    | can never reach production. See docs/momo-integration.md, zalopay-integration.md, zalo-integration.md.
    */
    'momo' => [
        'partner_code' => env('MOMO_PARTNER_CODE'),
        'access_key' => env('MOMO_ACCESS_KEY'),
        'secret_key' => env('MOMO_SECRET_KEY'),
        'endpoint' => env('MOMO_ENDPOINT', 'https://test-payment.momo.vn'),
        'request_type' => env('MOMO_REQUEST_TYPE', 'captureWallet'),
        'timeout' => (int) env('MOMO_HTTP_TIMEOUT', 30),
    ],

    'zalopay' => [
        'app_id' => env('ZALOPAY_APP_ID'),
        'key1' => env('ZALOPAY_KEY1'),
        'key2' => env('ZALOPAY_KEY2'),
        'endpoint' => env('ZALOPAY_ENDPOINT', 'https://sb-openapi.zalopay.vn'),
        'timeout' => (int) env('ZALOPAY_HTTP_TIMEOUT', 30),
    ],

    'zalo' => [
        'oa_id' => env('ZALO_OA_ID'),
        'app_id' => env('ZALO_APP_ID'),
        'app_secret' => env('ZALO_APP_SECRET'),
        'access_token' => env('ZALO_OA_ACCESS_TOKEN'),
        'refresh_token' => env('ZALO_OA_REFRESH_TOKEN'),
        'api_base' => env('ZALO_API_BASE', 'https://business.openapi.zalo.me'),
        'oauth_base' => env('ZALO_OAUTH_BASE', 'https://oauth.zaloapp.com'),
        'timeout' => (int) env('ZALO_HTTP_TIMEOUT', 15),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
