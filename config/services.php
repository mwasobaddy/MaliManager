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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'mpesa' => [
        'shortcode' => env('MPESA_SHORT_CODE'),
    ],

    'paystack' => [
        'secret' => env('PAYSTACK_SECRET_KEY'),
    ],

    'africastalking' => [
        'username' => env('AT_USERNAME', 'sandbox'),
        'key' => env('AT_API_KEY'),
        'sender_id' => env('AT_SENDER_ID'),
    ],

    'fx' => [
        // Keyless daily rates quoted against KES. Point elsewhere for a
        // different provider; the action only needs {rates:{USD: 0.0077}}.
        'url' => env('FX_RATES_URL', 'https://open.er-api.com/v6/latest/KES'),
        'timeout' => env('FX_RATES_TIMEOUT', 15),
    ],

];
