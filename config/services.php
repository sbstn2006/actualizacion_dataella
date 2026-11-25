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

    'masterbase' => [
        'base_url' => 'https://api2023.masterbase.com/UniqueMail/v3',
        'client' => env('MASTERBASE_CLIENT'),
        'username' => env('MASTERBASE_USERNAME'),
        'password' => env('MASTERBASE_PASSWORD'),
        'from_name' => env('MASTERBASE_FROM_NAME', 'DataElla'),
        'from_email' => env('MASTERBASE_FROM_EMAIL'),
        'timeout' => (int) env('MASTERBASE_TIMEOUT_SECONDS', 10),
    ],

    'inalambria' => [
        'base_url' => env('INALAMBRIA_BASE_URL', 'https://rest.inalambria.com'),
        'username' => env('INALAMBRIA_USERNAME'),
        'password' => env('INALAMBRIA_PASSWORD'),
        'connect_timeout' => 3,
        'timeout' => 10,
    ],

    'phone_verification' => [
        'driver' => env('PHONE_VERIFICATION_DRIVER'),
        'inalambria_enabled' => env('INALAMBRIA_SMS_ENABLED', false),
    ],

    'otp_email_driver' => env('OTP_EMAIL_DRIVER'),

];
